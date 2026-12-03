/* The panel's service worker. It exists for two things and keeps NOTHING in a cache: every request goes to the network as if it were not here, so no
   panel page and no data of an administrator is ever stored by it, and any cache an older version made is deleted.
   1. The browser can install the panel as an app.
   2. Web push. A push with a `notification` block (the country panel's) is drawn as a system notification, whatever page is open. The bell on Firebase Web Push: the server sends an FCM data message (kind "admin_bell"); an open page of the panel gets it as a message and updates
      its bell itself, otherwise this worker draws the system notification (unless the message is bell-only), and a click on it opens the notification. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) {
  event.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.map(function (key) { return caches.delete(key); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('push', function (event) {
  var message = null;
  try { message = event.data ? event.data.json() : null; } catch (e) { message = null; }
  if (!message) return;
  var data = message.data || null;

  // a push with a notification block: the browser draws nothing for it without this worker, so it is drawn here; a click opens `click_action`
  if (message.notification && message.notification.title && !(data && data.kind === 'admin_bell')) {
    event.waitUntil(self.registration.showNotification(String(message.notification.title), {
      body: String(message.notification.body || ''),
      icon: '/pwa-icon/192.png',
      data: {url: String((data && data.click_action) || '')}
    }));
    return;
  }
  if (!data || data.kind !== 'admin_bell') return;

  event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(function (pages) {
    var inFront = pages.some(function (page) { return page.visibilityState === 'visible'; });
    // every open page updates its bell; one in front also rings and shows its toast, the others only move the dot
    pages.forEach(function (page) {
      page.postMessage({type: 'admin-bell', notification: {id: data.id, type: data.type, title: data.title, message: data.message, quiet: page.visibilityState !== 'visible'}});
    });
    if (inFront || data.silent === '1') return null;
    return self.registration.showNotification(data.title || '', {
      body: data.message || '',
      icon: '/pwa-icon/192.png',
      tag: 'admin-bell-' + (data.id || ''),
      data: {url: data.url || ''}
    });
  }));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var path = (event.notification.data && event.notification.data.url) || '';
  // the path is the panel's own: anything that is not a path on this origin opens nothing
  var target = null;
  try { target = path ? new URL(path, self.location.origin) : null; } catch (e) { target = null; }
  if (!target || target.origin !== self.location.origin) return;

  event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(function (pages) {
    var open = pages.find(function (page) { return page.url.indexOf(self.registration.scope) === 0; });
    if (open && 'navigate' in open) {
      return open.navigate(target.href).then(function (page) { return page ? page.focus() : null; }, function () { return self.clients.openWindow(target.href); });
    }
    return self.clients.openWindow(target.href);
  }));
});
