{{-- resources/views/supervisor/observations/history.blade.php
     Completed and cancelled visits (Field Study and Internship). --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Visit History – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $selectClass = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $labelClass  = 'block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <a href="{{ route('supervisor.observations.index') }}"
               class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors mb-2">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
                Back to Observation
            </a>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Visit History</h1>
        </div>
        <a href="{{ route('supervisor.observations.create') }}"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200">
            Schedule a Visit
        </a>
    </div>

    <x-flash />

    {{-- ── Filter bar (runs in the browser over the list below) ── --}}
    @if ($visits->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5 space-y-4">
            <div class="relative">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                     class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" id="searchInput" autocomplete="off" aria-label="Search visits"
                       placeholder="Search by student name, student number, or cooperating school…"
                       class="w-full pl-9 pr-4 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm
                              text-slate-700 placeholder-slate-400 outline-none transition-all duration-200
                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                    <label for="stageFilter" class="{{ $labelClass }}">Type</label>
                    <select id="stageFilter" autocomplete="off" class="{{ $selectClass }}">
                        <option value="">Field Study and Internship</option>
                        <option value="Field Study">Field Study (Visit)</option>
                        <option value="Internship">Internship (Visit)</option>
                    </select>
                </div>
                <div>
                    <label for="sortOrder" class="{{ $labelClass }}">Sort</label>
                    <select id="sortOrder" autocomplete="off" class="{{ $selectClass }}">
                        <option value="newest">Newest first</option>
                        <option value="oldest">Oldest first</option>
                    </select>
                </div>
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
                    Showing {{ $visits->count() }} of {{ $visits->count() }} visits
                </p>
                <button type="button" id="clearFilters" disabled
                        class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-all duration-150 disabled:opacity-50">
                    Clear filters
                </button>
            </div>
        </div>

        <div id="noResults" style="display: none"
             class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 text-center py-12 px-6">
            <p class="text-sm font-bold text-slate-700">No visits match</p>
            <p class="text-sm text-slate-400 mt-1">Try a different search or clear the filters.</p>
        </div>
    @endif

    <div id="visitList" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($visits->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Type</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Visit Date</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Note</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50" id="visitTableBody">
                        @foreach ($visits as $visit)
                            @php
                                $student  = $visit->student;
                                $closedAt = $visit->completed_at ?? $visit->updated_at;
                            @endphp
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100 align-top"
                                data-stage="{{ $visit->program }}"
                                data-time="{{ $closedAt?->timestamp ?? 0 }}"
                                data-school="{{ $visit->venue }}"
                                data-school-name="{{ $visit->venue }}"
                                data-program="{{ trim((string) $student?->program) ?: '__none__' }}"
                                data-block="{{ trim((string) $visit->block) ?: '__none__' }}"
                                data-search="{{ mb_strtolower(implode(' ', array_filter([$student?->first_name, $student?->middle_name, $student?->last_name, $student?->student_number, $visit->venue]))) }} {{ mb_strtolower(trim($student?->first_name . ' ' . $student?->last_name)) }}">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-xs font-bold flex-shrink-0">
                                            {{ strtoupper(substr($student?->full_name ?? '?', 0, 1)) }}
                                        </div>
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $student?->full_name ?? 'Unknown Student' }}</p>
                                            <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student?->student_number }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($visit->program === 'Internship')
                                        <span class="px-2.5 py-1 rounded-full bg-violet-50 text-violet-700 text-[11px] font-semibold">Internship (Visit)</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold">Field Study (Visit)</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ $student?->program ?: '—' }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $visit->block ? 'Block ' . $visit->block : '—' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->venue }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700 font-medium">{{ $visit->observation_date->format('M d, Y') }}</td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($visit->status === 'completed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Completed</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Cancelled</span>
                                    @endif
                                    <p class="text-[11px] text-slate-400 mt-1">{{ $closedAt?->format('M d, Y · h:i A') }}</p>
                                </td>
                                <td class="px-4 py-4 text-slate-600 max-w-sm">
                                    @if ($visit->note)
                                        <p class="whitespace-pre-line">{{ $visit->note }}</p>
                                    @else
                                        <span class="text-slate-400">No note</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <a href="{{ route('supervisor.observations.show', $visit) }}"
                                       class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                        View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">No visits in History yet.</p>
                <p class="text-xs text-slate-400 mt-1">Visits appear here after you complete or cancel them.</p>
            </div>
        @endif
    </div>
</main>

{{-- ── Search, filters and sort ── --}}
<script>
    const searchInput = document.getElementById('searchInput');

    if (searchInput) {
        const tbody     = document.getElementById('visitTableBody');
        const tableRows = Array.from(tbody.querySelectorAll('tr'));

        const stageFilter = document.getElementById('stageFilter');
        const sortOrder   = document.getElementById('sortOrder');
        const clearButton = document.getElementById('clearFilters');
        const resultCount = document.getElementById('resultCount');
        const noResults   = document.getElementById('noResults');
        const visitList   = document.getElementById('visitList');

        // In cascade order: each dropdown is limited by the ones before it (and by the Type filter).
        const filters = [
            { key: 'school',  el: document.getElementById('schoolFilter'),  label: (row) => row.dataset.schoolName },
            { key: 'program', el: document.getElementById('programFilter'), label: (row) => row.dataset.program === '__none__' ? 'No program' : row.dataset.program },
            { key: 'block',   el: document.getElementById('blockFilter'),   label: (row) => row.dataset.block === '__none__' ? 'No block' : 'Block ' + row.dataset.block },
        ];

        const stageOk = (row) => stageFilter.value === '' || row.dataset.stage === stageFilter.value;
        const matches = (row, list) => stageOk(row) && list.every((f) => f.el.value === '' || row.dataset[f.key] === f.el.value);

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

        const sortRows = () => {
            const dir = sortOrder.value === 'oldest' ? 1 : -1;
            tableRows
                .slice()
                .sort((a, b) => dir * (Number(a.dataset.time) - Number(b.dataset.time)))
                .forEach((row) => tbody.appendChild(row));
        };

        const apply = () => {
            const term = searchInput.value.trim().toLowerCase().replace(/\s+/g, ' ');
            const isVisible = (row) => matches(row, filters) && row.dataset.search.includes(term);

            tableRows.forEach((row) => {
                row.style.display = isVisible(row) ? '' : 'none';
            });

            const shown = tableRows.filter(isVisible).length;

            resultCount.textContent = `Showing ${shown} of ${tableRows.length} visits`;
            noResults.style.display = shown === 0 ? '' : 'none';
            visitList.style.display = shown === 0 ? 'none' : '';
            clearButton.disabled = term === '' && stageFilter.value === '' && sortOrder.value === 'newest'
                && filters.every((f) => f.el.value === '');
        };

        searchInput.addEventListener('input', apply);

        stageFilter.addEventListener('change', () => { buildOptions(0); apply(); });
        sortOrder.addEventListener('change', () => { sortRows(); apply(); });

        filters.forEach((filter, index) => {
            filter.el.addEventListener('change', () => {
                buildOptions(index + 1); // the dropdowns after this one go back to "All"
                apply();
            });
        });

        clearButton.addEventListener('click', () => {
            searchInput.value = '';
            stageFilter.value = '';
            sortOrder.value = 'newest';
            filters.forEach((f) => { f.el.value = ''; });
            buildOptions(0);
            sortRows();
            apply();
        });

        buildOptions(0);
        sortRows();
        apply();
    }
</script>

</body>
</html>
