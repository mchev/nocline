<?php

use App\Models\User;
use App\Modules\Alertes\Jobs\DeliverDeferredIncidentAlert;
use App\Modules\Alertes\Models\AlertDelivery;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Models\Incident;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
    NotificationChannel::create(['name' => 'Hook', 'type' => 'webhook', 'config' => ['url' => 'https://hooks.test/a'], 'enabled' => true]);
});

/**
 * @return array{host: Host, agent: Check, site: Check}
 */
function serverWithSite(array $hostAttributes = []): array
{
    $host = Host::factory()->enrolled()->create(['last_seen_at' => now(), ...$hostAttributes]);
    $agent = Check::factory()->create(['type' => CheckType::Agent, 'category' => CheckCategory::Server, 'host_id' => $host->id, 'target' => '', 'failure_threshold' => 1]);
    $site = Check::factory()->create(['host_id' => $host->id, 'failure_threshold' => 1]);

    return compact('host', 'agent', 'site');
}

function failCheck(Check $check): Incident
{
    app(CheckResultRecorder::class)->record($check, false, null, 'boom');

    return Incident::query()->open()->where('check_id', $check->id)->sole();
}

function openedAlerts(Incident $incident): int
{
    return AlertDelivery::query()->where('incident_id', $incident->id)->where('kind', 'opened')->count();
}

it('silences a site whose server is already down and links it to the root cause', function () {
    ['agent' => $agent, 'site' => $site] = serverWithSite(['last_seen_at' => now()->subMinutes(10)]);
    $root = failCheck($agent);

    $child = failCheck($site);

    expect($child->fresh()->caused_by_incident_id)->toBe($root->id)
        ->and(openedAlerts($root))->toBe(1)
        ->and(openedAlerts($child))->toBe(0);
});

it('alerts on a site failure when its server is healthy', function () {
    ['site' => $site] = serverWithSite();

    $incident = failCheck($site);

    expect($incident->fresh()->caused_by_incident_id)->toBeNull()
        ->and(openedAlerts($incident))->toBe(1);
});

it('defers alerts of dependent checks, and stays silent on a blip', function () {
    Bus::fake([DeliverDeferredIncidentAlert::class]);
    ['site' => $site] = serverWithSite();

    $incident = failCheck($site);
    Bus::assertDispatched(DeliverDeferredIncidentAlert::class, fn ($job) => $job->incidentId === $incident->id);

    app(CheckResultRecorder::class)->record($site, true, 50);
    app()->call([new DeliverDeferredIncidentAlert($incident->id), 'handle']);

    expect(AlertDelivery::query()->where('incident_id', $incident->id)->count())->toBe(0);
});

it('waits for a silent server, then adopts the site incident when the server is confirmed down', function () {
    Bus::fake([DeliverDeferredIncidentAlert::class]);
    ['host' => $host, 'agent' => $agent, 'site' => $site] = serverWithSite();
    $child = failCheck($site);

    $host->forceFill(['last_seen_at' => now()->subMinutes(2)])->save();
    app()->call([new DeliverDeferredIncidentAlert($child->id), 'handle']);

    Bus::assertDispatched(DeliverDeferredIncidentAlert::class, fn ($job) => $job->incidentId === $child->id && $job->recheck === 1);
    expect(openedAlerts($child))->toBe(0);

    $root = failCheck($agent);
    app()->call([new DeliverDeferredIncidentAlert($child->id, 1), 'handle']);

    expect($child->fresh()->caused_by_incident_id)->toBe($root->id)
        ->and(openedAlerts($child))->toBe(0);
});

it('gives up waiting after the max wait and alerts', function () {
    Bus::fake([DeliverDeferredIncidentAlert::class]);
    ['host' => $host, 'site' => $site] = serverWithSite();
    $child = failCheck($site);
    $host->forceFill(['last_seen_at' => now()->subMinutes(10)])->save();

    $this->travel(6)->minutes();
    app()->call([new DeliverDeferredIncidentAlert($child->id, 1), 'handle']);

    expect(openedAlerts($child))->toBe(1);
});

it('honours an explicit dependency and does not send a resolved alert for consequences', function () {
    $vpn = Check::factory()->create(['failure_threshold' => 1, 'name' => 'VPN']);
    $intranet = Check::factory()->create(['failure_threshold' => 1, 'depends_on_check_id' => $vpn->id]);
    failCheck($vpn);
    $child = failCheck($intranet);

    app(CheckResultRecorder::class)->record($intranet, true, 10);

    expect($child->fresh()->caused_by_incident_id)->not->toBeNull()
        ->and(AlertDelivery::query()->where('incident_id', $child->id)->count())->toBe(0);
});

it('rejects a dependency loop', function () {
    $a = Check::factory()->create();
    $b = Check::factory()->create(['depends_on_check_id' => $a->id]);

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('checks.update', $a), ['name' => $a->name, 'type' => 'http', 'target' => $a->target, 'depends_on_check_id' => $b->id])
        ->assertSessionHasErrors('depends_on_check_id');
});
