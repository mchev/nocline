<?php

namespace App\Modules\Incidents\Listeners;

use App\Modules\Checks\Services\CheckDependencies;
use App\Modules\Incidents\Events\IncidentOpened;

/**
 * Runs before alerts: ties a new incident to an already-down parent, and adopts children
 * that failed just before this parent (their deferred alerts will then stay silent).
 */
class LinkIncidentDependencies
{
    public function __construct(private CheckDependencies $dependencies) {}

    public function handle(IncidentOpened $event): void
    {
        $this->dependencies->linkToRootCause($event->incident);
        $this->dependencies->adoptChildren($event->incident);
    }
}
