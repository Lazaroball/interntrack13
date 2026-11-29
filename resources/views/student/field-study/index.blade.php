{{-- resources/views/student/field-study/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Field Study Overview – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $internshipUnlocked = $internshipUnlocked ?? (bool) $student->is_internship_unlocked;

    $clearanceTones = [
        'none'                => 'bg-slate-50 border-slate-200 text-slate-600',
        'waiting_supervisor'  => 'bg-amber-50 border-amber-200 text-amber-700',
        'waiting_coordinator' => 'bg-blue-50 border-blue-200 text-blue-700',
        'cleared'             => 'bg-emerald-50 border-emerald-200 text-emerald-700',
        'rejected'            => 'bg-red-50 border-red-200 text-red-600',
    ];
    $clearanceTone = $clearanceTones[$clearance['state']] ?? $clearanceTones['none'];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Header ── --}}
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Field Study Overview</h1>
            <p class="text-sm text-slate-400 mt-1">Track your Field Study requirements, deployment, and progress.</p>
        </div>

        @include('student.partials.stage-tabs', ['section' => 'overview', 'activeStage' => 'Field Study'])
    </div>

    {{-- ── Session Messages ── --}}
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

    {{-- Locked banner: hidden once Field Study is accepted, completed, or Internship is unlocked --}}
    @if ($student->field_study_status !== 'accepted' && ! $student->has_completed_field_study && ! $internshipUnlocked)
        <div class="flex items-start gap-3 px-4 py-3.5 rounded-xl bg-amber-50 border border-amber-200">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 flex-shrink-0 mt-0.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            <div>
                <p class="text-sm font-bold text-amber-700">Field Study is currently locked.</p>
                <p class="text-xs text-amber-600 mt-0.5">
                    Complete the required requirements and wait for coordinator approval.
                    <a href="{{ route('student.field-study.requirements') }}" class="underline font-semibold">View Requirements</a>
                </p>
            </div>
        </div>
    @endif

    {{-- Completed banner --}}
    @if ($student->has_completed_field_study)
        <div class="flex items-start gap-3 px-4 py-3.5 rounded-xl bg-emerald-50 border border-emerald-200">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 flex-shrink-0 mt-0.5"><polyline points="20 6 9 17 4 12"/></svg>
            <div>
                <p class="text-sm font-bold text-emerald-700">Field Study completed</p>
                <p class="text-xs text-emerald-600 mt-0.5">
                    Completed on {{ $student->field_study_completed_at->format('F j, Y') }}.
                    @if ($internshipUnlocked)
                        <a href="{{ route('student.internship.requirements') }}" class="underline font-semibold">Go to Internship Requirements</a>
                    @endif
                </p>
            </div>
        </div>
    @endif

    {{-- ── Clearance ── --}}
    <div class="rounded-2xl border p-5 {{ $clearanceTone }}">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest opacity-70 mb-1">Field Study clearance</p>
                <p class="text-base font-extrabold">{{ $clearance['title'] }}</p>
                <p class="text-sm mt-1 opacity-90 max-w-2xl">{{ $clearance['body'] }}</p>
                @if (! empty($clearance['requested_hours']))
                    <p class="text-xs font-semibold mt-1 opacity-80">Requested hours: {{ $clearance['requested_hours'] }}</p>
                @endif
            </div>

            @if ($clearance['state'] === 'cleared' && $internshipUnlocked)
                <a href="{{ route('student.internship') }}"
                   class="inline-flex items-center px-4 py-2 rounded-xl bg-white/80 hover:bg-white text-sm font-semibold shadow-sm transition-colors duration-150 flex-shrink-0">
                    Go to Internship
                </a>
            @endif
        </div>
    </div>
    {{-- ── School grade (from the Cooperating Teacher, shown only after the coordinator confirms) ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
        <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-3">School Grade</h2>

        @if ($schoolForm && $schoolForm->confirmed_at)
            <div class="flex flex-wrap items-end gap-6">
                <div>
                    <p class="text-3xl font-extrabold text-slate-800">{{ number_format((float) $schoolForm->school_grade, 2) }}</p>
                    <p class="text-xs font-semibold text-slate-500 mt-1">Total Points (confirmed)</p>
                </div>
                <div class="text-sm text-slate-600">
                    <p>Graded by <span class="font-semibold">{{ $schoolForm->cooperating_teacher_name ?: 'your Cooperating Teacher' }}</span></p>
                    <p class="text-xs text-slate-400">Confirmed {{ $schoolForm->confirmed_at->format('F j, Y') }}</p>
                </div>
            </div>
            @if ($schoolForm->remarks)
                <p class="text-sm text-slate-600 mt-3 whitespace-pre-line">“{{ $schoolForm->remarks }}”</p>
            @endif
            <p class="text-xs text-slate-400 mt-3">Counts 50% of your Field Study 2 final grade. The other 50% is the coordinator's university grade.</p>
        @elseif ($schoolForm && $schoolForm->submitted_at)
            <p class="text-sm text-slate-500">Your grading form was submitted. The coordinator is checking it. The grade shows here once it is confirmed.</p>
        @else
            <p class="text-sm text-slate-400 italic">Your Cooperating Teacher has not submitted your grading form yet.</p>
        @endif
    </div>
    {{-- ── Field Study Progress ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide">Field Study Progress</h2>
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600 ring-1 ring-blue-200">
                {{ $fieldStudyProgress['progress_percent'] }}%
            </span>
        </div>

        <div class="flex items-end justify-between mb-2">
            <span class="text-2xl font-extrabold text-slate-800">
               {{ \App\Models\Student::hm($fieldStudyProgress['completed_hours']) }} / {{ $fieldStudyProgress['required_hours'] }} hrs
            </span>
            <span class="text-sm text-slate-400">
                {{ \App\Models\Student::hm($fieldStudyProgress['remaining_hours']) }} remaining
            </span>
        </div>

        <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full bg-blue-600 transition-all duration-500"
                 style="width: {{ $fieldStudyProgress['progress_percent'] }}%"></div>
        </div>

        @if ($fieldStudyProgress['progress_percent'] >= 100)
            <p class="text-xs font-semibold text-emerald-600 mt-3">Requirement reached.</p>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- ── Deployment Information ── --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-800">Deployment Information</h2>
            </div>

            <div class="p-6">
                @if ($deploymentInfo)
                    <div class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">Partner School</span>
                            <span class="font-semibold text-slate-800">{{ $deploymentInfo['partner_school'] ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">Program</span>
                            <span class="text-slate-700">{{ $deploymentInfo['program'] ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">School Year</span>
                            <span class="text-slate-700">{{ $deploymentInfo['school_year'] ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">Semester</span>
                            <span class="text-slate-700">{{ $deploymentInfo['semester'] ?? '—' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">Deployment Date</span>
                            <span class="text-slate-700">
                                {{ $deploymentInfo['deployment_date']
                                    ? \Illuminate\Support\Carbon::parse($deploymentInfo['deployment_date'])->format('M d, Y')
                                    : '—' }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">Supervisor</span>
                            <span class="text-slate-700">{{ $deploymentInfo['supervisor_name'] ?? 'Supervisor not assigned yet.' }}</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-500">Status</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 capitalize
                                {{ ($deploymentInfo['status'] ?? null) === 'completed'
                                    ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                    : 'bg-blue-50 text-blue-700 ring-blue-200' }}">
                                {{ $deploymentInfo['status'] ?? '—' }}
                            </span>
                        </div>
                        @if (!empty($deploymentInfo['remarks']))
                            <div>
                                <p class="font-semibold text-slate-500 mb-1">Remarks</p>
                                <p class="text-slate-600 whitespace-pre-line">{{ $deploymentInfo['remarks'] }}</p>
                            </div>
                        @endif
                    </div>
                @else
                    <p class="text-sm text-slate-400 italic">No deployment has been assigned yet.</p>
                @endif
            </div>
        </div>

        {{-- ── Requirements Summary ── --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-800">Requirements</h2>
            </div>

            <div class="p-6">
                @if ($requirementsSummary['total'] > 0)
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-5">
                        <div class="bg-slate-50 rounded-xl p-3 text-center">
                            <p class="text-xl font-extrabold text-slate-700">{{ $requirementsSummary['total'] }}</p>
                            <p class="text-[11px] font-semibold text-slate-500 mt-0.5">Total</p>
                        </div>
                        <div class="bg-emerald-50 rounded-xl p-3 text-center">
                            <p class="text-xl font-extrabold text-emerald-700">{{ $requirementsSummary['approved'] }}</p>
                            <p class="text-[11px] font-semibold text-emerald-600 mt-0.5">Approved</p>
                        </div>
                        <div class="bg-amber-50 rounded-xl p-3 text-center">
                            <p class="text-xl font-extrabold text-amber-700">{{ $requirementsSummary['pending'] }}</p>
                            <p class="text-[11px] font-semibold text-amber-600 mt-0.5">Pending</p>
                        </div>
                        <div class="bg-red-50 rounded-xl p-3 text-center">
                            <p class="text-xl font-extrabold text-red-600">{{ $requirementsSummary['rejected'] }}</p>
                            <p class="text-[11px] font-semibold text-red-500 mt-0.5">Rejected</p>
                        </div>
                    </div>

                    <div class="divide-y divide-slate-50">
                        @foreach ($recentRequirements as $requirement)
                            <div class="flex items-center justify-between py-2.5 text-sm">
                                <span class="font-medium text-slate-700">{{ $requirement->requirementDefinition->name ?? $requirement->requirement_name ?? 'Requirement' }}</span>
                                <span class="text-xs font-semibold text-slate-500 capitalize">{{ $requirement->status }}</span>
                            </div>
                        @endforeach
                    </div>

                    <a href="{{ route('student.field-study.requirements') }}"
                       class="inline-block mt-3 text-blue-600 hover:text-blue-700 font-semibold text-xs">
                        View all requirements
                    </a>
                @else
                    <p class="text-sm text-slate-400 italic">No requirements submitted yet.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- ── Teaching Hours / Attendance ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-800">Teaching Hours / Attendance</h2>
        </div>

        <div class="p-6">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
                <div class="bg-slate-50 rounded-xl p-4">
                    <p class="text-xl font-extrabold text-slate-700">{{ \App\Models\Student::hm($dailyLogSummary['total_logged_hours']) }}</p>
                    <p class="text-xs font-semibold text-slate-500 mt-1">Total Logged Hours</p>
                </div>
                <div class="bg-slate-50 rounded-xl p-4">
                    <p class="text-xl font-extrabold text-slate-700">{{ $dailyLogSummary['total_logs'] }}</p>
                    <p class="text-xs font-semibold text-slate-500 mt-1">Number of Logs</p>
                </div>
                <div class="bg-slate-50 rounded-xl p-4">
                    <p class="text-xl font-extrabold text-slate-700">
                        {{ $dailyLogSummary['latest_log_date']
                            ? \Illuminate\Support\Carbon::parse($dailyLogSummary['latest_log_date'])->format('M d, Y')
                            : '—' }}
                    </p>
                    <p class="text-xs font-semibold text-slate-500 mt-1">Latest Log Date</p>
                </div>
            </div>

            @if ($recentDailyLogs->isNotEmpty())
                <div class="overflow-x-auto rounded-xl border border-slate-100">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100">
                                <th class="text-left px-3 py-2 text-[10px] font-bold uppercase tracking-widest text-slate-400">Date</th>
                                <th class="text-left px-3 py-2 text-[10px] font-bold uppercase tracking-widest text-slate-400">Time In</th>
                                <th class="text-left px-3 py-2 text-[10px] font-bold uppercase tracking-widest text-slate-400">Time Out</th>
                                <th class="text-left px-3 py-2 text-[10px] font-bold uppercase tracking-widest text-slate-400">Hours Rendered</th>
                                <th class="text-left px-3 py-2 text-[10px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @foreach ($recentDailyLogs as $log)
                                <tr>
                                    <td class="px-3 py-2 text-slate-600 whitespace-nowrap">
                                        {{ \Illuminate\Support\Carbon::parse($log->date)->format('M d, Y') }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-600 whitespace-nowrap">
                                        {{ $log->time_in ? \Illuminate\Support\Carbon::parse($log->time_in)->format('h:i A') : '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-600 whitespace-nowrap">
                                        {{ $log->time_out ? \Illuminate\Support\Carbon::parse($log->time_out)->format('h:i A') : '—' }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-600 whitespace-nowrap">
                                        {{ \App\Models\Student::hm($log->hours_rendered) }}
                                    </td>
                                    <td class="px-3 py-2 text-slate-600 whitespace-nowrap capitalize">
                                        {{ $log->status }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-slate-400 italic">No daily logs recorded yet.</p>
            @endif
        </div>
    </div>

    {{-- ── Quick Information ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-5">
        <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-3">Quick Information</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 text-sm">
            <div>
                <p class="text-xs font-semibold text-slate-500 mb-0.5">Student Number</p>
                <p class="font-mono font-semibold text-slate-800">{{ $student->student_number ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 mb-0.5">Name</p>
                <p class="font-semibold text-slate-800">{{ $student->full_name }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 mb-0.5">Program</p>
                <p class="text-slate-700">{{ $student->program ?? '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 mb-0.5">Year Level</p>
                <p class="text-slate-700">{{ $student->year_level ? 'Year ' . $student->year_level : '—' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold text-slate-500 mb-0.5">Block</p>
                <p class="text-slate-700">{{ $student->block ?? '—' }}</p>
            </div>
        </div>
    </div>

</main>

</body>
</html>