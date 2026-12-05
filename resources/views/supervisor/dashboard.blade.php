{{-- resources/views/supervisor/dashboard.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    <title>Supervisor Dashboard – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    // Cards that need the supervisor's action. Zero-value cards are hidden.
    $actionCards = [
        [
            'count' => $overdueObservations,
            'label' => 'Overdue visits',
            'hint'  => 'Scheduled date has passed. Complete or cancel them.',
            'url'   => route('supervisor.observations.index'),
            'color' => 'rose',
        ],
                [
            'count' => $pendingSurpriseVisits,
            'label' => 'Visit requests',
            'hint'  => 'The coordinator asked you to visit a partner school.',
            'url'   => route('supervisor.surprise-visits.index'),
            'color' => 'indigo',
        ],
        [
            'count' => $evaluationsToStart,
            'label' => 'Ready to evaluate',
            'hint'  => 'Final observation date has arrived. Click Evaluate.',
            'url'   => route('supervisor.evaluations.index'),
            'color' => 'amber',
        ],
        [
            'count' => $draftEvaluations,
            'label' => 'Drafts to confirm',
            'hint'  => 'Saved evaluations waiting for confirmation.',
            'url'   => route('supervisor.evaluations.index'),
            'color' => 'indigo',
        ],
        [
            'count' => $fieldStudyFormsToSubmit,
            'label' => 'Field Study forms to submit',
            'hint'  => 'Field Study 2 students without the school grading form.',
            'url'   => route('supervisor.field-study-forms.index'),
            'color' => 'blue',
        ],
        [
            'count' => $pendingInternshipPasses,
            'label' => 'Internship passes to give',
            'hint'  => 'The coordinator passed these students. Your pass is the final one.',
            'url'   => route('supervisor.internship-passing-requests.index'),
            'color' => 'rose',
],
    ];

    $colors = [
        'rose'   => ['bg' => 'bg-rose-50',   'text' => 'text-rose-700',   'dot' => 'bg-rose-500'],
        'amber'  => ['bg' => 'bg-amber-50',  'text' => 'text-amber-700',  'dot' => 'bg-amber-500'],
        'indigo' => ['bg' => 'bg-indigo-50', 'text' => 'text-indigo-700', 'dot' => 'bg-indigo-500'],
        'blue'   => ['bg' => 'bg-blue-50',   'text' => 'text-blue-700',   'dot' => 'bg-blue-500'],
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

{{-- ══ NAV ══ --}}
<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Page Header ── --}}
    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Portal Zone</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Supervisor Dashboard</h1>
        <p class="text-sm text-slate-400 mt-0.5">What needs your attention, and how your students are doing.</p>
    </div>

    {{-- ── Top stats ── --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">

        {{-- Assigned students (the only place this number appears) --}}
        <a href="{{ route('supervisor.students.index') }}"
           class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5
                  hover:shadow-md hover:shadow-blue-100/60 hover:-translate-y-0.5 transition-all duration-200">
            <p class="text-3xl font-extrabold text-slate-800">{{ $assignedTotal }}</p>
            <p class="text-xs font-semibold text-slate-400 mt-0.5">Assigned Students</p>
            <p class="text-[11px] text-slate-400 mt-2">
                {{ $fieldStudyCount }} Field Study &middot; {{ $internshipCount }} Internship
            </p>
        </a>

        {{-- Passed --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5">
            <p class="text-3xl font-extrabold text-emerald-600">{{ $passedCount }}</p>
            <p class="text-xs font-semibold text-slate-400 mt-0.5">Passed Evaluations</p>
            <p class="text-[11px] text-slate-400 mt-2">Confirmed, final grade 75 or higher</p>
        </div>

        {{-- Failed --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5">
            <p class="text-3xl font-extrabold text-rose-600">{{ $failedCount }}</p>
            <p class="text-xs font-semibold text-slate-400 mt-0.5">Failed Evaluations</p>
            <p class="text-[11px] text-slate-400 mt-2">Confirmed, final grade below 75</p>
        </div>

        {{-- Internship Passing Requests --}}
<a href="{{ route('supervisor.internship-passing-requests.index') }}"
   class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5
          hover:shadow-md hover:shadow-blue-100/60 hover:-translate-y-0.5 transition-all duration-200">
    <p class="text-3xl font-extrabold text-slate-800">{{ $pendingInternshipPasses }}</p>
    <p class="text-xs font-semibold text-slate-400 mt-0.5">Internship Passing Requests</p>
    <p class="text-[11px] text-slate-400 mt-2">Waiting for your final pass</p>
</a>
    </div>

    {{-- ── Needs action ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-base font-bold text-slate-800">Needs Your Action</h2>
            <p class="text-xs text-slate-400 mt-0.5">Only items that are waiting on you are shown.</p>
        </div>

        @if ($needsActionTotal > 0)
            <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach ($actionCards as $card)
                    @if ($card['count'] > 0)
                        @php $c = $colors[$card['color']]; @endphp
                        <a href="{{ $card['url'] }}"
                           class="rounded-xl border border-slate-100 p-4 hover:shadow-md hover:-translate-y-0.5 transition-all duration-200">
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $c['bg'] }} {{ $c['text'] }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $c['dot'] }}"></span>
                                {{ $card['count'] }}
                            </span>
                            <p class="mt-2 text-sm font-bold text-slate-800">{{ $card['label'] }}</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">{{ $card['hint'] }}</p>
                        </a>
                    @endif
                @endforeach
            </div>
        @else
            <div class="text-center py-10">
                <p class="text-sm font-semibold text-emerald-600">All caught up.</p>
                <p class="text-xs text-slate-400 mt-0.5">Nothing is waiting on you right now.</p>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- ── Upcoming observations ── --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-bold text-slate-800">Upcoming Observations</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Your next visits and final observations.</p>
                </div>
                <a href="{{ route('supervisor.observations.index') }}" class="text-xs font-bold text-blue-600 hover:underline">View all</a>
            </div>

            @forelse ($upcomingObservations as $obs)
                <a href="{{ $obs->is_internship ? route('supervisor.evaluations.index') : route('supervisor.observations.show', $obs) }}"
                   class="flex items-center justify-between gap-3 px-6 py-3.5 border-b border-slate-50 last:border-0 hover:bg-blue-50/40 transition-colors">
                    <div class="leading-tight">
                        <p class="text-sm font-semibold text-slate-800">{{ $obs->student?->full_name ?? 'Unknown Student' }}</p>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ $obs->observation_date->format('M d, Y') }}
                            @if ($obs->observation_time)
                                &middot; {{ \Carbon\Carbon::parse($obs->observation_time)->format('h:i A') }}
                            @endif
                        </p>
                    </div>
                    @if ($obs->is_internship)
                        <span class="px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-semibold whitespace-nowrap">Final Observation</span>
                    @elseif ($obs->program === 'Internship')
                        <span class="px-2.5 py-1 rounded-full bg-violet-50 text-violet-700 text-[11px] font-semibold whitespace-nowrap">Internship (Visit)</span>
                    @else
                        <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold whitespace-nowrap">Field Study (Visit)</span>
                    @endif
                </a>
            @empty
                <div class="text-center py-10">
                    <p class="text-slate-400 text-sm">No upcoming observations.</p>
                </div>
            @endforelse
        </div>

        {{-- ── Latest results ── --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
                <div>
                    <h2 class="text-base font-bold text-slate-800">Latest Results</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Confirmed evaluations with the final grade.</p>
                </div>
                <a href="{{ route('supervisor.evaluations.index') }}" class="text-xs font-bold text-blue-600 hover:underline">View all</a>
            </div>

            @forelse ($latestResults as $evaluation)
                <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                   class="flex items-center justify-between gap-3 px-6 py-3.5 border-b border-slate-50 last:border-0 hover:bg-blue-50/40 transition-colors">
                    <div class="leading-tight">
                        <p class="text-sm font-semibold text-slate-800">{{ $evaluation->student?->full_name ?? 'Unknown Student' }}</p>
                        <p class="text-xs text-slate-400 mt-0.5">
                            Final grade {{ number_format((float) $evaluation->final_grade, 2) }}
                            &middot; {{ $evaluation->confirmed_at->format('M d, Y') }}
                        </p>
                    </div>
                    @if ($evaluation->result === 'passed')
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Passed
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Failed
                        </span>
                    @endif
                </a>
            @empty
                <div class="text-center py-10">
                    <p class="text-slate-400 text-sm">No confirmed evaluations yet.</p>
                </div>
            @endforelse
        </div>

    </div>

    {{-- ── Visit history ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <div>
                <h2 class="text-base font-bold text-slate-800">Visit History</h2>
                <p class="text-xs text-slate-400 mt-0.5">Your latest completed visits.</p>
            </div>
            <a href="{{ route('supervisor.observations.history') }}" class="text-xs font-bold text-blue-600 hover:underline">View all</a>
        </div>

        @forelse ($recentVisits as $visit)
            <div class="px-6 py-3.5 border-b border-slate-50 last:border-0">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-slate-800">{{ $visit->student?->full_name ?? 'Unknown Student' }}</p>
                    <p class="text-xs text-slate-400 whitespace-nowrap">
                        {{ $visit->completed_at?->format('M d, Y') ?? '—' }}
                    </p>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">{{ $visit->note ?: 'No note added.' }}</p>
            </div>
        @empty
            <div class="text-center py-10">
                <p class="text-slate-400 text-sm">No completed visits yet.</p>
            </div>
        @endforelse
    </div>

</main>

</body>
</html>