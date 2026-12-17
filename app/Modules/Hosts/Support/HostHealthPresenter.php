<?php

namespace App\Modules\Hosts\Support;

use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Hosts\Models\Host;
use App\Modules\Metrics\Services\HostMetricsReader;

/**
 * Host page "System health" panel: services and containers (with their checks), disks, top processes, extra gauges.
 */
class HostHealthPresenter
{
    /** A top-processes snapshot older than this is not worth showing. */
    private const TOP_PROCESSES_MAX_AGE_HOURS = 24;

    /**
     * @return array{
     *     reported_at: string|null,
     *     cpu_cores: int|null,
     *     uptime_sec: int|null,
     *     workloads: list<array{id: int, type: string, name: string, status: string, enabled: bool, error: string|null, since: string|null, detail: string|null}>,
     *     disks: list<array<string, mixed>>,
     *     top_processes: array<string, mixed>|null,
     *     gauges: array{swap_pct: float|null, iowait_pct: float|null, net_rx_bytes_per_sec: float|null, net_tx_bytes_per_sec: float|null}
     * }
     */
    public static function forHost(Host $host, HostMetricsReader $metrics): array
    {
        $health = $host->health ?? [];
        $details = self::details($health);

        $workloads = $host->workloadChecks()
            ->with('state')
            ->get()
            ->sortBy(fn (Check $check) => [$check->type === CheckType::Service ? 0 : 1, $check->target])
            ->map(fn (Check $check) => [
                'id' => $check->id,
                'type' => $check->type->value,
                'name' => $check->target,
                'status' => $check->state?->status->value ?? 'unknown',
                'enabled' => $check->enabled,
                'error' => $check->state?->last_error,
                'since' => $check->state?->since_at?->toIso8601String(),
                'detail' => $details[$check->type->value.':'.$check->target] ?? null,
            ])
            ->values()
            ->all();

        $top = $health['top_processes'] ?? null;

        if (is_array($top) && isset($top['at']) && now()->subHours(self::TOP_PROCESSES_MAX_AGE_HOURS)->greaterThan($top['at'])) {
            $top = null;
        }

        $gauges = $metrics->latestValues($host->id, ['swap.used_pct', 'cpu.iowait_pct', 'net.rx_bytes_per_sec', 'net.tx_bytes_per_sec']);

        return [
            'reported_at' => $host->health_at?->toIso8601String(),
            'cpu_cores' => isset($health['cpu_cores']) ? (int) $health['cpu_cores'] : null,
            'uptime_sec' => isset($health['uptime_sec']) ? (int) $health['uptime_sec'] : null,
            'workloads' => $workloads,
            'disks' => array_values(array_filter($health['disks'] ?? [], 'is_array')),
            'top_processes' => is_array($top) ? $top : null,
            'gauges' => [
                'swap_pct' => $gauges['swap.used_pct'],
                'iowait_pct' => $gauges['cpu.iowait_pct'],
                'net_rx_bytes_per_sec' => $gauges['net.rx_bytes_per_sec'],
                'net_tx_bytes_per_sec' => $gauges['net.tx_bytes_per_sec'],
            ],
        ];
    }

    /**
     * Secondary line per item from the latest report: systemd sub-state, container image / health.
     *
     * @param  array<string, mixed>  $health
     * @return array<string, string>
     */
    private static function details(array $health): array
    {
        $out = [];

        foreach ($health['services'] ?? [] as $service) {
            if (is_array($service) && isset($service['name'])) {
                $out['service:'.$service['name']] = implode(' · ', array_filter([$service['state'] ?? null, $service['sub'] ?? null]));
            }
        }

        foreach ($health['containers'] ?? [] as $container) {
            if (is_array($container) && isset($container['name'])) {
                $out['container:'.$container['name']] = implode(' · ', array_filter([
                    $container['image'] ?? null,
                    $container['health'] ?? null,
                ]));
            }
        }

        return $out;
    }
}
