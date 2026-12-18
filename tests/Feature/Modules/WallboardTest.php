<?php

use App\Models\User;
use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Groups\Models\Group;
use App\Modules\Hosts\Models\Host;
use App\Modules\Hosts\Support\HostStackRules;
use App\Modules\Maintenance\Models\MaintenanceWindow;
use App\Modules\Metrics\Models\MetricRollup;
use App\Modules\Wallboard\Models\Wallboard;
use App\Modules\Wallboard\Services\WallboardAggregator;
use App\Modules\Wallboard\Support\HubRevision;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('lets admins regenerate a wallboard url and invalidates the old token', function () {
    ['token' => $old, 'wallboard' => $wallboard] = Wallboard::createWithToken(['name' => 'NOC']);

    $this->actingAs(User::factory()->tech()->create())
        ->post(route('wallboards.regenerate', $wallboard))
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('wallboards.regenerate', $wallboard))
        ->assertSessionHas('wallboard_url');

    $url = session('wallboard_url');
    expect($url)->toContain('/wallboard/wb_')
        ->and($url)->not->toContain($old);

    $path = parse_url($url, PHP_URL_PATH);
    $new = basename((string) $path);

    $this->get(route('wallboard.show', $old))->assertNotFound();
    $this->get(route('wallboard.show', $new))->assertOk();
    $this->getJson(route('api.wallboard', $old))->assertNotFound();
    $this->getJson(route('api.wallboard', $new))->assertOk();
});

it('lets only admins create wallboards and shows the url once', function () {
    $this->actingAs(User::factory()->tech()->create())
        ->post(route('wallboards.store'), ['name' => 'NOC'])->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('wallboards.store'), ['name' => 'NOC'])
        ->assertSessionHas('wallboard_url');

    expect(Wallboard::count())->toBe(1)
        ->and(Wallboard::first()->token_hash)->toHaveLength(64);
});

it('404s on unknown tokens for both the page and the api', function () {
    $this->get(route('wallboard.show', 'wb_nope'))->assertNotFound();
    $this->getJson(route('api.wallboard', 'wb_nope'))->assertNotFound();
});

it('serves the kiosk page without authentication', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);

    $this->get(route('wallboard.show', $token))
        ->assertInertia(fn ($p) => $p->component('wallboard/Show')->where('name', 'NOC'));
});

it('exposes hub revision on the kiosk page for deploy reload', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC TV']);
    $revision = app(HubRevision::class)->current();

    $this->get(route('wallboard.show', $token))
        ->assertInertia(fn ($p) => $p->component('wallboard/Show')
            ->where('name', 'NOC TV')
            ->where('hubRevision', $revision));
});

it('exposes public favicon urls and serves them without authentication', function () {
    Storage::fake('local');
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $site = Check::factory()->create([
        'category' => CheckCategory::Website,
        'name' => 'Shop',
        'favicon_path' => 'check-favicons/99.png',
    ]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    Storage::disk('local')->put('check-favicons/99.png', $png);

    $siteRow = collect($this->getJson(route('api.wallboard', $token))->json('sites'))
        ->firstWhere('name', 'Shop');

    expect($siteRow['favicon_url'])->toContain('/wallboard/')
        ->and($siteRow['favicon_url'])->toContain('/favicon/');

    $response = $this->get($siteRow['favicon_url'])->assertOk();

    expect($response->headers->get('content-type'))->toStartWith('image/');

    $this->get(route('wallboard.favicon', ['token' => $token, 'check' => Check::factory()->create()->id]))
        ->assertNotFound();
});

it('aggregates summary, incidents, sites and host metrics', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $up = Check::factory()->create();
    $site = Check::factory()->create(['category' => CheckCategory::Website, 'name' => 'Shop']);
    $down = Check::factory()->create(['failure_threshold' => 1]);
    app(CheckResultRecorder::class)->record($up, true, 40);
    app(CheckResultRecorder::class)->record($site, true, 120);
    app(CheckResultRecorder::class)->record($down, false, null, 'HTTP 503');
    Check::factory()->create(['enabled' => false]);

    $host = Host::factory()->enrolled()->create(['last_seen_at' => now()]);
    foreach (['cpu.usage_pct' => 20, 'mem.used_pct' => 50, 'disk.used_pct' => 70] as $key => $v) {
        MetricRollup::create(['host_id' => $host->id, 'metric_key' => $key, 'bucket_size' => 60, 'bucket_start' => now()->startOfMinute(), 'avg' => $v]);
    }
    MetricRollup::create(['host_id' => $host->id, 'metric_key' => 'disk.used_bytes', 'bucket_size' => 60, 'bucket_start' => now()->startOfMinute(), 'avg' => 5.2 * 1024 ** 3]);
    MetricRollup::create(['host_id' => $host->id, 'metric_key' => 'disk.total_bytes', 'bucket_size' => 60, 'bucket_start' => now()->startOfMinute(), 'avg' => 250 * 1024 ** 3]);

    $json = $this->getJson(route('api.wallboard', $token))->assertOk()->json();

    expect($json)->toHaveKey('hub_revision')
        ->and($json['hub_revision'])->toBe(app(HubRevision::class)->current());

    expect($json['summary'])->toMatchArray(['down' => 1, 'maintenance' => 0])
        ->and($json)->not->toHaveKey('checks_failing')
        ->and($json['active_incidents'])->toHaveCount(1)
        ->and($json['hosts'][0]['online'])->toBeTrue()
        ->and($json['hosts'][0]['metrics'])->toMatchArray([
            'cpu_now' => 20.0,
            'mem_now' => 50.0,
            'disk_now' => 70.0,
            'disk_used_bytes' => 5.2 * 1024 ** 3,
            'disk_total_bytes' => 250 * 1024 ** 3,
        ])
        ->and(collect($json['sites'])->pluck('name'))->toContain('Shop')
        ->and(collect($json['sites'])->firstWhere('name', 'Shop')['latency_ms'])->toBe(120);
});

