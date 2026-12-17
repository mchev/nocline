<?php

namespace App\Modules\Hosts\Console;

use App\Modules\Checks\Enums\CheckType;
use App\Modules\Checks\Models\Check;
use App\Modules\Hosts\Models\Host;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('nocline:hosts:prune-workloads')]
#[Description('Remove service/container checks no longer reported by a live agent for a day')]
class PruneHostWorkloadChecks extends Command
{
    public const STALE_AFTER_HOURS = 24;

    public function handle(): int
    {
        $cutoff = now()->subHours(self::STALE_AFTER_HOURS);
        $removed = 0;

        Host::query()
            ->active()
            ->where('health_at', '>=', now()->subHour())
            ->whereHas('workloadChecks')
            ->each(function (Host $host) use ($cutoff, &$removed): void {
                $reported = [
                    CheckType::Service->value => $this->reportedNames($host, 'services'),
                    CheckType::Container->value => $this->reportedNames($host, 'containers'),
                ];

                $host->workloadChecks()->with('state')->get()->each(function (Check $check) use ($reported, $cutoff, &$removed): void {
                    $names = $reported[$check->type->value];

                    if ($names === null || in_array($check->target, $names, true)) {
                        return;
                    }

                    $lastSeen = $check->state?->last_run_at ?? $check->created_at;

                    if ($lastSeen !== null && $lastSeen->greaterThan($cutoff)) {
                        return;
                    }

                    $check->delete();
                    $removed++;
                });
            });

        $this->components->info("{$removed} stale service/container check(s) removed");

        return self::SUCCESS;
    }

    /**
     * Names in the latest report, or null when the agent does not report that kind (nothing to compare with).
     *
     * @return list<string>|null
     */
    private function reportedNames(Host $host, string $key): ?array
    {
        $items = $host->health[$key] ?? null;

        if (! is_array($items)) {
            return null;
        }

        return array_values(array_filter(array_map(fn ($item) => is_array($item) ? ($item['name'] ?? null) : null, $items)));
    }
}
