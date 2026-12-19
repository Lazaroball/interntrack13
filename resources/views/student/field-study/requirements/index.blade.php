{{-- resources/views/student/field-study/requirements/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $stage }} Requirements – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
    @include('partials.file-viewer-script')
</head>

@php
    $isFS = $stage === 'Field Study';

    $stageStatus      = $isFS ? $student->field_study_status : $student->internship_status;
    $stageStatusLabel = $isFS ? $student->field_study_status_label : $student->internship_status_label;
    $storeRoute       = $isFS
        ? route('student.field-study.requirements.store')
        : route('student.internship.requirements.store');

    $statusMeta = [
        'pending'     => ['label' => 'Pending Review', 'class' => 'bg-blue-50 text-blue-700 ring-blue-200'],
        'resubmitted' => ['label' => 'Resubmitted',    'class' => 'bg-violet-50 text-violet-700 ring-violet-200'],
        'approved'    => ['label' => 'Approved',       'class' => 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'rejected'    => ['label' => 'Rejected',       'class' => 'bg-red-50 text-red-600 ring-red-200'],
    ];
    $notSubmittedMeta = ['label' => 'Not Submitted', 'class' => 'bg-slate-50 text-slate-400 ring-slate-200'];

    $statusStyles = [
        'pending_review'          => 'bg-slate-100 text-slate-600 ring-slate-200',
        'requirements_incomplete' => 'bg-amber-50 text-amber-700 ring-amber-200',
        'requirements_approved'   => 'bg-blue-50 text-blue-700 ring-blue-200',
        'accepted'                => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'rejected'                => 'bg-red-50 text-red-600 ring-red-200',
    ];
    $statusClass = $statusStyles[$stageStatus] ?? $statusStyles['pending_review'];

    $acceptAttr = '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx';

    // A closed period (end date passed, not reopened) is view-only.
    $periodState = $period?->state();
    $periodDone  = $mode === 'ongoing' && $periodState === 'closed';
    $readOnly    = $stageClosed || $periodDone;

    $pageTitle = match (true) {
        $mode === 'ongoing' && $isFS => 'Field Study ' . $level . ' Requirements',
        $mode === 'ongoing'          => 'Internship Requirements',
        $mode === 'initial'          => $stage . ' Initial Requirements',
        default                      => $stage . ' Requirements',
    };

    // Which week opens first: the requested one, otherwise the latest unlocked.
    $unlockedNumbers = collect($weeks)->where('unlocked', true)->pluck('number');
    $defaultWeek     = $unlockedNumbers->contains($openWeek)
        ? $openWeek
        : ($unlockedNumbers->last() ?? 1);

    $rowShared = compact('statusMeta', 'notSubmittedMeta', 'storeRoute', 'acceptAttr');

    $anyDay = \App\Models\RequirementSchedule::ANY_DAY;

    // Initial requirements shown after acceptance (requirements added later).
    $initialDefinitions = $initialDefinitions ?? collect();

    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-slate-400 transition-transform" :class="open ? \'rotate-180\' : \'\'"><polyline points="6 9 12 15 18 9"/></svg>';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Header ── --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student · {{ $stage }}</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $pageTitle }}</h1>
            <p class="text-sm text-slate-400 mt-1">Submit and monitor your {{ $stage }} requirements here.</p>
        </div>
    </div>

    {{-- ── Session Messages ── --}}
    @if (session('success'))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 flex-shrink-0"><polyline points="20 6 9 17 4 12"/></svg>
            {{ session('success') }}
        </div>
    @endif
        {{-- Field Study 1 / 2 tabs --}}
    @if ($isFS && $mode === 'ongoing')
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($levels as $n => $l)
                @if ($l['open'])
                    <a href="{{ route('student.field-study.requirements', ['level' => $n]) }}"
                       class="px-4 py-2 rounded-xl text-sm font-semibold transition-colors
                              {{ $level === $n ? 'bg-blue-600 text-white shadow-sm' : 'border-2 border-slate-200 bg-white text-slate-600 hover:bg-slate-100' }}">
                        {{ $l['label'] }}
                    </a>
                @else
                    <span class="px-4 py-2 rounded-xl text-sm font-semibold border-2 border-slate-100 bg-slate-50 text-slate-300 cursor-not-allowed"
                          title="{{ $l['message'] }}">{{ $l['label'] }}</span>
                @endif
            @endforeach
        </div>
    @endif

    @if (session('error'))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 flex-shrink-0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm font-medium px-4 py-3 rounded-xl">
            <p class="font-semibold mb-1">Please correct the following:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ═══════════════ MODE: initial ═══════════════ --}}
    @if ($mode === 'initial')

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
            <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-2">{{ $stage }} Eligibility Status</h2>
            <span class="inline-flex items-center px-3 py-1.5 rounded-full text-sm font-semibold ring-1 {{ $statusClass }}">
                {{ $stageStatusLabel }}
            </span>

            @if ($stageStatus === 'rejected')
                <p class="text-sm text-slate-500 mt-3">Some documents need correction. Resubmit the rejected documents.</p>
            @elseif ($stageStatus === 'requirements_approved')
                <p class="text-sm text-slate-500 mt-3">All required documents are approved. Waiting for the coordinator to formally accept you.</p>
            @else
                <p class="text-sm text-slate-500 mt-3">Submit all initial {{ $stage }} requirements below and wait for coordinator approval.</p>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-800">Initial Requirements</h2>
            </div>
            <div class="divide-y divide-slate-50">
                @forelse ($definitions as $definition)
                    @include('student.field-study.requirements.partials.row', $rowShared + [
                        'definition' => $definition,
                        'submission' => $submissions->get($definition->id),
                        'readOnly'   => $readOnly,
                    ])
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">No initial requirements are currently available.</p>
                @endforelse
            </div>
        </div>

    {{-- ═══════════════ MODE: select_school ═══════════════ --}}
    @elseif ($mode === 'select_school')

        <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm shadow-blue-50 p-6">
            <span class="inline-flex items-center px-3 py-1.5 rounded-full text-sm font-semibold ring-1 {{ $statusStyles['accepted'] }}">{{ $stageStatusLabel }}</span>
            <p class="text-base font-bold text-emerald-700 mt-3">Your requirements are approved.</p>
            <p class="text-sm text-slate-500 mt-1">Go to Select School and choose your preferred partner school for {{ $stage }}.</p>
            <a href="{{ route('student.deployment.select') }}"
               class="mt-4 inline-flex items-center px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150">
                Select Your Preferred School
            </a>
        </div>

    {{-- ═══════════════ MODE: awaiting_deployment ═══════════════ --}}
    @elseif ($mode === 'awaiting_deployment')

        <div class="bg-white rounded-2xl border border-blue-100 shadow-sm shadow-blue-50 p-6">
            <p class="text-base font-bold text-blue-700">Waiting for your coordinator to approve your deployment.</p>
            <p class="text-sm text-slate-500 mt-1">
                Your preferred school
                @if ($deployment?->partnerSchool)
                    (<span class="font-semibold text-slate-700">{{ $deployment->partnerSchool->school_name }}</span>)
                @endif
                was submitted. Your {{ $isFS ? 'Field Study 1 and Field Study 2' : 'Internship' }} requirements appear here once you are deployed.
            </p>
            <a href="{{ route('student.deployment.select') }}"
               class="mt-4 inline-flex items-center px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors duration-150">
                View or Change School
            </a>
        </div>

    {{-- ═══════════════ MODE: completed ═══════════════ --}}
    @elseif ($mode === 'completed')

        <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm shadow-blue-50 p-6">
            <p class="text-base font-bold text-emerald-700">Your {{ $stage }} is completed.</p>
            <p class="text-sm text-slate-500 mt-1">No further requirements are needed for this stage.</p>
        </div>

    {{-- ═══════════════ MODE: ongoing (Week → Whole week + Days) ═══════════════ --}}
    @elseif ($mode === 'ongoing')

        {{-- Period notices --}}
        @if ($periodState === 'closed')
            <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-sm font-semibold text-slate-600">
                {{ $period->label() }} submissions are closed. You can review your files, but they can no longer be changed.
                Ask your coordinator if you need to submit something late.
            </div>
        @elseif ($periodState === 'reopened')
            <div class="px-4 py-3 rounded-xl bg-violet-50 border border-violet-200 text-sm font-semibold text-violet-700">
                Your coordinator reopened {{ $period->label() }} submissions until {{ $period->reopened_until->format('F j, Y') }}.
            </div>
        @endif

        @if (empty($weeks))

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                @if ($periodState === 'not_set')
                    <p class="text-base font-bold text-slate-700">{{ $period->label() }} has not started.</p>
                    <p class="text-sm text-slate-500 mt-1">Your coordinator has not set the start date yet. Check back later.</p>
                @elseif ($periodState === 'upcoming')
                    <p class="text-base font-bold text-blue-700">{{ $period->label() }} opens on {{ $period->start_date->format('F j, Y') }}.</p>
                    <p class="text-sm text-slate-500 mt-1">Your requirements will appear here on that date.</p>
                @else
                    <p class="text-sm text-slate-400 italic">No ongoing requirements are scheduled yet.</p>
                @endif
            </div>

        @else

        <div x-data="{ week: {{ $defaultWeek }}, pick: false }" class="space-y-4">

            {{-- Week dropdown (custom, so each week can show its colored counts) --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="relative w-full sm:w-[30rem]" @click.outside="pick = false" @keydown.escape.window="pick = false">
                        <label class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Week</label>

                        <button type="button" @click="pick = !pick"
                                class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl border border-slate-200 bg-white text-left focus:ring-4 focus:ring-blue-100 focus:border-blue-500 outline-none transition-all">
                            <span class="min-w-0">
                                @foreach ($weeks as $w)
                                    @continue(! $w['unlocked'])
                                    <span x-show="week === {{ $w['number'] }}" x-cloak class="block">
                                        <span class="block text-sm font-semibold text-slate-700">
                                            Week {{ $w['number'] }} · {{ $w['start']->format('M d') }} – {{ $w['end']->format('M d') }}
                                        </span>
                                        <span class="block mt-1">
                                            @include('student.field-study.requirements.partials.counter', ['counts' => $w['counts']])
                                        </span>
                                    </span>
                                @endforeach
                            </span>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"
                                 class="w-4 h-4 text-slate-400 flex-shrink-0 transition-transform" :class="pick ? 'rotate-180' : ''"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>

                        <div x-show="pick" x-cloak
                             class="absolute z-20 mt-1 w-full max-h-96 overflow-auto rounded-xl border border-slate-200 bg-white shadow-lg divide-y divide-slate-50">
                            @foreach ($weeks as $w)
                                @if ($w['unlocked'])
                                    <button type="button" @click="week = {{ $w['number'] }}; pick = false"
                                            :class="week === {{ $w['number'] }} ? 'bg-blue-50' : 'hover:bg-slate-50'"
                                            class="w-full px-3 py-2.5 text-left transition-colors">
                                        <span class="block text-sm font-semibold text-slate-700">
                                            Week {{ $w['number'] }} · {{ $w['start']->format('M d') }} – {{ $w['end']->format('M d') }}
                                        </span>
                                        <span class="block mt-1">
                                            @include('student.field-study.requirements.partials.counter', ['counts' => $w['counts']])
                                        </span>
                                    </button>
                                @else
                                    <div class="w-full px-3 py-2.5 bg-slate-50 cursor-not-allowed">
                                        <span class="block text-sm font-semibold text-slate-400">
                                            Week {{ $w['number'] }} · {{ $w['start']->format('M d') }} – {{ $w['end']->format('M d') }}
                                        </span>
                                        <span class="block mt-1 text-[11px] font-semibold text-slate-400">Locked. Opens {{ $w['start']->format('M d') }}.</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    @if ($period && $period->isConfigured())
                        <p class="text-xs text-slate-400">
                            {{ $period->label() }}:
                            <span class="font-semibold text-slate-600">
                                {{ $period->start_date->format('M d, Y') }} – {{ $period->endDate()?->format('M d, Y') }}
                            </span>
                        </p>
                    @endif
                </div>
                <p class="mt-3 text-xs text-slate-400">
    <span class="font-semibold text-blue-600">Submitted</span> means your file is waiting for the coordinator.
    <span class="font-semibold text-emerald-600">Completed</span> means the coordinator approved it.
    A day or week is open only while it is happening. Future days stay locked until their date, and past days are locked too unless your coordinator reopens them or sends your file back.
</p>
            </div>

            {{-- Weeks (only unlocked weeks are rendered) --}}
            @foreach ($weeks as $w)
                @continue(! $w['unlocked'])

                <div x-show="week === {{ $w['number'] }}" x-cloak class="space-y-3">

                    {{-- Whole week: one file, any day --}}
                    @if ($w['whole'])
                        @php $wh = $w['whole']; @endphp
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
                             x-data="{ open: {{ $wh['counts']['completed'] < $wh['counts']['total'] ? 'true' : 'false' }} }">
                            <button type="button" @click="open = !open"
                                    class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                                <div>
                                    <p class="text-sm font-bold text-slate-800">Whole week</p>
                                    <p class="text-xs text-slate-400">{{ $w['start']->format('M d') }} – {{ $w['end']->format('M d, Y') }} &middot; submit once, on any day</p>
                                </div>
                                <div class="flex items-center gap-3">
                                    @include('student.field-study.requirements.partials.counter', ['counts' => $wh['counts']])
                                    {!! $chevron !!}
                                </div>
                            </button>

                            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                               @foreach ($wh['definitions'] as $definition)
    @php
        $wholeSub = $ongoingSubmissions->get("{$definition->id}|{$w['number']}|{$anyDay}");
    @endphp
    @include('student.field-study.requirements.partials.row', $rowShared + [
        'definition' => $definition,
        'submission' => $wholeSub,
        'week'       => $w['number'],
        'day'        => $anyDay,
        'readOnly'   => $readOnly || (! $wh['submittable'] && optional($wholeSub)->status !== 'rejected'),
    ])
@endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Days --}}
                    @foreach ($w['days'] as $d)
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
                             x-data="{ open: {{ $d['date']->isToday() ? 'true' : 'false' }} }">

                            @if (! $d['unlocked'])
                                <div class="flex items-center justify-between px-6 py-4 bg-slate-50">
                                    <div class="flex items-center gap-2 text-slate-400">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                        <span class="text-sm font-bold">{{ $d['label'] }}</span>
                                    </div>
                                    <span class="text-xs font-semibold text-slate-400">Opens {{ $d['date']->format('D, M d') }}</span>
                                </div>
                            @else
                                <button type="button" @click="open = !open"
                                        class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                                    <div>
                                        <p class="text-sm font-bold text-slate-800">{{ $d['label'] }}</p>
                                        <p class="text-xs text-slate-400">{{ $d['date']->format('M d, Y') }}</p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        @include('student.field-study.requirements.partials.counter', ['counts' => $d['counts']])
                                        {!! $chevron !!}
                                    </div>
                                </button>

                                <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                   @foreach ($d['definitions'] as $definition)
    @php
        $daySub = $ongoingSubmissions->get("{$definition->id}|{$w['number']}|{$d['key']}");
    @endphp
    @include('student.field-study.requirements.partials.row', $rowShared + [
        'definition' => $definition,
        'submission' => $daySub,
        'week'       => $w['number'],
        'day'        => $d['key'],
        'readOnly'   => $readOnly || (! $d['submittable'] && optional($daySub)->status !== 'rejected'),
    ])
@endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        @endif

    @endif

    {{-- ═══════════════ INITIAL REQUIREMENTS (after acceptance) ═══════════════ --}}
    {{-- A requirement added after the student was accepted or deployed must still be submittable. --}}
    @if (! in_array($mode, ['initial', 'completed'], true) && $initialDefinitions->isNotEmpty())
        @php
            $initialPending = $initialDefinitions->filter(
                fn ($d) => optional($submissions->get($d->id))->status !== 'approved'
            )->count();
        @endphp

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
             x-data="{ open: {{ $initialPending > 0 ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                    class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Initial Requirements</h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        {{ $initialPending > 0
                            ? $initialPending . ' still to submit or be approved'
                            : 'All approved' }}
                    </p>
                </div>
                {!! $chevron !!}
            </button>

            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                @foreach ($initialDefinitions as $definition)
                    @include('student.field-study.requirements.partials.row', $rowShared + [
                        'definition' => $definition,
                        'submission' => $submissions->get($definition->id),
                        'readOnly'   => $stageClosed,
                    ])
                @endforeach
            </div>
        </div>
    @endif

    {{-- ═══════════════ TERMINAL REQUIREMENTS ═══════════════ --}}
    @if ($mode === 'ongoing' && $terminalDefinitions->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden" x-data="{ open: true }">
            <button type="button" @click="open = !open"
                    class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Terminal Requirements</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Submitted once, between each requirement's opening date and deadline.</p>
                </div>
                {!! $chevron !!}
            </button>

            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                @foreach ($terminalDefinitions as $definition)
                    @include('student.field-study.requirements.partials.row', $rowShared + [
                        'definition' => $definition,
                        'submission' => $submissions->get($definition->id),
                        'readOnly'   => $stageClosed || $definition->terminalBlockReason() !== null,
                    ])
                @endforeach
            </div>
        </div>
    @endif

</main>

{{-- ── In-page file viewer ── --}}
<div x-data="{
        open: false,
        f: null,
        show(file) {
            this.f = file;
            this.open = true;
            this.$nextTick(() => window.renderFilePreview(this.$refs.box, file));
        },
        close() { this.open = false; }
     }"
     @open-file.window="show($event.detail)"
     @keydown.escape.window="close()"
     x-effect="document.body.classList.toggle('overflow-hidden', open)"
     x-show="open" x-cloak
     class="fixed inset-0 z-50 flex items-stretch sm:items-center justify-center bg-slate-900/60 sm:p-6">

    <div @click.outside="close()"
         class="flex flex-col w-full sm:max-w-4xl h-full sm:h-[85vh] bg-white sm:rounded-2xl overflow-hidden shadow-xl">

        <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-50 border-b border-slate-100">
            <div class="min-w-0">
                <p class="text-sm font-bold text-slate-800 truncate" x-text="f ? f.title : ''"></p>
                <p class="text-xs text-slate-400 truncate" x-text="f ? f.name : ''"></p>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <a :href="f ? f.downloadUrl : '#'"
                   class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">Download</a>
                <button type="button" @click="close()"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-semibold">Close</button>
            </div>
        </div>

        <div class="flex-1 overflow-auto bg-slate-100">
            <div x-ref="box" class="min-h-full"></div>
        </div>
    </div>
</div>

</body>
</html>