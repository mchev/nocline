<?php

namespace App\Modules\Alertes\Services;

use App\Modules\Alertes\Models\PushSubscription;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

/**
 * Sends one encrypted push message per device; forgets devices the push service no longer knows.
 */
class WebPushSender
{
    public const TIMEOUT_SEC = 10;

    public function __construct(
        private readonly WebPushKeys $keys,
        private readonly ?ClientInterface $client = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{sent: int, failed: list<string>}
     */
    public function toAll(iterable $subscriptions, array $payload, int $ttlSec = 3600): array
    {
        $factory = new HttpFactory;
        $push = new WebPush(
            ['VAPID' => $this->keys->vapid()],
            ['TTL' => $ttlSec, 'urgency' => ($payload['problem'] ?? false) ? 'high' : 'normal'],
            $this->client ?? new Client(['timeout' => self::TIMEOUT_SEC, 'connect_timeout' => 5]),
            $factory,
            $factory,
        );

        $byEndpoint = [];

        foreach ($subscriptions as $subscription) {
            /** @var PushSubscription $subscription */
            $byEndpoint[$subscription->endpoint] = $subscription;
            $push->queueNotification(new Subscription(
                $subscription->endpoint,
                $subscription->public_key,
                $subscription->auth_token,
                $subscription->content_encoding,
            ), (string) json_encode($payload));
        }

        $sent = 0;
        $failed = [];

        /** @var MessageSentReport $report */
        foreach ($push->flush() as $report) {
            $subscription = $byEndpoint[$report->getEndpoint()] ?? null;

            if ($report->isSuccess()) {
                $sent++;
                $subscription?->forceFill(['last_used_at' => now()])->save();

                continue;
            }

            if ($report->isSubscriptionExpired()) {
                $subscription?->delete();

                continue;
            }

            $failed[] = mb_substr($report->getReason(), 0, 200);
        }

        return ['sent' => $sent, 'failed' => $failed];
    }
}
