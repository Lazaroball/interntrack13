{{-- resources/views/coordinator/activities/student.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $student->full_name }} · Activities – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
        .fv-overlay { position: fixed; inset: 0; z-index: 50; display: flex; align-items: stretch; justify-content: center; background: rgba(15, 23, 42, 0.6); }
        .fv-dialog { display: flex; flex-direction: column; width: 100%; height: 100%; background: #fff; overflow: hidden; }
        .fv-body { flex: 1 1 auto; overflow: auto; background: #f1f5f9; min-height: 0; }
        @media (min-width: 640px) {
            .fv-overlay { align-items: center; padding: 1.5rem; }
            .fv-dialog { max-width: 56rem; height: 85vh; border-radius: 1rem; }
        }
    </style>
    @include('partials.file-viewer-script')
</head>

@php
    $field  = 'w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none';
    $label  = $stage === 'Internship' ? 'Internship' : 'Field Study ' . $level;
    $anyDay = \App\Models\RequirementSchedule::ANY_DAY;

    $opened      = collect($weeks)->where('opened', true)->pluck('number');
    $defaultWeek = $opened->contains($openWeek)
        ? $openWeek
        : ($opened->last() ?? (collect($weeks)->keys()->first() ?? 1));

    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-slate-400 transition-transform flex-shrink-0" :class="open ? \'rotate-180\' : \'\'"><polyline points="6 9 12 15 18 9"/></svg>';

    $stats = function ($rows) {
        $rows = collect($rows);
        return [
            'total'  => $rows->count(),
            'done'   => $rows->filter(fn ($r) => $r['score'])->count(),
            'review' => $rows->filter(fn ($r) => ! $r['score'] && $r['submission']?->needs_review)->count(),
        ];
    };
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
@include($navbar ?? 'coordinator.partials.navbar')

<main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- Header --}}
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel ?? 'Coordinator' }} · {{ $label }} Activities</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $student->full_name }}</h1>
            <p class="text-sm text-slate-400 mt-0.5">
                {{ $student->student_number ?? '—' }} &middot; {{ $student->program ?? '—' }}
                @if ($student->block) &middot; Block {{ $student->block }} @endif
                @if ($period->isConfigured()) &middot; {{ $period->start_date->format('M d') }} – {{ $period->endDate()?->format('M d, Y') }} @endif
            </p>
        </div>
        <a href="{{ route(($rp ?? 'coordinator.activities') . '.students', array_filter(['stage' => $stage, 'level' => $level])) }}"
           class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Back to List</a>
    </div>

    {{-- Stage / level switcher: only the stages this student really has --}}
    <div class="flex flex-wrap items-center gap-2">
        @foreach ([['Field Study', 1, 'Field Study 1'], ['Field Study', 2, 'Field Study 2'], ['Internship', null, 'Internship']] as [$st, $lv, $txt])
            @continue(! $student->isOnActivityStage($st, $lv))
            <a href="{{ route(($rp ?? 'coordinator.activities') . '.student', array_filter(['student' => $student->id, 'stage' => $st, 'level' => $lv])) }}"
               class="px-4 py-1.5 rounded-full text-xs font-semibold transition-colors
                      {{ $stage === $st && $level === $lv ? 'bg-blue-600 text-white' : 'border-2 border-slate-200 hover:bg-slate-100 text-slate-600' }}">{{ $txt }}</a>
        @endforeach
    </div>

    @if (! empty($viewOnlyNote))
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium">{{ $viewOnlyNote }}</div>
    @endif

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

  {{-- Summary --}}
