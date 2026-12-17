<?php

namespace App\Modules\Hosts\Services;

use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Services\CheckResultRecorder;
use App\Modules\Hosts\Models\Host;
use Illuminate\Support\Collection;

/**
 * Stores the agent health report (~1/min) and turns each reported systemd service / Docker container
 * into a check of its own, so a crashed worker opens an incident like any other monitor.
 *
 * A check the user switched off stays off; items no longer reported are pruned by
 * {@see PruneHostWorkloadChecks} after a day.
 */
class HostHealthRecorder
{
    /** Two reports in a row (~2 min) before a service counts as down: rides out restarts during deploys. */
    public const FAILURE_THRESHOLD = 2;

    public function __construct(private readonly CheckResultRecorder $recorder) {}

    /**
     * @param  array<string, mixed>  $report
     */
    public function record(Host $host, array $report): void
    {
        if ($host->isArchived()) {
            return;
        }

        $health = $host->health ?? [];

        foreach (['cpu_cores', 'uptime_sec', 'disks', 'services', 'containers'] as $key) {
            if (array_key_exists($key, $report)) {
                $health[$key] = $report[$key];
            }
        }

        if (! empty($report['top_processes'])) {
            $health['top_processes'] = $report['top_processes'];
        }

        $host->forceFill(['health' => $health, 'health_at' => now()])->save();

        if (array_key_exists('services', $report) && is_array($report['services'])) {
            $this->sync($host, CheckType::Service, $report['services']);
        }

        if (array_key_exists('containers', $report) && is_array($report['containers'])) {
            $this->sync($host, CheckType::Container, $report['containers']);
        }
    }

    /**
     * Outcome of one reported item: null when the state is transitional and should not count either way.
     *
     * @param  array<string, mixed>  $item
     * @return array{ok: bool, error: string|null}|null
     */
    public static function outcome(CheckType $type, array $item): ?array
    {
        $state = (string) ($item['state'] ?? '');

        if ($type === CheckType::Service) {
            $sub = (string) ($item['sub'] ?? '');

            return match (true) {
                in_array($state, ['active', 'reloading'], true) => ['ok' => true, 'error' => null],
                $state === 'activating' && $sub === 'auto-restart' => ['ok' => false, 'error' => __('Service keeps restarting')],
                in_array($state, ['activating', 'deactivating'], true) => null,
                $state === 'failed' => ['ok' => false, 'error' => __('Service failed')],
                default => ['ok' => false, 'error' => __('Service stopped (:state)', ['state' => $state ?: 'unknown'])],
            };
        }

        $healthStatus = (string) ($item['health'] ?? '');

        return match (true) {
            $state === 'running' && $healthStatus === 'unhealthy' => ['ok' => false, 'error' => __('Container unhealthy')],
            in_array($state, ['running', 'paused'], true) => ['ok' => true, 'error' => null],
            $state === 'created' => null,
            $state === 'restarting' => ['ok' => false, 'error' => __('Container keeps restarting')],
            default => ['ok' => false, 'error' => __('Container stopped (:state)', ['state' => $state ?: 'unknown'])],
        };
    }

    /**
     * @param  array<array-key, mixed>  $items  as pushed by the agent (validated, still untrusted)
     */
    private function sync(Host $host, CheckType $type, array $items): void
    {
        /** @var Collection<string, Check> $existing */
        $existing = Check::query()
            ->where('host_id', $host->id)
            ->where('type', $type)
            ->get()
            ->keyBy('target');

        foreach ($items as $item) {
            $name = is_array($item) ? (string) ($item['name'] ?? '') : '';

            if ($name === '') {
                continue;
            }

            $check = $existing->get($name) ?? $this->provision($host, $type, $name);

            if (! $check->enabled) {
                continue;
            }

            $outcome = self::outcome($type, $item);

            if ($outcome === null) {
                continue;
            }

            $this->recorder->record($check, $outcome['ok'], null, $outcome['error'], array_filter([
                'state' => $item['state'] ?? null,
                'sub' => $item['sub'] ?? null,
                'health' => $item['health'] ?? null,
            ]));
        }
    }

    private function provision(Host $host, CheckType $type, string $name): Check
    {
        return Check::create([
            'name' => $host->name.' — '.$name,
            'type' => $type,
            'category' => CheckCategory::Server,
            'host_id' => $host->id,
            'group_id' => $host->group_id,
            'target' => $name,
            'interval_sec' => 60,
            'timeout_sec' => 10,
            'failure_threshold' => self::FAILURE_THRESHOLD,
            'enabled' => true,
        ]);
    }
}
