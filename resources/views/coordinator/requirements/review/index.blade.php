{{-- resources/views/coordinator/requirements/review/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Requirement Review – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

@php
    // Keeps stage / program / block when switching tabs.
    $tabQuery = ['stage' => $stage, 'program' => $selectedProgram, 'block' => $selectedBlock];

    $tabs = [
        'initial' => 'Initial',
        'ongoing' => 'Ongoing',
    ];
@endphp

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Requirement Review</h1>
            <p class="text-sm text-slate-400 mt-0.5">Review student {{ $stage }} requirement submissions and manage eligibility.</p>
        </div>
        <a href="{{ route('coordinator.requirements.definitions.index') }}"
           class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">
            Manage Definitions
        </a>
    </div>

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

    {{-- ── Tabs: number of STUDENTS with files waiting for review (all programs and blocks) ── --}}
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('coordinator.requirements.review.index', array_merge($tabQuery, ['tab' => $key])) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold transition-colors duration-150
                      {{ $tab === $key ? 'bg-blue-600 text-white shadow-sm' : 'border-2 border-slate-200 bg-white text-slate-600 hover:bg-slate-100' }}">
                {{ $label }}
                <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold
                             {{ $tab === $key ? 'bg-white/20 text-white' : ($tabCounts[$key] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-500') }}"
                      title="{{ $tabCounts[$key] }} student{{ $tabCounts[$key] === 1 ? '' : 's' }} with files waiting for your review">
                    {{ $tabCounts[$key] }}
                </span>
            </a>
        @endforeach
    </div>

    <p class="text-xs text-slate-400 -mt-3">
        The number on each button is how many students have files waiting for your review, across every program and block.
        @if ($tab === 'initial')
            This list shows students whose required initial documents are not all approved yet.
        @else
            This list shows students past the initial requirements.
        @endif
        Students with files to check are at the top, the earliest submission first.
    </p>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4"
         x-data="{
            search: '',
            students: [
                @foreach ($students as $student)
                {
                    id: {{ $student->id }},
                    name: @js($student->full_name),
                    firstName: @js($student->first_name),
                    middleName: @js($student->middle_name),
                    lastName: @js($student->last_name),
                    studentNumber: @js($student->student_number),
                    block: @js($student->block),
                    progress: @js($student->submission_progress),
                    initialApproved: {{ (int) $student->initial_approved }},
                    initialRequired: {{ (int) $student->initial_required }},
                    ongoingSubmitted: {{ (int) $student->ongoing_submitted }},
                    ongoingApproved: {{ (int) $student->ongoing_approved }},
                    ongoingPassed: @js((bool) $student->ongoing_passed),
                    toReview: {{ (int) $student->to_review_count }},
                    resubmitted: {{ (int) $student->resubmitted_count }},
                    waitingSince: @js($student->waiting_since_label),
                    statusLabel: @js($stage === 'Internship' ? $student->internship_status_label : $student->field_study_status_label),
                    reviewUrl: @js(route('coordinator.requirements.review.show', ['student' => $student, 'stage' => $stage])),
                },
                @endforeach
            ],
            get filtered() {
                const q = this.search.trim().toLowerCase();
                if (!q) return this.students;
                return this.students.filter(s => {
                    return [s.name, s.firstName, s.middleName, s.lastName, s.studentNumber, s.block]
                        .filter(Boolean)
                        .some(field => String(field).toLowerCase().includes(q));
                });
            }
         }">

        <div class="flex flex-wrap items-end gap-3 mb-4">
            <div class="flex-1 min-w-[220px]">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Search (this page)</label>
                <div class="relative">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                         class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" x-model="search"
                           placeholder="Name or student number..."
                           class="w-full pl-9 pr-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                                  transition-colors duration-150 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                </div>
                <p class="text-[11px] text-slate-400 mt-1">Filters instantly among the students currently loaded on this page.</p>
            </div>

            {{-- Stage, Program and Block apply automatically when changed --}}
            <form method="GET" action="{{ route('coordinator.requirements.review.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <div class="min-w-[150px]">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Stage</label>
                    <select name="stage"
                            onchange="this.form.elements['program'].disabled = true; this.form.elements['block'].disabled = true; this.form.requestSubmit();"
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                                   transition-colors duration-150 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                        <option value="Field Study" @selected($stage === 'Field Study')>Field Study</option>
                        <option value="Internship" @selected($stage === 'Internship')>Internship</option>
                    </select>
                </div>

                <div class="min-w-[300px]">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Program <span class="font-normal text-slate-400">(to check · not submitted)</span></label>
                    <select name="program"
                            onchange="this.form.elements['block'].disabled = true; this.form.requestSubmit();"
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                                   transition-colors duration-150 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                        @foreach ($programs as $program)
                            @php $ps = $programStats[$program] ?? ['to_check' => 0, 'not_submitted' => 0]; @endphp
                            <option value="{{ $program }}" @selected($selectedProgram === $program)>
                                {{ $program }} — {{ $ps['to_check'] }} to check · {{ $ps['not_submitted'] }} not submitted
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-[170px]">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Block</label>
                    <select name="block"
                            onchange="this.form.requestSubmit();"
                            @disabled($blocks->isEmpty())
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                                   transition-colors duration-150 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 disabled:bg-slate-50 disabled:text-slate-400">
                        @forelse ($blocks as $block)
                            @php $bs = $blockStats[$block] ?? ['to_check' => 0, 'not_submitted' => 0]; @endphp
                            <option value="{{ $block }}" @selected($selectedBlock === $block)>Block {{ $block }} — {{ $bs['to_check'] }} to check</option>
                        @empty
                            <option value="">No blocks</option>
                        @endforelse
                    </select>
                </div>

                @if ($tab === 'initial')
                    <div class="min-w-[170px]">
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Submission</label>
                        <select name="submission"
                                onchange="this.form.requestSubmit();"
                                class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                                       transition-colors duration-150 focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                            <option value="">All</option>
                            <option value="not_submitted" @selected(request('submission') === 'not_submitted')>Not Submitted</option>
                            <option value="incomplete" @selected(request('submission') === 'incomplete')>Incomplete</option>
                            <option value="all_submitted" @selected(request('submission') === 'all_submitted')>All Submitted</option>
                        </select>
                    </div>

                    @if (request()->filled('submission'))
                        <a href="{{ route('coordinator.requirements.review.index', $tabQuery + ['tab' => $tab]) }}"
                           class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors duration-150">
                            Clear
                        </a>
                    @endif
                @endif
            </form>
        </div>

        <div class="rounded-xl border border-slate-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student No.</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $stage }}</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">
                                {{ $tab === 'ongoing' ? 'Ongoing Files' : 'Initial Requirements' }}
                            </th>
                            <th class="text-right px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @if ($students->isEmpty())
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-slate-400 italic">
                                    @if ($tab === 'initial')
                                        No students are waiting on initial requirements here.
                                    @else
                                        No students on ongoing requirements yet.
                                    @endif
                                </td>
                            </tr>
                        @else
                            <template x-for="student in filtered" :key="student.id">
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-slate-800" x-text="student.name"></td>
                                    <td class="px-4 py-3 font-mono text-slate-600" x-text="student.studentNumber || '—'"></td>
                                    <td class="px-4 py-3 text-slate-600" x-text="student.block || '—'"></td>
                                    <td class="px-4 py-3 text-slate-600" x-text="student.statusLabel"></td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap items-center gap-1.5">

                                            @if ($tab === 'ongoing')
                                                <template x-if="student.ongoingPassed">
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">Passed</span>
                                                </template>
                                                <template x-if="!student.ongoingPassed">
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700"
                                                          x-text="student.ongoingSubmitted === 0 ? 'No files yet' : 'In progress'"></span>
                                                </template>
                                                <span class="text-xs text-slate-500"
                                                      x-show="student.ongoingSubmitted > 0"
                                                      x-text="student.ongoingApproved + ' of ' + student.ongoingSubmitted + ' approved'"></span>
                                            @else
                                                <template x-if="student.progress === 'grey'">
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">Not Submitted</span>
                                                </template>
                                                <template x-if="student.progress === 'orange'">
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-orange-100 text-orange-700">Incomplete</span>
                                                </template>
                                                <template x-if="student.progress === 'green'">
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">All Submitted</span>
                                                </template>
                                                <template x-if="student.progress === 'none'">
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-500">—</span>
                                                </template>
                                                <span class="text-xs text-slate-500"
                                                      x-text="student.initialApproved + ' of ' + student.initialRequired + ' approved'"></span>
                                            @endif

                                            <template x-if="student.resubmitted > 0">
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-violet-100 text-violet-700"
                                                      x-text="student.resubmitted + ' Resubmitted'"></span>
                                            </template>
                                            <template x-if="student.toReview > 0">
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700"
                                                      x-text="student.toReview + ' to review'"></span>
                                            </template>
                                        </div>

                                        <p x-show="student.waitingSince" x-cloak class="mt-1 text-[11px] text-slate-400"
                                           x-text="'Waiting since ' + student.waitingSince"></p>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a class="text-blue-600 hover:text-blue-700 font-semibold text-xs" :href="student.reviewUrl">Review</a>
                                    </td>
                                </tr>
                            </template>

                            <tr x-show="filtered.length === 0">
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-slate-400 italic">No students found.</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{ $students->links() }}

</main>

</body>
</html>