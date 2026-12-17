<?php

namespace App\Modules\Alertes\Adapters;

use App\Modules\Alertes\Contracts\NotificationAdapter;
use App\Modules\Alertes\Support\AdapterField;
use App\Modules\Alertes\Support\AlertMessage;
use Illuminate\Support\Facades\Http;

/**
 * Microsoft Teams through a Workflows "post to a channel when a webhook request is received" URL
 * (Adaptive Card payload; legacy Office 365 connectors are retired).
 */
class TeamsAdapter implements NotificationAdapter
{
    public static function key(): string
    {
        return 'teams';
    }

    public static function label(): string
    {
        return 'Microsoft Teams';
    }

    public static function fields(): array
    {
        return [
            new AdapterField('webhook_url', 'Workflow webhook URL', 'url', secret: true, help: 'In Teams: Workflows → “Post to a channel when a webhook request is received”.'),
        ];
    }

    public function send(array $config, AlertMessage $message): void
    {
        $body = [[
            'type' => 'TextBlock',
            'text' => $message->subject,
            'weight' => 'Bolder',
            'size' => 'Medium',
            'wrap' => true,
            'color' => $message->isProblem() ? 'Attention' : 'Good',
        ]];

        if ($message->body !== '') {
            $body[] = ['type' => 'TextBlock', 'text' => $message->body, 'wrap' => true];
        }

        $card = [
            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
            'type' => 'AdaptiveCard',
            'version' => '1.4',
            'body' => $body,
        ];

        if ($message->link() !== null) {
            $card['actions'] = [['type' => 'Action.OpenUrl', 'title' => __('Open in Nocline'), 'url' => $message->link()]];
        }

        Http::timeout(10)->post($config['webhook_url'], [
            'type' => 'message',
            'attachments' => [['contentType' => 'application/vnd.microsoft.card.adaptive', 'content' => $card]],
        ])->throw();
    }
}
