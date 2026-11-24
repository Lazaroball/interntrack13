{{-- resources/views/coordinator/grades/field-study.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Field Study Grades – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $hasFilters = $search !== ''
        || ($block !== null && $block !== '')
        || ($program !== null && $program !== '')
        || $sort === 'desc';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Field Study Grades</h1>
        <p class="text-sm text-slate-500 mt-0.5">
            Field Study 1 is 100% activities. Field Study 2 is 50% activities and 50% the school's Total Points.
            Total Grade is the average of both. Passing grade is {{ $passing }}.
        </p>
    </div>

    <x-flash />

    {{-- Search + automatic filters (they submit by themselves) --}}
    <form method="GET" x-data class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label for="search" class="block text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-1">Search</label>
            <input type="text" name="search" id="search" value="{{ $search }}" placeholder="Name or student number" autocomplete="off"
                   @input.debounce.500ms="$root.requestSubmit()"
                   @if ($search !== '') x-init="$el.focus(); $el.setSelectionRange($el.value.length, $el.value.length)" @endif
                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
        </div>
        <div>
            <label for="program" class="block text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-1">Program</label>
            <select name="program" id="program" @change="$root.requestSubmit()"
                    class="px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-blue-300">
                <option value="">All programs</option>
                @foreach ($programs as $p)
                    <option value="{{ $p }}" @selected((string) $program === (string) $p)>{{ $p }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="block" class="block text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-1">Block</label>
            <select name="block" id="block" @change="$root.requestSubmit()"
                    class="px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-blue-300">
                <option value="">All blocks</option>
                @foreach ($blocks as $b)
                    <option value="{{ $b }}" @selected((string) $block === (string) $b)>Block {{ $b }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="sort" class="block text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-1">Last name</label>
            <select name="sort" id="sort" @change="$root.requestSubmit()"
                    class="px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-blue-300">
                <option value="asc"  @selected($sort === 'asc')>A to Z</option>
                <option value="desc" @selected($sort === 'desc')>Z to A</option>
            </select>
        </div>
        @if ($hasFilters)
            <a href="{{ route('coordinator.grades.field-study') }}"
               class="px-4 py-2 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($students->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500">Field Study 1</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500">Field Study 2</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500 whitespace-nowrap">Total Grade</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500">Completion</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($students as $student)
                            @php
                                $b1    = $breakdowns[$student->id][1] ?? null;
                                $b2    = $breakdowns[$student->id][2] ?? null;
                                $total = $totals[$student->id] ?? ['grade' => null, 'result' => null];
                                $p     = $pass[$student->id] ?? ['done' => false, 'blocker' => null];
                                $form  = $student->fieldStudySchoolGrade;
                                $canPass = ! $p['done'] && $p['blocker'] === null;
                                $confirmMsg = 'Pass ' . $student->full_name . ' for Field Study? Field Study will be marked as completed.';
                            @endphp
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100">
                                {{-- Student --}}
                                <td class="px-5 py-4">
                                    <a href="{{ route('coordinator.students.show', $student) }}" class="font-semibold text-slate-800 hover:text-blue-600 whitespace-nowrap">{{ $student->last_name }}, {{ $student->first_name }}</a>
                                    <div class="mt-1">
                                        <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student->student_number }}</span>
                                    </div>
                                </td>

                                {{-- Program + block --}}
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">
                                    {{ $student->program ?: '—' }}
                                    <span class="text-slate-500">{{ $student->block ? '· Block ' . $student->block : '' }}</span>
                                </td>

                                {{-- FS1 --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($b1)
                                        <p class="font-bold text-slate-800">{{ number_format($b1['final_grade'], 2) }}
                                            <span class="ml-1 inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $b1['result'] === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ ucfirst($b1['result']) }}</span>
                                        </p>
                                        <p class="text-xs text-slate-500 mt-0.5">{{ $b1['summary']['checked'] }}/{{ $b1['summary']['total'] }} activities checked</p>
                                    @else
                                        <p class="text-slate-500">No points yet</p>
                                    @endif
                                    <a href="{{ route('coordinator.activities.student', ['student' => $student->id, 'stage' => 'Field Study', 'level' => 1]) }}" class="text-xs font-bold text-blue-600 hover:underline">Open activities</a>
                                </td>

                                {{-- FS2 --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($b2 && $b2['final_grade'] !== null)
                                        <p class="font-bold text-slate-800">{{ number_format($b2['final_grade'], 2) }}
                                            <span class="ml-1 inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $b2['result'] === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ ucfirst($b2['result']) }}</span>
                                        </p>
                                    @elseif ($b2)
                                        <p class="text-slate-500">Final pending</p>
                                    @else
                                        <p class="text-slate-500">No points yet</p>
                                    @endif

                                    @if ($b2)
                                        <p class="text-xs text-slate-500 mt-0.5">
                                            Activities {{ number_format($b2['activities'], 2) }} ({{ $b2['summary']['checked'] }}/{{ $b2['summary']['total'] }})
                                        </p>
                                    @endif

                                    @if ($form && $form->submitted_at)
                                        <p class="text-xs text-slate-500">
                                            School {{ number_format((float) $form->school_grade, 2) }}
                                            @if ($form->confirmed_at)
                                                <span class="text-emerald-700 font-semibold">· Confirmed</span>
                                            @else
                                                <span class="text-amber-700 font-semibold">· Needs your check</span>
                                            @endif
                                        </p>
                                        <a href="{{ route('coordinator.field-study-forms.show', $student) }}" class="text-xs font-bold text-blue-600 hover:underline">{{ $form->confirmed_at ? 'View form' : 'Review & confirm' }}</a>
                                        <span class="text-slate-300">|</span>
                                    @else
                                        <p class="text-xs text-slate-500">School form not submitted</p>
                                    @endif
                                    <a href="{{ route('coordinator.activities.student', ['student' => $student->id, 'stage' => 'Field Study', 'level' => 2]) }}" class="text-xs font-bold text-blue-600 hover:underline">Open activities</a>
                                </td>

                                {{-- Total Grade --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($total['grade'] !== null)
                                        <p class="font-extrabold text-lg {{ $total['result'] === 'passed' ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($total['grade'], 2) }}</p>
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $total['result'] === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">{{ ucfirst($total['result']) }}</span>
                                    @else
                                        <p class="font-bold text-slate-400">—</p>
                                        <p class="text-xs text-slate-500">Needs FS1 + FS2</p>
                                    @endif
                                </td>

                                {{-- Pass Student --}}
                                <td class="px-6 py-4 text-right">
                                    @if ($p['done'])
                                        <span class="inline-flex px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold whitespace-nowrap">Completed</span>
                                        @if ($student->field_study_completed_at)
                                            <p class="text-xs text-slate-500 mt-1">{{ $student->field_study_completed_at->format('M j, Y') }}</p>
                                        @endif
                                    @else
                                        <form method="POST"
                                              action="{{ route('coordinator.students.complete-field-study', $student) }}"
                                              onsubmit="return confirm(@js($confirmMsg));">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="from_grades" value="1">
                                            <button type="submit" @disabled(! $canPass)
                                                    class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold whitespace-nowrap transition-all duration-150
                                                           {{ $canPass
                                                                ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/60 hover:bg-emerald-600 hover:text-white hover:border-emerald-600'
                                                                : 'bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed' }}">
                                                Pass Student
                                            </button>
                                        </form>
                                        @if ($p['blocker'])
                                            <p class="text-xs text-amber-700 mt-1 max-w-[220px] ml-auto whitespace-normal">{{ $p['blocker'] }}</p>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($students->hasPages())
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $students->links() }}</div>
            @endif
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">No Field Study students found.</p>
            </div>
        @endif
    </div>

    <p class="text-xs text-slate-500">
        Pass Student is blocked until every required activity that is already due is checked, the final grade reaches {{ $passing }},
        and (for Field Study 2) the school form is confirmed.
    </p>
</main>

</body>
</html>