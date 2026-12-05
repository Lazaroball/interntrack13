{{-- resources/views/student/activities/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $stage }} Activities – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
    @include('partials.file-viewer-script')
</head>

@php
    $isFS    = $stage === 'Field Study';
    $anyDay  = \App\Models\RequirementSchedule::ANY_DAY;
    $state   = $period->state();
    $readOnly = $stageClosed || $state === 'closed';

    $pageTitle = $isFS ? 'Field Study ' . $level . ' Activities' : 'Internship Activities';

    $unlocked    = collect($weeks)->where('opened', true)->pluck('number');
    $defaultWeek = $unlocked->contains($openWeek)
        ? $openWeek
        : ($unlocked->last() ?? (collect($weeks)->keys()->first() ?? 1));

    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-slate-400 transition-transform" :class="open ? \'rotate-180\' : \'\'"><polyline points="6 9 12 15 18 9"/></svg>';

    // "3 graded · 1 waiting" for a set of rows
    $counter = function ($rows) {
        $rows    = collect($rows);
        $graded  = $rows->filter(fn ($r) => $r['score'])->count();
        $waiting = $rows->filter(fn ($r) => ! $r['score'] && $r['submission'] && $r['submission']->needs_review)->count();
        $back    = $rows->filter(fn ($r) => ! $r['score'] && $r['submission']?->status === 'rejected')->count();
        return compact('graded', 'waiting', 'back') + ['total' => $rows->count()];
    };
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- Header --}}
    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student · {{ $stage }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $pageTitle }}</h1>
        <p class="text-sm text-slate-400 mt-1">Submit your activities here. Your {{ $stage === 'Internship' ? 'coordinator' : 'Supervising Teacher' }} checks each one and gives a grade out of 100.</p>
    </div>

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm font-medium px-4 py-3 rounded-xl">
            <ul class="list-disc list-inside space-y-0.5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    {{-- Field Study 1 / 2 tabs --}}
    @if ($isFS)
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($levels as $n => $l)
                @php $open = in_array($l['state'], ['open', 'reopened', 'closed'], true); @endphp
                @if ($open)
                    <a href="{{ route('student.activities', ['level' => $n]) }}"
                       class="px-4 py-2 rounded-xl text-sm font-semibold transition-colors
                              {{ $level === $n ? 'bg-blue-600 text-white shadow-sm' : 'border-2 border-slate-200 bg-white text-slate-600 hover:bg-slate-100' }}">
                        {{ $l['label'] }}
                    </a>
                @else
                    <span class="px-4 py-2 rounded-xl text-sm font-semibold border-2 border-slate-100 bg-slate-50 text-slate-300 cursor-not-allowed">{{ $l['label'] }}</span>
                @endif
            @endforeach
        </div>
    @endif

    {{-- Grade summary --}}
    @if ($ready)
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            <div class="bg-white rounded-2xl border border-slate-100 p-4">
                <p class="text-2xl font-extrabold text-slate-800">{{ $summary['grade'] !== null ? number_format($summary['grade'], 2) : '—' }}</p>
                <p class="text-xs font-semibold text-slate-400">Activities grade</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 p-4">
                <p class="text-2xl font-extrabold text-slate-800">{{ $summary['earned'] }} <span class="text-sm text-slate-400">/ {{ $summary['possible'] }}</span></p>
                <p class="text-xs font-semibold text-slate-400">Points earned (graded only)</p>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 p-4">
                <p class="text-2xl font-extrabold text-slate-800">{{ $summary['checked'] }} <span class="text-sm text-slate-400">/ {{ $summary['total'] }}</span></p>
                <p class="text-xs font-semibold text-slate-400">Activities graded</p>
            </div>
            <div class="bg-white rounded-2xl border {{ $summary['required_done'] ? 'border-emerald-200' : 'border-amber-300' }} p-4">
                <p class="text-2xl font-extrabold {{ $summary['required_done'] ? 'text-emerald-600' : 'text-amber-600' }}">{{ $summary['required_pending'] }}</p>
                <p class="text-xs font-semibold text-slate-400">Required, due, not graded yet</p>
            </div>
        </div>

        @if ($breakdown)
            <div class="bg-white rounded-2xl border border-slate-100 p-4 text-sm flex flex-wrap items-center gap-x-6 gap-y-1">
                <span>Activities <b>{{ number_format($breakdown['activities'], 2) }}</b> × {{ (int) ($breakdown['weights']['activities'] * 100) }}%</span>
                @if ($level === 2)
                    <span>Cooperating Teacher form <b>{{ $breakdown['school'] !== null ? number_format($breakdown['school'], 2) : 'not confirmed yet' }}</b> × {{ (int) (($breakdown['weights']['school'] ?? 0.5) * 100) }}%</span>
                @endif
                <span>Final <b>{{ $breakdown['final_grade'] !== null ? number_format($breakdown['final_grade'], 2) : '—' }}</b>
                    @if ($breakdown['result'])
                        <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-bold {{ $breakdown['result'] === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ ucfirst($breakdown['result']) }}</span>
                    @endif
                </span>
            </div>
        @elseif ($evaluation)
            <div class="bg-white rounded-2xl border border-slate-100 p-4 text-sm flex flex-wrap items-center gap-x-6 gap-y-1">
                <span>Internship final grade <b>{{ $evaluation->final_grade !== null ? number_format((float) $evaluation->final_grade, 2) : '—' }}</b>
                    @if ($evaluation->result)
                        <span class="ml-1 px-2 py-0.5 rounded-full text-[11px] font-bold {{ $evaluation->result === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ ucfirst($evaluation->result) }}</span>
                    @endif
                </span>
            </div>
        @endif
    @endif

    {{-- Period notices --}}
    @if ($state === 'closed')
        <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-sm font-semibold text-slate-600">
            {{ $period->label() }} submissions are closed. You can review your files and grades, but they can no longer be changed.
        </div>
    @elseif ($state === 'reopened')
        <div class="px-4 py-3 rounded-xl bg-violet-50 border border-violet-200 text-sm font-semibold text-violet-700">
            Your coordinator reopened {{ $period->label() }} submissions until {{ $period->reopened_until->format('F j, Y') }}.
        </div>
    @endif

    {{-- Not ready / empty --}}
    @if (! $ready)
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
            <p class="text-base font-bold text-slate-700">Activities are not available yet.</p>
            <p class="text-sm text-slate-500 mt-1">You can submit activities after your {{ $stage }} deployment is approved.</p>
        </div>

    @elseif (empty($weeks))
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
            @if ($state === 'not_set')
                <p class="text-base font-bold text-slate-700">{{ $period->label() }} has not started.</p>
                <p class="text-sm text-slate-500 mt-1">Your coordinator has not set the start date yet.</p>
            @elseif ($state === 'upcoming')
                <p class="text-base font-bold text-blue-700">{{ $period->label() }} opens on {{ $period->start_date->format('F j, Y') }}.</p>
                <p class="text-sm text-slate-500 mt-1">Your activities will appear here on that date.</p>
            @else
                <p class="text-sm text-slate-400 italic">No activities are scheduled yet.</p>
            @endif
        </div>

    @else
        <div x-data="{ week: {{ $defaultWeek }} }" class="space-y-4">

            {{-- Week dropdown --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="w-full sm:w-[30rem]">
                        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Week</label>
                        <select x-model.number="week"
                                class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-700 bg-white focus:ring-4 focus:ring-blue-100 focus:border-blue-500 outline-none">
                            @foreach ($weeks as $w)
                                @php $c = $counter($w['rows']); @endphp
                                <option value="{{ $w['number'] }}" @disabled(! $w['opened'])>
                                    Week {{ $w['number'] }} · {{ $w['start']->format('M d') }} – {{ $w['end']->format('M d') }}
                                    @if ($w['opened']) · {{ $c['graded'] }}/{{ $c['total'] }} graded @else · Locked, opens {{ $w['start']->format('M d') }} @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    @if ($period->isConfigured())
                        <p class="text-xs text-slate-400">
                            {{ $period->label() }}:
                            <span class="font-semibold text-slate-600">{{ $period->start_date->format('M d, Y') }} – {{ $period->endDate()?->format('M d, Y') }}</span>
                        </p>
                    @endif
                </div>
                <p class="mt-3 text-xs text-slate-400">
                    <span class="font-semibold text-blue-600">Waiting</span> means your file is waiting for your {{ $stage === 'Internship' ? 'coordinator' : 'Supervising Teacher' }}.
                    <span class="font-semibold text-emerald-600">Graded</span> means your {{ $stage === 'Internship' ? 'coordinator' : 'Supervising Teacher' }} gave you points, and the file is locked.
                    A day or week is open only while it is happening. Future days stay locked until their date, and past days are locked too unless your coordinator reopens them or sends your file back.
                </p>
            </div>

            @foreach ($weeks as $w)
                @continue(! $w['opened'])

                @php
                    $rows  = collect($w['rows']);
                    $whole = $rows->where('day', $anyDay)->values();
                    $days  = $rows->where('day', '!=', $anyDay)->groupBy('day');
                @endphp

                <div x-show="week === {{ $w['number'] }}" x-cloak class="space-y-3">

                    @if ($whole->isNotEmpty())
                        @php $c = $counter($whole); @endphp
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
                             x-data="{ open: {{ $c['graded'] < $c['total'] ? 'true' : 'false' }} }">
                            <button type="button" @click="open = !open"
                                    class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                                <div>
                                    <p class="text-sm font-bold text-slate-800">Whole week</p>
                                    <p class="text-xs text-slate-400">{{ $w['start']->format('M d') }} – {{ $w['end']->format('M d, Y') }} &middot; submit once, during this week</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    @include('student.activities.partials.counter', ['c' => $c])
                                    {!! $chevron !!}
                                </div>
                            </button>
                            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                @foreach ($whole as $row)
                                    @include('student.activities.partials.row', ['row' => $row, 'readOnly' => $readOnly])
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @foreach ($days as $dayKey => $dayRows)
                        @php
                            $first = $dayRows->first();
                            $date  = $first['date'];
                            $c     = $counter($dayRows);
                        @endphp
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
                             x-data="{ open: {{ $date && $date->isToday() ? 'true' : 'false' }} }">
                            @if (! $first['opened'])
                                <div class="flex items-center justify-between px-6 py-4 bg-slate-50">
                                    <span class="text-sm font-bold text-slate-400">{{ ucfirst($dayKey) }}</span>
                                    <span class="text-xs font-semibold text-slate-400">Opens {{ $date?->format('D, M d') }}</span>
                                </div>
                            @else
                                <button type="button" @click="open = !open"
                                        class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                                    <div>
                                        <p class="text-sm font-bold text-slate-800">{{ ucfirst($dayKey) }}</p>
                                        <p class="text-xs text-slate-400">{{ $date?->format('M d, Y') }}</p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        @include('student.activities.partials.counter', ['c' => $c])
                                        {!! $chevron !!}
                                    </div>
                                </button>
                                <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                    @foreach ($dayRows as $row)
                                        @include('student.activities.partials.row', ['row' => $row, 'readOnly' => $readOnly])
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</main>

{{-- In-page file viewer --}}
<div x-data="{ open: false, f: null,
        show(file) { this.f = file; this.open = true; this.$nextTick(() => window.renderFilePreview(this.$refs.box, file)); },
        close() { this.open = false; } }"
     @open-file.window="show($event.detail)" @keydown.escape.window="close()"
     x-effect="document.body.classList.toggle('overflow-hidden', open)"
     x-show="open" x-cloak
     class="fixed inset-0 z-50 flex items-stretch sm:items-center justify-center bg-slate-900/60 sm:p-6">
    <div @click.outside="close()" class="flex flex-col w-full sm:max-w-4xl h-full sm:h-[85vh] bg-white sm:rounded-2xl overflow-hidden shadow-xl">
        <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-50 border-b border-slate-100">
            <div class="min-w-0">
                <p class="text-sm font-bold text-slate-800 truncate" x-text="f ? f.title : ''"></p>
                <p class="text-xs text-slate-400 truncate" x-text="f ? f.name : ''"></p>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <a :href="f ? f.downloadUrl : '#'" class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">Download</a>
                <button type="button" @click="close()" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-semibold">Close</button>
            </div>
        </div>
        <div class="flex-1 overflow-auto bg-slate-100"><div x-ref="box" class="min-h-full"></div></div>
    </div>
</div>

</body>
</html>