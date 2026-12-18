<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Checks\Models\Check;
use App\Modules\Groups\Models\Group;
use App\Modules\Hosts\Models\Host;
use App\Modules\Incidents\Models\Incident;
use Illuminate\Database\Eloquent\Builder;

/**
 * Cmd+K palette backend: finds monitors, servers, incidents, groups and alert channels,
 * and lists, for each result, the quick actions the current user is allowed to run.
 *
 * Actions are plain HTTP calls to existing routes (authorized again there); the permission
 * checks here only decide what to offer.
 *
 * A result is `{type, id, title, subtitle, status, href, actions}`; an action is
 * `{key, label, method, url, data, confirm}` (see resources/js/lib/commandPalette.ts).
 */
class GlobalSearch
{
    public const MIN_QUERY_LENGTH = 2;

    public const PER_TYPE = 6;

    /** Fixed SQL per searchable column (no interpolation); "!" escapes the user's wildcards. */
    private const LIKE_SQL = [
        'title' => "LOWER(title) LIKE ? ESCAPE '!'",
        'last_error' => "LOWER(last_error) LIKE ? ESCAPE '!'",
        'name' => "LOWER(name) LIKE ? ESCAPE '!'",
        'target' => "LOWER(target) LIKE ? ESCAPE '!'",
        'os' => "LOWER(os) LIKE ? ESCAPE '!'",
    ];

    /**
     * @return array{query: string, results: list<array<string, mixed>>}
     */
    public function search(User $user, string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < self::MIN_QUERY_LENGTH) {
            return ['query' => $query, 'results' => $this->openIncidents($user)];
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($query)).'%';

