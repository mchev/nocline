<?php

namespace App\Modules\Alertes\Services;

use App\Modules\Alertes\Models\AlertDelivery;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Alertes\Support\AlertMessage;
use App\Modules\Checks\Services\CheckDependencies;
use App\Modules\Incidents\Enums\IncidentResolution;
use App\Modules\Incidents\Models\Incident;
use Throwable;

/**
 * Sends incident notifications to every enabled channel, idempotently per (incident, kind, channel).
 */
class AlertDispatcher
{
    public function __construct(
        private AdapterRegistry $adapters,
        private NotificationChannelResolver $channels,
        private SnoozedAlertGate $snooze,
        private NotificationPreferences $preferences,
        private CheckDependencies $dependencies,
    ) {}

    public function dispatch(Incident $incident, string $kind): void
    {
        $incident->loadMissing('check');

        if (! $this->preferences->incidentNotificationsEnabled($kind)) {
            return;
        }

        if ($incident->check === null || $this->snooze->isMuted($incident->check)) {
            return;
        }

        // Archiving a server is a deliberate act: closing its incidents should not page anyone.
        if ($kind === 'resolved' && $incident->resolution === IncidentResolution::Archived) {
            return;
        }

        // Consequence of a known outage: the root incident speaks for it.
        if ($incident->caused_by_incident_id !== null) {
            return;
        }

        // Deferred "opened" alert never went out (blip, or still waiting): stay quiet on recovery too.
        if ($kind === 'resolved'
            && $this->dependencies->hasParents($incident->check)
            && ! AlertDelivery::query()->where('incident_id', $incident->id)->where('kind', 'opened')->exists()) {
            return;
        }

        $this->channels->forCheck($incident->check)->each(function (NotificationChannel $channel) use ($incident, $kind): void {
            $delivery = AlertDelivery::query()->firstOrCreate(
                ['dedupe_key' => "incident:{$incident->id}:{$kind}:channel:{$channel->id}"],
                ['incident_id' => $incident->id, 'channel_id' => $channel->id, 'kind' => $kind, 'status' => 'pending'],
            );

            if (! $delivery->wasRecentlyCreated) {
                return;
            }

            try {
                $this->send($channel, $incident, $kind);
                $delivery->update(['status' => 'sent', 'sent_at' => now()]);
            } catch (Throwable $e) {
                $delivery->update(['status' => 'failed', 'error' => mb_substr($this->redact($e->getMessage(), $channel), 0, 500)]);
            }
        });
    }

    private function send(NotificationChannel $channel, Incident $incident, string $kind): void
    {
        $this->adapters->make($channel->type)->send($channel->config, AlertMessage::forIncident($incident, $kind === 'resolved' ? 'resolved' : 'opened'));
    }

    /**
     * Error texts (e.g. cURL "… for https://api.telegram.org/bot<token>/…") must not leak channel secrets
     * into delivery logs and the incident timeline.
     */
    private function redact(string $error, NotificationChannel $channel): string
    {
        $secrets = [];
        $class = $this->adapters->class($channel->type);

        foreach ($class::fields() as $field) {
            $value = $channel->config[$field->name] ?? null;

            if ($field->secret && is_string($value) && strlen($value) >= 4) {
                $secrets[] = $value;
                $secrets[] = rawurlencode($value);
            }
        }

        return $secrets === [] ? $error : str_replace($secrets, '***', $error);
    }
}
