<?php

use App\Models\User;
use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Wallboard\Models\Wallboard;

it('allows admin to delete a host and redirects to index', function () {
    $admin = User::factory()->admin()->create();
    $host = Host::factory()->enrolled()->create(['name' => 'gone']);

    $this->actingAs($admin)
        ->delete(route('hosts.destroy', $host))
        ->assertRedirect(route('hosts.index'));

    expect(Host::query()->whereKey($host->id)->exists())->toBeFalse();
});

it('forbids non-admin from deleting a host', function () {
    $tech = User::factory()->tech()->create();
    $host = Host::factory()->create();

    $this->actingAs($tech)
        ->delete(route('hosts.destroy', $host))
        ->assertForbidden();
});

it('removes the host internal checks and their incidents but keeps linked monitors', function () {
    ['token' => $token] = Wallboard::createWithToken(['name' => 'NOC']);
    $host = Host::factory()->enrolled()->create();
    $agentCheck = Check::factory()->create([
        'type' => CheckType::Agent,
        'category' => CheckCategory::Server,
        'host_id' => $host->id,
        'target' => '',
        'failure_threshold' => 1,
    ]);
    $linkedSite = Check::factory()->create(['host_id' => $host->id]);
    app(CheckResultRecorder::class)->record($agentCheck, false, null, 'Agent not seen recently');

    expect(Incident::query()->open()->where('check_id', $agentCheck->id)->exists())->toBeTrue();

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('hosts.destroy', $host));

    expect(Check::query()->whereKey($agentCheck->id)->exists())->toBeFalse()
        ->and(Incident::query()->where('check_id', $agentCheck->id)->exists())->toBeFalse()
        ->and($linkedSite->fresh()->host_id)->toBeNull();

    $this->getJson(route('api.wallboard', $token))
        ->assertOk()
        ->assertJsonPath('summary.down', 0)
        ->assertJsonCount(0, 'active_incidents');
});
