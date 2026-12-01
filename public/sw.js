// Only the offline page and icon are cached. Pages with student data are never stored.
var CACHE = 'interntrack-v1';
var OFFLINE_FILES = ['/offline.html', '/images/pwa-192.png'];

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(CACHE).then(function (cache) { return cache.addAll(OFFLINE_FILES); }));
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (event) {
    var url = new URL(event.request.url);

    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(function () { return caches.match('/offline.html'); }));
    } else if (url.origin === self.location.origin && OFFLINE_FILES.indexOf(url.pathname) !== -1) {
        event.respondWith(fetch(event.request).catch(function () { return caches.match(event.request); }));
    }
});

self.addEventListener('push', function (event) {
    var data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) {}

    event.waitUntil(
        self.registration.showNotification(data.title || 'InternTrack', {
            body: data.body || '',
            icon: data.icon || '/images/CTE.jpg',
            data: data.data || {}
        })
    );
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();

    var url = (event.notification.data && event.notification.data.url) || '/student/notifications';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
            for (var i = 0; i < list.length; i++) {
                if (list[i].url === url && 'focus' in list[i]) { return list[i].focus(); }
            }
            return clients.openWindow(url);
        })
    );
});