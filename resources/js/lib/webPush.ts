/**
 * Browser side of "Notifications on this device": service worker + Push API subscription.
 */

export type PushSupport =
    | 'supported'
    | 'unsupported'
    | 'needs-install'
    | 'insecure';

/** Whether this browser can receive web push, and if not, why (iOS needs the app on the Home Screen). */
export function pushSupport(): PushSupport {
    if (!window.isSecureContext) {
        return 'insecure';
    }

    const hasApis =
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window;

    if (hasApis) {
        return 'supported';
    }

    const isIos = /iPad|iPhone|iPod/.test(navigator.userAgent);

    return isIos ? 'needs-install' : 'unsupported';
}

/** Registers the service worker (makes the hub installable). Safe to call several times. */
export async function registerServiceWorker(): Promise<ServiceWorkerRegistration | null> {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return null;
    }

    try {
        return await navigator.serviceWorker.register('/sw.js', { scope: '/' });
    } catch {
        return null;
    }
}

/** VAPID public key (base64url) → bytes expected by pushManager.subscribe. */
export function urlBase64ToUint8Array(
    base64Url: string,
): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64Url.length % 4)) % 4);
    const base64 = (base64Url + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(base64);
    const out = new Uint8Array(new ArrayBuffer(raw.length));

    for (let i = 0; i < raw.length; i++) {
        out[i] = raw.charCodeAt(i);
    }

    return out;
}

export async function currentSubscription(): Promise<PushSubscription | null> {
    if (pushSupport() !== 'supported') {
        return null;
    }

    const registration = await navigator.serviceWorker.getRegistration('/');

    return (await registration?.pushManager.getSubscription()) ?? null;
}

/** Asks permission, subscribes, and returns the payload to store on the hub. */
export async function subscribe(publicKey: string): Promise<{
    endpoint: string;
    keys: { p256dh: string; auth: string };
    content_encoding: string;
    device: string;
}> {
    const permission = await Notification.requestPermission();

    if (permission !== 'granted') {
        throw new Error('denied');
    }

    const registration =
        (await registerServiceWorker()) ??
        (await navigator.serviceWorker.ready);
    await navigator.serviceWorker.ready;

    const subscription =
        (await registration.pushManager.getSubscription()) ??
        (await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(publicKey),
        }));

    const json = subscription.toJSON();
    const encodings = (
        PushManager as unknown as { supportedContentEncodings?: string[] }
    ).supportedContentEncodings ?? ['aes128gcm'];

    return {
        endpoint: subscription.endpoint,
        keys: {
            p256dh: json.keys?.p256dh ?? '',
            auth: json.keys?.auth ?? '',
        },
        content_encoding: encodings.includes('aes128gcm')
            ? 'aes128gcm'
            : 'aesgcm',
        device: deviceLabel(),
    };
}

/** Short "Firefox on Android" style label, so people recognise their devices. */
export function deviceLabel(userAgent = navigator.userAgent): string {
    const browser = /Edg\//.test(userAgent)
        ? 'Edge'
        : /Firefox\//.test(userAgent)
          ? 'Firefox'
          : /Chrome\//.test(userAgent)
            ? 'Chrome'
            : /Safari\//.test(userAgent)
              ? 'Safari'
              : 'Browser';
    const os = /Android/.test(userAgent)
        ? 'Android'
        : /iPhone|iPad|iPod/.test(userAgent)
          ? 'iOS'
          : /Mac OS X/.test(userAgent)
            ? 'macOS'
            : /Windows/.test(userAgent)
              ? 'Windows'
              : /Linux/.test(userAgent)
                ? 'Linux'
                : '';

    return os ? `${browser} · ${os}` : browser;
}
