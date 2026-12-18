<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Alertes\Models\PushSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Minishlink\WebPush\VAPID;

/**
 * @extends Factory<PushSubscription>
 */
class PushSubscriptionFactory extends Factory
{
    protected $model = PushSubscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $endpoint = 'https://push.example.test/send/'.fake()->uuid();

        return [
            'user_id' => User::factory(),
            'endpoint_hash' => PushSubscription::hashEndpoint($endpoint),
            'endpoint' => $endpoint,
            // Generated on the fly: a valid P-256 point and 16-byte secret, never literals that look like leaked keys.
            'public_key' => VAPID::createVapidKeys()['publicKey'],
            'auth_token' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='),
            'content_encoding' => 'aes128gcm',
            'device' => 'Firefox on Android',
        ];
    }
}
