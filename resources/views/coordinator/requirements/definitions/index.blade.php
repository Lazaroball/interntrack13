{{-- resources/views/coordinator/requirements/definitions/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Requirement Definitions – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $stateMeta = [
        'open'     => ['Open',     'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'reopened' => ['Reopened', 'bg-violet-50 text-violet-700 ring-violet-200'],
        'upcoming' => ['Upcoming', 'bg-blue-50 text-blue-700 ring-blue-200'],
        'closed'   => ['Closed',   'bg-slate-100 text-slate-500 ring-slate-200'],
        'not_set'  => ['Not set',  'bg-amber-50 text-amber-700 ring-amber-200'],
    ];

    $periodHelp = [
        'field_study_1' => 'Defaults to September 1. Change it any time.',
        'field_study_2' => 'Students see Field Study 2 only after this date is set and reached.',
        'internship'    => 'Students see Internship only after this date is set and reached.',
    ];

    // Stage Dates opens by itself when saving the dates failed.
    $periodErrors = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'periods'));

    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-slate-400 transition-transform flex-shrink-0" :class="open ? \'rotate-180\' : \'\'"><polyline points="6 9 12 15 18 9"/></svg>';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <nav class="flex items-center gap-1.5 text-xs text-slate-400">
        <a href="{{ route('coordinator.dashboard') }}" class="hover:text-blue-600 font-medium">Dashboard</a>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="9 18 15 12 9 6"/></svg>
        <span class="text-slate-500 font-medium">Requirement Definitions</span>
    </nav>

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Requirement Definitions</h1>
            <p class="text-sm text-slate-400 mt-0.5">Set the stage dates and manage the checklist shown to students.</p>
            <p class="text-xs text-slate-400 mt-1">
                Current semester: <span class="font-semibold text-slate-600">{{ $termStage }}</span>@if ($termStartedAt), started {{ $termStartedAt->format('M d, Y') }}@endif.
                Initial and Terminal requirements lock once a student uploads a file this semester.
            </p>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('coordinator.requirements.review.index') }}"
               class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors duration-150">
                Review Submissions
            </a>
            <a href="{{ route('coordinator.requirements.definitions.create') }}"
               class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150">
                + Add Requirement
            </a>
        </div>
    </div>

    @foreach (\App\Models\TermWindow::flagsFor($schoolYear, $periods) as $flag)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 text-sm font-semibold">{{ $flag }}</div>
    @endforeach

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

    {{-- ══════════════ STAGE DATES (dropdown) ══════════════ --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
         x-data="{ open: {{ $periodErrors ? 'true' : 'false' }} }">

        <div class="px-6 py-4 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
            <button type="button" @click="open = !open"
                    class="flex-1 min-w-[14rem] flex items-center justify-between gap-3 text-left">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Stage Dates</h2>
                    <p class="text-xs text-slate-400 mt-0.5">One set of dates per school year, the same for every student in the batch. The number of weeks follows these dates.</p>
                </div>
                {!! $chevron !!}
            </button>

            <form method="GET" action="{{ route('coordinator.requirements.definitions.index') }}" class="flex items-center gap-2">
                <label for="school_year" class="text-[10px] font-bold uppercase tracking-wider text-slate-400">School year</label>
                <select id="school_year" name="school_year" onchange="this.form.requestSubmit();"
                        class="px-3 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                    @foreach ($schoolYears as $year)
                        <option value="{{ $year }}" @selected($year === $schoolYear)>{{ $year }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <form x-show="open" x-cloak method="POST" action="{{ route('coordinator.requirements.periods.update') }}"
              class="p-6 space-y-5 border-t border-slate-100">
            @csrf
            @method('PUT')
            <input type="hidden" name="school_year" value="{{ $schoolYear }}">

            @foreach ($periods as $key => $period)
                @php $adminWindow = \App\Models\TermWindow::forStageKey($schoolYear, $key); @endphp
                @php
                    [$stateLabel, $stateClass] = $stateMeta[$period->state()] ?? $stateMeta['not_set'];
                    $endHint   = $period->endDate()?->format('M d, Y');
                    $weekCount = $period->lastWeek();
                @endphp

                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start {{ ! $loop->first ? 'pt-5 border-t border-slate-100' : '' }}">
                    <div class="md:col-span-3">
                        <p class="text-sm font-bold text-slate-800">{{ $period->label() }}</p>
                        <span class="inline-flex items-center mt-1 px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $stateClass }}">{{ $stateLabel }}</span>
                        <p class="text-[11px] text-slate-400 mt-1.5">{{ $periodHelp[$key] }}</p>
                    </div>

                    <div class="md:col-span-4">
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Start date</label>
                        <input type="date" name="periods[{{ $key }}][start_date]" min="{{ $adminWindow?->start_date?->format('Y-m-d') }}" max="{{ $adminWindow?->end_date?->format('Y-m-d') }}"
                               value="{{ old("periods.{$key}.start_date", $period->start_date?->format('Y-m-d')) }}"
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                        @if ($period->isDefaultDate())
                            <p class="text-[11px] text-amber-600 font-semibold mt-1">Default date. Save to keep it or change it first.</p>
                        @endif
                    </div>

                    <div class="md:col-span-5">
                        <label class="block text-xs font-semibold text-slate-500 mb-1">End date</label>
                        <input type="date" name="periods[{{ $key }}][end_date]" min="{{ $adminWindow?->start_date?->format('Y-m-d') }}" max="{{ $adminWindow?->end_date?->format('Y-m-d') }}"
                               value="{{ old("periods.{$key}.end_date", $period->end_date?->format('Y-m-d')) }}"
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">
                            @if ($period->end_date)
                                Submissions close after this date.
                                @if ($weekCount)
                                    Covers {{ $weekCount }} week{{ $weekCount === 1 ? '' : 's' }} (Week 1 to Week {{ $weekCount }}).
                                @endif
                            @elseif ($endHint)
                                No end date set: closes {{ $endHint }} ({{ \App\Models\RequirementSchedule::DEFAULT_WEEKS }} weeks after the start). Set an end date to use your real calendar.
                            @else
                                Set a start date first. The weeks follow the start and end dates.
                            @endif
                        </p>
                    </div>
                </div>
            @endforeach

            <div class="flex items-center justify-between gap-3 pt-2">
                <p class="text-[11px] text-slate-400">Clear a start date and save to remove it. Field Study 1 then goes back to September 1.</p>
                <button type="submit"
                        class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150">
                    Save Dates
                </button>
            </div>
        </form>
    </div>

    @if ($studentExtraCount > 0)
        <p class="text-xs text-slate-400">
            {{ $studentExtraCount }} extra requirement{{ $studentExtraCount === 1 ? '' : 's' }} added for single students are not listed here. They appear on that student's review page.
        </p>
    @endif

    {{-- ══════════════ GROUPED DEFINITIONS (one dropdown each) ══════════════ --}}
    @foreach ($groups as $group)
        @php
            $period = $group['period'];
            $state  = $period?->state();

            $attention = count($group['notes'])
                + $group['definitions']->filter(fn ($d) => ! empty($warnings[$d->id] ?? []))->count();
        @endphp

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
             x-data="{ open: false }">

            <div class="px-6 py-4 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                <button type="button" @click="open = !open"
                        class="flex-1 min-w-[14rem] flex items-center justify-between gap-3 text-left">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-bold text-slate-800">{{ $group['label'] }}</h2>
                            @if ($period)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $stateMeta[$state][1] ?? '' }}">
                                    {{ $stateMeta[$state][0] ?? '' }}
                                </span>
                            @endif
                            @if ($group['locked'])
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-800 text-white">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    Locked
                                </span>
                            @endif
                            @if ($attention > 0)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 ring-1 ring-amber-200">
                                    {{ $attention }} to check
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5">
                            @if ($period && $period->isConfigured())
                                {{ $period->start_date->format('M d, Y') }} – {{ $period->endDate()?->format('M d, Y') }}
                                &middot; {{ $period->lastWeek() }} week{{ $period->lastWeek() === 1 ? '' : 's' }}
                                @if ($state === 'reopened')
                                    &middot; open until {{ $period->reopened_until->format('M d, Y') }}
                                @endif
                           @elseif ($period)
                                Start date not set
                            @elseif (($group['kind'] ?? null) === 'terminal')
                                Each requirement has its own dates
                            @else
                                Submitted once, before the student is accepted
                            @endif
                            &middot; {{ $group['definitions']->count() }} requirement{{ $group['definitions']->count() === 1 ? '' : 's' }}
                        </p>
                    </div>
                    {!! $chevron !!}
                </button>

                {{-- Reopen a closed stage for everyone, or end the reopening --}}
                @if ($period && in_array($state, ['closed', 'reopened'], true))
                    <div class="flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('coordinator.requirements.periods.reopen') }}" class="flex items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="school_year" value="{{ $schoolYear }}">
                            <input type="hidden" name="stage_key" value="{{ $period->stage_key }}">
                            <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Open until</label>
                            <input type="date" name="reopened_until" required min="{{ now()->format('Y-m-d') }}"
                                   value="{{ $period->reopened_until?->format('Y-m-d') }}"
                                   class="px-3 py-1.5 rounded-lg border-2 border-slate-200 text-xs focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                            <button type="submit"
                                    class="px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-xs font-semibold">
                                {{ $state === 'reopened' ? 'Change' : 'Reopen' }}
                            </button>
                        </form>

                        @if ($state === 'reopened')
                            <form method="POST" action="{{ route('coordinator.requirements.periods.close') }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="school_year" value="{{ $schoolYear }}">
                                <input type="hidden" name="stage_key" value="{{ $period->stage_key }}">
                                <button type="submit"
                                        class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">
                                    Close now
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>

            <div x-show="open" x-cloak class="border-t border-slate-100">
                @if ($group['locked'])
                    <div class="px-6 py-3 bg-slate-50 border-b border-slate-100">
                        <p class="text-[11px] font-semibold text-slate-600">
                            Locked: a student already uploaded a file for this section this semester, so requirements here can no longer be added, edited, deleted or turned off.
                            They open again when the admin starts the next semester.
                        </p>
                    </div>
                @endif
                @if (count($group['notes']))
                    <div class="px-6 py-3 bg-amber-50/50 border-b border-amber-100 space-y-1">
                        @foreach ($group['notes'] as $note)
                            <p class="text-[11px] font-semibold text-amber-700">{{ $note }}</p>
                        @endforeach
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-white border-b border-slate-100">
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Name</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Schedule</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Semester</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Required</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Active</th>
                                <th class="text-right px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @forelse ($group['definitions'] as $definition)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-slate-800">
                                        {{ $definition->name }}
                                        @if ($definition->gender)
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 ring-1 ring-sky-200 text-[10px] font-bold uppercase tracking-wide">{{ $definition->gender_label }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        {{ $definition->schedule_summary }}@if ($definition->is_terminal)
    @php $ts = $definition->state(); @endphp
    <div class="mt-1 flex flex-wrap items-center gap-2">
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $stateMeta[$ts][1] }}">{{ $stateMeta[$ts][0] }}</span>
        @if ($ts === 'reopened')
            <span class="text-[11px] text-slate-400">open until {{ $definition->reopened_until->format('M d, Y') }}</span>
        @endif
    </div>

    @if (in_array($ts, ['closed', 'reopened'], true))
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('coordinator.requirements.definitions.reopen', $definition) }}" class="flex items-center gap-2">
                @csrf
                @method('PATCH')
                <input type="date" name="reopened_until" required min="{{ now()->format('Y-m-d') }}"
                       value="{{ $definition->reopened_until?->format('Y-m-d') }}"
                       class="px-2 py-1 rounded-lg border-2 border-slate-200 text-xs focus:ring-2 focus:ring-blue-300 outline-none">
                <button type="submit" class="px-3 py-1 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-xs font-semibold">
                    {{ $ts === 'reopened' ? 'Change' : 'Reopen' }}
                </button>
            </form>
            @if ($ts === 'reopened')
                <form method="POST" action="{{ route('coordinator.requirements.definitions.close', $definition) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="px-3 py-1 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">Close now</button>
                </form>
            @endif
        </div>
    @endif
