{{-- resources/views/program-head/students/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Students – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include(($sp ?? 'program-head') . '.partials.navbar')
@php $canMove = ($sp ?? 'program-head') === 'program-head'; @endphp

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Page Header ── --}}
    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel ?? 'Program Head' }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Students</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            @if ($hasProgram)
                Students in your program{{ count($programs) === 1 ? '' : 's' }}: <span class="font-semibold text-slate-600">{{ implode(', ', $programs) }}</span>
            @else
                No program is assigned to your account yet.
            @endif
        </p>
    </div>

    @unless ($hasProgram)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 text-sm font-semibold">
            No program is assigned to your account, so no students are shown. Ask the administrator to assign your programs.
        </div>
    @endunless

    {{-- ── Summary Stat Cards ── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            ['label' => 'Total Students',    'value' => $counts['total'],       'dot' => 'bg-blue-500',   'pill' => 'bg-blue-50 text-blue-700'],
            ['label' => 'Field Study',       'value' => $counts['field_study'], 'dot' => 'bg-indigo-500', 'pill' => 'bg-indigo-50 text-indigo-700'],
            ['label' => 'Internships',       'value' => $counts['internship'],  'dot' => 'bg-sky-500',    'pill' => 'bg-sky-50 text-sky-700'],
            ['label' => 'Deployed Students', 'value' => $counts['deployed'],    'dot' => 'bg-teal-500',   'pill' => 'bg-teal-50 text-teal-700'],
        ] as $pill)
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-4 py-4 flex flex-col justify-between">
                <div>
                    <p class="text-2xl font-extrabold text-slate-800">{{ $pill['value'] }}</p>
                    <p class="text-xs font-semibold text-slate-400 mt-0.5 truncate">{{ $pill['label'] }}</p>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ── Auto-Filtering Search Form ── --}}
    <form id="filterForm" method="GET" action="{{ route(($sp ?? 'program-head') . '.students.index') }}"
          class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-5 py-5">

        <div class="flex flex-col sm:flex-row gap-3 mb-4">
            <div class="relative flex-1">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                     class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" name="search" value="{{ request('search') }}" id="searchInput"
                       placeholder="Search by student name or student number…"
                       class="w-full pl-9 pr-4 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm
                              text-slate-700 placeholder-slate-400 outline-none transition-all duration-200
                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
            </div>

            <select name="sort" onchange="autoSubmit()"
                    class="px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700
                           outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 min-w-[160px]">
                <option value="newest"         {{ request('sort', 'newest') === 'newest' ? 'selected' : '' }}>Newest First</option>
                <option value="oldest"         {{ request('sort') === 'oldest' ? 'selected' : '' }}>Oldest First</option>
                <option value="alphabetical"   {{ request('sort') === 'alphabetical' ? 'selected' : '' }}>Alphabetical</option>
                <option value="student_number" {{ request('sort') === 'student_number' ? 'selected' : '' }}>Student Number</option>
            </select>
        </div>

        <div class="flex flex-wrap items-center gap-3">

            <select name="program" onchange="autoSubmit()"
                    class="px-3.5 py-2 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700
                           outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                <option value="">All My Programs</option>
                @foreach ($programs as $p)
                    <option value="{{ $p }}" {{ strtoupper((string) request('program')) === $p ? 'selected' : '' }}>{{ $p }}</option>
                @endforeach
            </select>

            <select name="program_type" onchange="autoSubmit()"
                    class="px-3.5 py-2 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700
                           outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                <option value="">All Types</option>
                @foreach ($programTypes as $pt)
                    <option value="{{ $pt }}" {{ request('program_type') === $pt ? 'selected' : '' }}>{{ $pt }}</option>
                @endforeach
            </select>

            <select name="block" onchange="autoSubmit()"
                    class="px-3.5 py-2 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700
                           outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                <option value="">All Blocks</option>
                <option value="none" {{ request('block') === 'none' ? 'selected' : '' }}>No block yet</option>
                @foreach ($blocks as $b)
                    <option value="{{ $b }}" {{ request('block') == $b ? 'selected' : '' }}>Block {{ $b }}</option>
                @endforeach
            </select>

            <select name="deployment_status" onchange="autoSubmit()"
                    class="px-3.5 py-2 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700
                           outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                <option value="">All Deployment</option>
                <option value="not_deployed" {{ request('deployment_status') === 'not_deployed' ? 'selected' : '' }}>Not Deployed</option>
                <option value="pending"      {{ request('deployment_status') === 'pending' ? 'selected' : '' }}>Pending Deployment</option>
                <option value="deployed"     {{ request('deployment_status') === 'deployed' ? 'selected' : '' }}>Deployed</option>
                <option value="completed"    {{ request('deployment_status') === 'completed' ? 'selected' : '' }}>Completed</option>
            </select>

            {{-- Completed --}}
            <select name="completion" onchange="autoSubmit()"
                    class="px-3.5 py-2 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700
                           outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                <option value="">All Progress</option>
                <option value="field_study" {{ request('completion') === 'field_study' ? 'selected' : '' }}>Field Study completed</option>
                <option value="internship"  {{ request('completion') === 'internship'  ? 'selected' : '' }}>Internship completed</option>
                <option value="none"        {{ request('completion') === 'none'        ? 'selected' : '' }}>Not completed yet</option>
            </select>

            @if (request()->hasAny(['search', 'sort', 'program', 'program_type', 'block', 'deployment_status', 'completion']))
                <a href="{{ route(($sp ?? 'program-head') . '.students.index') }}"
                   class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100
                          text-slate-600 text-sm font-semibold transition-all duration-150 ml-auto">
                    Clear Filters
                </a>
            @endif
        </div>
    </form>

    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
    @endif
    @if (session('error') || $errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">{{ session('error') ?? $errors->first() }}</div>
    @endif
    @if (session('blockErrors'))
        <ul class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-700 list-disc list-inside">
            @foreach (session('blockErrors') as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    @endif

    @if ($canMove)
        <form id="bulkForm" method="POST" action="{{ route('program-head.students.block-bulk') }}"
              class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-100 bg-white px-5 py-3 shadow-sm shadow-blue-50"
              x-data="{ program: '', choices: @js($blockChoices) }">
            @csrf
            <span class="text-xs font-bold uppercase tracking-widest text-slate-400">Move ticked students to</span>
            @if (empty($blockChoices))
                <span class="text-xs font-semibold text-amber-600">The admin has not added blocks yet.</span>
            @else
                <select x-model="program" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <option value="">Program</option>
                    @foreach (array_keys($blockChoices) as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                </select>
                <select name="block" required :disabled="!program" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <option value="">Block</option>
                    <template x-for="b in (choices[program] || [])" :key="b"><option :value="b" x-text="'Block ' + b"></option></template>
                </select>
                <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Move</button>
                <span class="text-xs text-slate-400">Only students of that program move. Accepted students stay locked.</span>
            @endif
        </form>
    @endif

    {{-- ── Student Table ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">

        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <p class="text-xs text-slate-400">
                Showing
                <span class="font-semibold text-slate-700">{{ $students->firstItem() ?? 0 }}</span>–<span class="font-semibold text-slate-700">{{ $students->lastItem() ?? 0 }}</span>
                of <span class="font-semibold text-slate-700">{{ $students->total() }}</span> students
            </p>
        </div>

        @if ($students->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            @if ($canMove)
                                <th class="pl-5 py-3 w-8"><input type="checkbox" aria-label="Tick all" onclick="document.querySelectorAll('.pick').forEach(c => c.checked = this.checked)"></th>
                            @endif
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Course code</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Type</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Hours</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Deployment</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Completed</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($students as $student)
                            @php
                                $isInternship = $student->is_internship_track;

                                $dep = $student->deployment;
                                if (! $dep || $dep->status === 'cancelled') {
                                    $depState = 'none';
                                } elseif ($dep->completed_at) {
                                    $depState = 'completed';
                                } elseif ($dep->supervisor_id) {
                                    $depState = 'deployed';
                                } else {
                                    $depState = 'pending';
                                }
                            @endphp

                            <tr class="hover:bg-blue-50/40 transition-colors duration-100">

                                @if ($canMove)
                                    <td class="pl-5 py-4">
                                        @if ($student->block_locked)
                                            <span title="Accepted: block locked" class="text-slate-300">&#128274;</span>
                                        @else
                                            <input type="checkbox" class="pick" name="students[]" value="{{ $student->id }}" form="bulkForm">
                                        @endif
                                    </td>
                                @endif

                                {{-- Student --}}
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <x-student-avatar :student="$student" />
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">
                                                {{ $student->first_name }}
                                                {{ $student->middle_name ? strtoupper(substr($student->middle_name, 0, 1)) . '.' : '' }}
                                                {{ $student->last_name }}
                                            </p>
                                            <div class="flex items-center gap-1.5 mt-0.5">
                                                <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">
                                                    {{ $student->student_number }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                {{-- Program --}}
                                <td class="px-4 py-4 text-slate-700 font-medium">
                                    {{ $student->program }}
                                    @if ($student->year_level || $student->block)
                                        <span class="text-xs text-slate-400 block font-normal">
                                            Year {{ $student->year_level ?? '—' }} · {{ $student->block ? 'Block ' . $student->block : 'No block yet' }}
                                        </span>
                                    @endif
                                </td>

                                {{-- Course code --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($student->block_course_code)
                                        <span class="text-xs font-mono font-bold text-blue-700 bg-blue-50 px-2 py-1 rounded-md">{{ $student->block_course_code }}</span>
                                    @else
                                        <span class="text-xs text-slate-400">{{ $student->block ? 'No code yet' : '—' }}</span>
                                    @endif
                                </td>

                                {{-- Type --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($isInternship)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-sky-50 text-sky-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-sky-400"></span>Internship
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-400"></span>Field Study
                                        </span>
                                    @endif
                                </td>

                                {{-- Hours --}}
                                <td class="px-4 py-4 whitespace-nowrap leading-snug">
                                    @if ($isInternship)
                                        <span class="text-sm font-bold text-slate-800">{{ \App\Models\Student::hm($student->internship_hours) }}</span>
                                        <span class="text-xs text-slate-400 font-semibold">/ {{ $internshipTarget }} hrs</span>
                                        <span class="block text-[10px] text-slate-400 font-medium">Internship Target</span>
                                    @else
                                        <span class="text-sm font-bold text-slate-800">{{ \App\Models\Student::hm($student->field_study_hours) }}</span>
                                        <span class="text-xs text-slate-400 font-semibold">/ {{ $fieldStudyTarget }} hrs</span>
                                        <span class="block text-[10px] text-slate-400 font-medium">Field Study Target</span>
                                    @endif
                                </td>

                                {{-- Deployment --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($depState === 'deployed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-teal-50 text-teal-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-teal-500 animate-pulse"></span>Deployed
                                        </span>
                                    @elseif ($depState === 'pending')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Pending Deployment
                                        </span>
                                    @elseif ($depState === 'completed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>Completed
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Not Deployed
                                        </span>
                                    @endif

                                    @if (in_array($depState, ['deployed', 'completed'], true) && $dep->partnerSchool)
                                        <span class="block text-[10px] text-slate-400 font-medium mt-1 max-w-[12rem] truncate">{{ $dep->partnerSchool->school_name }}</span>
                                    @endif
                                </td>

                                {{-- Completed --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <x-completion-badges :student="$student" />
                                </td>

                                {{-- Actions (view only) --}}
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <a href="{{ route(($sp ?? 'program-head') . '.students.show', $student->id) }}"
                                       class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold
                                              bg-blue-50 text-blue-700 border border-blue-200/60
                                              hover:bg-blue-600 hover:text-white hover:border-blue-600
                                              transition-all duration-150 shadow-sm shadow-blue-100/50">
                                        View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-12">
                <p class="text-slate-400 text-sm">
                    {{ $hasProgram ? 'No students match the current filters.' : 'No students to show.' }}
                </p>
            </div>
        @endif

        @if ($students->hasPages())
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">
                {{ $students->links() }}
            </div>
        @endif
    </div>
</main>

<script>
    let searchTimeout;
    const searchInput = document.getElementById('searchInput');
    const form = document.getElementById('filterForm');

    // Debounced search (avoids a request on every keystroke)
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(autoSubmit, 400);
    });

    function autoSubmit() {
        form.submit();
    }
</script>

</body>
</html>