{{-- resources/views/student/head/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>Student Head – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student Head</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Attendance Review</h1>
            <p class="text-sm text-slate-400 mt-1">
                {{ $assignment->program }} · Block {{ $assignment->block }}
                @if ($assignment->is_temporary)
                    · Temporary until {{ $assignment->ends_at?->format('M j, Y') }}
                @endif
                &middot; refreshes about every 30 seconds
            </p>
            <p class="text-xs text-slate-400 mt-1">
                You review your block's attendance. When you accept a Time Out the hours count right away.
                Your own attendance is reviewed by the Cooperating Teacher.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('student.head.reports.index') }}"
               class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-sm font-semibold">Reports</a>
            <a href="{{ route('student.head.record') }}"
               class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Record for a student (camera)</a>
        </div>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @foreach ([
        ['key' => 'waiting_in',  'title' => 'Waiting: Time In',  'kind' => 'in',      'empty' => 'No Time In requests are waiting.'],
        ['key' => 'waiting_out', 'title' => 'Waiting: Time Out', 'kind' => 'out',     'empty' => 'No Time Out requests are waiting.'],
        ['key' => 'running',     'title' => 'Timed in now',      'kind' => 'running', 'empty' => 'Nobody is timed in right now.'],
        ['key' => 'sent',        'title' => 'Older entries still with the Cooperating Teacher', 'kind' => 'sent', 'empty' => ''],
    ] as $section)
        {{-- "sent" only holds entries collected before the change; hide it once they are cleared. --}}
        @continue($section['key'] === 'sent' && $queue['sent']->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">{{ $section['title'] }}</h2>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">{{ $queue[$section['key']]->count() }}</span>
            </div>

            <div class="divide-y divide-slate-50">
                @forelse ($queue[$section['key']] as $log)
                    @include('attendance.partials.review-row', ['log' => $log, 'kind' => $section['kind'], 'prefix' => 'student.head'])
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">{{ $section['empty'] }}</p>
                @endforelse
            </div>
        </div>
    @endforeach

</main>

<script>
    // Refresh the queue every 30 seconds, but never while a row's form is open.
    setInterval(function () {
        if (document.hidden) return;
        if (document.querySelector('[data-busy="true"]')) return;
        location.reload();
    }, 30000);
</script>

</body>
</html>