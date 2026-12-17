<?php

namespace App\Modules\Incidents\Listeners;

use App\Modules\Checks\Events\CheckRecovered;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Services\IncidentResolver;

class ResolveIncidentOnCheckRecovered
{
    public function __construct(private IncidentResolver $resolver) {}

    public function handle(CheckRecovered $event): void
    {
        Incident::query()->open()->where('check_id', $event->check->id)->each(
            fn (Incident $incident) => $this->resolver->resolve($incident, IncidentResolution::Recovered),
        );
    }
}
