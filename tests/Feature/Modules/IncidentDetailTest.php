<?php

use App\Models\User;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentNote;
use Inertia\Testing\AssertableInertia as Assert;

it('shows an incident timeline with status changes, acknowledgement and notes', function () {
    $tech = User::factory()->tech()->create(['name' => 'Alice']);
    $check = Check::factory()->create(['failure_threshold' => 1, 'name' => 'Shop']);
    app(CheckResultRecorder::class)->record($check, false, null, 'HTTP 503');
    $incident = Incident::query()->where('check_id', $check->id)->sole();

    $this->actingAs($tech)->post(route('incidents.acknowledge', $incident));
    $this->actingAs($tech)->post(route('incidents.notes.store', $incident), ['body' => 'Restarted php-fpm'])->assertSessionHasNoErrors();

    $this->actingAs($tech)
        ->get(route('incidents.show', $incident))
        ->assertInertia(fn (Assert $page) => $page
            ->component('incidents/Show')
            ->where('incident.check', 'Shop')
            ->where('timeline', fn ($items) => collect($items)->pluck('kind')->values()->all() === ['opened', 'status', 'acknowledged', 'note']
                && collect($items)->firstWhere('kind', 'note')['actor'] === 'Alice'));
});

it('lets a tech close an incident by hand with a note', function () {
    $tech = User::factory()->tech()->create();
    $incident = Incident::factory()->create();

    $this->actingAs($tech)
        ->post(route('incidents.resolve', $incident), ['note' => 'False positive, firewall rule'])
        ->assertSessionHasNoErrors();

    $incident->refresh();

    expect($incident->resolution)->toBe(IncidentResolution::Manual)
        ->and($incident->resolved_by)->toBe($tech->id)
        ->and(IncidentNote::query()->where('incident_id', $incident->id)->value('body'))->toBe('False positive, firewall rule');
});

it('forbids viewers from closing incidents or writing notes', function () {
    $viewer = User::factory()->create();
    $incident = Incident::factory()->create();

    $this->actingAs($viewer)->post(route('incidents.resolve', $incident))->assertForbidden();
    $this->actingAs($viewer)->post(route('incidents.notes.store', $incident), ['body' => 'x'])->assertForbidden();
});

it('groups consequences under their root and reports reaction times', function () {
    $this->freezeTime();
    $root = Incident::factory()->create(['started_at' => now()->subHour(), 'acknowledged_at' => now()->subMinutes(50), 'resolved_at' => now()->subMinutes(30)]);
    Incident::factory()->create(['caused_by_incident_id' => $root->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('incidents.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('incidents.data', 1)
            ->has('incidents.data.0.consequences', 1)
            ->where('stats.count', 1)
            ->where('stats.mtta_sec', 600)
            ->where('stats.mttr_sec', 1800));
});

it('filters open incidents', function () {
    Incident::factory()->create();
    Incident::factory()->resolved()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('incidents.index', ['filter' => 'open']))
        ->assertInertia(fn (Assert $page) => $page->has('incidents.data', 1)->where('filter', 'open'));
});
