/*
 * Nocline service worker: makes the hub installable and shows push notifications.
 * No page caching on purpose: monitoring data must never be served stale.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) =>
    event.waitUntil(self.clients.claim()),
);

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { title: event.data ? event.data.text() : 'Nocline' };
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Nocline', {
            body: data.body || '',
            tag: data.tag || undefined,
            renotify: Boolean(data.tag),
            requireInteraction: Boolean(data.problem),
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-192.png',
            data: { url: data.url || '/incidents' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(
        event.notification.data?.url || '/',
        self.location.origin,
    ).href;

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                for (const client of clients) {
                    if (client.url === url && 'focus' in client) {
                        return client.focus();
                    }
                }

                return self.clients.openWindow(url);
            }),
    );
});
