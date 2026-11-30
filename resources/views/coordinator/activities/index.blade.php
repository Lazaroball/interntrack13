{{-- resources/views/coordinator/activities/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Activities – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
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
        'field_study_1' => 'Students see Field Study 1 activities from this date.',
        'field_study_2' => 'Students see Field Study 2 activities only after this date is set and reached.',
        'internship'    => 'Students see Internship activities only after this date is set and reached.',
    ];

    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');

    $periodErrors = collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'periods'));

    $chevron = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 text-slate-400 transition-transform flex-shrink-0" :class="open ? \'rotate-180\' : \'\'"><polyline points="6 9 12 15 18 9"/></svg>';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <nav class="flex items-center gap-1.5 text-xs text-slate-400">
        <a href="{{ route('coordinator.dashboard') }}" class="hover:text-blue-600 font-medium">Dashboard</a>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="9 18 15 12 9 6"/></svg>
        <span class="text-slate-500 font-medium">Activities</span>
    </nav>

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Activities</h1>
            <p class="text-sm text-slate-400 mt-0.5">Set the Activity dates, the maximum points and the weeks of each activity. Students upload, you grade.</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('coordinator.activities.students') }}"
               class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors duration-150">
                Review Student Activities
            </a>
            <a href="{{ route('coordinator.activities.create') }}"
               class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150">
                + Add Activity
            </a>
        </div>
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

    {{-- ══════════════ ACTIVITY STAGE DATES (own dates, not the Requirement dates) ══════════════ --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
         x-data="{ open: {{ ($periodErrors || $periods->contains(fn ($p) => ! $p->isConfigured())) ? 'true' : 'false' }} }">

        <div class="px-6 py-4 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
            <button type="button" @click="open = !open" class="flex-1 min-w-[14rem] flex items-center justify-between gap-3 text-left">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Activity Stage Dates</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Separate from the Requirement dates. One set per school year. The weeks of every activity follow these dates.</p>
                </div>
                {!! $chevron !!}
            </button>

            <form method="GET" action="{{ route('coordinator.activities.index') }}" class="flex items-center gap-2">
                <label for="school_year" class="text-[10px] font-bold uppercase tracking-wider text-slate-400">School year</label>
                <select id="school_year" name="school_year" onchange="this.form.requestSubmit();"
                        class="px-3 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                    @foreach ($schoolYears as $year)
                        <option value="{{ $year }}" @selected($year === $schoolYear)>{{ $year }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <form x-show="open" x-cloak method="POST" action="{{ route('coordinator.activities.periods.update') }}"
              class="p-6 space-y-5 border-t border-slate-100">
            @csrf
            @method('PUT')
            <input type="hidden" name="school_year" value="{{ $schoolYear }}">

            @foreach ($periods as $key => $period)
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
                        <input type="date" name="periods[{{ $key }}][start_date]"
                               value="{{ old("periods.{$key}.start_date", $period->start_date?->format('Y-m-d')) }}"
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                    </div>

                    <div class="md:col-span-5">
                        <label class="block text-xs font-semibold text-slate-500 mb-1">End date</label>
                        <input type="date" name="periods[{{ $key }}][end_date]"
                               value="{{ old("periods.{$key}.end_date", $period->end_date?->format('Y-m-d')) }}"
                               class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                        <p class="text-[11px] text-slate-400 mt-1">
                            @if ($period->end_date)
                                Submissions close after this date.
                                @if ($weekCount) Covers {{ $weekCount }} week{{ $weekCount === 1 ? '' : 's' }}. @endif
                            @elseif ($endHint)
                                No end date set: closes {{ $endHint }} ({{ \App\Models\RequirementSchedule::DEFAULT_WEEKS }} weeks after the start).
                            @else
                                Set a start date first. The weeks follow the start and end dates.
                            @endif
                        </p>
                    </div>
                </div>
            @endforeach

            <div class="flex items-center justify-between gap-3 pt-2">
                <p class="text-[11px] text-slate-400">Clear a start date and save to remove it. Students then see no activities for that stage.</p>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150">Save Dates</button>
            </div>
        </form>
    </div>

    @if ($studentExtraCount > 0)
        <p class="text-xs text-slate-400">
            {{ $studentExtraCount }} extra activit{{ $studentExtraCount === 1 ? 'y' : 'ies' }} added for single students {{ $studentExtraCount === 1 ? 'is' : 'are' }} not listed here. They appear on that student's grading page.
        </p>
    @endif

   {{-- ══════════════ GROUPED ACTIVITIES ══════════════ --}}
    @foreach ($groups as $group)
        @php
            $period = $group['period'];
            $state  = $period->state();
            $count  = $group['activities']->count();
        @endphp

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
             x-data="{ open: {{ $count > 0 ? 'true' : 'false' }}, reopen: false }">

            <div class="px-6 py-4 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                <button type="button" @click="open = !open" class="flex-1 min-w-[14rem] flex items-center justify-between gap-3 text-left">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-bold text-slate-800">{{ $period->label() }} Activities</h2>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $stateMeta[$state][1] ?? $stateMeta['not_set'][1] }}">
                                {{ $stateMeta[$state][0] ?? 'Not set' }}
                            </span>
                            @if ($period->isReopened())
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 bg-violet-50 text-violet-700 ring-violet-200">
                                    Late submissions open until {{ $period->reopened_until->format('M d, Y') }}
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5">
                            @if ($period->isConfigured())
                                {{ $period->start_date->format('M d, Y') }} – {{ $period->endDate()?->format('M d, Y') }}
                                &middot; {{ $period->lastWeek() }} week{{ $period->lastWeek() === 1 ? '' : 's' }}
                                @if ($period->isReopened()) &middot; open until {{ $period->reopened_until->format('M d, Y') }} @endif
                            @else
                                <span class="font-semibold text-amber-600">Dates not set</span>
                            @endif
                            &middot; {{ $count }} activit{{ $count === 1 ? 'y' : 'ies' }}
                        </p>
                    </div>
                    {!! $chevron !!}
                </button>

                {{-- ── Reopen (late submissions) ── --}}
                @if ($period->isConfigured())
                    <div class="flex items-center gap-2">
                        <button type="button" @click="reopen = !reopen"
                                class="px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-xs font-semibold">
                            {{ $period->isReopened() ? 'Change reopen date' : 'Reopen' }}
                        </button>

                        @if ($period->isReopened())
                            <form method="POST" action="{{ route('coordinator.activities.periods.close') }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="school_year" value="{{ $schoolYear }}">
                                <input type="hidden" name="stage_key" value="{{ $group['key'] }}">
                                <button type="submit"
                                        class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">
                                    End now
                                </button>
                            </form>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('coordinator.activities.periods.reopen') }}"
                          x-show="reopen" x-cloak
                          class="basis-full flex flex-wrap items-end gap-3 pt-3 border-t border-slate-200">
                        @csrf @method('PATCH')
                        <input type="hidden" name="school_year" value="{{ $schoolYear }}">
                        <input type="hidden" name="stage_key" value="{{ $group['key'] }}">

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">
                                Students can submit past days until
                            </label>
                            <input type="date" name="reopened_until" required
                                   min="{{ now()->toDateString() }}"
                                   value="{{ $period->reopened_until?->toDateString() }}"
                                   class="px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                        </div>
                        <button type="submit"
                                class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Save</button>
                        <button type="button" @click="reopen = false"
                                class="px-3 py-2 text-xs font-semibold text-slate-500 hover:text-slate-800">Cancel</button>
                        <p class="basis-full text-[11px] text-slate-400">
                            Applies to every student in {{ $period->label() }}. Past days and weeks stay locked after this date.
                        </p>
                    </form>
                @endif

                {{-- Your existing buttons (for example "Add activity") and the closing </div> of this header continue here. --}}

                <div class="flex flex-wrap items-center gap-2">
                    {{-- Reopen a closed stage for everyone, or end the reopening --}}
                    @if (in_array($state, ['closed', 'reopened'], true))
                        <form method="POST" action="{{ route('coordinator.activities.periods.reopen') }}" class="flex items-center gap-2">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="school_year" value="{{ $schoolYear }}">
                            <input type="hidden" name="stage_key" value="{{ $period->stage_key }}">
                            <label class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Open until</label>
                            <input type="date" name="reopened_until" required min="{{ now()->format('Y-m-d') }}"
                                   value="{{ $period->reopened_until?->format('Y-m-d') }}"
                                   class="px-3 py-1.5 rounded-lg border-2 border-slate-200 text-xs focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                            <button type="submit" class="px-3 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-xs font-semibold">
                                {{ $state === 'reopened' ? 'Change' : 'Reopen' }}
                            </button>
                        </form>

                        @if ($state === 'reopened')
                            <form method="POST" action="{{ route('coordinator.activities.periods.close') }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="school_year" value="{{ $schoolYear }}">
                                <input type="hidden" name="stage_key" value="{{ $period->stage_key }}">
                                <button type="submit" class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">Close now</button>
                            </form>
                        @endif
                    @endif

                    <a href="{{ route('coordinator.activities.create', array_filter(['stage' => $group['stage'], 'level' => $group['level']])) }}"
                       class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">+ Add</a>
                </div>
            </div>

            <div x-show="open" x-cloak class="border-t border-slate-100">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-white border-b border-slate-100">
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Name</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Schedule</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Max / Pass</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Required</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Files / Graded</th>
                                <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Active</th>
                                <th class="text-right px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @forelse ($group['activities'] as $a)
                                <tr class="{{ $a->is_active ? '' : 'opacity-60' }}">
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-slate-800">{{ $a->name }}</p>
                                        @if ($a->description)<p class="text-xs text-slate-400 max-w-md">{{ $a->description }}</p>@endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-slate-600">
                                        {{ $a->schedule_summary }}
                                        @if ($a->is_per_week)
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 ring-1 ring-blue-200 text-[10px] font-bold uppercase tracking-wide">Whole week</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 font-bold text-slate-800">
                                        {{ $fmt($a->max_points) }}
                                        <span class="text-xs font-medium text-slate-400">/ {{ $fmt($a->passing_points) }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($a->is_required)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-600 ring-1 ring-red-200">Required</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-500 ring-1 ring-slate-200">Optional</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">{{ $a->submissions_count }} / {{ $a->scores_count }}</td>
                                    <td class="px-4 py-3">
                                        <form method="POST" action="{{ route('coordinator.activities.toggle', $a) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 transition-colors
                                                           {{ $a->is_active ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 hover:bg-emerald-100' : 'bg-slate-100 text-slate-500 ring-slate-200 hover:bg-slate-200' }}">
                                                {{ $a->is_active ? 'Active' : 'Hidden' }}
                                            </button>
                                        </form>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <a href="{{ route('coordinator.activities.edit', $a) }}" class="text-blue-600 hover:text-blue-700 font-semibold text-xs mr-3">Edit</a>
                                        <form method="POST" action="{{ route('coordinator.activities.destroy', $a) }}" class="inline"
                                              onsubmit="return confirm('Delete this activity? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-500 hover:text-red-600 font-semibold text-xs">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-center text-sm text-slate-400 italic">No activities in this group yet.</td></tr>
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