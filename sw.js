/* Atrium2 service worker: shows reminders and alerts.
 * Pushes arrive empty; we ask notify.php (with this phone's sign-in) what to show. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (event) {
  event.waitUntil(
    fetch('notify.php', { credentials: 'include', cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .catch(function () { return { title: 'Atrium', body: 'Open Atrium to see what\'s new.', url: 'index.php', tag: 'atrium' }; })
      .then(function (n) {
        return self.registration.showNotification(n.title, {
          body: n.body,
          tag: n.tag,
          icon: 'assets/icon-192.png',
          badge: 'assets/icon-192.png',
          data: { url: n.url }
        });
      })
  );
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = new URL((event.notification.data && event.notification.data.url) || 'index.php', self.registration.scope).href;
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
      for (var i = 0; i < list.length; i++) {
        if ('focus' in list[i]) { list[i].navigate(url); return list[i].focus(); }
      }
      return self.clients.openWindow(url);
    })
  );
});
