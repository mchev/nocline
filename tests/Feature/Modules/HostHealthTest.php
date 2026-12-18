<?php

use App\Models\User;
use App\Modules\Checks\Enums\CheckStatus;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Hosts\Models\Host;
use App\Modules\Hosts\Services\HostArchiver;
use App\Modules\Hosts\Services\HostHealthRecorder;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Wallboard\Models\Wallboard;
use App\Modules\Wallboard\Services\WallboardAggregator;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  array<string, mixed>  $health
 */
function pushHealth(Host $host, string $token, array $health): void
{
    test()->postJson('/api/v1/ingest', [
        'agent_version' => '0.3.0',
        'window_sec' => 30,
        'metrics' => [['key' => 'cpu.usage_pct', 'avg' => 10]],
        'health' => $health,
    ], ['Authorization' => 'Bearer '.$token])->assertAccepted();
}

function workload(Host $host, CheckType $type, string $name): ?Check
{
    return Check::query()->where('host_id', $host->id)->where('type', $type)->where('target', $name)->with('state')->first();
}

it('turns reported services and containers into checks and opens an incident when one stays down', function () {
    $host = Host::factory()->enrolled('pha_health_a')->create(['name' => 'web-01']);
    $report = [
        'cpu_cores' => 4,
        'services' => [
            ['name' => 'nginx', 'state' => 'active', 'sub' => 'running'],
            ['name' => 'php8.3-fpm', 'state' => 'failed', 'sub' => 'failed'],
        ],
        'containers' => [
            ['name' => 'shop-db-1', 'state' => 'running', 'health' => 'healthy', 'image' => 'mysql:8'],
        ],
        'disks' => [['mount' => '/', 'fs' => 'ext4', 'used_pct' => 41.5, 'used_bytes' => 10, 'total_bytes' => 24, 'inodes_pct' => 3]],
    ];

    pushHealth($host, 'pha_health_a', $report);

    $fpm = workload($host, CheckType::Service, 'php8.3-fpm');
    expect($fpm)->not->toBeNull()
        ->and($fpm->name)->toBe('web-01 — php8.3-fpm')
        ->and(workload($host, CheckType::Service, 'nginx')->state->status)->toBe(CheckStatus::Up)
        ->and(workload($host, CheckType::Container, 'shop-db-1')->state->status)->toBe(CheckStatus::Up)
        ->and(Incident::query()->where('check_id', $fpm->id)->exists())->toBeFalse()
        ->and($host->fresh()->health['disks'][0]['mount'])->toBe('/');

    pushHealth($host, 'pha_health_a', $report);

    expect(workload($host, CheckType::Service, 'php8.3-fpm')->state->status)->toBe(CheckStatus::Down)
        ->and(Incident::query()->open()->where('check_id', $fpm->id)->exists())->toBeTrue()
        ->and(Check::query()->where('host_id', $host->id)->whereIn('type', [CheckType::Service, CheckType::Container])->count())->toBe(3);

    ['wallboard' => $wallboard] = Wallboard::createWithToken(['name' => 'NOC']);
    $tile = collect(app(WallboardAggregator::class)->build($wallboard)['hosts'])->firstWhere('id', $host->id);
    expect($tile['workloads_down'])->toBe(['php8.3-fpm']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('hosts.show', $host))
        ->assertInertia(fn (Assert $page) => $page
            ->where('health.cpu_cores', 4)
            ->has('health.workloads', 3)
            ->where('health.workloads.0.name', 'nginx')
            ->where('health.workloads.0.detail', 'active · running'));
});

it('leaves services the user chose to ignore switched off', function () {
    $host = Host::factory()->enrolled('pha_health_b')->create();
    $report = ['services' => [['name' => 'redis-server', 'state' => 'failed', 'sub' => 'failed']]];

    pushHealth($host, 'pha_health_b', $report);
    workload($host, CheckType::Service, 'redis-server')->update(['enabled' => false]);

    pushHealth($host, 'pha_health_b', $report);
    pushHealth($host, 'pha_health_b', $report);

    $check = workload($host, CheckType::Service, 'redis-server');
    expect($check->enabled)->toBeFalse()
        ->and($check->state->consecutive_failures)->toBe(1)
        ->and(Incident::query()->where('check_id', $check->id)->exists())->toBeFalse();
});

