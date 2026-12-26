/*
 * Shows the shop's order notifications while the site is closed.
 * Served by CustomerPushController@serviceWorker at /push/sw.js (scope: /push/ only). No caching here.
 */
const HOME = @json(url('/'));

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { body: event.data ? event.data.text() : '' }; }

    event.waitUntil(self.registration.showNotification(data.title || @json(setting('site_name', 'ShopVista')), {
        body: data.body || '',
        icon: data.icon || undefined,
        badge: data.icon || undefined,
        tag: data.tag || undefined,
        renotify: !!data.tag,
        data: { url: data.url || HOME },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL((event.notification.data && event.notification.data.url) || HOME, HOME);
    // only ever open this shop
    const url = target.origin === self.location.origin ? target.href : HOME;
    event.waitUntil(self.clients.openWindow(url));
});
