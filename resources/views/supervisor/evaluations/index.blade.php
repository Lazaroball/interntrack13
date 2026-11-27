{{-- resources/views/supervisor/evaluations/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Supervisor Evaluations – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Internship Evaluations</h1>
        <p class="text-sm text-slate-400 mt-0.5">Evaluate your Internship students once their final observation is completed. Field Study visits are not graded.</p>
    </div>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">
                {{ session($key) }}
            </div>
        @endif
    @endforeach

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
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Evaluation</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">My Score</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Final Grade</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Result</th>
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
                                $isEvaluable         = $row['isEvaluable'];
                                $isLocked            = $row['isLocked'];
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

                                {{-- Final observation --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if (! $observationSchedule)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">Not scheduled</span>
                                    @else
                                        <p class="text-slate-700 font-medium text-xs mb-1">{{ $observationSchedule->observation_date->format('M d, Y') }}</p>
                                        @if ($observationSchedule->status === 'completed')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Completed</span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold capitalize">{{ $observationSchedule->status }}</span>
                                        @endif
                                    @endif
                                </td>

                                {{-- Evaluation state --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if (! $evaluation)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">Not started</span>
                                    @elseif ($isLocked)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Confirmed</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">Draft</span>
                                    @endif
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap text-slate-700 font-semibold">
                                    {{ $evaluation?->supervisor_total_score ?? '—' }}
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap text-slate-800 font-bold">
                                    {{ $isLocked ? number_format((float) $row['finalGrade'], 2) : '—' }}
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($isLocked && $row['result'] === 'passed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Passed
                                        </span>
                                    @elseif ($isLocked && $row['result'] === 'failed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Failed
                                        </span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>

                                {{-- Actions --}}
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @if (! $evaluation)
                                            @if ($isEvaluable)
                                                <a href="{{ route('supervisor.evaluations.create', ['observationSchedule' => $observationSchedule->id, 'student' => $student->id]) }}"
                                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                                    Start Evaluation
                                                </a>
                                            @elseif (! $observationSchedule)
                                                <a href="{{ route('supervisor.observations.create') }}"
                                                   class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-500 bg-slate-50 border border-slate-100 hover:bg-slate-100">
                                                    Schedule Final Observation
                                                </a>
                                            @else
                                                <a href="{{ route('supervisor.observations.show', $observationSchedule) }}"
                                                   class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold text-amber-600 bg-amber-50 border border-amber-100 hover:bg-amber-100">
                                                    Awaiting Completed Observation
                                                </a>
                                            @endif
                                        @else
                                            <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                                View
                                            </a>

                                            @unless ($isLocked)
                                                <a href="{{ route('supervisor.evaluations.edit', $evaluation->id) }}"
                                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60 hover:bg-indigo-600 hover:text-white hover:border-indigo-600 transition-all duration-150">
                                                    Edit
                                                </a>
                                                <a href="{{ route('supervisor.evaluations.review', $evaluation->id) }}"
                                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-all duration-150">
                                                    Confirm
                                                </a>
                                            @endunless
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
                <p class="text-slate-500 text-sm font-medium">You have no Internship students yet.</p>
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