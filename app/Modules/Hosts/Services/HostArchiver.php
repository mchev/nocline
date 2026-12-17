<?php

namespace App\Modules\Hosts\Services;

use App\Models\User;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Models\CheckState;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Services\IncidentResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Archive = stop watching a server without losing its history: internal checks are paused,
 * open incidents closed (no "resolved" alert), and the server leaves lists, dashboard and wallboard.
 */
class HostArchiver
{
    /** Marks service/container checks paused by the archive, so restore only re-enables those. */
    private const PAUSED_FLAG = 'paused_by_archive';

    public function __construct(private IncidentResolver $resolver) {}

    public function archive(Host $host, ?User $by = null): void
    {
        if ($host->isArchived()) {
            return;
        }

        DB::transaction(function () use ($host, $by): void {
            $host->forceFill(['archived_at' => now()])->save();

            $checkIds = $this->internalChecks($host)->pluck('id');
            $this->internalChecks($host)->where('enabled', true)->get()->each(function (Check $check): void {
                if ($check->type->isHostWorkload()) {
                    $check->config = [...($check->config ?? []), self::PAUSED_FLAG => true];
                }

                $check->enabled = false;
                $check->save();
            });

            Incident::query()->open()->whereIn('check_id', $checkIds)->get()->each(
                fn (Incident $incident) => $this->resolver->resolve($incident, IncidentResolution::Archived, $by),
            );
        });
    }

    public function restore(Host $host): void
    {
        if (! $host->isArchived()) {
            return;
        }

        DB::transaction(function () use ($host): void {
            $host->forceFill(['archived_at' => null])->save();

            $checkIds = $this->internalChecks($host)->get()->filter(function (Check $check): bool {
                if (! $check->type->isHostWorkload()) {
                    return true;
                }

                $config = $check->config ?? [];

                if (empty($config[self::PAUSED_FLAG])) {
                    return false; // switched off by the user before the archive: stays off
                }

                unset($config[self::PAUSED_FLAG]);
                $check->config = $config === [] ? null : $config;
                $check->save();

                return true;
            })->pluck('id');

            Check::query()->whereKey($checkIds)->update(['enabled' => true]);
            CheckState::query()->whereIn('check_id', $checkIds)->update(['next_run_at' => now()]);
        });
    }

    /**
     * @return Builder<Check>
     */
    private function internalChecks(Host $host): Builder
    {
        return Check::query()->where('host_id', $host->id)->whereIn('type', Host::INTERNAL_CHECK_TYPES);
    }
}
