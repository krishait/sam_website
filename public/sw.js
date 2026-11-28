/* sam_v3 service worker: makes the site installable and shows web push notifications (bell messages).
 * Nothing is cached: every page is private and always comes from the network. A push carries no data; the worker
 * asks /push/latest (with the player's cookies) for the newest unread message and shows it. */
'use strict';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    event.waitUntil((async () => {
        let n = { title: 'Sword and Magic', body: '', url: '/notifications', icon: '/assets/img/pwa/icon-192.png' };
        try {
            const r = await fetch('/push/latest', { credentials: 'same-origin', cache: 'no-store' });
            if (r.ok) n = Object.assign(n, await r.json());
        } catch (e) { /* offline: the default text */ }
        await self.registration.showNotification(n.title, {
            body: n.body,
            icon: n.icon,
            badge: n.icon,
            tag: 'sam-bell',
            renotify: true,
            data: { url: n.url },
        });
    })());
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL((event.notification.data && event.notification.data.url) || '/notifications', self.location.origin).href;
    event.waitUntil((async () => {
        const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const w of wins) {
            if (w.url.startsWith(self.location.origin) && 'focus' in w) {
                await w.focus();
                return w.navigate ? w.navigate(url) : undefined;
            }
        }
        return self.clients.openWindow(url);
    })());
});
