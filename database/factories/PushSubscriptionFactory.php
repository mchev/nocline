<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Alertes\Models\PushSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;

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
            'public_key' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
            'auth_token' => 'tBHItJI5svbpez7KI4CCXg',
            'content_encoding' => 'aes128gcm',
            'device' => 'Firefox on Android',
        ];
    }
}
