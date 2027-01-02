/* Notifications (App\Services\Push\WebPush). Shows a push from Studio and opens its page when clicked. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (_) { data = {}; }
  const title = typeof data.title === 'string' ? data.title.slice(0, 120) : 'Studio';
  event.waitUntil(self.registration.showNotification(title, {
    body: typeof data.body === 'string' ? data.body.slice(0, 200) : '',
    tag: typeof data.tag === 'string' ? data.tag : 'studio',
    renotify: true,
    icon: '/favicon.ico',
    data: { url: typeof data.url === 'string' ? data.url : '/dashboard' },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  // Only ever open pages of this site.
  let url;
  try { url = new URL(event.notification.data.url, self.location.origin); } catch (_) { url = new URL('/dashboard', self.location.origin); }
  if (url.origin !== self.location.origin) url = new URL('/dashboard', self.location.origin);
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
    for (const w of wins) { if (new URL(w.url).origin === url.origin && 'focus' in w) { w.navigate(url.href); return w.focus(); } }
    return self.clients.openWindow(url.href);
  }));
});
