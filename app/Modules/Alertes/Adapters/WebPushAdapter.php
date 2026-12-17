<?php

namespace App\Modules\Alertes\Adapters;

use App\Modules\Alertes\Contracts\NotificationAdapter;
use App\Modules\Alertes\Models\PushSubscription;
use App\Modules\Alertes\Services\WebPushSender;
use App\Modules\Alertes\Support\AlertMessage;
use RuntimeException;

/**
 * Push notifications to every phone or browser where someone turned them on (Profile → This device).
 * No third-party service to set up: the hub talks to the browser's push service directly.
 */
class WebPushAdapter implements NotificationAdapter
{
    public function __construct(private readonly WebPushSender $sender) {}

    public static function key(): string
    {
        return 'webpush';
    }

    public static function label(): string
    {
        return 'Phone & browser notifications';
    }

    public static function fields(): array
    {
        return [];
    }

    public function send(array $config, AlertMessage $message): void
    {
        $subscriptions = PushSubscription::query()->get();

        if ($subscriptions->isEmpty()) {
            throw new RuntimeException(__('No device has notifications turned on yet (Profile → This device).'));
        }

        $result = $this->sender->toAll($subscriptions, [
            'title' => $message->subject,
            'body' => mb_substr($message->body, 0, 300),
            'url' => $message->link() ?? route('incidents.index'),
            'tag' => $message->incident !== null ? 'incident-'.$message->incident->id : 'nocline-'.$message->kind,
            'problem' => $message->isProblem(),
        ], $message->isProblem() ? 86400 : 3600);

        if ($result['sent'] === 0 && $result['failed'] !== []) {
            throw new RuntimeException(implode(' · ', array_unique($result['failed'])));
        }
    }
}
