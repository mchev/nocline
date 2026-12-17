<?php

namespace App\Modules\Alertes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Alertes\Adapters\WebPushAdapter;
use App\Modules\Alertes\Models\NotificationChannel;
use App\Modules\Alertes\Models\PushSubscription;
use App\Modules\Alertes\Services\WebPushSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * "Notifications on this device": each browser / installed app registers itself here.
 */
class PushSubscriptionController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'in:aesgcm,aes128gcm'],
            'device' => ['nullable', 'string', 'max:120'],
        ]);

        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'device' => $data['device'] ?? null,
            ],
        );

        $this->ensureChannel();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notifications are on for this device.')]);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        PushSubscription::query()
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notifications are off for this device.')]);

        return back();
    }

    public function test(Request $request, WebPushSender $sender): RedirectResponse
    {
        $devices = PushSubscription::query()->where('user_id', $request->user()->id)->get();

        $result = $devices->isEmpty() ? ['sent' => 0, 'failed' => []] : $sender->toAll($devices, [
            'title' => __('Nocline test notification'),
            'body' => __('Alerts will show up like this on your devices.'),
            'url' => route('dashboard'),
            'tag' => 'nocline-test',
            'problem' => false,
        ], 300);

        Inertia::flash('toast', $result['sent'] > 0
            ? ['type' => 'success', 'message' => __('Test sent to :count device(s).', ['count' => $result['sent']])]
            : ['type' => 'error', 'message' => __('The test could not be delivered. Turn notifications off and on again on this device.')]);

        return back();
    }

    /**
     * Turning notifications on must just work: create the alert channel the first time.
     * A channel switched off by an admin stays off.
     */
    private function ensureChannel(): void
    {
        if (NotificationChannel::query()->where('type', WebPushAdapter::key())->exists()) {
            return;
        }

        NotificationChannel::create([
            'name' => __('Phone & browser notifications'),
            'type' => WebPushAdapter::key(),
            'config' => [],
            'enabled' => true,
        ]);
    }
}
