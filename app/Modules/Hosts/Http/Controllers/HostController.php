<?php

namespace App\Modules\Hosts\Http\Controllers;

use App\Events\OpsSnapshotUpdated;
use App\Http\Controllers\Controller;
use App\Modules\Checks\Models\Check;
use App\Modules\Groups\Models\Group;
use App\Modules\Hosts\Http\Requests\HostRequest;
use App\Modules\Hosts\Models\Host;
use App\Modules\Hosts\Services\HostArchiver;
use App\Modules\Hosts\Services\HostWorkloadStatus;
use App\Modules\Hosts\Support\AgentInstallCommand;
use App\Modules\Hosts\Support\HostHealthPresenter;
use App\Modules\Hosts\Support\HostMetaPresenter;
use App\Modules\Hosts\Support\HostMetricAlerts;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Metrics\Services\HostMetricAlertEvaluator;
use App\Modules\Metrics\Services\HostMetricsReader;
use App\Modules\Updates\Services\ReleaseChecker;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HostController extends Controller
{
    public function index(ReleaseChecker $checker, HostMetricsReader $metrics, HostWorkloadStatus $workloads): Response
    {
        $this->authorize('viewAny', Host::class);

        $live = OpsSnapshotUpdated::class;

        return Inertia::render('hosts/Index', [
            'hosts' => Inertia::live(function () use ($checker, $metrics, $workloads) {
                $hosts = Host::query()->with(['resourcesCheck.state'])->orderBy('name')->limit(2000)->get();
                $series = $metrics->forHosts($hosts);
                $workloadsDown = $workloads->downByHost($hosts);

                return $hosts->map(fn (Host $host) => [
                    'id' => $host->id,
                    'name' => $host->name,
                    'group_id' => $host->group_id,
                    'color' => $host->color,
                    'tags' => $host->tags ?? [],
                    'enrolled' => $host->enrolled_at !== null,
                    'online' => $host->isOnline(),
                    'last_seen_at' => $host->last_seen_at?->toIso8601String(),
                    'agent_version' => $host->agent_version,
                    'agent_outdated' => $checker->agentIsOutdated($host->agent_version),
                    'agent_auto_update' => (bool) $host->agent_auto_update,
                    'archived_at' => $host->archived_at?->toIso8601String(),
                    'metrics' => $series[$host->id] ?? [
                        'cpu' => [],
                        'mem' => [],
                        'disk' => [],
                        'cpu_now' => null,
                        'mem_now' => null,
                        'disk_now' => null,
                    ],
                    ...HostMetaPresenter::forHost($host),
                    ...HostMetricAlerts::presentation($host),
                    'workloads_down' => $workloadsDown[$host->id] ?? [],
                ])->values();
            }, $live),
            'groups' => Group::options(),
        ]);
    }

    public function show(Host $host, ReleaseChecker $checker, HostMetricsReader $metrics): Response
    {
        $this->authorize('view', $host);

        $live = OpsSnapshotUpdated::class;
        $reloaded = null;
        $fresh = function () use ($host, &$reloaded): Host {
            return $reloaded ??= $host->fresh(['agentCheck.state', 'resourcesCheck.state', 'linkedChecks.state']) ?? $host;
        };

        return Inertia::render('hosts/Show', [
            'host' => Inertia::live(fn () => $this->hostDetailPayload($fresh(), $checker, $metrics), $live),
            'linked_checks' => Inertia::live(fn () => $fresh()->linkedChecks->map(fn (Check $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'type' => $c->type->value,
                'target' => $c->target,
                'status' => $c->state?->status->value ?? 'unknown',
                'enabled' => $c->enabled,
            ])->values(), $live),
            'attachable_checks' => Check::query()
                ->whereNotIn('type', Host::INTERNAL_CHECK_TYPES)
                ->whereNull('host_id')
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'type', 'target'])
                ->map(fn (Check $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'type' => $c->type->value,
                    'target' => $c->target,
                ])->values(),
            'groups' => Group::options(),
            'health' => Inertia::live(fn () => HostHealthPresenter::forHost($fresh(), $metrics), $live),
            'metrics_chart' => $metrics->chart($host, 24),
            'recent_incidents' => Inertia::live(fn () => Incident::query()
                ->with(['check:id,name'])
                ->whereIn('check_id', Check::query()->where('host_id', $host->id)->select('id'))
                ->orderByDesc('started_at')
                ->limit(20)
                ->get()
                ->map(fn (Incident $i) => [
                    'id' => $i->id,
                    'check_id' => $i->check_id,
                    'title' => $i->title,
                    'check' => $i->check?->name,
                    'started_at' => $i->started_at->toIso8601String(),
                    'resolved_at' => $i->resolved_at?->toIso8601String(),
                    'acknowledged_at' => $i->acknowledged_at?->toIso8601String(),
                    'last_error' => $i->last_error,
                ])->values(), $live),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function hostDetailPayload(Host $host, ReleaseChecker $checker, HostMetricsReader $metrics): array
    {
        $series = $metrics->forHosts(collect([$host]));
        $agent = $host->agentCheck;

        return [
            'id' => $host->id,
            'name' => $host->name,
            'group_id' => $host->group_id,
            'tags' => $host->tags ?? [],
            'color' => $host->color,
            'enrolled' => $host->enrolled_at !== null,
            'online' => $host->isOnline(),
            'last_seen_at' => $host->last_seen_at?->toIso8601String(),
            'agent_version' => $host->agent_version,
            'agent_outdated' => $checker->agentIsOutdated($host->agent_version),
            'agent_auto_update' => (bool) $host->agent_auto_update,
            'archived_at' => $host->archived_at?->toIso8601String(),
            'hub_version' => (string) config('nocline.version'),
            'metrics' => $series[$host->id] ?? [
                'cpu' => [],
                'mem' => [],
                'disk' => [],
                'cpu_now' => null,
                'mem_now' => null,
                'disk_now' => null,
            ],
            'agent_check' => $agent === null ? null : [
                'id' => $agent->id,
                'status' => $agent->state?->status->value ?? 'unknown',
                'interval_sec' => $agent->interval_sec,
                'timeout_sec' => $agent->timeout_sec,
                'failure_threshold' => $agent->failure_threshold,
            ],
            ...HostMetaPresenter::forHost($host),
            ...HostMetricAlerts::presentation($host),
        ];
    }

    public function metricsChart(Host $host, Request $request, HostMetricsReader $metrics): JsonResponse
    {
        $this->authorize('view', $host);

        $data = $request->validate([
            'hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'end' => ['nullable', 'date'],
        ]);

        $hours = (int) ($data['hours'] ?? 24);
        $end = isset($data['end']) ? CarbonImmutable::parse($data['end']) : null;

        return response()->json($metrics->chart($host, $hours, $end));
    }

    public function store(HostRequest $request): RedirectResponse
    {
        $this->authorize('create', Host::class);

        $host = Host::create(collect($request->validated())->only(['name', 'group_id', 'tags', 'color'])->all());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Host created. Copy the enrollment command below.')]);

        return back()->with('enrollment', [
            'host' => $host->name,
            'token' => $host->issueEnrollmentToken(),
        ]);
    }

    public function update(HostRequest $request, Host $host, HostMetricAlertEvaluator $metricAlerts): RedirectResponse
    {
        $this->authorize('update', $host);

        $data = $request->validated();
        $monitoring = array_intersect_key($data, array_flip(['interval_sec', 'timeout_sec', 'failure_threshold']));

        if (array_key_exists('metric_alerts', $data)) {
            $data['metric_alerts'] = HostMetricAlerts::resolve($data['metric_alerts']);
        }

        $host->update(collect($data)->only(['name', 'group_id', 'tags', 'color', 'agent_auto_update', 'metric_alerts'])->all());

        if ($monitoring !== []) {
            $host->agentCheck()->update($monitoring);
        }

        if ($host->enrolled_at !== null) {
            $metricAlerts->evaluate($host->refresh());
        }

        $otherFields = ['group_id', 'tags', 'color', 'interval_sec', 'timeout_sec', 'failure_threshold'];
        $agentAutoUpdateOnly = array_key_exists('agent_auto_update', $data)
            && array_all($otherFields, fn (string $key): bool => ! array_key_exists($key, $data));
        $metricAlertsOnly = array_key_exists('metric_alerts', $data)
            && array_all($otherFields, fn (string $key): bool => ! array_key_exists($key, $data))
            && ! array_key_exists('agent_auto_update', $data);

        if (! $agentAutoUpdateOnly && ! $metricAlertsOnly) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Host updated.')]);
        }

        return back();
    }

    public function attachCheck(Request $request, Host $host): RedirectResponse
    {
        $this->authorize('update', $host);

        $data = $request->validate([
            'check_id' => ['required_without:check_ids', 'integer', 'exists:checks,id'],
            'check_ids' => ['required_without:check_id', 'array', 'min:1', 'max:200'],
            'check_ids.*' => ['integer', 'exists:checks,id'],
        ]);

        $ids = array_values(array_unique($data['check_ids'] ?? [$data['check_id']]));
        $checks = Check::query()->whereKey($ids)->get();

        foreach ($checks as $check) {
            abort_if(in_array($check->type, Host::INTERNAL_CHECK_TYPES, true), 422);
            abort_if($check->host_id !== null && $check->host_id !== $host->id, 422);
            $this->authorize('update', $check);
        }

        foreach ($checks as $check) {
            $check->update(['host_id' => $host->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $checks->count() === 1
            ? __('Monitor linked to this server.')
            : __(':count monitors linked to this server.', ['count' => $checks->count()])]);

        return back();
    }

    public function detachCheck(Host $host, Check $check): RedirectResponse
    {
        $this->authorize('update', $host);
        abort_if($check->host_id !== $host->id || in_array($check->type, Host::INTERNAL_CHECK_TYPES, true), 404);

        $this->authorize('update', $check);
        $check->update(['host_id' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Monitor unlinked from this server.')]);

        return back();
    }

    public function enrollmentToken(Host $host): RedirectResponse
    {
        $this->authorize('update', $host);

        return back()->with('enrollment', [
            'host' => $host->name,
            'token' => $host->issueEnrollmentToken(),
        ]);
    }

    /**
     * Fresh one-line install command to refresh the agent binary (re-runs hub install script).
     */
    public function agentUpdateCommand(Host $host): JsonResponse
    {
        $this->authorize('update', $host);

        abort_unless($host->enrolled_at !== null, 422, __('This server is not connected yet. Use Install agent first.'));

        return response()->json([
            'command' => AgentInstallCommand::curlUpdateSh(),
            'hub_version' => (string) config('nocline.version'),
        ]);
    }

    public function revoke(Host $host): RedirectResponse
    {
        $this->authorize('update', $host);

        $host->revokeApiToken();

        return back();
    }

    public function archive(Request $request, Host $host, HostArchiver $archiver): RedirectResponse
    {
        $this->authorize('delete', $host);

        $archiver->archive($host, $request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Server archived. It is no longer monitored; its history is kept.'),
        ]);

        return to_route('hosts.index');
    }

    public function restore(Host $host, HostArchiver $archiver): RedirectResponse
    {
        $this->authorize('delete', $host);

        $archiver->restore($host);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Server restored. Monitoring is back on.'),
        ]);

        return to_route('hosts.show', $host);
    }

    public function destroy(Host $host): RedirectResponse
    {
        $this->authorize('delete', $host);

        $host->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Server deleted.'),
        ]);

        return to_route('hosts.index');
    }
}
