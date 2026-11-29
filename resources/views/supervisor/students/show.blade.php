{{-- resources/views/supervisor/students/show.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $student->first_name }} {{ $student->last_name }} – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $internshipDefinitions = $internshipDefinitions ?? collect();
    $submissions           = $submissions ?? collect();

    $evaluation        = $internshipEvaluation ?? null;
    $coordinatorPassed = (bool) $student->internship_coordinator_passed_at;
    $evalPassed        = $evaluation && $evaluation->result === 'passed';

    $passPending = $student->is_internship_pass_pending;
    $completed   = (bool) $student->internship_completed_at;
    $supPassedAt = $student->internship_supervisor_passed_at;

    $hasApprovedInternshipDeployment = (bool) ($internshipDeployment && $internshipDeployment->is_approved)
        || (bool) $student->internship_completed_at;
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <x-flash />

    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-xs text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route('supervisor.dashboard') }}" class="hover:text-blue-600 transition-colors">Dashboard</a>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="9 18 15 12 9 6"/></svg>
        <a href="{{ route('supervisor.students.index') }}" class="hover:text-blue-600 transition-colors">Students</a>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="9 18 15 12 9 6"/></svg>
        <span class="text-slate-600 font-semibold">{{ $student->first_name }} {{ $student->last_name }}</span>
    </nav>

    {{-- ── Profile Hero Card ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="h-1.5 w-full bg-gradient-to-r from-blue-500 via-blue-400 to-sky-400"></div>

        <div class="px-6 py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-5">
            <div class="flex items-center gap-5">
                <div class="w-16 h-16 rounded-2xl bg-blue-600 shadow shadow-blue-200
                            flex items-center justify-center text-white text-2xl font-extrabold flex-shrink-0">
                    {{ strtoupper(substr($student->first_name, 0, 1)) }}
                </div>

                <div>
                    <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student Profile</p>
                    <h1 class="text-xl font-extrabold text-slate-800 leading-tight">
                        {{ $student->first_name }}
                        {{ $student->middle_name ? strtoupper(substr($student->middle_name,0,1)).'.' : '' }}
                        {{ $student->last_name }}
                    </h1>
                    <div class="flex flex-wrap items-center gap-3 mt-1.5">
                        <code class="text-xs font-mono font-semibold text-slate-600 bg-slate-100 px-2 py-0.5 rounded-md">
                            {{ $student->student_number }}
                        </code>

                        @if ($student->is_eligible)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Eligible
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-50 text-red-600 text-[11px] font-bold border border-red-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-red-400"></span>Not Eligible
                            </span>
                        @endif

                        @if ($student->is_internship_valid)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="20 6 9 17 4 12"/></svg>
                                Internship Valid
                            </span>
                        @endif

                        @if ($student->status === 'active')
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>Active
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">
                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>{{ ucfirst($student->status) }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ── Two-column layout ── --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- LEFT --}}
        <div class="lg:col-span-1 flex flex-col gap-6">

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Personal Information</h2>
                <dl class="space-y-3">
                    @foreach ([
                        ['label' => 'Full Name',    'value' => trim("{$student->first_name} " . ($student->middle_name ? $student->middle_name . ' ' : '') . $student->last_name)],
                        ['label' => 'Student No.',  'value' => $student->student_number],
                        ['label' => 'Reference No.','value' => $student->reference_number ?? '—'],
                        ['label' => 'Program',      'value' => $student->program],
                        ['label' => 'Block',        'value' => $student->block ? 'Block ' . $student->block : '—'],
                        ['label' => 'Program Type', 'value' => ucfirst(str_replace('_',' ',$student->program_type))],
                        ['label' => 'Year Level',   'value' => $student->year_level],
                    ] as $row)
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $row['label'] }}</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $row['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Account & Contact</h2>
                <dl class="space-y-3">
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Email</dt>
                        <dd class="text-sm font-semibold text-slate-800 break-all">{{ $student->user?->email ?? '—' }}</dd>
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Mobile Number</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $student->user?->mobile_number ?? '—' }}</dd>
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Account Status</dt>
                        <dd>
                            @if ($student->status === 'active')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>Active
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>{{ ucfirst($student->status) }}
                                </span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>

        </div>

        {{-- RIGHT --}}
        <div class="lg:col-span-2 flex flex-col gap-6">

                     {{-- Hours Progress --}}
            <div id="hours" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Hours Progress</h2>

                <div class="space-y-6">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div>
                                <p class="text-sm font-semibold text-slate-700">Field Study Hours</p>
                                <p class="text-xs text-slate-400 mt-0.5">Target: {{ $fieldStudyTarget }} hours</p>
                            </div>
                            <div class="text-right">
                                <p class="text-lg font-extrabold text-slate-800">{{ \App\Models\Student::hm($student->field_study_hours) }}</p>
                                <p class="text-xs text-slate-400">of {{ $fieldStudyTarget }} hrs</p>
                            </div>
                        </div>
                        <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700 {{ $fieldStudyPercent >= 100 ? 'bg-emerald-500' : 'bg-blue-500' }}"
                                 style="width: {{ $fieldStudyPercent }}%"></div>
                        </div>
                        <div class="flex items-center justify-between mt-1.5">
                            <p class="text-[11px] font-semibold {{ $fieldStudyPercent >= 100 ? 'text-emerald-600' : 'text-blue-600' }}">{{ $fieldStudyPercent }}% completed</p>
                            @if ($fieldStudyPercent >= 100)
                                <span class="text-[11px] font-bold text-emerald-600">Complete</span>
                            @else
                                <span class="text-[11px] text-slate-400">{{ \App\Models\Student::hm(max(0, $fieldStudyTarget - (float) $student->field_study_hours)) }} remaining</span>
                            @endif
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div>
                                <p class="text-sm font-semibold text-slate-700">Internship Hours</p>
                                <p class="text-xs text-slate-400 mt-0.5">Target: {{ $internshipTarget }} hours</p>
                            </div>
                            <div class="text-right">
                                <p class="text-lg font-extrabold text-slate-800">{{ \App\Models\Student::hm($student->internship_hours) }}</p>
                                <p class="text-xs text-slate-400">of {{ $internshipTarget }} hrs</p>
                            </div>
                        </div>
                        <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full rounded-full transition-all duration-700 {{ $internshipPercent >= 100 ? 'bg-emerald-500' : 'bg-sky-500' }}"
                                 style="width: {{ $internshipPercent }}%"></div>
                        </div>
                        <div class="flex items-center justify-between mt-1.5">
                            <p class="text-[11px] font-semibold {{ $internshipPercent >= 100 ? 'text-emerald-600' : 'text-sky-600' }}">{{ $internshipPercent }}% completed</p>
                            @if ($internshipPercent >= 100)
                                <span class="text-[11px] font-bold text-emerald-600">Complete</span>
                            @else
                                <span class="text-[11px] text-slate-400">{{ \App\Models\Student::hm(max(0, $internshipTarget - (float) $student->internship_hours)) }} remaining</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- Deployment --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Deployment Information</h2>

                @if ($deployment)
                    <div class="mb-5 flex items-center justify-between p-3.5 rounded-xl
                                {{ $deployment->status === 'deployed' ? 'bg-blue-50 border border-blue-200' : ($deployment->status === 'completed' ? 'bg-emerald-50 border border-emerald-200' : 'bg-amber-50 border border-amber-200') }}">
                        <div class="flex items-center gap-2">
                            @if ($deployment->status === 'deployed')
                                <span class="w-2.5 h-2.5 rounded-full bg-blue-500 animate-pulse"></span>
                                <span class="text-sm font-bold text-blue-700">Currently Deployed</span>
                            @elseif ($deployment->status === 'completed')
                                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                                <span class="text-sm font-bold text-emerald-700">Deployment Completed</span>
                            @elseif ($deployment->status === 'pending')
                                <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                <span class="text-sm font-bold text-amber-700">Deployment Pending</span>
                            @else
                                <span class="w-2.5 h-2.5 rounded-full bg-slate-400"></span>
                                <span class="text-sm font-bold text-slate-600">{{ ucfirst($deployment->status ?? 'Unknown') }}</span>
                            @endif

                            @if ($deployment->program)
                                <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-slate-100 text-slate-600 border border-slate-200/50">
                                    {{ $deployment->program }}
                                </span>
                            @endif
                        </div>
                        <span class="text-xs text-slate-500 font-medium">
                            Deployed on: {{ $deployment->deployment_date ? \Carbon\Carbon::parse($deployment->deployment_date)->format('M d, Y') : '—' }}
                        </span>
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $deployment->partnerSchool?->school_name ?? 'No partner school assigned' }}</dd>
                        </div>
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating Principal</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $deployment->partnerSchool?->principal_name ?? '—' }}</dd>
                        </div>
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Academic Year</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $deployment->school_year ?? '—' }}</dd>
                        </div>
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Semester</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $deployment->semester ?? '—' }}</dd>
                        </div>
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Deployment Date</dt>
                            <dd class="text-sm font-semibold text-slate-800">
                                {{ $deployment->deployment_date ? \Carbon\Carbon::parse($deployment->deployment_date)->format('F j, Y') : '—' }}
                            </dd>
                        </div>
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Remarks</dt>
                            <dd class="text-sm text-slate-600">{{ $deployment->remarks ?? '—' }}</dd>
                        </div>
                    </dl>
                @else
                    <div class="text-center py-10">
                        <p class="text-sm font-bold text-slate-500">No Deployment Record Found</p>
                        <p class="text-xs text-slate-400 mt-1">This student is not currently linked to a deployment under your supervision.</p>
                    </div>
                @endif
            </div>

            {{-- Internship Documents (read only) --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <div class="mb-5">
                    <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Internship Documents (read only)</h2>
                    @if ($student->internship_status !== 'locked')
                        <p class="text-xs text-slate-400 mt-1">
                            Review status: <span class="font-semibold text-slate-600">{{ $student->internship_status_label }}</span>
                        </p>
                    @endif
                </div>

                @if ($student->internship_status === 'locked')
                    <p class="px-4 py-6 text-sm text-slate-400 italic">Internship documents are not available yet.</p>
                @else
                    @forelse ($internshipDefinitions->groupBy('phase') as $phase => $group)
                        <div class="{{ ! $loop->first ? 'mt-5' : '' }}">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">
                                {{ $phase === 'ongoing' ? 'Ongoing Requirements' : 'Initial Requirements' }}
                            </p>

                            <div class="divide-y divide-slate-50 rounded-xl border border-slate-100 overflow-hidden">
                                @foreach ($group as $definition)
                                    @php $submission = $submissions->get($definition->id); @endphp
                                    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                        <div>
                                            <p class="text-sm font-semibold text-slate-800">{{ $definition->name }}</p>
                                            <p class="text-[11px] font-semibold {{ $definition->is_required ? 'text-red-500' : 'text-slate-400' }}">
                                                {{ $definition->is_required ? 'Required' : 'Optional' }}
                                                @if ($submission?->submitted_at)
                                                    <span class="text-slate-400 font-medium">&middot; Submitted {{ \Carbon\Carbon::parse($submission->submitted_at)->format('M d, Y') }}</span>
                                                @endif
                                            </p>
                                            @if ($submission?->remarks)
                                                <p class="text-[11px] text-slate-500 mt-0.5"><span class="font-bold">Remarks:</span> {{ $submission->remarks }}</p>
                                            @endif
                                        </div>

                                        <div class="flex items-center gap-3">
                                            @if ($submission)
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ring-1
                                                    {{ $submission->status === 'approved' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                                       : ($submission->status === 'rejected' ? 'bg-red-50 text-red-600 ring-red-200'
                                                       : 'bg-amber-50 text-amber-700 ring-amber-200') }}">
                                                    {{ $submission->status === 'pending' ? 'Pending Review' : ucfirst($submission->status) }}
                                                </span>
                                                <a href="{{ route('supervisor.students.requirements.file', [$student, $submission]) }}" target="_blank"
                                                   class="text-blue-600 hover:text-blue-700 font-semibold text-xs">View File</a>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-50 text-slate-400 ring-1 ring-slate-200">Not Submitted</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="px-4 py-6 text-sm text-slate-400 italic">No Internship requirements have been configured yet.</p>
                    @endforelse
                @endif
            </div>

            {{-- Internship Clearance --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Internship Clearance</h2>

                @php
                    $internshipChecks = [
                        [
                            'ok'    => $student->internship_status === 'accepted',
                            'label' => 'Accepted for Internship',
                            'note'  => $student->internship_status_label,
                        ],
                        [
                            'ok'    => $hasApprovedInternshipDeployment,
                            'label' => 'Approved Internship deployment',
                            'note'  => $internshipDeployment?->partnerSchool?->school_name
                                        ?? ($hasApprovedInternshipDeployment ? 'Completed' : 'None assigned to you'),
                        ],
                        [
                            'ok'    => (bool) $allRequiredApproved,
                            'label' => 'All required Internship documents approved',
                            'note'  => $allRequiredApproved ? 'Complete' : 'Incomplete',
                        ],
                        [
                            'ok'    => (bool) $evaluation,
                            'label' => 'Final evaluation confirmed by you',
                            'note'  => $evaluation ? 'Confirmed ' . $evaluation->confirmed_at->format('M d, Y') : 'Not confirmed yet',
                        ],
                        [
                            'ok'    => $evalPassed,
                            'label' => 'Final grade passed (75 or higher)',
                            'note'  => $evaluation ? number_format((float) $evaluation->final_grade, 2) : '—',
                        ],
                        [
                            'ok'    => $coordinatorPassed,
                            'label' => 'Completion request from the coordinator',
                            'note'  => $coordinatorPassed
                                        ? 'Sent ' . \Carbon\Carbon::parse($student->internship_coordinator_passed_at)->format('M d, Y')
                                        : 'Not sent yet',
                        ],
                    ];
                @endphp

                {{-- Checklist --}}
                <ul class="space-y-2.5 mb-5">
                    @foreach ($internshipChecks as $check)
                        <li class="flex items-center justify-between gap-3 text-sm">
                            <span class="flex items-center gap-2.5 text-slate-700 font-semibold">
                                @if ($check['ok'])
                                    <span class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="20 6 9 17 4 12"/></svg>
                                    </span>
                                @else
                                    <span class="w-5 h-5 rounded-full bg-slate-100 flex items-center justify-center"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span></span>
                                @endif
                                {{ $check['label'] }}
                            </span>
                            <span class="text-xs {{ $check['ok'] ? 'text-emerald-600' : 'text-slate-500' }} font-semibold">{{ $check['note'] }}</span>
                        </li>
                    @endforeach
                </ul>

                {{-- Final grade card --}}
                @if ($evaluation)
                    <div class="rounded-xl border p-4 mb-5 flex flex-wrap items-center justify-between gap-3
                                {{ $evalPassed ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Final Grade</p>
                            <p class="text-2xl font-extrabold {{ $evalPassed ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ number_format((float) $evaluation->final_grade, 2) }}
                            </p>
                            <p class="text-[11px] text-slate-500">
                                Your score {{ number_format((float) $evaluation->supervisor_total_score, 2) }}
                                @if ($evaluation->other_evaluators_count > 0)
                                    &middot; {{ $evaluation->other_evaluators_count }} other evaluator{{ $evaluation->other_evaluators_count === 1 ? '' : 's' }}
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $evalPassed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                {{ $evalPassed ? 'PASSED' : 'FAILED' }}
                            </span>
                            <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}" class="text-xs font-bold text-blue-600 hover:underline">View evaluation</a>
                        </div>
                    </div>
                @endif

                {{-- Status --}}
                <div class="rounded-xl border border-slate-100 overflow-hidden">
                    <div class="divide-y divide-slate-50">
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="text-sm font-semibold text-slate-700">Your final evaluation</span>
                            @if ($evaluation)
                                <span class="text-xs font-semibold text-emerald-600">Confirmed on {{ $evaluation->confirmed_at->format('M d, Y') }}</span>
                            @else
                                <span class="text-xs font-semibold text-slate-500">Not confirmed yet</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="text-sm font-semibold text-slate-700">Coordinator completion request</span>
                            @if ($coordinatorPassed)
                                <span class="text-xs font-semibold text-emerald-600">Sent on {{ \Carbon\Carbon::parse($student->internship_coordinator_passed_at)->format('M d, Y') }}</span>
                            @else
                                <span class="text-xs font-semibold text-slate-500">Waiting</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="text-sm font-semibold text-slate-700">Your pass</span>
                            @if ($supPassedAt)
                                <span class="text-xs font-semibold text-emerald-600">Passed on {{ \Carbon\Carbon::parse($supPassedAt)->format('M d, Y') }}</span>
                            @elseif ($passPending)
                                <span class="text-xs font-semibold text-amber-700">Waiting for you</span>
                            @else
                                <span class="text-xs font-semibold text-slate-500">Not yet</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-3 bg-slate-50/60">
                            <span class="text-sm font-bold text-slate-800">Result</span>
                            @if ($student->is_internship_valid)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>VALID
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-bold border border-amber-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Not valid yet
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                <p class="mt-3 text-xs text-slate-500">
                    You confirm the final evaluation. The coordinator then sends the completion request. When you pass the student, the Internship is completed.
                </p>

                {{-- Pass action --}}
                <div class="mt-5 pt-4 border-t border-slate-100">
                    @if ($completed)
                        <div class="flex items-start gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 flex items-center justify-center flex-shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><polyline points="20 6 9 17 4 12"/></svg>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-emerald-700">Internship completed</p>
                                <p class="text-xs text-emerald-600 mt-0.5">The student is valid.</p>
                            </div>
                        </div>

                    @elseif ($passPending)
                        <form method="POST"
                              action="{{ route('supervisor.students.pass-internship', $student) }}"
                              onsubmit="return confirm('Pass this student for the Internship? This completes the Internship and makes the student valid.');"
                              class="flex flex-wrap items-center justify-between gap-3">
                            @csrf
                            @method('PATCH')

                            <p class="text-xs text-slate-600 max-w-md">The coordinator sent the completion request. Passing the student completes the Internship.</p>

                            <button type="submit" @disabled(! $canPassInternship)
                                    class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-colors duration-150
                                           {{ $canPassInternship
                                                ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow shadow-emerald-200'
                                                : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                                Pass Student
                            </button>
                        </form>

                        @unless ($canPassInternship)
                            <p class="mt-3 text-xs font-semibold text-amber-700">
                                {{ $internshipPassBlocker ?? 'This student has no open Internship deployment under you.' }}
                            </p>
                        @endunless

                    @elseif ($evaluation)
                        <p class="text-xs text-slate-500">Waiting for the coordinator to send the completion request.</p>

                    @else
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <p class="text-xs text-slate-500 max-w-md">The final observation and evaluation are done from the Evaluation page.</p>
                            <a href="{{ route('supervisor.evaluations.index') }}"
                               class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white shadow shadow-blue-200 transition-colors">
                                Go to Evaluations
                            </a>
                        </div>
                    @endif
                </div>
            </div>

        </div>
    </div>

</main>

<footer class="mt-8 border-t border-slate-100 bg-white">
    <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row items-center justify-between gap-2">
        <p class="text-[11px] text-slate-400">&copy; {{ date('Y') }} UCU · College of Teacher Education. All rights reserved.</p>
        <div class="flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
            <span class="text-[11px] font-semibold text-slate-400">InternTrack v1.0 — System Online</span>
        </div>
    </div>
</footer>

<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</body>
</html>