@if ($stage === 'Field Study')
    @php
        $fs1Final = $fs1['final_grade'] ?? null;
        $fs2Final = $fs2['final_grade'] ?? null;
    @endphp
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $fs1Final !== null ? number_format((float) $fs1Final, 2) : '—' }}</p>
            <p class="text-xs font-semibold text-slate-400">Field Study 1 Grade</p>
            @if ($fs1Final === null)<p class="text-[11px] text-slate-400 mt-0.5">Pending</p>@endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $fs2Final !== null ? number_format((float) $fs2Final, 2) : '—' }}</p>
            <p class="text-xs font-semibold text-slate-400">Field Study 2 Grade</p>
            @if ($fs2Final === null)
                <p class="text-[11px] text-slate-400 mt-0.5">Pending{{ $fs2 ? ' · activities ' . number_format((float) $fs2['activities'], 2) : '' }}</p>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $fsTotal !== null ? number_format((float) $fsTotal, 2) : '—' }}</p>
            <p class="text-xs font-semibold text-slate-400">Field Study Total</p>
            @if ($fsTotal === null)<p class="text-[11px] text-slate-400 mt-0.5">Pending</p>@endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $summary['checked'] }} <span class="text-sm text-slate-400">/ {{ $summary['total'] }}</span></p>
            <p class="text-xs font-semibold text-slate-400">Activities Graded ({{ $label }})</p>
        </div>
    </div>
@else
    <div class="grid grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $summary['grade'] !== null ? number_format((float) $summary['grade'], 2) : '—' }}</p>
            <p class="text-xs font-semibold text-slate-400">Activities grade</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $summary['checked'] }} <span class="text-sm text-slate-400">/ {{ $summary['total'] }}</span></p>
            <p class="text-xs font-semibold text-slate-400">Activities Graded</p>
        </div>
    </div>
@endif

<p class="text-xs text-slate-400 -mt-3">
    Activities grade = points earned ÷ possible points of the graded activities × 100. An ungraded activity is never counted as zero.
