<?php

namespace App\Modules\Incidents\Services;

use App\Models\User;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Events\IncidentResolved;
use App\Modules\Incidents\Models\Incident;

/**
 * Single place that closes incidents, so every path records who/how and fires the same event.
 */
class IncidentResolver
{
    public function resolve(Incident $incident, IncidentResolution $resolution, ?User $by = null): void
    {
        if (! $incident->isOpen()) {
            return;
        }

        $incident->update([
            'resolved_at' => now(),
            'resolved_by' => $by?->id,
            'resolution' => $resolution,
        ]);

        IncidentResolved::dispatch($incident);
    }
}
