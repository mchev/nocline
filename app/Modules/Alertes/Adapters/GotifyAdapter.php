<?php

namespace App\Modules\Alertes\Adapters;

use App\Modules\Alertes\Contracts\NotificationAdapter;
use App\Modules\Alertes\Support\AdapterField;
use App\Modules\Alertes\Support\AlertMessage;
use Illuminate\Support\Facades\Http;

/**
 * Gotify: self-hosted push server with Android client.
 */
class GotifyAdapter implements NotificationAdapter
{
    public static function key(): string
    {
        return 'gotify';
    }

    public static function label(): string
    {
        return 'Gotify';
    }

    public static function fields(): array
    {
        return [
            new AdapterField('server_url', 'Server URL', 'url', placeholder: 'https://gotify.example.com'),
            new AdapterField('app_token', 'Application token', 'password', secret: true, help: 'Create an application in Gotify and paste its token.'),
        ];
    }

    public function send(array $config, AlertMessage $message): void
    {
        $extras = $message->link() === null ? [] : [
            'client::notification' => ['click' => ['url' => $message->link()]],
        ];

        Http::timeout(10)
            ->withHeaders(['X-Gotify-Key' => $config['app_token']])
            ->post(rtrim($config['server_url'], '/').'/message', array_filter([
                'title' => $message->subject,
                'message' => $message->body !== '' ? $message->body : $message->subject,
                'priority' => $message->isProblem() ? 8 : 4,
                'extras' => $extras,
            ]))
            ->throw();
    }
}
