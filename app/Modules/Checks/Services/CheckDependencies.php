<?php

namespace App\Modules\Checks\Services;

use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Models\Incident;
use Illuminate\Support\Collection;

/**
 * Parent/child links between checks, used to silence alerts whose root cause is already known.
 *
 * Parents of a check: its explicit "depends on" check, plus the agent check of the server it is
 * attached to (a site on a dead server is a consequence, not a separate problem).
 */
class CheckDependencies
{
    /** Seconds without an agent push after which a server is "suspect" (agent pushes every 30 s). */
    public const SERVER_SILENT_AFTER_SEC = 75;

    /**
     * @return Collection<int, Check>
     */
    public function parentsOf(Check $check): Collection
    {
        $parents = collect();

        if ($check->depends_on_check_id !== null && $check->depends_on_check_id !== $check->id) {
            $parents->push($check->dependsOn);
        }

        if ($check->host_id !== null && $check->type !== CheckType::Agent && ! $check->type->isHostWorkload()) {
            $parents->push(Check::query()
                ->where('host_id', $check->host_id)
                ->where('type', CheckType::Agent)
                ->where('enabled', true)
                ->first());
        }

        return $parents->filter()->unique('id')->values();
    }

    public function hasParents(Check $check): bool
    {
        return $this->parentsOf($check)->isNotEmpty();
    }

    /**
     * Open incident of a parent check, if any: the root cause of this check's failure.
     */
    public function rootIncidentFor(Check $check): ?Incident
    {
        $parentIds = $this->parentsOf($check)->pluck('id');

        if ($parentIds->isEmpty()) {
            return null;
        }

        $incident = Incident::query()->open()->whereIn('check_id', $parentIds)->oldest('started_at')->first();

        return $incident?->causedBy ?? $incident;
    }

    /**
     * True while the server this check runs on has stopped pushing but is not yet confirmed down.
     */
    public function serverLooksUnreachable(Check $check): bool
    {
        if ($check->host_id === null || $check->type === CheckType::Agent) {
            return false;
        }

        $host = Host::query()->find($check->host_id);

        return $host !== null
            && $host->enrolled_at !== null
            && ! $host->isArchived()
            && ($host->last_seen_at === null || $host->last_seen_at->lt(now()->subSeconds(self::SERVER_SILENT_AFTER_SEC)));
    }

    /**
     * Links the incident to its root cause when a parent is already down. Returns true when linked.
     */
    public function linkToRootCause(Incident $incident): bool
    {
        if ($incident->caused_by_incident_id !== null) {
            return true;
        }

        $incident->loadMissing('check');
        $root = $incident->check ? $this->rootIncidentFor($incident->check) : null;

        if ($root === null || $root->id === $incident->id) {
            return false;
        }

        $incident->update(['caused_by_incident_id' => $root->id]);

        return true;
    }

    /**
     * When a parent goes down, adopt the still-open incidents of its children opened shortly before.
     */
    public function adoptChildren(Incident $root): void
    {
        $root->loadMissing('check');

        if ($root->check === null) {
            return;
        }

        $childIds = Check::query()
            ->where('depends_on_check_id', $root->check_id)
            ->when(
                $root->check->type === CheckType::Agent && $root->check->host_id !== null,
                fn ($q) => $q->orWhere(fn ($q) => $q->where('host_id', $root->check->host_id)->where('type', '!=', CheckType::Agent)),
            )
            ->pluck('id');

        Incident::query()
            ->open()
            ->whereIn('check_id', $childIds)
            ->whereNull('caused_by_incident_id')
            ->where('id', '!=', $root->id)
            ->where('started_at', '>=', now()->subSeconds((int) config('nocline.dependency_alert_max_wait_sec')))
            ->update(['caused_by_incident_id' => $root->id]);
    }

    /**
     * Would linking $check to $parentId create a loop (a → b → a)?
     */
    public function wouldCycle(Check $check, int $parentId): bool
    {
        $seen = [$check->id => true];
        $current = $parentId;

        for ($depth = 0; $depth < 20 && $current !== null; $depth++) {
            if (isset($seen[$current])) {
                return true;
            }

            $seen[$current] = true;
            $current = Check::query()->whereKey($current)->value('depends_on_check_id');
        }

        return false;
    }
}
