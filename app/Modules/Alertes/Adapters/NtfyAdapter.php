<?php

namespace App\Modules\Alertes\Adapters;

use App\Modules\Alertes\Contracts\NotificationAdapter;
use App\Modules\Alertes\Support\AdapterField;
use App\Modules\Alertes\Support\AlertMessage;
use Illuminate\Support\Facades\Http;

/**
 * ntfy (ntfy.sh or self-hosted): push notifications to the ntfy phone/desktop apps.
 */
class NtfyAdapter implements NotificationAdapter
{
    public static function key(): string
    {
        return 'ntfy';
    }

    public static function label(): string
    {
        return 'ntfy';
    }

    public static function fields(): array
    {
        return [
            new AdapterField('server_url', 'Server URL', 'url', placeholder: 'https://ntfy.sh', help: 'ntfy.sh or your own ntfy server.'),
            new AdapterField('topic', 'Topic', placeholder: 'nocline-alerts-x7k2', help: 'Subscribe to this topic in the ntfy app. Pick a hard-to-guess name on ntfy.sh.', rules: ['regex:/^[A-Za-z0-9_-]{1,64}$/']),
            new AdapterField('access_token', 'Access token', 'password', required: false, secret: true, help: 'Only for protected topics.'),
        ];
    }

    public function send(array $config, AlertMessage $message): void
    {
        $request = Http::timeout(10)->acceptJson();

        if (! empty($config['access_token'])) {
            $request = $request->withToken($config['access_token']);
        }

        $request->post(rtrim($config['server_url'], '/'), array_filter([
            'topic' => $config['topic'],
            'title' => $message->subject,
            'message' => $message->body !== '' ? $message->body : $message->subject,
            'priority' => $message->isProblem() ? 5 : 3,
            'tags' => [$message->isProblem() ? 'rotating_light' : 'white_check_mark'],
            'click' => $message->link(),
        ]))->throw();
    }
}
