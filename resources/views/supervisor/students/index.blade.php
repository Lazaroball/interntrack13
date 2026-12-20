{{-- resources/views/supervisor/students/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Students – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

{{-- ══ NAV ══ --}}
<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Page Header ── --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Students</h1>
            <p class="text-sm text-slate-400 mt-0.5">View and monitor students assigned to you.</p>
        </div>

        <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 self-start sm:self-auto">
            <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
            {{ $deployments->count() }} Assigned Students
        </span>
    </div>

    {{-- ── Client-side Search and Filters ── --}}
    {{-- Pure JS filter over the already-scoped list. Filter options are built from the listed students. --}}
    @if ($deployments->isNotEmpty())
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
                       placeholder="Search by student name, student number, or partner school…"
                       class="w-full pl-9 pr-4 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm
                              text-slate-700 placeholder-slate-400 outline-none transition-all duration-200
                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                    <label for="stageFilter" class="{{ $labelClass }}">Stage</label>
                    <select id="stageFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">All stages</option>
                    </select>
                </div>
                <div>
                    <label for="schoolFilter" class="{{ $labelClass }}">Partner School</label>
                    <select id="schoolFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">All partner schools</option>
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
                <div>
                    <label for="completionFilter" class="{{ $labelClass }}">Completed</label>
                    <select id="completionFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">All</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-between gap-3">
                <p id="resultCount" aria-live="polite" class="text-xs font-semibold text-slate-500">
                    Showing {{ $deployments->count() }} of {{ $deployments->count() }}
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

    {{-- ── Student List ── --}}
    @if ($deployments->isNotEmpty())

        <div id="studentList" class="space-y-6">

        {{-- Desktop table --}}
        <div class="hidden md:block bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Stage</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Partner School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Deployment Date</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Academic Year</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Semester</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Status</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Completed</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50" id="studentTableBody">
                        @foreach ($deployments as $deployment)
                            @php $student = $deployment->student; @endphp
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100"
                                data-stage="{{ $deployment->program }}"
                                data-school="{{ $deployment->partner_school_id }}"
                                data-school-name="{{ $deployment->partnerSchool?->school_name ?? 'No partner school assigned' }}"
                                data-program="{{ trim((string) $student?->program) ?: '__none__' }}"
                                data-block="{{ trim((string) $student?->block) ?: '__none__' }}"
                                data-completion="{{ $student?->internship_completed_at ? 'Internship completed' : ($student?->field_study_completed_at ? 'Field Study completed' : 'Not completed yet') }}"
                                data-search="{{ mb_strtolower(implode(' ', array_filter([$student?->first_name, $student?->middle_name, $student?->last_name, $student?->student_number, $deployment->partnerSchool?->school_name]))) }} {{ mb_strtolower(trim($student?->first_name . ' ' . $student?->last_name)) }}">

                                {{-- Student --}}
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <x-student-avatar :student="$student" />
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">
                                                {{ $student ? trim($student->first_name . ' ' . $student->last_name) : 'Unknown Student' }}
                                            </p>
                                            @if ($student?->block_course_code)
                                                <p class="text-xs font-mono font-bold text-blue-700">{{ $student->block_course_code }}</p>
                                            @endif
                                            @if ($student && $student->is_internship_pass_pending)
                                                <span class="ml-1 inline-flex px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[10px] font-bold">Waiting for your pass</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                {{-- Stage --}}
                                <td class="px-4 py-4 text-slate-700 font-medium whitespace-nowrap">
                                    {{ $deployment->program ?? '—' }}
                                </td>

                                {{-- Program --}}
                                <td class="px-4 py-4 text-slate-700 font-medium">
                                    {{ $student?->program ?: '—' }}
                                </td>

                                {{-- Block --}}
                                <td class="px-4 py-4 text-slate-700 font-medium whitespace-nowrap">
                                    {{ $student?->block ?: '—' }}
                                </td>

                                {{-- Partner School --}}
                                <td class="px-4 py-4 text-slate-700 font-medium whitespace-nowrap">
                                    {{ optional($deployment->partnerSchool)->school_name ?? 'No partner school assigned' }}
                                </td>

                                {{-- Deployment Date --}}
                                <td class="px-4 py-4 text-slate-700 whitespace-nowrap">
                                    {{ $deployment->deployment_date ? $deployment->deployment_date->format('M d, Y') : '—' }}
                                </td>

                                {{-- Academic Year --}}
                                <td class="px-4 py-4 text-slate-700 whitespace-nowrap">
                                    {{ $deployment->school_year ?? '—' }}
                                </td>

                                {{-- Semester --}}
                                <td class="px-4 py-4 text-slate-700 whitespace-nowrap">
                                    {{ $deployment->semester ?? '—' }}
                                </td>

                                {{-- Status --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @php $status = $deployment->status; @endphp
                                    @if ($status === 'deployed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-teal-50 text-teal-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-teal-500 animate-pulse"></span>Deployed
                                        </span>
                                    @elseif ($status === 'pending')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Pending
                                        </span>
                                    @elseif ($status === 'completed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>Completed
                                        </span>
                                    @elseif ($status === 'cancelled')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-50 text-rose-600 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>Cancelled
                                        </span>
                                    @elseif ($status)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>{{ ucfirst($status) }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Unknown
                                        </span>
                                    @endif
                                </td>

                                {{-- Completed --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <x-completion-badges :student="$student" />
                                </td>

                                {{-- Actions --}}
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    @if (Route::has('supervisor.students.show'))
                                        <a href="{{ route('supervisor.students.show', $student->id ?? $deployment->student_id) }}"
                                           class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold
                                                  bg-blue-50 text-blue-700 border border-blue-200/60
                                                  hover:bg-blue-600 hover:text-white hover:border-blue-600
                                                  transition-all duration-150 shadow-sm shadow-blue-100/50">
                                            View
                                        </a>
                                    @else
                                        {{-- TODO: point this to the Supervisor's Student Profile route once it exists (e.g. supervisor.students.show) --}}
                                        <span class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold
                                                     bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed">
                                            View
                                        </span>
                                    @endif
                                </td>

                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Mobile stacked cards --}}
        <div class="md:hidden space-y-3" id="studentCardList">
            @foreach ($deployments as $deployment)
                @php $student = $deployment->student; $status = $deployment->status; @endphp
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4"
                     data-stage="{{ $deployment->program }}"
                     data-school="{{ $deployment->partner_school_id }}"
                     data-school-name="{{ $deployment->partnerSchool?->school_name ?? 'No partner school assigned' }}"
                     data-program="{{ trim((string) $student?->program) ?: '__none__' }}"
                     data-block="{{ trim((string) $student?->block) ?: '__none__' }}"
                     data-completion="{{ $student?->internship_completed_at ? 'Internship completed' : ($student?->field_study_completed_at ? 'Field Study completed' : 'Not completed yet') }}"
                     data-search="{{ mb_strtolower(implode(' ', array_filter([$student?->first_name, $student?->middle_name, $student?->last_name, $student?->student_number, $deployment->partnerSchool?->school_name]))) }} {{ mb_strtolower(trim($student?->first_name . ' ' . $student?->last_name)) }}">

                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-100 flex items-center justify-center
                                    text-blue-700 text-sm font-bold flex-shrink-0">
                            {{ $student ? strtoupper(substr($student->first_name, 0, 1)) : '?' }}
                        </div>
                        <div class="leading-tight">
                            <p class="font-semibold text-slate-800">
                                {{ $student ? trim($student->first_name . ' ' . $student->last_name) : 'Unknown Student' }}
                            </p>
                            @if ($student && $student->student_number)
                                <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">
                                    {{ $student->student_number }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <dl class="grid grid-cols-2 gap-y-2 gap-x-3 text-xs mb-3">
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Stage</dt>
                            <dd class="text-slate-700 font-medium">{{ $deployment->program ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Program</dt>
                            <dd class="text-slate-700 font-medium">{{ $student?->program ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Block</dt>
                            <dd class="text-slate-700 font-medium">{{ $student?->block ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Partner School</dt>
                            <dd class="text-slate-700 font-medium">{{ optional($deployment->partnerSchool)->school_name ?? 'No partner school assigned' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Deployment Date</dt>
                            <dd class="text-slate-700 font-medium">{{ $deployment->deployment_date ? $deployment->deployment_date->format('M d, Y') : '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Academic Year</dt>
                            <dd class="text-slate-700 font-medium">{{ $deployment->school_year ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Semester</dt>
                            <dd class="text-slate-700 font-medium">{{ $deployment->semester ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-400 font-semibold uppercase tracking-wide text-[10px]">Status</dt>
                            <dd class="mt-0.5">
                                @if ($status === 'deployed')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-teal-50 text-teal-700 text-[10px] font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-teal-500"></span>Deployed
                                    </span>
                                @elseif ($status === 'pending')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[10px] font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Pending
                                    </span>
                                @elseif ($status === 'completed')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[10px] font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>Completed
                                    </span>
                                @elseif ($status === 'cancelled')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 text-[10px] font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>Cancelled
                                    </span>
                                @elseif ($status)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>{{ ucfirst($status) }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-semibold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Unknown
                                    </span>
                                @endif
                            </dd>
                        </div>
                    </dl>

                    @if (Route::has('supervisor.students.show'))
                        <a href="{{ route('supervisor.students.show', $student->id ?? $deployment->student_id) }}"
                           class="w-full inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold
                                  bg-blue-50 text-blue-700 border border-blue-200/60
                                  hover:bg-blue-600 hover:text-white hover:border-blue-600
                                  transition-all duration-150">
                            View
                        </a>
                    @else
                        {{-- TODO: point this to the Supervisor's Student Profile route once it exists (e.g. supervisor.students.show) --}}
                        <span class="w-full inline-flex items-center justify-center px-3 py-2 rounded-lg text-xs font-bold
                                     bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed">
                            View
                        </span>
                    @endif
                </div>
            @endforeach
        </div>

        </div>

    @else
        {{-- ── Empty State ── --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 text-center py-16 px-6">
            <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center mx-auto mb-3">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-6 h-6 text-blue-400">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                </svg>
            </div>
            <p class="text-sm font-bold text-slate-700">No Students Assigned</p>
            <p class="text-sm text-slate-400 mt-1">Students assigned to you will appear here.</p>
        </div>
    @endif

</main>

{{-- ── Vanilla Javascript Search and Filters ── --}}
<script>
    const searchInput = document.getElementById('searchInput');

    if (searchInput) {
        const tableRows = Array.from(document.querySelectorAll('#studentTableBody tr'));
        const cardRows = Array.from(document.querySelectorAll('#studentCardList > div'));
        const allRows = tableRows.concat(cardRows);

        const clearButton = document.getElementById('clearFilters');
        const resultCount = document.getElementById('resultCount');
        const noResults = document.getElementById('noResults');
        const studentList = document.getElementById('studentList');

        // In cascade order: each dropdown is limited by the ones before it.
        const filters = [
            { key: 'stage',   el: document.getElementById('stageFilter'),   label: (row) => row.dataset.stage },
            { key: 'school',  el: document.getElementById('schoolFilter'),  label: (row) => row.dataset.schoolName },
            { key: 'program', el: document.getElementById('programFilter'), label: (row) => row.dataset.program === '__none__' ? 'No program' : row.dataset.program },
            { key: 'block',   el: document.getElementById('blockFilter'),   label: (row) => row.dataset.block === '__none__' ? 'No block' : 'Block ' + row.dataset.block },
            { key: 'completion', el: document.getElementById('completionFilter'), label: (row) => row.dataset.completion },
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

            allRows.forEach((row) => {
                row.style.display = isVisible(row) ? '' : 'none';
            });

            const shown = tableRows.filter(isVisible).length;

            resultCount.textContent = `Showing ${shown} of ${tableRows.length}`;
            noResults.style.display = shown === 0 ? '' : 'none';
            studentList.style.display = shown === 0 ? 'none' : '';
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