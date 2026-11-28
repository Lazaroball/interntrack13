{{-- resources/views/student/notifications/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>Notifications – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Notifications</h1>
        <p class="text-sm text-slate-400 mt-1">Updates about your requirements, deployment and attendance.</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @forelse ($notifications as $n)
            @php $isNew = in_array($n->id, $unreadIds, true); @endphp
            <a href="{{ $n->data['url'] ?? '#' }}"
               class="block p-5 border-b border-slate-50 last:border-0 hover:bg-blue-50/40 {{ $isNew ? 'bg-blue-50/60' : '' }}">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-800">{{ $n->data['title'] ?? 'Notification' }}</p>
                    @if ($isNew)
                        <span class="px-2 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold">New</span>
                    @endif
                </div>
                @if (! empty($n->data['message']))
                    <p class="text-sm text-slate-600 mt-1">{{ $n->data['message'] }}</p>
                @endif
                <p class="text-xs text-slate-400 mt-1">{{ $n->created_at->diffForHumans() }}</p>
            </a>
        @empty
            <p class="p-6 text-sm text-slate-400 italic">No notifications yet.</p>
        @endforelse

        @if ($notifications->hasPages())
            <div class="border-t border-slate-100 px-6 py-4">{{ $notifications->links() }}</div>
        @endif
    </div>

</main>

</body>
</html>