</p>

    {{-- Weeks --}}
    @if (empty($weeks))
        <div class="bg-white rounded-2xl border border-slate-100 p-8 text-center text-sm text-slate-400 italic">
            No activities are scheduled for {{ $label }} yet. Create them on the Activities page.
        </div>
    @else
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden" x-data="{ week: {{ $defaultWeek }} }">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50">
                <label class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Week</label>
                <select x-model.number="week"
                        class="w-full sm:w-96 px-3 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-700 bg-white focus:ring-4 focus:ring-blue-100 focus:border-blue-500 outline-none">
                    @foreach ($weeks as $w)
                        <option value="{{ $w['number'] }}">
                            Week {{ $w['number'] }}@if ($w['start']) · {{ $w['start']->format('M d') }} – {{ $w['end']->format('M d') }}@endif
                            · {{ $w['checked'] }}/{{ $w['total'] }} graded{{ $w['review'] > 0 ? ' · to review' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            @foreach ($weeks as $w)
                @php
                    $rows  = collect($w['rows']);
                    $whole = $rows->where('day', $anyDay)->values();
                    $days  = $rows->where('day', '!=', $anyDay)->groupBy('day');
                @endphp

                <div x-show="week === {{ $w['number'] }}" x-cloak class="divide-y divide-slate-100">

                    @if ($whole->isNotEmpty())
                        @php $s = $stats($whole); @endphp
                        <div x-data="{ open: {{ $s['review'] > 0 ? 'true' : 'false' }} }">
                            <button type="button" @click="open = !open"
                                    class="w-full flex items-center justify-between gap-3 px-6 py-3 bg-slate-50/70 hover:bg-slate-100 transition-colors text-left">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Whole week</p>
                                    <span class="text-[10px] font-semibold text-slate-400">one file, any day</span>
                                    @if ($s['review'] > 0)<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">{{ $s['review'] }} to review</span>@endif
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-xs font-semibold {{ $s['total'] > 0 && $s['done'] === $s['total'] ? 'text-emerald-600' : 'text-slate-400' }}">{{ $s['done'] }} / {{ $s['total'] }} graded</span>
                                    {!! $chevron !!}
                                </div>
                            </button>
                            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                @foreach ($whole as $row)
                                    @include('coordinator.activities.partials.row', ['row' => $row, 'student' => $student, 'stage' => $stage, 'level' => $level, 'locked' => $locked, 'canGrade' => $canGrade ?? true, 'rp' => $rp ?? 'coordinator.activities'])
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @foreach ($days as $dayKey => $dayRows)
                        @php $s = $stats($dayRows); $first = $dayRows->first(); @endphp
                        <div x-data="{ open: {{ $s['review'] > 0 ? 'true' : 'false' }} }">
                            <button type="button" @click="open = !open"
                                    class="w-full flex items-center justify-between gap-3 px-6 py-3 bg-slate-50/70 hover:bg-slate-100 transition-colors text-left">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">
                                        {{ ucfirst($dayKey) }}
                                        @if ($first['date'])<span class="normal-case font-semibold text-slate-300">&middot; {{ $first['date']->format('M d, Y') }}</span>@endif
                                    </p>
                                    @unless ($first['opened'])<span class="text-[10px] font-semibold text-slate-400">Not open yet</span>@endunless
                                    @if ($s['review'] > 0)<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">{{ $s['review'] }} to review</span>@endif
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="text-xs font-semibold {{ $s['total'] > 0 && $s['done'] === $s['total'] ? 'text-emerald-600' : 'text-slate-400' }}">{{ $s['done'] }} / {{ $s['total'] }} graded</span>
                                    {!! $chevron !!}
                                </div>
                            </button>
                            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                @foreach ($dayRows as $row)
                                    @include('coordinator.activities.partials.row', ['row' => $row, 'student' => $student, 'stage' => $stage, 'level' => $level, 'locked' => $locked, 'canGrade' => $canGrade ?? true, 'rp' => $rp ?? 'coordinator.activities'])
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif

    {{-- Extra activity for this student only (the coordinator creates activities) --}}
    @if (! $locked && ($isCoordinator ?? true))
        <div x-data="{ open: false }" class="bg-white rounded-2xl border border-slate-100 p-6">
            <button type="button" @click="open = !open" class="text-sm font-bold text-blue-600 hover:underline">+ Add an activity for this student only</button>
            <form x-show="open" x-cloak method="POST" action="{{ route('coordinator.activities.extra', $student) }}" class="mt-4 grid grid-cols-1 sm:grid-cols-6 gap-3">
                @csrf
                <input type="hidden" name="stage" value="{{ $stage }}">
                <input type="hidden" name="school_year" value="{{ \App\Models\Activity::schoolYearFor($student, $stage) }}">
                @if ($level) <input type="hidden" name="level" value="{{ $level }}"> @endif
                <input type="text" name="name" required maxlength="255" placeholder="Activity name" class="{{ $field }} sm:col-span-3">
                <input type="number" name="max_points" min="1" max="1000" step="1" required placeholder="Max points" class="{{ $field }}">
                <input type="number" name="passing_points" min="0" step="1" placeholder="Passing (75%)" class="{{ $field }}">
                <p class="sm:col-span-6 -mt-1 text-[11px] text-slate-400">Students are graded out of the max points you set. It is required for this student.</p>
                @include('coordinator.activities._schedule', ['weekOptions' => $period->weekOptions()])
                <textarea name="description" rows="2" placeholder="Instructions (optional)" class="{{ $field }} sm:col-span-6"></textarea>
                <div class="sm:col-span-6"><button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Add Activity</button></div>
            </form>
        </div>
    @endif
</main>

{{-- In-page file viewer --}}
<div x-data="{ open: false, f: null,
        show(file) { this.f = file; this.open = true; this.$nextTick(() => window.renderFilePreview(this.$refs.box, file)); },
        close() { this.open = false; } }"
     @open-file.window="show($event.detail)" @keydown.escape.window="close()"
     x-effect="document.body.classList.toggle('overflow-hidden', open)"
     x-show="open" x-cloak @click.self="close()" class="fv-overlay">
    <div class="fv-dialog">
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
        <div class="fv-body"><div x-ref="box" class="min-h-full"></div></div>
    </div>
</div>

</body>
</html>