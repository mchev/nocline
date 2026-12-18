<?php

namespace App\Modules\Hosts\Services;

use App\Modules\Checks\Enums\CheckStatus;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Hosts\Models\Host;
use App\Modules\Maintenance\Services\MaintenanceChecker;
use Illuminate\Support\Collection;

/**
 * Which services / containers reported by the agent are failing, per host.
 */
class HostWorkloadStatus
{
    public function __construct(private MaintenanceChecker $maintenance) {}

    /**
     * @param  Collection<int, Host>  $hosts
     * @return array<int, list<string>> host id => names of the failing workloads
     */
    public function downByHost(Collection $hosts): array
    {
        if ($hosts->isEmpty()) {
            return [];
        }

        $checks = Check::query()
            ->where('enabled', true)
            ->whereIn('host_id', $hosts->pluck('id'))
            ->whereIn('type', [CheckType::Service, CheckType::Container])
            ->with('state')
            ->get()
            ->filter(fn (Check $c) => in_array($c->state?->status, [CheckStatus::Down, CheckStatus::Degraded], true));

        $inMaintenance = array_flip($this->maintenance->activeCheckIds($checks));

        $down = [];

        foreach ($checks->reject(fn (Check $c) => isset($inMaintenance[$c->id]))->groupBy('host_id') as $hostId => $group) {
            $down[(int) $hostId] = array_values($group->pluck('target')->sort()->all());
        }

        return $down;
    }
}
