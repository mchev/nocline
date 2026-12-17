<?php

namespace App\Modules\Alertes\Listeners;

use App\Modules\Alertes\Jobs\DeliverDeferredIncidentAlert;
use App\Modules\Alertes\Services\AlertDispatcher;
use App\Modules\Checks\Services\CheckDependencies;
use App\Modules\Incidents\Events\IncidentOpened;
use App\Modules\Incidents\Events\IncidentResolved;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendIncidentAlerts implements ShouldQueue
{
    public function __construct(
        private AlertDispatcher $dispatcher,
        private CheckDependencies $dependencies,
    ) {}

    public function handle(IncidentOpened|IncidentResolved $event): void
    {
        $incident = $event->incident->loadMissing('check');

        if ($event instanceof IncidentOpened
            && $incident->check !== null
            && $this->dependencies->hasParents($incident->check)) {
            DeliverDeferredIncidentAlert::dispatch($incident->id)
                ->delay(now()->addSeconds((int) config('nocline.dependency_alert_delay_sec')));

            return;
        }

        $this->dispatcher->dispatch(
            $incident,
            $event instanceof IncidentResolved ? 'resolved' : 'opened',
        );
    }
}
