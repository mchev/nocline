<?php

use App\Models\User;
use App\Modules\Alertes\Adapters\WebPushAdapter;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Alertes\Models\PushSubscription;
use App\Modules\Alertes\Services\WebPushKeys;
use App\Modules\Alertes\Services\WebPushSender;
use App\Modules\Alertes\Support\AlertMessage;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * @param  list<Response>  $responses
 */
function fakePushService(array $responses): void
{
    $client = new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);
    app()->instance(WebPushSender::class, new WebPushSender(app(WebPushKeys::class), $client));
}

/**
 * @return array<string, mixed>
 */
function browserSubscription(string $id = 'abc'): array
{
    return [
        'endpoint' => 'https://push.example.test/send/'.$id,
        'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'],
        'content_encoding' => 'aes128gcm',
        'device' => 'Firefox · Android',
    ];
}

it('registers a device once and creates the alert channel the first time', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('push-subscriptions.store'), browserSubscription())->assertRedirect();
    $this->actingAs($user)->post(route('push-subscriptions.store'), browserSubscription())->assertRedirect();

    expect(PushSubscription::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(NotificationChannel::query()->where('type', 'webpush')->sole()->enabled)->toBeTrue();
});

it('keeps a device channel that an admin switched off', function () {
    NotificationChannel::create(['name' => 'Push', 'type' => 'webpush', 'config' => [], 'enabled' => false]);

    $this->actingAs(User::factory()->create())->post(route('push-subscriptions.store'), browserSubscription());

    expect(NotificationChannel::query()->where('type', 'webpush')->sole()->enabled)->toBeFalse();
});

it('only removes the current user devices', function () {
    $mine = User::factory()->create();
    $other = PushSubscription::factory()->create(['endpoint' => 'https://push.example.test/send/abc', 'endpoint_hash' => PushSubscription::hashEndpoint('https://push.example.test/send/abc')]);

    $this->actingAs($mine)->delete(route('push-subscriptions.destroy'), ['endpoint' => 'https://push.example.test/send/abc']);

    expect($other->fresh())->not->toBeNull();
});

it('shows the public key on the profile page, generated once', function () {
    $user = User::factory()->create();

    $first = null;
    $this->actingAs($user)->get(route('profile.edit'))->assertInertia(function (Assert $page) use (&$first) {
        $first = $page->toArray()['props']['push']['public_key'];
        $page->where('push.devices', 0)->where('push.channel_enabled', null);
    });

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('push.public_key', $first));

    expect($first)->toBeString()->not->toBeEmpty()
        ->and(Storage::disk('local')->exists(WebPushKeys::STORAGE_PATH))->toBeTrue();
});

it('pushes alerts to every device and forgets expired ones', function () {
    $live = PushSubscription::factory()->create();
    $gone = PushSubscription::factory()->create();
    fakePushService([new Response(201), new Response(410)]);

    app(WebPushAdapter::class)->send([], new AlertMessage('test', 'Hello'));

    expect($live->fresh()->last_used_at)->not->toBeNull()
        ->and($gone->fresh())->toBeNull();
});

it('reports a failure when no device could be reached', function () {
    PushSubscription::factory()->create();
    fakePushService([new Response(500)]);

    app(WebPushAdapter::class)->send([], new AlertMessage('test', 'Hello'));
})->throws(RuntimeException::class);

it('reports a failure when nobody turned notifications on', function () {
    app(WebPushAdapter::class)->send([], new AlertMessage('test', 'Hello'));
})->throws(RuntimeException::class, 'No device');
