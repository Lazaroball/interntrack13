{{-- resources/views/coordinator/requirements/review/show.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Review {{ $student->full_name }} – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }

        /* File viewer popup (does not depend on the Tailwind build) */
        .fv-overlay {
            position: fixed; inset: 0; z-index: 50;
            display: flex; align-items: stretch; justify-content: center;
            background: rgba(15, 23, 42, 0.6);
        }
        .fv-dialog {
            display: flex; flex-direction: column;
            width: 100%; height: 100%;
            background: #fff; overflow: hidden;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
        }
        .fv-body { flex: 1 1 auto; overflow: auto; background: #f1f5f9; min-height: 0; }

        @media (min-width: 640px) {
            .fv-overlay { align-items: center; padding: 1.5rem; }
            .fv-dialog { max-width: 56rem; height: 85vh; border-radius: 1rem; }
        }
    </style>
    @include('partials.file-viewer-script')
</head>

@php
    $stageStatusLabel = $stage === 'Internship'
        ? $student->internship_status_label
        : $student->field_study_status_label;

    $stageDone = $stageClosed;

    $statusBadge = [
        'open'     => ['Open',     'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'reopened' => ['Reopened', 'bg-violet-50 text-violet-700 ring-violet-200'],
        'upcoming' => ['Upcoming', 'bg-blue-50 text-blue-700 ring-blue-200'],
        'closed'   => ['Closed',   'bg-slate-100 text-slate-500 ring-slate-200'],
        'not_set'  => ['Not set',  'bg-amber-50 text-amber-700 ring-amber-200'],
    ];

    // Which ongoing dropdown opens first: the one just edited, else the one with files to review, else the latest open one.
    $firstWithReview = collect($sections)->first(fn ($s) => $s['needs_review'] > 0);
    $latestOpen      = collect($sections)->filter(fn ($s) => in_array($s['state'], ['open', 'reopened'], true))->last();
    $sectionOpenKey  = $openSection ?: ($firstWithReview['key'] ?? ($latestOpen['key'] ?? null));

    // Open while reviewing, or when a required document is still not approved (e.g. one added after deployment).
    $initialOpen = $flow === 'review' || ! $initialRequiredApproved;

    // Add requirement: only before acceptance, or once the student is deployed.
    $canAddRequirement = in_array($flow, ['review', 'deployed'], true) && ! $stageDone;
    $addPaused         = in_array($flow, ['selecting_school', 'school_selected'], true);

    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-slate-400 transition-transform flex-shrink-0" :class="open ? \'rotate-180\' : \'\'"><polyline points="6 9 12 15 18 9"/></svg>';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Header ── --}}
    <div class="flex items-center justify-between">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $student->full_name }}</h1>
            <p class="text-sm text-slate-400 mt-0.5">
                {{ $student->student_number ?? '—' }} &middot; {{ $student->program ?? '—' }}
                @if ($student->year_level) &middot; Year {{ $student->year_level }} @endif
                @if ($student->block) &middot; Block {{ $student->block }} @endif
            </p>
        </div>
        <a href="{{ route('coordinator.requirements.review.index', ['stage' => $stage, 'program' => $student->program, 'block' => $student->block]) }}"
           class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">
            Back to List
        </a>
    </div>

    {{-- ── Stage switcher ── --}}
    <div class="flex items-center gap-2">
        <a href="{{ route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Field Study']) }}"
           class="px-4 py-1.5 rounded-full text-xs font-semibold transition-colors duration-150
                  {{ $stage === 'Field Study' ? 'bg-blue-600 text-white' : 'border-2 border-slate-200 hover:bg-slate-100 text-slate-600' }}">
            Field Study
        </a>

        @if ($internshipLocked)
            <span class="px-4 py-1.5 rounded-full text-xs font-semibold border-2 border-slate-100 text-slate-300 cursor-not-allowed">
                Internship
            </span>
        @else
            <a href="{{ route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Internship']) }}"
               class="px-4 py-1.5 rounded-full text-xs font-semibold transition-colors duration-150
                      {{ $stage === 'Internship' ? 'bg-blue-600 text-white' : 'border-2 border-slate-200 hover:bg-slate-100 text-slate-600' }}">
                Internship
            </a>
        @endif
    </div>

    @if (session('success'))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm font-medium px-4 py-3 rounded-xl">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ══════════════ STATUS CARD ══════════════ --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
        <div class="flex items-center justify-between flex-wrap gap-4">
            <div>
                <p class="text-xs font-semibold text-slate-500 mb-1">Current {{ $stage }} Status</p>
                <p class="text-lg font-extrabold text-slate-800">{{ $stageStatusLabel }}</p>
                @if ($needsReviewCount > 0)
                    <p class="text-xs font-semibold text-blue-600 mt-1">
                        {{ $needsReviewCount }} document{{ $needsReviewCount === 1 ? '' : 's' }} waiting for your review
                    </p>
                @endif
            </div>

            <div class="flex items-center gap-3 flex-wrap">
                {{-- Accept (the only action: use "Request Resubmission" on a document to send work back) --}}
                @if (! $accepted && ! $stageDone)
                    <form method="POST"
                          action="{{ $stage === 'Internship'
                                ? route('coordinator.requirements.review.accept-internship', $student)
                                : route('coordinator.requirements.review.accept', $student) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                                @disabled(! $initialRequiredApproved)
                                class="px-4 py-2 rounded-xl text-sm font-semibold transition-colors duration-150
                                       {{ $initialRequiredApproved
                                            ? 'bg-emerald-600 hover:bg-emerald-700 text-white'
                                            : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                            Accept for {{ $stage }}
                        </button>
                    </form>
                @endif

                {{-- Student picked a school: go to Deployment --}}
                @if ($flow === 'school_selected' && $deployment)
                    <a href="{{ route('coordinator.deployments.edit', $deployment) }}"
                       class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                        Deployment
                    </a>
                @endif

                {{-- Cancel the deployment: the student goes back to the requirements and must be accepted again --}}
                @if ($deployment && ! $stageDone)
                    <form method="POST" action="{{ route('coordinator.deployments.cancel', $deployment) }}"
                         onsubmit="return confirm('Cancel this deployment? The student will go back to choosing a school. Approved requirements stay approved.');">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="from" value="review">
                        <button type="submit"
                                class="px-4 py-2 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-sm font-semibold transition-colors duration-150">
                            Cancel Deployment
                        </button>
                    </form>
                @endif
            </div>
        </div>

        {{-- Flow message --}}
        @if ($flow === 'review')
            @if (! $initialRequiredApproved)
                <p class="mt-3 text-xs font-semibold text-amber-600">
                    All required initial documents must be approved first.
                </p>
            @else
                <p class="mt-3 text-xs font-semibold text-emerald-600">
                    All required initial documents are approved. You can accept this student.
                </p>
            @endif

        @elseif ($flow === 'selecting_school')
            <div class="mt-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-sm">
                <p class="font-bold text-emerald-700">Accepted for {{ $stage }}.</p>
                <p class="text-emerald-700/80 mt-0.5">The student is selecting a school.</p>
            </div>

        @elseif ($flow === 'school_selected')
            <div class="mt-4 px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-sm">
                <p class="font-bold text-blue-700">The student selected a school.</p>
                <p class="text-blue-700/80 mt-0.5">
                    @if ($deployment?->partnerSchool)
                        <span class="font-semibold">{{ $deployment->partnerSchool->school_name }}</span> &middot;
                    @endif
                    Go to Deployment to deploy the student.
                </p>
            </div>

        @elseif ($flow === 'deployed')
            <div class="mt-4 px-4 py-3 rounded-xl {{ $stageDone ? 'bg-slate-50 border-slate-200' : 'bg-emerald-50 border-emerald-200' }} border text-sm">
                <p class="font-bold {{ $stageDone ? 'text-slate-600' : 'text-emerald-700' }}">
                    {{ $stageDone ? $stage . ' completed.' : 'Student deployed.' }}
                </p>
                @if ($deployment)
                    <p class="{{ $stageDone ? 'text-slate-500' : 'text-emerald-700/80' }} mt-0.5">
                        @if ($deployment->partnerSchool)
                            {{ $deployment->partnerSchool->school_name }}
                        @endif
                        @if ($deployment->deployment_date)
                            &middot; Deployed {{ $deployment->deployment_date->format('M d, Y') }}
                        @endif
                        &middot; School year {{ $schoolYear }}
                    </p>
                @endif
            </div>
        @endif
    </div>

    {{-- ══════════════ INITIAL REQUIREMENTS (dropdown) ══════════════ --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
         x-data="{ open: {{ $initialOpen ? 'true' : 'false' }}, adding: false, scope: 'student' }">

        <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
            <div>
                <h2 class="text-sm font-bold text-slate-800">{{ $stage }} Initial Requirements</h2>
                <p class="text-xs text-slate-400 mt-0.5">
                    {{ $definitions->filter(fn ($d) => $d->is_required && optional($submissions->get($d->id))->status === 'approved')->count() }}
                    of {{ $definitions->where('is_required', true)->count() }} required approved
                </p>
            </div>
            {!! $chevron !!}
        </button>

        <div x-show="open" x-cloak class="border-t border-slate-100">
            <div class="divide-y divide-slate-50">
                @forelse ($definitions as $definition)
                    @include('coordinator.requirements.review.partials.submission-row', [
                        'definition' => $definition,
                        'submission' => $submissions->get($definition->id),
                        'week'       => null,
                        'day'        => null,
                    ])
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">No initial {{ $stage }} requirements have been configured yet.</p>
                @endforelse
            </div>

            {{-- Add a requirement: only before acceptance, or after the student is deployed --}}
            @if ($canAddRequirement)
                <div class="px-6 py-4 bg-slate-50/60 border-t border-slate-100">
                    <button type="button" x-show="!adding" @click="adding = true"
                            class="text-xs font-semibold text-blue-600 hover:underline">
                        + Add a requirement
                    </button>

                    <form method="POST" action="{{ route('coordinator.requirements.review.store-requirement', $student) }}"
                          x-show="adding" x-cloak class="space-y-3">
                        @csrf
                        <input type="hidden" name="stage" value="{{ $stage }}">

                        <p class="text-sm font-bold text-slate-800">Add an initial requirement</p>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Requirement name</label>
                            <input type="text" name="name" required maxlength="255"
                                   class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Instructions (optional)</label>
                            <textarea name="description" rows="2" maxlength="2000"
                                      class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none"></textarea>
                        </div>

                        <div class="flex flex-wrap items-center gap-5">
                            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                <input type="radio" name="scope" value="student" x-model="scope" class="text-blue-600">
                                This student only
                            </label>
                            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                <input type="radio" name="scope" value="everyone" x-model="scope" class="text-blue-600">
                                Everyone
                            </label>

                            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 ml-auto">
                                <input type="hidden" name="is_required" value="0">
                                <input type="checkbox" name="is_required" value="1" checked class="w-4 h-4 text-blue-600 rounded">
                                Required
                            </label>
                        </div>

                        <p x-show="scope === 'everyone'" x-cloak class="text-xs font-semibold text-amber-600">
                            Every student will see this requirement. Accepted students who have not been placed yet go back to Pending Review. Students who are already complete will show it as still to do.
                        </p>

                        <div class="flex items-center gap-2">
                            <button type="submit"
                                    class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">
                                Add Requirement
                            </button>
                            <button type="button" @click="adding = false"
                                    class="px-4 py-2 rounded-xl text-slate-500 hover:text-slate-800 text-sm font-semibold">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            @elseif ($addPaused)
                <div class="px-6 py-3 bg-slate-50/60 border-t border-slate-100">
                    <p class="text-xs text-slate-400">
                        Adding requirements is paused while the student is choosing a school or waiting for deployment.
                    </p>
                </div>
            @endif
        </div>
    </div>

    {{-- ══════════════ ONGOING (only after the student is deployed) ══════════════ --}}
    @if ($flow === 'deployed')
        @foreach ($sections as $section)
            @php
                $period = $section['period'];
                [$badgeLabel, $badgeClass] = $statusBadge[$section['state']] ?? $statusBadge['not_set'];

                $weeksList = collect($section['weeks']);

                $firstReviewWeek = $weeksList->first(fn ($w) => $w['review'] > 0);
                $latestOpenWeek  = $weeksList->where('opened', true)->last();
                $defaultWeek     = $firstReviewWeek['number'] ?? ($latestOpenWeek['number'] ?? ($weeksList->first()['number'] ?? 0));
            @endphp

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
                 x-data="{ open: {{ $sectionOpenKey === $section['key'] ? 'true' : 'false' }}, week: {{ (int) $defaultWeek }} }">

                <button type="button" @click="open = !open"
                        class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-bold text-slate-800">{{ $section['label'] }} Ongoing Requirements</h2>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $badgeClass }}">{{ $badgeLabel }}</span>
                            @if ($section['needs_review'] > 0)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-100 text-blue-700">
                                    {{ $section['needs_review'] }} to review
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5">
                            @if ($period->isConfigured())
                                {{ $period->start_date->format('M d, Y') }} – {{ $period->endDate()?->format('M d, Y') }}
                                &middot;
                            @endif
                            {{ $section['approved'] }} of {{ $section['submitted'] }} submitted file{{ $section['submitted'] === 1 ? '' : 's' }} approved
                        </p>
                    </div>
                    {!! $chevron !!}
                </button>

                <div x-show="open" x-cloak class="border-t border-slate-100">

                    @if (! $period->isConfigured())
                        <p class="p-6 text-sm text-slate-500">
                            The start date for {{ $section['label'] }} has not been set yet, so students cannot see it.
                            <a href="{{ route('coordinator.requirements.definitions.index', ['school_year' => $schoolYear]) }}"
                               class="font-semibold text-blue-600 hover:underline">Set the dates</a>.
                        </p>

                    @elseif ($weeksList->isEmpty())
                        <p class="p-6 text-sm text-slate-400 italic">
                            @if ($section['definitions']->isEmpty())
                                No ongoing requirements are set up for {{ $section['label'] }} yet.
                            @else
                                Nothing is scheduled inside the {{ $section['label'] }} dates.
                            @endif
                        </p>

                    @else
                        {{-- Week dropdown --}}
                        <div class="px-6 py-4 border-b border-slate-100">
                            <label class="mb-1 block text-[10px] font-bold uppercase tracking-wider text-slate-400">Week</label>
                            <select x-model.number="week"
                                    class="w-full sm:w-96 px-3 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-700 bg-white focus:ring-4 focus:ring-blue-100 focus:border-blue-500 outline-none transition-all">
                                @foreach ($weeksList as $week)
                                    <option value="{{ $week['number'] }}">
                                        Week {{ $week['number'] }}@if ($week['start']) · {{ $week['start']->format('M d') }} – {{ $week['end']->format('M d') }}@endif · {{ $week['done'] }}/{{ $week['total'] }} done{{ $week['review'] > 0 ? ' · to review' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        @foreach ($weeksList as $week)
                            <div x-show="week === {{ $week['number'] }}" x-cloak class="divide-y divide-slate-100">

                                {{-- Whole week (per_week requirements) --}}
                                @if (! empty($week['whole']))
                                    @php $ws = $week['whole_stats']; @endphp
                                    <div x-data="{ open: {{ $ws['review'] > 0 ? 'true' : 'false' }} }">
                                        <button type="button" @click="open = !open"
                                                class="w-full flex items-center justify-between gap-3 px-6 py-3 bg-slate-50/70 hover:bg-slate-100 transition-colors text-left">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Whole week</p>
                                                <span class="text-[10px] font-semibold text-slate-400">one file, any day</span>
                                                @if ($ws['review'] > 0)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">{{ $ws['review'] }} to review</span>
                                                @endif
                                            </div>
                                            <div class="flex items-center gap-3">
                                                <span class="text-xs font-semibold {{ $ws['total'] > 0 && $ws['done'] === $ws['total'] ? 'text-emerald-600' : 'text-slate-400' }}">
                                                    {{ $ws['done'] }} / {{ $ws['total'] }} done
                                                </span>
                                                {!! $chevron !!}
                                            </div>
                                        </button>

                                        <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                            @foreach ($week['whole'] as $row)
                                                @include('coordinator.requirements.review.partials.submission-row', [
                                                    'definition' => $row['definition'],
                                                    'submission' => $row['submission'],
                                                    'week'       => $week['number'],
                                                    'day'        => \App\Models\RequirementSchedule::ANY_DAY,
                                                ])
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- Days (per_day requirements) --}}
                                @foreach ($week['days'] as $day)
                                    @php $ds = $day['stats']; @endphp
                                    <div x-data="{ open: {{ $ds['review'] > 0 ? 'true' : 'false' }} }">
                                        <button type="button" @click="open = !open"
                                                class="w-full flex items-center justify-between gap-3 px-6 py-3 bg-slate-50/70 hover:bg-slate-100 transition-colors text-left">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">
                                                    {{ $day['label'] }}
                                                    @if ($day['date'])
                                                        <span class="normal-case font-semibold text-slate-300">&middot; {{ $day['date']->format('M d, Y') }}</span>
                                                    @endif
                                                </p>
                                                @unless ($day['opened'])
                                                    <span class="text-[10px] font-semibold text-slate-400">Not open yet</span>
                                                @endunless
                                                @if ($ds['review'] > 0)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">{{ $ds['review'] }} to review</span>
                                                @endif
                                            </div>
                                            <div class="flex items-center gap-3">
                                                <span class="text-xs font-semibold {{ $ds['total'] > 0 && $ds['done'] === $ds['total'] ? 'text-emerald-600' : 'text-slate-400' }}">
                                                    {{ $ds['done'] }} / {{ $ds['total'] }} done
                                                </span>
                                                {!! $chevron !!}
                                            </div>
                                        </button>

                                        <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                                            @foreach ($day['rows'] as $row)
                                                @include('coordinator.requirements.review.partials.submission-row', [
                                                    'definition' => $row['definition'],
                                                    'submission' => $row['submission'],
                                                    'week'       => $week['number'],
                                                    'day'        => $day['key'],
                                                ])
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    @endif

                    {{-- Add an ongoing requirement for this student only --}}
                    @unless ($stageDone)
                        @include('coordinator.requirements.review.partials.add-ongoing-form', [
                            'student' => $student,
                            'stage'   => $stage,
                            'section' => $section,
                        ])
                    @endunless
                </div>
            </div>
        @endforeach

        {{-- Terminal requirements --}}
        @php $terminalReview = $terminalSubmissions->whereIn('status', \App\Models\Requirement::NEEDS_REVIEW)->count(); @endphp
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
             x-data="{ open: {{ $terminalReview > 0 ? 'true' : 'false' }} }">
            <button type="button" @click="open = !open"
                    class="w-full flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 hover:bg-slate-100 transition-colors text-left">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-sm font-bold text-slate-800">{{ $stage }} Terminal Requirements</h2>
                        @if ($terminalReview > 0)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-100 text-blue-700">{{ $terminalReview }} to review</span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-400 mt-0.5">
                        {{ $terminalSubmissions->where('status', 'approved')->count() }} of {{ $terminalDefinitions->count() }} approved
                    </p>
                </div>
                {!! $chevron !!}
            </button>

            <div x-show="open" x-cloak class="divide-y divide-slate-50 border-t border-slate-100">
                @forelse ($terminalDefinitions as $definition)
                    @include('coordinator.requirements.review.partials.submission-row', [
                        'definition' => $definition,
                        'submission' => $terminalSubmissions->get($definition->id),
                        'week'       => null,
                        'day'        => null,
                    ])
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">No terminal {{ $stage }} requirements have been configured yet.</p>
                @endforelse
            </div>
        </div>
    @endif

</main>

{{-- ── In-page file viewer popup ── --}}
<div x-data="{
        open: false,
        f: null,
        notes: '',
        show(file) {
            this.f = file;
            this.notes = '';
            this.open = true;
            this.$nextTick(() => window.renderFilePreview(this.$refs.box, file));
        },
        close() { this.open = false; }
     }"
     @open-file.window="show($event.detail)"
     @keydown.escape.window="close()"
     x-effect="document.body.classList.toggle('overflow-hidden', open)"
     x-show="open" x-cloak
     @click.self="close()"
     class="fv-overlay">

    <div class="fv-dialog">

        <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-50 border-b border-slate-100">
            <div class="min-w-0">
                <p class="text-sm font-bold text-slate-800 truncate" x-text="f ? f.title : ''"></p>
                <p class="text-xs text-slate-400 truncate" x-text="f ? f.name : ''"></p>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <a :href="f ? f.downloadUrl : '#'"
                   class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">
                    Download
                </a>
                <button type="button" @click="close()"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 text-white text-xs font-semibold">
                    Close
                </button>
            </div>
        </div>

        <div class="fv-body">
            <div x-ref="box" class="min-h-full"></div>
        </div>

        {{-- Approve / Request Resubmission --}}
        <form x-show="f && f.canReview" x-cloak method="POST" :action="f ? f.updateUrl : '#'"
              class="p-4 border-t border-slate-100 bg-white space-y-3">
            @csrf
            @method('PATCH')

            <textarea name="remarks" x-model="notes" rows="2" maxlength="1000"
                      placeholder="Notes for the student"
                      class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-700 placeholder-slate-400
                             focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none"></textarea>

            <div class="flex items-center gap-2 flex-wrap">
                <button type="submit" name="status" value="approved"
                        class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors duration-150">
                    Approve
                </button>
                <button type="submit" name="status" value="rejected"
                        class="px-4 py-2 rounded-lg border-2 border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold transition-colors duration-150">
                    Request Resubmission
                </button>
            </div>
        </form>
    </div>
</div>

</body>
</html>