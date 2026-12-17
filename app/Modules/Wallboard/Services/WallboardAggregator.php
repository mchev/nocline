<?php

namespace App\Modules\Wallboard\Services;

use App\Modules\Checks\Enums\CheckCategory;
use App\Modules\Checks\Enums\CheckStatus;
use App\Modules\Checks\Models\Check;
use App\Modules\Checks\Support\SiteHealthCompanion;
use App\Modules\Checks\Support\WebsiteMonitorRows;
use App\Modules\Hosts\Models\Host;
use App\Modules\Hosts\Support\HostMetaPresenter;
use App\Modules\Hosts\Support\HostMetricAlerts;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Maintenance\Services\MaintenanceChecker;
use App\Modules\Metrics\Services\HostMetricsReader;
use App\Modules\Updates\Services\ReleaseChecker;
use App\Modules\Wallboard\Models\Wallboard;
use App\Modules\Wallboard\Support\WallboardOptions;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the single aggregated payload read by the wallboard (cached, read-only).
 */
class WallboardAggregator
{
    public const CACHE_TTL_SECONDS = 10;

    public const HOST_SPARKLINE_POINTS = 30;

    /** Recoveries shown on the board ("back up 3 min ago") for this long. */
    public const RECENT_RECOVERY_MINUTES = 30;

    public function __construct(
        private MaintenanceChecker $maintenance,
        private WebsiteMonitorRows $websiteRows,
        private HostMetricsReader $hostMetrics,
        private ReleaseChecker $releases,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function payload(Wallboard $wallboard, string $wallboardToken): array
    {
        $data = Cache::remember(
            "wallboard:{$wallboard->id}",
            self::CACHE_TTL_SECONDS,
            fn () => $this->build($wallboard),
        );

        return [
            ...$data,
            'sites' => array_map(function (array $site) use ($wallboardToken) {
                if ($site['favicon_url'] !== null) {
                    $site['favicon_url'] = route('wallboard.favicon', [
                        'token' => $wallboardToken,
                        'check' => $site['id'],
                    ]);
                }

                return $site;
            }, $data['sites']),
        ];
    }

    /**
     * Website tiles shown on this wallboard (same filter as the payload).
     *
     * @return Collection<int, Check>
     */
    public function visibleSites(Wallboard $wallboard): EloquentCollection
    {
        $groupIds = $wallboard->group?->selfAndDescendantIds();

        return Check::query()
            ->where('enabled', true)
            ->where('category', CheckCategory::Website)
            ->when($groupIds, fn ($q) => $q->whereIn('group_id', $groupIds))
            ->with('state')
            ->orderBy('name')
            ->limit(60)
            ->get()
            ->reject(fn (Check $c) => SiteHealthCompanion::looksLikeHealthCompanion($c))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Wallboard $wallboard): array
    {
        $groupIds = $wallboard->group?->selfAndDescendantIds();

        $checks = Check::query()
            ->where('enabled', true)
            ->when($groupIds, fn ($q) => $q->whereIn('group_id', $groupIds))
            ->with('state')
            ->get();

        $status = fn (Check $c): CheckStatus => $c->state ? $c->state->status : CheckStatus::Unknown;
        $inMaintenance = array_flip($this->maintenance->activeCheckIds($checks));
        $failing = $checks->filter(
            fn ($c) => in_array($status($c), [CheckStatus::Down, CheckStatus::Degraded], true),
        );
        $underMaintenance = $failing->filter(fn ($c) => isset($inMaintenance[$c->id]));
        $failing = $failing->reject(fn ($c) => isset($inMaintenance[$c->id]));

        $options = WallboardOptions::resolve($wallboard->options);

        $hosts = ! $options['show_servers'] ? new EloquentCollection : Host::query()
            ->with(['resourcesCheck.state'])
            ->active()
            ->whereNotNull('enrolled_at')
            ->when($groupIds, fn ($q) => $q->whereIn('group_id', $groupIds))
            ->orderBy('name')
            ->get();

        $hostIds = $hosts->pluck('id')->all();
        $metricSeries = $this->hostMetrics->forHosts($hosts, self::HOST_SPARKLINE_POINTS);
        $checkIds = $checks->pluck('id');

        $sites = $options['show_sites'] ? $this->visibleSites($wallboard) : new EloquentCollection;

        $openIncidents = Incident::query()->open()->whereIn('check_id', $checkIds)
            ->latest('started_at')->limit(200)->get()
            ->reject(fn (Incident $i) => isset($inMaintenance[$i->check_id]))
            ->values();
        $consequenceCheckIds = $openIncidents->whereNotNull('caused_by_incident_id')->pluck('check_id')->flip();
        $impactedCount = $openIncidents->whereNotNull('caused_by_incident_id')->countBy('caused_by_incident_id');

        /** @var array<int, list<string>> $workloadsDown */
        $workloadsDown = $failing
            ->filter(fn (Check $c) => $c->host_id !== null && $c->type->isHostWorkload())
            ->groupBy('host_id')
            ->map(fn ($group) => $group->pluck('target')->sort()->values()->all())
            ->all();

        return [
            'name' => $wallboard->name,
            'summary' => [
                'down' => $failing->count(),
                'maintenance' => $underMaintenance->count(),
            ],
            'options' => $options,
            'active_incidents' => $openIncidents
                ->whereNull('caused_by_incident_id')
                ->take(20)
                ->values()
                ->map(fn (Incident $i) => [
                    'id' => $i->id,
                    'title' => $i->title,
                    'since' => $i->started_at->toIso8601String(),
                    'acknowledged' => $i->isAcknowledged(),
                    'impacted' => (int) ($impactedCount[$i->id] ?? 0),
                ])->all(),
            'recent_recoveries' => Incident::query()
                ->whereIn('check_id', $checkIds)
                ->whereNull('caused_by_incident_id')
                ->where('resolution', IncidentResolution::Recovered)
                ->where('resolved_at', '>=', now()->subMinutes(self::RECENT_RECOVERY_MINUTES))
                ->latest('resolved_at')
                ->limit(5)
                ->get()
                ->map(fn (Incident $i) => [
                    'id' => $i->id,
                    'title' => $i->title,
                    'resolved_at' => $i->resolved_at->toIso8601String(),
                ])->all(),
            'hosts' => $hosts->map(function (Host $h) use ($metricSeries, $workloadsDown) {
                return [
                    'id' => $h->id,
                    'name' => $h->name,
                    'online' => $h->isOnline(),
                    'last_seen_at' => $h->last_seen_at?->toIso8601String(),
                    'agent_version' => $h->agent_version,
                    'agent_outdated' => $this->releases->agentIsOutdated($h->agent_version),
                    ...HostMetaPresenter::forHost($h),
                    ...HostMetricAlerts::presentation($h),
                    'metrics' => $metricSeries[$h->id],
                    'workloads_down' => $workloadsDown[$h->id] ?? [],
                ];
            })->all(),
            'sites' => array_map(
                fn (array $site) => [...$site, 'consequence' => isset($consequenceCheckIds[$site['id']])],
                $this->websiteRows->rows($sites),
            ),
        ];
    }
}
