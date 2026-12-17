<?php

namespace App\Modules\Incidents\Services;

use App\Modules\Alertes\Models\AlertDelivery;
use App\Modules\Checks\Models\CheckEvent;
use App\Modules\Incidents\Models\Incident;
use App\Modules\Incidents\Models\IncidentNote;

/**
 * Chronological story of an incident, rebuilt from rows that already exist
 * (check events, alert deliveries, notes): no dedicated event log to grow.
 */
class IncidentTimeline
{
    /**
     * @return list<array{at: string, kind: string, title: string, detail: string|null, actor: string|null, tone: string}>
     */
    public function for(Incident $incident): array
    {
        $incident->loadMissing(['check:id,name', 'causedBy.check:id,name', 'acknowledgedBy:id,name', 'resolvedBy:id,name', 'notes.user:id,name']);
        $until = ($incident->resolved_at ?? now())->copy()->addMinute();
        $items = [];

        $items[] = $this->item($incident->started_at, 'opened', __('Incident opened'), $incident->causedBy === null
            ? null
            : $this->text('Consequence of “:root”', ['root' => $incident->causedBy->check->name ?? $incident->causedBy->title]), null, 'danger');

        CheckEvent::query()
            ->where('check_id', $incident->check_id)
            ->whereBetween('at', [$incident->started_at->copy()->subMinute(), $until])
            ->orderBy('at')
            ->limit(200)
            ->get()
            ->each(function (CheckEvent $event) use (&$items): void {
                $items[] = $this->item(
                    $event->at,
                    'status',
                    __('Status: :from → :to', ['from' => __($event->from_status->value), 'to' => __($event->to_status->value)]),
                    is_string($event->metadata['error'] ?? null) ? $event->metadata['error'] : null,
                    null,
                    $event->to_status->value === 'up' ? 'success' : 'warning',
                );
            });

        AlertDelivery::query()
            ->with('channel:id,name,type')
            ->where('incident_id', $incident->id)
            ->orderBy('created_at')
            ->get()
            ->each(function (AlertDelivery $delivery) use (&$items): void {
                $failed = $delivery->status === 'failed';
                $items[] = $this->item(
                    $delivery->sent_at ?? $delivery->created_at,
                    'alert',
                    __($failed ? 'Alert failed via :channel' : 'Alert sent via :channel', ['channel' => $delivery->channel->name ?? '?']),
                    $failed ? $delivery->error : ($delivery->kind === 'resolved' ? $this->text('Recovery notice') : null),
                    null,
                    $failed ? 'danger' : 'muted',
                );
            });

        if ($incident->acknowledged_at !== null) {
            $items[] = $this->item($incident->acknowledged_at, 'acknowledged', __('Acknowledged'), null, $incident->acknowledgedBy?->name, 'warning');
        }

        $incident->notes->each(function (IncidentNote $note) use (&$items): void {
            $items[] = $this->item($note->created_at, 'note', __('Note'), $note->body, $note->user?->name, 'info');
        });

        if ($incident->resolved_at !== null) {
            $items[] = $this->item($incident->resolved_at, 'resolved', match ($incident->resolution?->value) {
                'manual' => __('Closed by hand'),
                'archived' => __('Closed: server archived'),
                default => __('Resolved: back to normal'),
            }, null, $incident->resolvedBy?->name, 'success');
        }

        usort($items, fn (array $a, array $b) => strcmp($a['at'], $b['at']));

        return $items;
    }

    /**
     * Translated line as a string (a translation key can resolve to an array; we never use such keys here).
     *
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace = []): string
    {
        $line = __($key, $replace);

        return is_string($line) ? $line : $key;
    }

    /**
     * @return array{at: string, kind: string, title: string, detail: string|null, actor: string|null, tone: string}
     */
    private function item(\DateTimeInterface $at, string $kind, string $title, ?string $detail, ?string $actor, string $tone): array
    {
        return [
            'at' => $at->format(DATE_ATOM),
            'kind' => $kind,
            'title' => $title,
            'detail' => $detail,
            'actor' => $actor,
            'tone' => $tone,
        ];
    }
}