@endif
                                        @if ($definition->is_ongoing && $definition->is_per_week)
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 ring-1 ring-blue-200 text-[10px] font-bold uppercase tracking-wide">Whole week</span>
                                        @endif
                                        @foreach ($warnings[$definition->id] ?? [] as $warning)
                                            <p class="mt-1 text-[11px] font-semibold text-amber-600">{{ $warning }}</p>
                                        @endforeach
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">{{ $definition->semester }}</td>
                                    <td class="px-4 py-3">
                                        @if ($definition->is_required)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-600 ring-1 ring-red-200">Required</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-500 ring-1 ring-slate-200">Optional</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($group['locked'])
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1
                                                         {{ $definition->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-100 text-slate-500 ring-slate-200' }}">
                                                {{ $definition->is_active ? 'Active' : 'Inactive' }}
                                            </span>
                                        @else
                                        <form method="POST" action="{{ route('coordinator.requirements.definitions.toggle-active', $definition) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 transition-colors
                                                           {{ $definition->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-500 ring-slate-200 hover:bg-slate-200' }}">
                                                {{ $definition->is_active ? 'Active' : 'Inactive' }}
                                            </button>
                                        </form>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        @if ($group['locked'])
                                            <span class="text-[11px] font-semibold text-slate-400">Locked</span>
                                        @else
                                        <a href="{{ route('coordinator.requirements.definitions.edit', $definition) }}"
                                           class="text-blue-600 hover:text-blue-700 font-semibold text-xs mr-3">Edit</a>
                                        <form method="POST" action="{{ route('coordinator.requirements.definitions.destroy', $definition) }}"
                                              class="inline"
                                              onsubmit="return confirm('Delete this requirement definition? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-500 hover:text-red-600 font-semibold text-xs">Delete</button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-6 text-center text-sm text-slate-400 italic">No requirements in this group yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endforeach

</main>

</body>
</html>