it('enriches host tiles with stack, agent and reboot metadata', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $host = Host::factory()->enrolled()->create([
        'last_seen_at' => now(),
        'agent_version' => '0.2.2',
        'agent_meta' => [
            'public_ipv4' => '203.0.113.42',
            'provider' => 'hetzner',
            'reboot_required' => true,
            'reboot_required_since' => now()->subDay()->toIso8601String(),
            'stack' => ['php' => '8.3.12', 'nginx' => '1.27.0'],
        ],
    ]);

    $json = $this->getJson(route('api.wallboard', $token))->assertOk()->json();
    $row = collect($json['hosts'])->firstWhere('id', $host->id);

    expect($row['public_ipv4'])->toBe('203.0.113.42')
        ->and($row['provider_label'])->not->toBeEmpty()
        ->and($row['reboot_required'])->toBeTrue()
        ->and($row['stack'])->toBe(HostStackRules::normalize(['php' => '8.3.12', 'nginx' => '1.27.0']))
        ->and($row['agent_version'])->toBe('0.2.2');
});

it('excludes checks in maintenance from the failing summary and incidents', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $quiet = Check::factory()->create(['category' => CheckCategory::Website, 'failure_threshold' => 1]);
    app(CheckResultRecorder::class)->record($quiet, false, null, 'boom');
    MaintenanceWindow::factory()->create(['check_id' => $quiet->id]);

    $json = $this->getJson(route('api.wallboard', $token))->assertOk()->json();

    expect($json['summary'])->toMatchArray(['down' => 0, 'maintenance' => 1])
        ->and($json['active_incidents'])->toHaveCount(0);

    $site = collect($json['sites'])->firstWhere('id', $quiet->id);
    expect($site['in_maintenance'])->toBeTrue()
        ->and($site['status'])->toBe('down');
});

it('filters by group, including sub-groups', function () {
    $group = Group::factory()->create();
    $sub = Group::factory()->create(['parent_id' => $group->id]);
    ['token' => $token] = Wallboard::createWithToken(['name' => 'C', 'group_id' => $group->id]);
    Check::factory()->create(['group_id' => $group->id]);
    Check::factory()->create(['group_id' => $sub->id]);
    Check::factory()->create();

    $json = $this->getJson(route('api.wallboard', $token))->assertOk()->json();

    expect(collect($json['sites'] ?? []))->toHaveCount(2);
});

it('caches the wallboard payload between aggregator calls', function () {
    $this->freezeTime();

    Cache::flush();
    ['wallboard' => $wallboard] = Wallboard::createWithToken(['name' => 'NOC']);
    Check::factory()->count(5)->create();
    Host::factory()->count(3)->create(['enrolled_at' => now()]);

    $aggregator = app(WallboardAggregator::class);
    $cacheKey = "wallboard:{$wallboard->id}";

    $token = 'wb_cache_test_token';
    $first = $aggregator->payload($wallboard, $token);
    expect(Cache::has($cacheKey))->toBeTrue();

    Check::factory()->create(['name' => 'Would skew a live rebuild']);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $second = $aggregator->payload($wallboard, $token);

    expect(count(DB::getQueryLog()))->toBe(0)
        ->and(collect($second['sites'])->pluck('id')->all())
        ->toEqual(collect($first['sites'])->pluck('id')->all());
});

