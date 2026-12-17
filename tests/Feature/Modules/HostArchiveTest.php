<?php

use App\Models\User;
use App\Modules\Alertes\Models\AlertDelivery;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Metrics\Services\HostMetricAlertEvaluator;
use App\Modules\Wallboard\Models\Wallboard;
use Illuminate\Support\Facades\Http;

function agentCheckFor(Host $host): Check
{
    return Check::factory()->create([
        'type' => CheckType::Agent,
        'category' => CheckCategory::Server,
        'host_id' => $host->id,
        'target' => '',
        'failure_threshold' => 1,
    ]);
}

it('archives a server: pauses its checks, closes incidents silently and hides it', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $admin = User::factory()->admin()->create();
    $host = Host::factory()->enrolled()->create();
    $check = agentCheckFor($host);
    app(CheckResultRecorder::class)->record($check, false, null, 'Agent not seen recently');
    $incident = Incident::query()->where('check_id', $check->id)->sole();

    $this->actingAs($admin)
        ->post(route('hosts.archive', $host))
        ->assertRedirect(route('hosts.index'));

    expect($host->fresh()->isArchived())->toBeTrue()
        ->and($check->fresh()->enabled)->toBeFalse()
        ->and($incident->fresh()->resolution)->toBe(IncidentResolution::Archived)
        ->and($incident->fresh()->resolved_by)->toBe($admin->id);

    $this->getJson(route('api.wallboard', $token))
        ->assertOk()
        ->assertJsonCount(0, 'hosts')
        ->assertJsonPath('summary.down', 0);
});

it('does not send a resolved alert when archiving', function () {
    Http::fake();
    NotificationChannel::create(['name' => 'Hook', 'type' => 'webhook', 'config' => ['url' => 'https://hooks.test/a'], 'enabled' => true]);
    $host = Host::factory()->enrolled()->create();
    $incident = Incident::factory()->create(['check_id' => agentCheckFor($host)->id]);

    $this->actingAs(User::factory()->admin()->create())->post(route('hosts.archive', $host));

    expect($incident->fresh()->isOpen())->toBeFalse()
        ->and(AlertDelivery::query()->where('kind', 'resolved')->exists())->toBeFalse();
});

it('restores monitoring on an archived server', function () {
    $host = Host::factory()->enrolled()->create(['archived_at' => now()]);
    $check = agentCheckFor($host);
    $check->update(['enabled' => false]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('hosts.restore', $host))
        ->assertRedirect(route('hosts.show', $host));

    expect($host->fresh()->isArchived())->toBeFalse()
        ->and($check->fresh()->enabled)->toBeTrue();
});

it('stops load alerts on archived servers', function () {
    $host = Host::factory()->enrolled()->create(['archived_at' => now()]);

    app(HostMetricAlertEvaluator::class)->evaluate($host);

    expect(Check::query()->where('host_id', $host->id)->exists())->toBeFalse();
});

it('only lets admins archive or restore', function () {
    $tech = User::factory()->tech()->create();
    $host = Host::factory()->enrolled()->create();

    $this->actingAs($tech)->post(route('hosts.archive', $host))->assertForbidden();
    $this->actingAs($tech)->post(route('hosts.restore', $host))->assertForbidden();
});
