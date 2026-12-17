<?php

namespace App\Modules\Alertes\Adapters;

use App\Modules\Alertes\Contracts\NotificationAdapter;
use App\Modules\Alertes\Support\AdapterField;
use App\Modules\Alertes\Support\AlertMessage;
use Illuminate\Support\Facades\Http;

/**
 * Telegram bot message to a user, group or channel.
 */
class TelegramAdapter implements NotificationAdapter
{
    public static function key(): string
    {
        return 'telegram';
    }

    public static function label(): string
    {
        return 'Telegram';
    }

    public static function fields(): array
    {
        return [
            new AdapterField('bot_token', 'Bot token', 'password', secret: true, placeholder: '123456:ABC-DEF…', help: 'Create a bot with @BotFather.', rules: ['regex:/^\d+:[A-Za-z0-9_-]+$/']),
            new AdapterField('chat_id', 'Chat ID', placeholder: '-1001234567890', help: 'Your user ID, or a group/channel ID where the bot was added.', rules: ['regex:/^-?\d+$|^@[A-Za-z0-9_]{5,}$/']),
        ];
    }

    public function send(array $config, AlertMessage $message): void
    {
        $text = $message->plainText();

        if ($message->link() !== null) {
            $text .= "\n".$message->link();
        }

        Http::timeout(10)
            ->post("https://api.telegram.org/bot{$config['bot_token']}/sendMessage", [
                'chat_id' => $config['chat_id'],
                'text' => mb_substr($text, 0, 4000),
                'disable_web_page_preview' => true,
            ])
            ->throw();
    }
}
