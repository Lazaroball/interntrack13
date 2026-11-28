{{-- resources/views/supervisor/reports/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Reports – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $isVisits   = $tab === 'visits';
    $statusTabs = ['all' => 'All', 'open' => 'Open', 'acknowledged' => 'Reviewed', 'resolved' => 'Resolved'];

    $url = fn (array $o = []) => route('supervisor.reports.index', array_filter(
        array_merge(['status' => $status, 'school' => $schoolId ?: null], $o),
        fn ($v) => $v !== null && $v !== '' && $v !== 'all'
    ));

    $chip = fn ($on) => $on
        ? 'bg-blue-600 text-white'
        : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50';

    $statusBadge = fn ($s) => match ($s) {
        'resolved'     => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'acknowledged' => 'bg-blue-50 text-blue-700 ring-blue-200',
        default        => 'bg-amber-50 text-amber-700 ring-amber-200',
    };

    $visitBadge = fn ($s) => match ($s) {
        'completed' => 'bg-emerald-50 text-emerald-700',
        'scheduled' => 'bg-blue-50 text-blue-700',
        'cancelled' => 'bg-slate-100 text-slate-500',
        default     => 'bg-amber-50 text-amber-700',
    };
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Reports</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            @if ($isVisits)
                The coordinator asked you to visit these schools. Schedule the visit and pick the students (Field Study or Internship, not graded).
            @else
                Reports from Cooperating Teachers at the schools where you have students. View only.
            @endif
        </p>
    </div>

    @foreach (['success' => 'emerald', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">{{ session($key) }}</div>
        @endif
    @endforeach

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('supervisor.reports.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold {{ $chip(! $isVisits) }}">
            Teacher Reports
        </a>
        <a href="{{ route('supervisor.reports.index', ['tab' => 'visits']) }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold {{ $chip($isVisits) }}">
            Surprise Visit Requests
            @if ($pendingVisits > 0)
                <span class="inline-flex items-center justify-center min-w-[1.1rem] px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold">{{ $pendingVisits }}</span>
            @endif
        </a>
    </div>

    @if ($isVisits)

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('supervisor.reports.index', ['tab' => 'visits']) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $chip($filter === 'open') }}">Open</a>
            <a href="{{ route('supervisor.reports.index', ['tab' => 'visits', 'show' => 'all']) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $chip($filter === 'all') }}">All</a>
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            @forelse ($requests as $req)
                @php
                    $visits = $req->observations->where('status', '!=', 'cancelled');
                    $dates  = $visits->pluck('observation_date')->filter()->unique(fn ($d) => $d->toDateString())->sort()->map(fn ($d) => $d->format('M j, Y'))->implode(', ');
                @endphp
                <div class="px-6 py-5 border-b border-slate-50 last:border-0">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-800">{{ $req->partnerSchool?->school_name ?? 'Unknown school' }}</p>
                            <p class="text-xs text-slate-400 mt-0.5">
                                Requested {{ $req->created_at->format('M j, Y g:i A') }}
                                @if ($req->report) · From report: {{ $req->report->display_title }} @endif
                            </p>
                        </div>
                        <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $visitBadge($req->status) }}">{{ $req->status_label }}</span>
                    </div>

                    <div class="mt-3 rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm text-slate-700">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Coordinator's note</p>
                        <span class="whitespace-pre-line">{{ $req->note }}</span>
                    </div>

                    @if ($visits->isNotEmpty())
                        <p class="text-xs text-slate-500 mt-3">
                            {{ $visits->count() }} {{ \Illuminate\Support\Str::plural('student', $visits->count()) }} scheduled · {{ $dates }}
                        </p>
                    @endif

                    @if (in_array($req->status, ['pending', 'scheduled'], true))
                        <div class="mt-4">
                            <a href="{{ route('supervisor.observations.create', ['surprise' => $req->id]) }}"
                               class="inline-flex items-center justify-center px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition-colors">
                                {{ $req->status === 'pending' ? 'Schedule' : 'Schedule more students' }}
                            </a>
                        </div>
                    @endif
                </div>
            @empty
                <p class="p-6 text-sm text-slate-400 italic">No surprise visit requests.</p>
            @endforelse

            @if ($requests->hasPages())
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $requests->links() }}</div>
            @endif
        </div>

    @else

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">

        {{-- Filters --}}
        <div class="px-6 py-4 border-b border-slate-100 space-y-3 bg-slate-50/60">
            <div class="flex flex-wrap gap-2">
                @foreach ($statusTabs as $key => $label)
                    <a href="{{ $url(['status' => $key]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $chip($status === $key) }}">{{ $label }}</a>
                @endforeach
            </div>

            @if ($schoolOptions->count() > 1)
                <form method="GET" action="{{ route('supervisor.reports.index') }}" class="flex items-center gap-2">
                    @if ($status !== 'all') <input type="hidden" name="status" value="{{ $status }}"> @endif
                    <select name="school" onchange="this.form.submit()"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 outline-none focus:ring-2 focus:ring-blue-300">
                        <option value="">All my partner schools</option>
                        @foreach ($schoolOptions as $id => $name)
                            <option value="{{ $id }}" @selected($schoolId === (int) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        <div class="divide-y divide-slate-50">
            @forelse ($reports as $r)
                @php $myVisits = $visitRequests->get($r->id) ?? collect(); @endphp
                <div class="p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-800">{{ $r->display_title }}</p>
                            <p class="text-xs text-slate-400 mt-0.5">
                                <span class="font-semibold text-slate-500">{{ $r->category_label }}</span>
                                · {{ $r->partnerSchool?->school_name ?? 'Unknown school' }}
                                · Cooperating Teacher: {{ $r->reporter_name }}
                                @if ($r->student) · About {{ $r->student->full_name }} @endif
                                · {{ $r->created_at->format('M j, Y g:i A') }}
                            </p>
                        </div>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $statusBadge($r->status) }}">{{ $r->status_label }}</span>
                    </div>

                    @if ($r->note)
                        <p class="text-sm text-slate-700 mt-3 whitespace-pre-line">{{ $r->note }}</p>
                    @endif

                    @if ($r->has_attachment)
                        <div class="mt-3">
                            @if ($r->attachment_type === 'video')
                                <video controls preload="metadata" class="w-full max-w-lg max-h-72 rounded-xl bg-slate-900"
                                       src="{{ route('supervisor.reports.attachment', $r) }}"></video>
                            @else
                                <a href="{{ route('supervisor.reports.attachment', $r) }}" target="_blank">
                                    <img src="{{ route('supervisor.reports.attachment', $r) }}" alt="Attachment"
                                         class="max-h-72 rounded-xl border border-slate-100">
                                </a>
                            @endif
                        </div>
                    @endif

                    @if ($r->coordinator_note)
                        <div class="mt-3 rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm text-slate-700">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Coordinator reply</p>
                            {{ $r->coordinator_note }}
                        </div>
                    @endif

                    @if ($myVisits->isNotEmpty())
                        <a href="{{ route('supervisor.reports.index', ['tab' => 'visits', 'show' => 'all']) }}"
                           class="inline-block mt-3 text-xs font-semibold text-indigo-600 hover:underline">
                            Surprise visit requested for this report &rarr;
                        </a>
                    @endif
                </div>
            @empty
                <p class="p-6 text-sm text-slate-400 italic">No reports from your partner schools.</p>
            @endforelse
        </div>

        @if ($reports->hasPages())
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $reports->links() }}</div>
        @endif
    </div>

    @endif
</main>

</body>
</html>