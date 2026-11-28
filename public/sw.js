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