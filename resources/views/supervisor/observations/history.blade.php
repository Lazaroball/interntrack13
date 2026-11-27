{{-- resources/views/supervisor/observations/history.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Surprise Visit History – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Surprise Visit History</h1>
            <p class="text-sm text-slate-400 mt-0.5">Completed Field Study visits and the notes you recorded. Visits are not graded.</p>
        </div>
        <a href="{{ route('supervisor.observations.create') }}"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200">
            Schedule a Visit
        </a>
    </div>

    <x-flash />

    {{-- ── Client-side Search and Filters ── --}}
    {{-- Pure JS filter over the already-scoped list. Filter options are built from the listed visits. --}}
    @if ($visits->isNotEmpty())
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
                <input type="text" id="searchInput" autocomplete="off" aria-label="Search visits"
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
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Visit Date</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Completed</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Note</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50" id="visitTableBody">
                        @foreach ($visits as $visit)
                            @php $student = $visit->student; @endphp
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100 align-top"
                                data-school="{{ $visit->venue }}"
                                data-school-name="{{ $visit->venue }}"
                                data-program="{{ trim((string) $student?->program) ?: '__none__' }}"
                                data-block="{{ trim((string) $visit->block) ?: '__none__' }}"
                                data-search="{{ mb_strtolower(implode(' ', array_filter([$student?->first_name, $student?->middle_name, $student?->last_name, $student?->student_number, $visit->venue]))) }} {{ mb_strtolower(trim($student?->first_name . ' ' . $student?->last_name)) }}">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-xs font-bold flex-shrink-0">
                                            {{ strtoupper(substr($visit->student?->full_name ?? '?', 0, 1)) }}
                                        </div>
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $visit->student?->full_name ?? 'Unknown Student' }}</p>
                                            <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $visit->student?->student_number }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ $student?->program ?: '—' }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $visit->block ? 'Block ' . $visit->block : '—' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->venue }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700 font-medium">{{ $visit->observation_date->format('M d, Y') }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-500">{{ $visit->completed_at?->format('M d, Y · h:i A') ?? '—' }}</td>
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
                <p class="text-slate-500 text-sm font-medium">No completed visits yet.</p>
                <p class="text-xs text-slate-400 mt-1">Visits appear here after you mark a Field Study visit as completed.</p>
            </div>
        @endif
    </div>
</main>

{{-- ── Vanilla Javascript Search and Filters ── --}}
<script>
    const searchInput = document.getElementById('searchInput');

    if (searchInput) {
        const tableRows = Array.from(document.querySelectorAll('#visitTableBody tr'));

        const clearButton = document.getElementById('clearFilters');
        const resultCount = document.getElementById('resultCount');
        const noResults = document.getElementById('noResults');
        const visitList = document.getElementById('visitList');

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

            resultCount.textContent = `Showing ${shown} of ${tableRows.length} visits`;
            noResults.style.display = shown === 0 ? '' : 'none';
            visitList.style.display = shown === 0 ? 'none' : '';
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