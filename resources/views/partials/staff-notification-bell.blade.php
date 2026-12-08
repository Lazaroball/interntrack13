@php
    $bellPrefix = \App\Http\Controllers\StaffNotificationController::prefix(auth()->user());   // route-name prefix of the role
    $bell       = \App\Http\Controllers\StaffNotificationController::bellData(auth()->user());
@endphp

<div class="relative"
     x-data="{
        open: false,
        unread: {{ (int) $bell['unread'] }},
        items: @js($bell['items']),
        async refresh() {
            try {
                const r = await fetch('{{ route($bellPrefix . '.notifications.summary') }}', {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                });
                if (! r.ok) return;
                const d = await r.json();
                this.unread = d.unread;
                this.items = d.items;
            } catch (e) {}
        }
     }"
     x-init="setInterval(() => refresh(), 30000)">

    <button type="button" @click="open = ! open; if (open) refresh()" aria-label="Notifications"
            class="relative p-2 rounded-xl border border-slate-200 bg-white text-slate-500 hover:bg-blue-50 hover:border-blue-200 hover:text-blue-700 transition-colors focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
        <span x-show="unread > 0" x-cloak x-text="unread > 9 ? '9+' : unread"
              class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center"></span>
    </button>

    {{-- Phone: pinned under the header, full width. sm and up: attached to the bell. --}}
    <div x-show="open" x-cloak @click.outside="open = false"
         class="fixed inset-x-3 top-[4.5rem] z-50 overflow-hidden rounded-xl border border-slate-100 bg-white shadow-lg shadow-slate-200/60
                sm:absolute sm:left-auto sm:right-0 sm:top-auto sm:mt-2 sm:w-80">

        <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
            <p class="text-sm font-bold text-slate-800">Notifications</p>
            <form method="POST" action="{{ route($bellPrefix . '.notifications.read-all') }}">
                @csrf
                <button type="submit" x-show="unread > 0" class="text-xs font-semibold text-blue-600 hover:text-blue-700">Mark all read</button>
            </form>
        </div>

        <div class="max-h-[60vh] sm:max-h-80 overflow-y-auto">
            <template x-for="n in items" :key="n.id">
                <a :href="n.url" class="block px-4 py-3 border-b border-slate-50 hover:bg-blue-50/40"
                   :class="n.unread ? 'bg-blue-50/60' : ''">
                    <p class="text-sm font-semibold text-slate-800" x-text="n.title"></p>
                    <p class="text-xs text-slate-600 mt-0.5 break-words" x-text="n.message"></p>
                    <p class="text-[11px] text-slate-400 mt-1" x-text="n.time"></p>
                </a>
            </template>
            <p x-show="items.length === 0" class="px-4 py-6 text-sm text-slate-400 italic">No notifications yet.</p>
        </div>

        <div class="px-4 py-3 border-t border-slate-100 space-y-2">
            <button type="button" id="push-enable"
                    class="hidden w-full px-3 py-2 rounded-lg bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700">
                Turn on alerts on this device
            </button>
            <a href="{{ route(\App\Http\Controllers\StaffNotificationController::allRoute(auth()->user())) }}" class="block text-center text-xs font-semibold text-blue-600 hover:text-blue-700">View all</a>
        </div>
    </div>
</div>

<script>
(function () {
    var publicKey    = @js(config('webpush.vapid.public_key'));
    var subscribeUrl = @js(route($bellPrefix . '.push.subscribe'));
    var csrf         = @js(csrf_token());
    var button       = document.getElementById('push-enable');

    var supported = publicKey && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    if (! supported) { return; }

    function toKey(base64) {
        var padding = '='.repeat((4 - base64.length % 4) % 4);
        var raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
        var out = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); }
        return out;
    }

    async function subscribe() {
        var reg = await navigator.serviceWorker.register('/sw.js');
        await navigator.serviceWorker.ready;

        var sub = await reg.pushManager.getSubscription();
        if (! sub) {
            sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: toKey(publicKey)
            });
        }

        var json = sub.toJSON();

        await fetch(subscribeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                endpoint: json.endpoint,
                keys: json.keys,
                contentEncoding: (PushManager.supportedContentEncodings || ['aesgcm'])[0]
            })
        });
    }

    if (Notification.permission === 'granted') {
        subscribe().catch(function () {});
    } else if (Notification.permission === 'default' && button) {
        button.classList.remove('hidden');
        button.addEventListener('click', async function () {
            var result = await Notification.requestPermission();
            if (result === 'granted') {
                await subscribe();
                button.classList.add('hidden');
            }
        });
    }
})();
</script>