it('lets admins change display options, merged with the current ones', function () {
    ['wallboard' => $wallboard] = Wallboard::createWithToken(['name' => 'NOC']);
    $wallboard->update(['options' => ['sound' => true]]);

    $this->actingAs(User::factory()->tech()->create())
        ->patch(route('wallboards.update', $wallboard), ['options' => ['show_sites' => false]])
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('wallboards.update', $wallboard), ['options' => ['show_sites' => false, 'density' => 'compact']])
        ->assertRedirect();

    expect($wallboard->fresh()->options)->toMatchArray([
        'show_sites' => false,
        'show_servers' => true,
        'density' => 'compact',
        'sound' => true,
    ]);
});

it('hides sections switched off and lists consequences and recoveries apart', function () {
    ['wallboard' => $wallboard, 'token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $host = Host::factory()->enrolled()->create(['last_seen_at' => now()->subMinutes(10)]);
    $agent = Check::factory()->create(['type' => 'agent', 'category' => CheckCategory::Server, 'host_id' => $host->id, 'target' => '', 'failure_threshold' => 1]);
    $site = Check::factory()->create(['category' => CheckCategory::Website, 'host_id' => $host->id, 'failure_threshold' => 1]);
    $flaky = Check::factory()->create(['category' => CheckCategory::Website, 'name' => 'Blog', 'failure_threshold' => 1]);
    $recorder = app(CheckResultRecorder::class);
    $recorder->record($agent, false, null, 'silent');
    $recorder->record($site, false, null, 'HTTP 502');
    $recorder->record($flaky, false, null, 'HTTP 500');
    $recorder->record($flaky, true, 80);

    $json = $this->getJson(route('api.wallboard', $token))->assertOk()->json();

    $siteRow = collect($json['sites'])->firstWhere('id', $site->id);
    expect($json['active_incidents'])->toHaveCount(1)
        ->and($json['active_incidents'][0]['impacted'])->toBe(1)
        ->and($siteRow['consequence'])->toBeTrue()
        ->and(collect($json['recent_recoveries'])->pluck('title')->join(' '))->toContain('Blog');

    $wallboard->update(['options' => ['show_sites' => false, 'show_servers' => false]]);
    Cache::flush();

    $json = $this->getJson(route('api.wallboard', $token))->assertOk()->json();
    expect($json['sites'])->toBe([])
        ->and($json['hosts'])->toBe([])
        ->and($json['options']['show_sites'])->toBeFalse();
});

it('lets an admin show the screen url again, but not on wallboards created before it was stored', function () {
    ['wallboard' => $wallboard, 'token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('wallboards.reveal', $wallboard))
        ->assertSessionHas('wallboard_url', route('wallboard.show', $token));

    $this->actingAs(User::factory()->tech()->create())->post(route('wallboards.reveal', $wallboard))->assertForbidden();

    $wallboard->forceFill(['token_encrypted' => null])->save();
    $this->actingAs($admin)->post(route('wallboards.reveal', $wallboard))->assertSessionMissing('wallboard_url');
    $this->actingAs($admin)->get(route('wallboards.index'))
        ->assertInertia(fn ($page) => $page->where('wallboards.0.has_url', false));

    expect(Wallboard::query()->first()->toArray())->not->toHaveKeys(['token_hash', 'token_encrypted']);
});

it('keeps the new url retrievable after regenerating it', function () {
    ['wallboard' => $wallboard] = Wallboard::createWithToken(['name' => 'NOC']);
    $new = $wallboard->regenerateToken();

    $this->actingAs(User::factory()->admin()->create())->post(route('wallboards.reveal', $wallboard))
        ->assertSessionHas('wallboard_url', route('wallboard.show', $new));
});

it('tells open screens to reload when someone forces a refresh', function () {
    ['wallboard' => $wallboard, 'token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);

    $this->getJson(route('api.wallboard', $token))->assertJsonPath('reload_rev', null);
    $this->get(route('wallboard.show', $token))->assertInertia(fn ($page) => $page->where('reloadRev', null));

    $this->actingAs(User::factory()->create())->post(route('wallboards.refresh', $wallboard))->assertForbidden();

    $this->travel(5)->seconds();
    $this->actingAs(User::factory()->tech()->create())->post(route('wallboards.refresh', $wallboard))->assertRedirect();

    $rev = $this->getJson(route('api.wallboard', $token))->json('reload_rev');
    expect($rev)->toBe($wallboard->fresh()->reloaded_at->timestamp)->not->toBeNull();
    $this->get(route('wallboard.show', $token))->assertInertia(fn ($page) => $page->where('reloadRev', $rev));
});