        return ['query' => $query, 'results' => [
            ...$this->incidents($user, $like),
            ...$this->checks($user, $like),
            ...$this->hosts($user, $like),
            ...$this->groups($like),
            ...$this->channels($user, $like),
        ]];
    }

    /**
     * Case-insensitive LIKE on every supported database ("!" escapes the wildcards).
     *
     * @param  Builder<*>  $builder
     * @param  list<'title'|'last_error'|'name'|'target'|'os'>  $columns
     */
    private function matching(Builder $builder, array $columns, string $like): void
    {
        $builder->where(function (Builder $q) use ($columns, $like): void {
            foreach ($columns as $column) {
                $q->orWhereRaw(self::LIKE_SQL[$column], [$like]);
            }
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function openIncidents(User $user): array
    {
        return array_values(Incident::query()->open()->whereNull('caused_by_incident_id')
            ->with('check:id,name')->orderByRaw('acknowledged_at IS NULL DESC')->latest('started_at')
            ->limit(self::PER_TYPE)->get()
            ->map(fn (Incident $i) => $this->incidentResult($user, $i))->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function incidents(User $user, string $like): array
    {
        $builder = Incident::query()->with('check:id,name');
        $this->matching($builder, ['title', 'last_error'], $like);

        return array_values($builder->orderByRaw('resolved_at IS NULL DESC')->latest('started_at')
            ->limit(self::PER_TYPE)->get()
            ->map(fn (Incident $i) => $this->incidentResult($user, $i))->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function incidentResult(User $user, Incident $incident): array
    {
        $actions = [];

        if ($incident->isOpen() && ! $incident->isAcknowledged() && $user->can('acknowledge', $incident)) {
            $actions[] = $this->action('acknowledge', __('Acknowledge'), 'post', route('incidents.acknowledge', $incident));
        }

        if ($user->can('resolve', $incident)) {
            $actions[] = $this->action('resolve', __('Close the incident'), 'post', route('incidents.resolve', $incident), confirm: __('Close this incident by hand?'));
        }

        return [
            'type' => 'incident',
            'id' => $incident->id,
            'title' => $incident->title,
            'subtitle' => $incident->isOpen()
                ? ($incident->isAcknowledged() ? __('Acknowledged') : __('Open incident'))
                : __('Resolved incident'),
            'status' => $incident->isOpen() ? 'down' : 'up',
            'href' => route('incidents.show', $incident),
            'actions' => $actions,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function checks(User $user, string $like): array
    {
        $builder = Check::query()->whereNotIn('type', [...Host::INTERNAL_CHECK_TYPES])->with(['state', 'host:id,name']);
        $this->matching($builder, ['name', 'target'], $like);

        return array_values($builder->orderBy('name')->limit(self::PER_TYPE)->get()->map(function (Check $check) use ($user): array {
            $actions = [];

            if ($user->can('update', $check)) {
                $actions[] = $this->action(
                    $check->enabled ? 'pause' : 'resume',
                    $check->enabled ? __('Pause') : __('Resume'),
                    'post',
                    route('checks.bulk'),
                    ['ids' => [$check->id], 'action' => $check->enabled ? 'disable' : 'enable'],
                );

                if ($check->enabled) {
                    $actions[] = $this->action('snooze', __('Snooze alerts 4 h'), 'post', route('checks.snooze', $check), ['hours' => 4]);
                }
            }

            return [
                'type' => 'check',
                'id' => $check->id,
                'title' => $check->name,
                'subtitle' => implode(' · ', array_filter([$check->target ?: null, $check->host?->name])),
                'status' => ! $check->enabled ? 'unknown' : ($check->state?->status->value ?? 'unknown'),
                'href' => route('checks.show', $check),
                'actions' => $actions,
            ];
        })->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function hosts(User $user, string $like): array
    {
        $builder = Host::query()->with('agentCheck.state');
        $this->matching($builder, ['name', 'os'], $like);

        return array_values($builder->orderBy('name')->limit(self::PER_TYPE)->get()->map(function (Host $host) use ($user): array {
            $actions = [];

            if ($user->can('delete', $host)) {
                $actions[] = $host->isArchived()
                    ? $this->action('restore', __('Restore monitoring'), 'post', route('hosts.restore', $host))
                    : $this->action('archive', __('Archive server'), 'post', route('hosts.archive', $host), confirm: __('Archive this server? It stops being monitored; its history is kept.'));
            }

            return [
                'type' => 'host',
                'id' => $host->id,
                'title' => $host->name,
                'subtitle' => $host->isArchived() ? __('Archived') : ($host->os ?: __('Server')),
                'status' => $host->isArchived() || $host->enrolled_at === null ? 'unknown' : ($host->isOnline() ? 'up' : 'down'),
                'href' => route('hosts.show', $host),
                'actions' => $actions,
            ];
        })->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function groups(string $like): array
    {
        $builder = Group::query();
        $this->matching($builder, ['name'], $like);

        return array_values($builder->orderBy('name')->limit(self::PER_TYPE)->get()->map(fn (Group $group): array => [
            'type' => 'group',
            'id' => $group->id,
            'title' => $group->name,
            'subtitle' => __('Group'),
            'status' => 'unknown',
            'href' => route('groups.index'),
            'actions' => [],
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function channels(User $user, string $like): array
    {
        if (! $user->can('viewAny', NotificationChannel::class)) {
            return [];
        }

        $builder = NotificationChannel::query();
        $this->matching($builder, ['name'], $like);

        return array_values($builder->orderBy('name')->limit(self::PER_TYPE)->get()->map(fn (NotificationChannel $channel): array => [
            'type' => 'channel',
            'id' => $channel->id,
            'title' => $channel->name,
            'subtitle' => __('Alert channel').' · '.$channel->type,
            'status' => $channel->enabled ? 'up' : 'unknown',
            'href' => route('alertes.channels.index'),
            'actions' => [],
        ])->all());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function action(string $key, string $label, string $method, string $url, array $data = [], ?string $confirm = null): array
    {
        return ['key' => $key, 'label' => $label, 'method' => $method, 'url' => $url, 'data' => $data, 'confirm' => $confirm];
    }
}
