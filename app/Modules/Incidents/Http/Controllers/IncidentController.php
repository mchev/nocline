<?php

namespace App\Modules\Incidents\Http\Controllers;

use App\Events\OpsSnapshotUpdated;
use App\Http\Controllers\Controller;
use App\Modules\Checks\Enums\CheckStatus;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentNote;
use App\Modules\Incidents\Services\IncidentResolver;
use App\Modules\Incidents\Services\IncidentStats;
use App\Modules\Incidents\Services\IncidentTimeline;
use App\Support\OpsBroadcast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IncidentController extends Controller
{
    public function index(Request $request, IncidentStats $stats): Response
    {
        $this->authorize('viewAny', Incident::class);

        $filter = $request->query('filter') === 'open' ? 'open' : 'all';

        return Inertia::render('incidents/Index', [
            'filter' => $filter,
            'stats' => Inertia::live(fn () => $stats->lastDays(30), OpsSnapshotUpdated::class),
            'incidents' => Inertia::live(fn () => Incident::query()
                ->with(['check:id,name', 'acknowledgedBy:id,name', 'consequences.check:id,name'])
                ->whereNull('caused_by_incident_id')
                ->when($filter === 'open', fn ($q) => $q->open())
                ->orderByRaw('resolved_at is not null')
                ->latest('started_at')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Incident $i) => [
                    ...$this->row($i),
                    'consequences' => $i->consequences->map(fn (Incident $c) => [
                        'id' => $c->id,
                        'check' => $c->check?->name,
                        'open' => $c->isOpen(),
                    ])->values(),
                ]), OpsSnapshotUpdated::class),
        ]);
    }

    public function show(Incident $incident, IncidentTimeline $timeline): Response
    {
        $this->authorize('viewAny', Incident::class);

        $incident->load(['check.state', 'acknowledgedBy:id,name', 'resolvedBy:id,name', 'causedBy.check:id,name', 'consequences.check:id,name']);

        return Inertia::render('incidents/Show', [
            'incident' => Inertia::live(fn () => [
                ...$this->row($incident->refresh()->load(['check.state', 'acknowledgedBy:id,name', 'resolvedBy:id,name'])),
                'resolution' => $incident->resolution?->value,
                'resolved_by' => $incident->resolvedBy?->name,
                'check_status' => $incident->check?->state?->status->value ?? 'unknown',
                'caused_by' => $incident->causedBy === null ? null : [
                    'id' => $incident->causedBy->id,
                    'title' => $incident->causedBy->title,
                    'check' => $incident->causedBy->check?->name,
                ],
                'consequences' => $incident->consequences()->with('check:id,name')->get()->map(fn (Incident $c) => [
                    'id' => $c->id,
                    'check' => $c->check?->name,
                    'open' => $c->isOpen(),
                ])->values(),
            ], OpsSnapshotUpdated::class),
            'timeline' => Inertia::live(fn () => $timeline->for($incident->refresh()), OpsSnapshotUpdated::class),
        ]);
    }

    public function acknowledge(Request $request, Incident $incident): RedirectResponse
    {
        $this->authorize('acknowledge', $incident);

        Incident::query()
            ->whereKey($incident->id)
            ->open()
            ->whereNull('acknowledged_at')
            ->update([
                'acknowledged_at' => now(),
                'acknowledged_by' => $request->user()->id,
            ]);

        OpsBroadcast::ping();

        return back();
    }

    public function resolve(Request $request, Incident $incident, IncidentResolver $resolver): RedirectResponse
    {
        $this->authorize('resolve', $incident);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);

        if (! empty($data['note'])) {
            IncidentNote::create(['incident_id' => $incident->id, 'user_id' => $request->user()->id, 'body' => $data['note']]);
        }

        $resolver->resolve($incident, IncidentResolution::Manual, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Incident closed.')]);

        return back();
    }

    public function storeNote(Request $request, Incident $incident): RedirectResponse
    {
        $this->authorize('acknowledge', $incident);

        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        IncidentNote::create(['incident_id' => $incident->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Incident $i): array
    {
        return [
            'id' => $i->id,
            'check_id' => $i->check_id,
            'title' => $i->title,
            'check' => $i->check?->name,
            'started_at' => $i->started_at->toIso8601String(),
            'resolved_at' => $i->resolved_at?->toIso8601String(),
            'acknowledged_at' => $i->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $i->acknowledgedBy?->name,
            'last_error' => $i->last_error,
            'still_failing' => $i->resolved_at !== null
                && in_array($i->check?->state?->status, [CheckStatus::Down, CheckStatus::Degraded], true),
        ];
    }
}
