<?php

namespace App\Modules\Alertes\Services;

use Illuminate\Support\Facades\Storage;
use Minishlink\WebPush\VAPID;

/**
 * VAPID key pair identifying this hub to browser push services.
 * Taken from config when set, otherwise generated once and kept in private storage.
 */
class WebPushKeys
{
    public const STORAGE_PATH = 'webpush-vapid.json';

    /** @var array{publicKey: string, privateKey: string}|null */
    private ?array $keys = null;

    public function publicKey(): string
    {
        return $this->keys()['publicKey'];
    }

    /**
     * @return array{subject: string, publicKey: string, privateKey: string}
     */
    public function vapid(): array
    {
        return [
            'subject' => (string) (config('nocline.webpush.subject') ?: config('app.url')),
            ...$this->keys(),
        ];
    }

    /**
     * @return array{publicKey: string, privateKey: string}
     */
    private function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        $public = config('nocline.webpush.public_key');
        $private = config('nocline.webpush.private_key');

        if (is_string($public) && $public !== '' && is_string($private) && $private !== '') {
            return $this->keys = ['publicKey' => $public, 'privateKey' => $private];
        }

        $disk = Storage::disk('local');
        $stored = $disk->exists(self::STORAGE_PATH) ? json_decode((string) $disk->get(self::STORAGE_PATH), true) : null;

        if (! is_array($stored) || empty($stored['publicKey']) || empty($stored['privateKey'])) {
            $stored = VAPID::createVapidKeys();
            $disk->put(self::STORAGE_PATH, (string) json_encode($stored));
        }

        return $this->keys = ['publicKey' => (string) $stored['publicKey'], 'privateKey' => (string) $stored['privateKey']];
    }
}