it('keeps ignored services off when an archived server is restored', function () {
    $host = Host::factory()->enrolled('pha_health_c')->create();
    pushHealth($host, 'pha_health_c', ['services' => [
        ['name' => 'nginx', 'state' => 'active'],
        ['name' => 'cron', 'state' => 'active'],
    ]]);
    workload($host, CheckType::Service, 'cron')->update(['enabled' => false]);

    $archiver = app(HostArchiver::class);
    $archiver->archive($host);
    expect(workload($host, CheckType::Service, 'nginx')->enabled)->toBeFalse();

    $archiver->restore($host->fresh());

    expect(workload($host, CheckType::Service, 'nginx')->enabled)->toBeTrue()
        ->and(workload($host, CheckType::Service, 'nginx')->config)->toBeNull()
        ->and(workload($host, CheckType::Service, 'cron')->enabled)->toBeFalse();
});

it('prunes services and containers no longer reported for a day', function () {
    $host = Host::factory()->enrolled('pha_health_d')->create();
    pushHealth($host, 'pha_health_d', [
        'services' => [['name' => 'nginx', 'state' => 'active'], ['name' => 'old-worker', 'state' => 'active']],
        'containers' => [['name' => 'app-1', 'state' => 'running']],
    ]);

    $this->travel(25)->hours();

    // Docker not reachable this time: containers are not compared, so app-1 is kept.
    pushHealth($host, 'pha_health_d', ['services' => [['name' => 'nginx', 'state' => 'active']]]);

    $this->artisan('nocline:hosts:prune-workloads')->assertSuccessful();

    expect(workload($host, CheckType::Service, 'nginx'))->not->toBeNull()
        ->and(workload($host, CheckType::Service, 'old-worker'))->toBeNull()
        ->and(workload($host, CheckType::Container, 'app-1'))->not->toBeNull();
});

it('does not let users create service or container checks by hand', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('checks.store'), [
            'name' => 'Fake',
            'type' => 'service',
            'target' => 'nginx',
            'interval_sec' => 60,
            'timeout_sec' => 10,
            'failure_threshold' => 2,
        ])
        ->assertSessionHasErrors('type');
});

it('maps systemd and docker states to an outcome', function (CheckType $type, array $item, ?bool $ok) {
    $outcome = HostHealthRecorder::outcome($type, $item);

    expect($outcome === null ? null : $outcome['ok'])->toBe($ok);
})->with([
    'active service' => [CheckType::Service, ['state' => 'active', 'sub' => 'running'], true],
    'crash-looping service' => [CheckType::Service, ['state' => 'activating', 'sub' => 'auto-restart'], false],
    'starting service' => [CheckType::Service, ['state' => 'activating', 'sub' => 'start'], null],
    'stopped service' => [CheckType::Service, ['state' => 'inactive', 'sub' => 'dead'], false],
    'unhealthy container' => [CheckType::Container, ['state' => 'running', 'health' => 'unhealthy'], false],
    'starting container' => [CheckType::Container, ['state' => 'running', 'health' => 'starting'], true],
    'exited container' => [CheckType::Container, ['state' => 'exited'], false],
    'created container' => [CheckType::Container, ['state' => 'created'], null],
]);

it('exposes failing workloads and alert limits on the dashboard and the servers list like the wallboard', function () {
    $host = Host::factory()->enrolled('pha_health_dash')->create(['name' => 'web-02']);
    $report = [
        'cpu_cores' => 2,
        'services' => [['name' => 'php8.3-fpm', 'state' => 'failed', 'sub' => 'failed']],
        'containers' => [],
        'disks' => [],
    ];
    pushHealth($host, 'pha_health_dash', $report);
    pushHealth($host, 'pha_health_dash', $report);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('hosts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hosts.0.workloads_down', ['php8.3-fpm'])
            ->has('hosts.0.metric_alerts'));

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.servers.0.workloads_down', ['php8.3-fpm'])
            ->has('overview.servers.0.metric_alerts'));
});
