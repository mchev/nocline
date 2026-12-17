<?php

namespace App\Modules\Incidents\Services;

use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;

/**
 * Team reaction times over a window: how fast someone takes an incident (MTTA) and how long
 * outages last (MTTR). Consequences of another incident and archived servers are left out.
 */
class IncidentStats
{
    /**
     * @return array{days: int, count: int, mtta_sec: int|null, mttr_sec: int|null}
     */
    public function lastDays(int $days = 30): array
    {
        $incidents = Incident::query()
            ->whereNull('caused_by_incident_id')
            ->where('started_at', '>=', now()->subDays($days))
            ->where(fn ($q) => $q->whereNull('resolution')->orWhere('resolution', '!=', IncidentResolution::Archived))
            ->limit(5000)
            ->get(['started_at', 'acknowledged_at', 'resolved_at']);

        $average = function (string $column) use ($incidents): ?int {
            $durations = $incidents
                ->filter(fn (Incident $i) => $i->{$column} !== null)
                ->map(fn (Incident $i) => (int) $i->started_at->diffInSeconds($i->{$column}, true));

            return $durations->isEmpty() ? null : (int) round($durations->avg());
        };

        return [
            'days' => $days,
            'count' => $incidents->count(),
            'mtta_sec' => $average('acknowledged_at'),
            'mttr_sec' => $average('resolved_at'),
        ];
    }
}
