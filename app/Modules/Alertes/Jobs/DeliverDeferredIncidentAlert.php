<?php

namespace App\Modules\Alertes\Jobs;

use App\Modules\Alertes\Services\AlertDispatcher;
use App\Modules\Checks\Services\CheckDependencies;
use App\Modules\Incidents\Models\Incident;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Opened" alert of a check that depends on another one, sent after a grace delay:
 * - incident already resolved → nothing (blip);
 * - a parent is down → linked to the root cause, silent;
 * - its server went quiet but is not confirmed down yet → wait a bit more (bounded);
 * - otherwise → genuine problem, alert.
 */
class DeliverDeferredIncidentAlert implements ShouldQueue
{
    use Queueable;

    public const RECHECK_SEC = 60;

    /** Upper bound on re-checks, also guards the sync queue driver where delays are ignored. */
    public const MAX_RECHECKS = 10;

    public function __construct(public int $incidentId, public int $recheck = 0) {}

    public function handle(AlertDispatcher $dispatcher, CheckDependencies $dependencies): void
    {
        $incident = Incident::query()->with('check')->find($this->incidentId);

        if ($incident === null || ! $incident->isOpen() || $incident->check === null) {
            return;
        }

        if ($dependencies->linkToRootCause($incident)) {
            return;
        }

        $waitedSec = (int) $incident->started_at->diffInSeconds(now(), true);

        if ($dependencies->serverLooksUnreachable($incident->check)
            && $waitedSec < (int) config('nocline.dependency_alert_max_wait_sec')
            && $this->recheck < self::MAX_RECHECKS) {
            self::dispatch($incident->id, $this->recheck + 1)->delay(now()->addSeconds(self::RECHECK_SEC));

            return;
        }

        $dispatcher->dispatch($incident, 'opened');
    }
}
