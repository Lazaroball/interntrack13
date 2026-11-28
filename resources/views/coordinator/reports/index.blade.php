{{-- resources/views/coordinator/reports/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Reports – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $isHead   = $source === 'head';
    $isVisits = $source === 'visits';

    $statusTabs = ['review' => 'Needs review', 'reviewed' => 'Reviewed', 'resolved' => 'Resolved', 'all' => 'All'];

    $url = fn (array $o = []) => route('coordinator.reports.index', array_filter(
        array_merge([
            'source'   => $source,
            'status'   => $status,
            'category' => $category,
            'school'   => $schoolId ?: null,
        ], $o),
        fn ($v) => $v !== null && $v !== ''
    ));

    $chip = fn ($on) => $on
        ? 'bg-blue-600 text-white'
        : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50';

    $sourceTabs = [
        'teacher' => ['label' => 'Cooperating Teachers', 'badge' => $sourceOpen['teacher']],
        'head'    => ['label' => 'Student Heads',        'badge' => $sourceOpen['head']],
        'visits'  => ['label' => 'Surprise Visits',      'badge' => $visitsPending],
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Reports</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            @if ($isVisits)
                Ask a supervisor to make a surprise visit (Field Study or Internship, not graded). The supervisor schedules it and picks the students.
            @else
                Reports from Cooperating Teachers and Student Heads. Reviewing, replying or resolving a report locks it for the sender.
            @endif
        </p>
    </div>

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- Source tabs --}}
    <div class="flex flex-wrap gap-2">
        @foreach ($sourceTabs as $key => $tab)
            <a href="{{ route('coordinator.reports.index', ['source' => $key]) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold {{ $chip($source === $key) }}">
                {{ $tab['label'] }}
                @if ($tab['badge'] > 0)
                    <span class="inline-flex items-center justify-center min-w-[1.1rem] px-1 rounded-full bg-amber-500 text-white text-[10px] font-bold">{{ $tab['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </div>

    @if ($isVisits)

        @include('coordinator.reports._surprise-visits')

    @else

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">

        {{-- Filters --}}
        <div class="px-6 py-4 border-b border-slate-100 space-y-3 bg-slate-50/60">
            <div class="flex flex-wrap gap-2">
                @foreach ($statusTabs as $key => $label)
                    <a href="{{ $url(['status' => $key]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $chip($status === $key) }}">
                        {{ $label }} <span class="opacity-70">({{ $reportCounts[$key] }})</span>
                    </a>
                @endforeach
            </div>

            <div class="flex flex-wrap gap-2">
                <a href="{{ $url(['category' => null]) }}" class="px-3 py-1 rounded-lg text-[11px] font-semibold {{ $chip($category === '') }}">Any category</a>
                @foreach ($categories as $key => $label)
                    <a href="{{ $url(['category' => $key]) }}" class="px-3 py-1 rounded-lg text-[11px] font-semibold {{ $chip($category === $key) }}">{{ $label }}</a>
                @endforeach
            </div>

            @if ($schoolOptions->isNotEmpty())
                <form method="GET" action="{{ route('coordinator.reports.index') }}" class="flex items-center gap-2">
                    <input type="hidden" name="source" value="{{ $source }}">
                    <input type="hidden" name="status" value="{{ $status }}">
                    @if ($category !== '') <input type="hidden" name="category" value="{{ $category }}"> @endif
                    <select name="school" onchange="this.form.submit()"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 outline-none focus:ring-2 focus:ring-blue-300">
                        <option value="">All partner schools</option>
                        @foreach ($schoolOptions as $id => $name)
                            <option value="{{ $id }}" @selected($schoolId === (int) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        {{-- Groups --}}
        @forelse ($groups as $groupKey => $items)
            @php
                $parts   = explode('|', $groupKey);
                $gSchool = $schoolNames[(int) ($parts[0] ?? 0)] ?? 'Unknown school';
                $teacher = $isHead ? null : ($teachers[(int) ($parts[1] ?? 0)] ?? null);
                $gProgram = $parts[1] ?? '';
                $gBlock   = $parts[2] ?? '';
            @endphp

            <div class="px-6 py-3 bg-slate-50 border-y border-slate-100 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-800">{{ $gSchool }}</h3>
                    <p class="text-[11px] text-slate-400">
                        @if ($isHead)
                            {{ filled($gProgram) ? $gProgram . ' · Block ' . $gBlock : 'No block' }}
                        @else
                            Cooperating Teacher: {{ $teacher?->full_name ?? 'Unknown' }}
                        @endif
                    </p>
                </div>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">{{ $items->count() }}</span>
            </div>

            <div class="divide-y divide-slate-50">
                @foreach ($items as $r)
                    @include('coordinator.reports._card', ['r' => $r])
                @endforeach
            </div>
        @empty
            <p class="p-6 text-sm text-slate-400 italic">No reports for this filter.</p>
        @endforelse
    </div>

    @endif

</main>

</body>
</html>