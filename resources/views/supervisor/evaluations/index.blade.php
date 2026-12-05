{{-- resources/views/supervisor/evaluations/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Supervisor Evaluations – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Final Observation & Evaluation</h1>
            <p class="text-sm text-slate-400 mt-0.5">Internship students who are not done yet. Schedule the Final Observation; the Evaluate button opens on that date. Confirmed evaluations move to Evaluation History.</p>
        </div>
        <div class="flex items-center gap-2.5">
            <a href="{{ route('supervisor.evaluations.history') }}"
               class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150 whitespace-nowrap">
                Evaluation History
                @if ($confirmedCount > 0)
                    <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-500 text-[11px] font-bold">{{ $confirmedCount }}</span>
                @endif
            </a>
            <a href="{{ route('supervisor.final-observations.create') }}"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200 whitespace-nowrap">
                Schedule Final Observation & Evaluation
            </a>
        </div>
    </div>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">
                {{ session($key) }}
            </div>
        @endif
    @endforeach

    @include('supervisor.evaluations.partials.session-codes')

    {{-- ── Client-side Search and Filters ── --}}
    {{-- Pure JS filter over the already-scoped list. Filter options are built from the listed students. --}}
    @if ($rows->isNotEmpty())
        @php
            $selectClass = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
            $labelClass  = 'block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5';
        @endphp

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5 space-y-4">
            <div class="relative">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                     class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" id="searchInput" autocomplete="off" aria-label="Search students"
                       placeholder="Search by student name, student number, or cooperating school…"
                       class="w-full pl-9 pr-4 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm
                              text-slate-700 placeholder-slate-400 outline-none transition-all duration-200
                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label for="schoolFilter" class="{{ $labelClass }}">Cooperating School</label>
                    <select id="schoolFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">All cooperating schools</option>
                    </select>
                </div>
                <div>
                    <label for="programFilter" class="{{ $labelClass }}">Program</label>
                    <select id="programFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">All programs</option>
                    </select>
                </div>
                <div>
                    <label for="blockFilter" class="{{ $labelClass }}">Block</label>
                    <select id="blockFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">All blocks</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-between gap-3">
                <p id="resultCount" aria-live="polite" class="text-xs font-semibold text-slate-500">
                    Showing {{ $rows->count() }} of {{ $rows->count() }}
                </p>
                <button type="button" id="clearFilters" disabled
                        class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-all duration-150 disabled:opacity-50">
                    Clear filters
                </button>
            </div>
        </div>

        <div id="noResults" style="display: none"
             class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 text-center py-12 px-6">
            <p class="text-sm font-bold text-slate-700">No students match</p>
            <p class="text-sm text-slate-400 mt-1">Try a different search or clear the filters.</p>
        </div>
    @endif

    <div id="evaluationList" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">

        @if ($rows->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Final Observation</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Evaluators</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">My Score</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50" id="evaluationTableBody">
                        @foreach ($rows as $row)
                            @php
                                $student             = $row['student'];
                                $deployment          = $row['deployment'];
                                $observationSchedule = $row['observationSchedule'];
                                $evaluation          = $row['evaluation'];
                                $stage               = $row['stage'];
                            @endphp

                            <tr class="hover:bg-blue-50/40 transition-colors duration-100"
                                data-school="{{ $deployment->partner_school_id }}"
                                data-school-name="{{ $deployment->partnerSchool?->school_name ?? 'No cooperating school' }}"
                                data-program="{{ trim((string) $student->program) ?: '__none__' }}"
                                data-block="{{ trim((string) $student->block) ?: '__none__' }}"
                                data-search="{{ mb_strtolower(implode(' ', array_filter([$student->first_name, $student->middle_name, $student->last_name, $student->student_number, $deployment->partnerSchool?->school_name]))) }} {{ mb_strtolower(trim($student->first_name . ' ' . $student->last_name)) }}">

                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-xs font-bold flex-shrink-0">
                                            {{ strtoupper(substr($student->full_name, 0, 1)) }}
                                        </div>
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $student->full_name }}</p>
                                            <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student->student_number }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-4 text-slate-700">{{ $student->program ?: '—' }}</td>

                                <td class="px-4 py-4 text-slate-700 whitespace-nowrap">{{ $student->block ? 'Block ' . $student->block : '—' }}</td>

                                <td class="px-4 py-4 text-slate-700">{{ $deployment->partnerSchool->school_name ?? '—' }}</td>

                                {{-- Final observation date & time --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($observationSchedule)
                                        <p class="text-slate-700 font-medium text-xs">{{ $observationSchedule->observation_date->format('M d, Y') }}</p>
                                        <p class="text-[11px] text-slate-400">{{ $observationSchedule->observation_time ? \Carbon\Carbon::parse($observationSchedule->observation_time)->format('h:i A') : '' }}</p>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>

                                {{-- Not scheduled -> Scheduled -> Evaluate -> Saved --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @switch ($stage)
                                        @case ('not_scheduled')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">Not scheduled</span>
                                            @break
                                        @case ('scheduled')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>Scheduled</span>
                                            <p class="text-[11px] text-slate-400 mt-1">Evaluate opens {{ $observationSchedule->observation_date->format('M d') }}</p>
                                            @break
                                        @case ('evaluate')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>Evaluate</span>
                                            @break
                                        @case ('saved')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Saved</span>
                                            <p class="text-[11px] text-slate-400 mt-1">Not confirmed yet</p>
                                            @break
                                    @endswitch
                                </td>

                                <td class="px-4 py-4">
                                    @include('partials.evaluator-progress', ['p' => $progress[$student->id] ?? null, 'showNames' => true])
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap text-slate-700 font-semibold">
                                    {{ $evaluation?->supervisor_total_score !== null ? number_format((float) $evaluation->supervisor_total_score, 2) : '—' }}
                                </td>

                                {{-- Actions --}}
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @if ($stage === 'not_scheduled')
                                            <a href="{{ route('supervisor.final-observations.create') }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                                Schedule
                                            </a>
                                        @endif

                                        @if ($stage === 'evaluate')
                                            <a href="{{ route('supervisor.evaluations.create', ['observationSchedule' => $observationSchedule->id, 'student' => $student->id]) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-600 text-white border border-blue-600 hover:bg-blue-700 transition-all duration-150 shadow-sm shadow-blue-200">
                                                Evaluate
                                            </a>
                                        @endif

                                        @if (in_array($stage, ['scheduled', 'evaluate'], true))
                                            <a href="{{ route('supervisor.final-observations.edit', $observationSchedule) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60 hover:bg-indigo-600 hover:text-white hover:border-indigo-600 transition-all duration-150">
                                                Reschedule
                                            </a>
                                            <form action="{{ route('supervisor.final-observations.cancel', $observationSchedule) }}" method="POST"
                                                  onsubmit="return confirm('Cancel the final observation of {{ addslashes($student->full_name) }}? You can schedule it again.');">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-rose-50 text-rose-600 border border-rose-200/60 hover:bg-rose-600 hover:text-white hover:border-rose-600 transition-all duration-150">
                                                    Cancel
                                                </button>
                                            </form>
                                        @endif

                                        @if ($stage === 'saved')
                                            <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                                View
                                            </a>
                                            <a href="{{ route('supervisor.evaluations.edit', $evaluation->id) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60 hover:bg-indigo-600 hover:text-white hover:border-indigo-600 transition-all duration-150">
                                                Edit
                                            </a>
                                            <a href="{{ route('supervisor.evaluations.review', $evaluation->id) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-all duration-150">
                                                Confirm
                                            </a>
                                        @endif
                                    </div>
                                </td>

                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">No Internship students left to evaluate.</p>
                <p class="text-xs text-slate-400 mt-1">Confirmed evaluations are in Evaluation History.</p>
            </div>
        @endif

    </div>
</main>

{{-- ── Vanilla Javascript Search and Filters ── --}}
<script>
    const searchInput = document.getElementById('searchInput');

    if (searchInput) {
        const tableRows = Array.from(document.querySelectorAll('#evaluationTableBody tr'));

        const clearButton = document.getElementById('clearFilters');
        const resultCount = document.getElementById('resultCount');
        const noResults = document.getElementById('noResults');
        const evaluationList = document.getElementById('evaluationList');

        // In cascade order: each dropdown is limited by the ones before it.
        const filters = [
            { key: 'school',  el: document.getElementById('schoolFilter'),  label: (row) => row.dataset.schoolName },
            { key: 'program', el: document.getElementById('programFilter'), label: (row) => row.dataset.program === '__none__' ? 'No program' : row.dataset.program },
            { key: 'block',   el: document.getElementById('blockFilter'),   label: (row) => row.dataset.block === '__none__' ? 'No block' : 'Block ' + row.dataset.block },
        ];

        const matches = (row, list) => list.every((f) => f.el.value === '' || row.dataset[f.key] === f.el.value);

        // Rebuild the options of every dropdown from position "start" onwards.
        const buildOptions = (start) => {
            filters.slice(start).forEach((filter, offset) => {
                const parents = filters.slice(0, start + offset);
                const options = new Map();

                tableRows
                    .filter((row) => matches(row, parents))
                    .forEach((row) => options.set(row.dataset[filter.key], filter.label(row)));

                filter.el.length = 1; // keep the "All" option
                Array.from(options)
                    .sort((a, b) => a[1].localeCompare(b[1], undefined, { numeric: true }))
                    .forEach(([value, text]) => filter.el.add(new Option(text, value)));
            });
        };

        const apply = () => {
            const term = searchInput.value.trim().toLowerCase().replace(/\s+/g, ' ');
            const isVisible = (row) => matches(row, filters) && row.dataset.search.includes(term);

            tableRows.forEach((row) => {
                row.style.display = isVisible(row) ? '' : 'none';
            });

            const shown = tableRows.filter(isVisible).length;

            resultCount.textContent = `Showing ${shown} of ${tableRows.length}`;
            noResults.style.display = shown === 0 ? '' : 'none';
            evaluationList.style.display = shown === 0 ? 'none' : '';
            clearButton.disabled = term === '' && filters.every((f) => f.el.value === '');
        };

        searchInput.addEventListener('input', apply);

        filters.forEach((filter, index) => {
            filter.el.addEventListener('change', () => {
                buildOptions(index + 1); // the dropdowns after this one go back to "All"
                apply();
            });
        });

        clearButton.addEventListener('click', () => {
            searchInput.value = '';
            filters.forEach((f) => { f.el.value = ''; });
            buildOptions(0);
            apply();
        });

        buildOptions(0);
        apply();
    }
</script>

</body>
</html>