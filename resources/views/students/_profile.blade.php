@php
    $role   = $role ?? 'coordinator';
    $canAct = $role === 'coordinator';   // only the coordinator can pass, deploy or review

    [$homeRoute, $homeLabel, $indexRoute] = match ($role) {
        'supervisor'          => ['supervisor.dashboard', 'Dashboard', 'supervisor.students.index'],
        'program-head'        => ['program-head.dashboard', 'Dashboard', 'program-head.students.index'],
        'supervising-teacher' => ['supervising-teacher.dashboard', 'Dashboard', 'supervising-teacher.students.index'],
        'teacher'             => ['teacher.dashboard', 'Dashboard', 'teacher.students.index'],
        'admin'               => ['admin.dashboard', 'Dashboard', 'admin.student-records.index'],
        default               => ['coordinator.dashboard', 'Dashboard', 'coordinator.students.index'],
    };

    /*
    |--------------------------------------------------------------------------
    | One stage only: Field Study students see Field Study, Internship students
    | see Internship. The two are never shown together.
    |--------------------------------------------------------------------------
    */
    $isInternship = $isInternship ?? $student->is_internship_track;
    $stageName    = $isInternship ? 'Internship' : 'Field Study';

    $deployments      = $student->deployments->sortBy('id')->values();
    $stageDeployments = $deployments->where('program', $stageName)->values();
    $stageDep         = $stageDeployments->where('status', '!=', 'cancelled')->last();

    $stageDone = $isInternship
        ? (bool) $student->internship_completed_at
        : (bool) $student->field_study_completed_at;

    $hasOpenDeployment = $stageDeployments->contains(
        fn ($d) => ! $d->completed_at && $d->status !== 'cancelled'
    );

    $definitions           = $definitions ?? collect();
    $submissions           = $submissions ?? collect();
    $ongoingSubmissions    = $ongoingSubmissions ?? collect();
    $internshipDefinitions = $internshipDefinitions ?? collect();

    // From the controller (the Student model is the single source of truth)
    $fieldStudyBlocker    = $fieldStudyBlocker ?? null;
    $fieldStudyBreakdown  = $fieldStudyBreakdown ?? null;
    $internshipBlocker    = $internshipBlocker ?? null;
    $internshipEvaluation = $internshipEvaluation ?? null;

    $passingGrade = (float) config('grading.passing_grade', 75);

    $isInitialPhase = fn ($d) => in_array($d->phase, [null, '', 'initial'], true);

    /*
    |--------------------------------------------------------------------------
    | Field Study state (only used for Field Study students)
    |--------------------------------------------------------------------------
    */
    $fieldStudyPassed = (bool) $student->field_study_completed_at;
    $activeFieldStudy = ! $isInternship && $stageDep && $stageDep->supervisor_id && ! $stageDep->completed_at;
       $hoursMet         = \App\Models\Student::reached($student->field_study_hours, $fieldStudyTarget);

    $fsInitial  = $definitions->filter($isInitialPhase)->values();
    $fsOngoing  = $definitions->where('phase', 'ongoing')->values();
    $fsOngoing1 = $fsOngoing->filter(fn ($d) => ($d->level ?? 1) === 1)->values();
    $fsOngoing2 = $fsOngoing->filter(fn ($d) => ($d->level ?? 1) === 2)->values();

    $fsOngoingSubs = $fsOngoing->flatMap(fn ($d) => $ongoingSubmissions->get($d->id, collect()));
    $fsWaiting     = $fsOngoingSubs->whereIn('status', ['pending', 'resubmitted', 'rejected'])->count();
    $fsApproved    = $fsOngoingSubs->where('status', 'approved')->count();

    $requirementsMet = $fsOngoing->where('is_required', true)->isEmpty()
        || ($fsOngoingSubs->isNotEmpty() && $fsWaiting === 0);

    $schoolForm  = $student->fieldStudySchoolGrade;
        $fsTotal     = $student->fieldStudyTotal();
    $fsFinal     = $fsTotal['grade'];

    // The model decides. The button needs a deployment AND no blocker.
    $canClearFieldStudy = $activeFieldStudy && $fieldStudyBlocker === null;

    $clearConfirm = ($hoursMet && $requirementsMet)
        ? 'Pass this student for Field Study? Field Study will be marked as completed and the student moves to Internship.'
        : 'Hours or ongoing documents are not complete yet. Pass this student for Field Study anyway? Field Study will be marked as completed and the student moves to Internship.';

    /*
    |--------------------------------------------------------------------------
    | Internship state (only used for Internship students)
    |--------------------------------------------------------------------------
    */
    $internshipInitial = $internshipDefinitions->filter($isInitialPhase)->values();
    $internshipOngoing = $internshipDefinitions->where('phase', 'ongoing')->values();

    $requiredInternship = $internshipInitial->where('is_required', true);

    $approvedInternship = $requiredInternship
        ->filter(fn ($d) => optional($submissions->get($d->id))->status === 'approved')
        ->count();

    $allInternshipApproved = $requiredInternship
        ->every(fn ($d) => optional($submissions->get($d->id))->status === 'approved');

    $internshipDeploymentApproved = (bool) ($student->internshipDeployment && $student->internshipDeployment->supervisor_id);

    $coordinatorPassed  = (bool) $student->internship_coordinator_passed_at;
    $canCoordinatorPass = $internshipBlocker === null;
    $evalPassed         = $internshipEvaluation && $internshipEvaluation->result === 'passed';
        $passPending        = $student->is_internship_pass_pending;
    $internshipActivities = $isInternship ? \App\Models\Activity::summaryFor($student, 'Internship') : null;

    /*
    |--------------------------------------------------------------------------
    | Requirement card (only the current stage)
    |--------------------------------------------------------------------------
    */
    $requirementCards = $isInternship
        ? [[
            'id'      => 'internship-requirements',
            'title'   => 'Internship Requirements',
            'status'  => $student->internship_status_label,
            'review'  => $canAct ? route('coordinator.requirements.review.show', ['student' => $student, 'stage' => 'Internship']) : null,
            'summary' => $requiredInternship->count() > 0
                            ? ['text' => $approvedInternship . '/' . $requiredInternship->count() . ' initial required approved', 'ok' => $allInternshipApproved]
                            : null,
            'groups'  => [
                ['label' => 'Initial Requirements', 'type' => 'initial', 'defs' => $internshipInitial],
                ['label' => 'Ongoing Requirements', 'type' => 'ongoing', 'defs' => $internshipOngoing],
            ],
            'empty'   => 'No Internship requirements have been configured yet.',
        ]]
        : [[
            'id'      => 'requirements',
            'title'   => 'Field Study Requirements',
            'status'  => $student->field_study_status_label,
            'review'  => $canAct ? route('coordinator.requirements.review.show', $student) : null,
            'summary' => null,
            'groups'  => [
                ['label' => 'Initial Requirements',    'type' => 'initial', 'defs' => $fsInitial],
                ['label' => 'Field Study 1 · Ongoing', 'type' => 'ongoing', 'defs' => $fsOngoing1],
                ['label' => 'Field Study 2 · Ongoing', 'type' => 'ongoing', 'defs' => $fsOngoing2],
            ],
            'empty'   => 'No Field Study requirements have been configured yet.',
        ]];
@endphp


    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-xs text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route($homeRoute) }}" class="hover:text-blue-600 transition-colors">{{ $homeLabel }}</a>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="9 18 15 12 9 6"/></svg>
        <a href="{{ route($indexRoute) }}" class="hover:text-blue-600 transition-colors">Students</a>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="9 18 15 12 9 6"/></svg>
        <span class="text-slate-600 font-semibold">{{ $student->first_name }} {{ $student->last_name }}</span>
    </nav>

    <x-flash />

    @includeIf('students.extras.' . $role)

    {{-- ── Profile Hero Card ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="h-1.5 w-full bg-gradient-to-r from-blue-500 via-blue-400 to-sky-400"></div>

        <div class="px-6 py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-5">
            <div class="flex items-center gap-5">
                <x-student-avatar :student="$student" size="lg" />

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

                        <span class="text-xs font-semibold text-slate-500">
                            {{ $student->program ?: 'No program' }}
                            &middot;
                            {{ $student->block ? 'Block ' . $student->block : 'No block' }}
                        </span>

                        @if ($student->is_eligible)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Eligible
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-red-50 text-red-600 text-[11px] font-bold border border-red-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-red-400"></span>Not Eligible
                            </span>
                        @endif

                        {{-- Current stage badge --}}
                        @if ($isInternship)
                            @if ($student->is_internship_valid)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="20 6 9 17 4 12"/></svg>
                                    Internship Valid
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-sky-50 text-sky-700 text-[11px] font-bold border border-sky-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>Internship
                                </span>
                            @endif
                        @else
                            @if ($fieldStudyPassed)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="20 6 9 17 4 12"/></svg>
                                    Field Study Passed
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-bold border border-blue-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>Field Study
                                </span>
                            @endif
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

            @if ($canAct)
            <div class="flex flex-wrap items-center gap-2">
                @if ($isInternship)
                    <a href="{{ route('coordinator.grades.internship.show', $student) }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border-2 border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 text-sm font-semibold transition-all duration-150">
                        Internship Result
                    </a>
                @else
                    <a href="{{ route('coordinator.grades.field-study', ['search' => $student->student_number]) }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border-2 border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 text-sm font-semibold transition-all duration-150">
                        Field Study Grades
                    </a>
                @endif

                @if ($stageDeployments->isNotEmpty())
                    <a href="{{ route('coordinator.deployments.show', $stageDeployments->last()->id) }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border-2 border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-sm font-semibold transition-all duration-150 focus:outline-none focus:ring-2 focus:ring-indigo-300 focus:ring-offset-1">
                        View Latest Deployment
                    </a>
                @else
                    <a href="{{ route('coordinator.deployments.index') }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150">
                        Awaiting Student Request
                    </a>
                @endif
            </div>
            @endif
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
                        ['label' => 'Program',      'value' => $student->program ?: '—'],
                        ['label' => 'Program Type', 'value' => $student->program_type ? ucfirst(str_replace('_', ' ', $student->program_type)) : '—'],
                        ['label' => 'Year Level',   'value' => $student->year_level ?: '—'],
                        ['label' => 'Block',        'value' => $student->block ? 'Block ' . $student->block : '—'],
                        ['label' => 'Course Code',  'value' => $student->block_course_code ?: '—'],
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
                        <dd>
                            @if (\App\Support\StudentEmail::verified($student->user))
                                <span class="inline-block rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">Email verified</span>
                            @else
                                <span class="inline-block rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700">Email not verified</span>
                            @endif
                        </dd>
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
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Registered</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $student->created_at ? $student->created_at->format('M d, Y') : '—' }}</dd>
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Last Updated</dt>
                        <dd class="text-sm text-slate-500">{{ $student->updated_at ? $student->updated_at->format('M d, Y · g:i A') : '—' }}</dd>
                    </div>
                </dl>
            </div>

        </div>

        {{-- RIGHT --}}
        <div class="lg:col-span-2 flex flex-col gap-6">

                       {{-- ── Hours Progress (current stage only) ── --}}
            @php
                $hours   = (float) ($isInternship ? $student->internship_hours : $student->field_study_hours);
                $target  = $isInternship ? $internshipTarget : $fieldStudyTarget;
                $percent = $isInternship ? $internshipPercent : $fieldStudyPercent;
            @endphp
            <div id="hours" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Hours Progress</h2>

                <div class="flex items-center justify-between mb-2">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">{{ $stageName }} Hours</p>
                        <p class="text-xs text-slate-400 mt-0.5">Target: {{ $target }} hours</p>
                    </div>
                    <div class="text-right">
                        <p class="text-lg font-extrabold text-slate-800">{{ \App\Models\Student::hm($hours) }}</p>
                        <p class="text-xs text-slate-400">of {{ $target }} hrs</p>
                    </div>
                </div>
                <div class="h-3 bg-slate-100 rounded-full overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-700 {{ $percent >= 100 ? 'bg-emerald-500' : ($isInternship ? 'bg-sky-500' : 'bg-blue-500') }}"
                         style="width: {{ $percent }}%"></div>
                </div>
                <div class="flex items-center justify-between mt-1.5">
                    <p class="text-[11px] font-semibold {{ $percent >= 100 ? 'text-emerald-600' : ($isInternship ? 'text-sky-600' : 'text-blue-600') }}">{{ $percent }}% completed</p>
                    @if ($percent >= 100)
                        <span class="text-[11px] font-bold text-emerald-600">Complete</span>
                    @else
                        <span class="text-[11px] text-slate-400">{{ \App\Models\Student::hm(max(0, $target - $hours)) }} remaining</span>
                    @endif
                </div>
            </div>

            {{-- ── Requirement card (current stage only) ── --}}
            @foreach ($requirementCards as $card)
                <div id="{{ $card['id'] }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                        <div>
                            <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">{{ $card['title'] }}</h2>
                            <p class="text-xs text-slate-400 mt-1">
                                Review status: <span class="font-semibold text-slate-600">{{ $card['status'] }}</span>
                            </p>
                        </div>

                        <div class="flex items-center gap-3">
                            @if ($card['summary'])
                                <span class="text-xs font-semibold {{ $card['summary']['ok'] ? 'text-emerald-600' : 'text-slate-400' }}">{{ $card['summary']['text'] }}</span>
                            @endif

                            @if ($card['review'])
                            <a href="{{ $card['review'] }}"
                               class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold transition-colors">
                                Open Full Review
                            </a>
                            @endif
                        </div>
                    </div>

                    @php $visibleGroups = collect($card['groups'])->filter(fn ($g) => $g['defs']->isNotEmpty())->values(); @endphp

                    @forelse ($visibleGroups as $group)
                        <div class="{{ ! $loop->first ? 'mt-5' : '' }}">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-2">{{ $group['label'] }}</p>

                            <div class="divide-y divide-slate-50 rounded-xl border border-slate-100 overflow-hidden">
                                @foreach ($group['defs'] as $definition)

                                    @if ($group['type'] === 'initial')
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
                                                    @php
                                                        $fileUrl = $role === 'coordinator'
                                                            ? route('coordinator.requirements.review.file', $submission)
                                                            : ($role === 'supervisor' ? route('supervisor.students.requirements.file', [$student, $submission]) : null);
                                                    @endphp
                                                    @if ($fileUrl)
                                                        <a href="{{ $fileUrl }}" target="_blank"
                                                           class="text-blue-600 hover:text-blue-700 font-semibold text-xs">View File</a>
                                                    @endif
                                                @else
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-50 text-slate-400 ring-1 ring-slate-200">Not Submitted</span>
                                                @endif
                                            </div>
                                        </div>

                                    @else
                                        @php
                                            $files    = $ongoingSubmissions->get($definition->id, collect());
                                            $fTotal   = $files->count();
                                            $fOk      = $files->where('status', 'approved')->count();
                                            $fWaiting = $files->whereIn('status', ['pending', 'resubmitted'])->count();
                                            $fRej     = $files->where('status', 'rejected')->count();
                                        @endphp
                                        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                                            <div>
                                                <p class="text-sm font-semibold text-slate-800">{{ $definition->name }}</p>
                                                <p class="text-[11px] font-semibold {{ $definition->is_required ? 'text-red-500' : 'text-slate-400' }}">
                                                    {{ $definition->is_required ? 'Required' : 'Optional' }}
                                                    <span class="text-slate-400 font-medium">
                                                        &middot; {{ $fTotal }} file{{ $fTotal === 1 ? '' : 's' }}
                                                        @if ($fTotal > 0) &middot; {{ $fOk }} approved @endif
                                                    </span>
                                                </p>
                                            </div>

                                            <div class="flex items-center gap-2">
                                                @if ($fTotal === 0)
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-50 text-slate-400 ring-1 ring-slate-200">Not Submitted</span>
                                                @else
                                                    @if ($fWaiting > 0)
                                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ring-1 bg-amber-50 text-amber-700 ring-amber-200">{{ $fWaiting }} to review</span>
                                                    @endif
                                                    @if ($fRej > 0)
                                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ring-1 bg-red-50 text-red-600 ring-red-200">{{ $fRej }} rejected</span>
                                                    @endif
                                                    @if ($fWaiting === 0 && $fRej === 0)
                                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ring-1 bg-emerald-50 text-emerald-700 ring-emerald-200">All approved</span>
                                                    @endif
                                                @endif
                                            </div>
                                        </div>
                                    @endif

                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="px-4 py-6 text-sm text-slate-400 italic">{{ $card['empty'] }}</p>
                    @endforelse
                </div>
            @endforeach

            {{-- ══════════════ FIELD STUDY STUDENTS: Field Study Clearance ══════════════ --}}
            @unless ($isInternship)
                <div id="clearance" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Field Study Clearance</h2>

                    @if ($fieldStudyPassed)
                        <div class="flex items-start gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 flex items-center justify-center flex-shrink-0">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><polyline points="20 6 9 17 4 12"/></svg>
                            </div>
                            <div>
                                <p class="text-sm font-bold text-emerald-700">Field Study passed</p>
                                <p class="text-xs text-emerald-600 mt-0.5">
                                    Completed {{ \Carbon\Carbon::parse($student->field_study_completed_at)->format('F j, Y') }}.
                                </p>
                            </div>
                        </div>
                    @else
                        @php
                            $checks = [
                                [
                                    'ok'    => (bool) $activeFieldStudy,
                                    'label' => 'Field Study deployment',
                                    'note'  => $activeFieldStudy
                                                ? ($stageDep->partnerSchool?->school_name ?? 'Deployed')
                                                : 'Not deployed yet',
                                ],
                                [
                                    'ok'    => $hoursMet,
                                    'label' => 'Field Study hours',
                                    'note'  => \App\Models\Student::hm($student->field_study_hours) . ' of ' . $fieldStudyTarget . ' hrs',
                                ],
                                [
                                    'ok'    => $requirementsMet,
                                    'label' => 'Field Study ongoing documents approved',
                                    'note'  => $fsOngoingSubs->isEmpty()
                                                ? ($fsOngoing->where('is_required', true)->isEmpty() ? 'None required' : 'Nothing submitted yet')
                                                : $fsApproved . ' approved · ' . $fsWaiting . ' still open',
                                ],
                                [
                                    'ok'    => (bool) $fieldStudyBreakdown,
                                    'label' => 'Field Study activities graded',
                                    'note'  => $fieldStudyBreakdown ? number_format($fieldStudyBreakdown['activities'], 2) : 'Not graded',
                                ],
                                [
                                    'ok'    => (bool) ($schoolForm && $schoolForm->isComplete() && $schoolForm->isConfirmed()),
                                    'label' => 'School grading form submitted and confirmed by you',
                                    'note'  => (! $schoolForm || ! $schoolForm->submitted_at)
                                                ? 'Not submitted'
                                                : ($schoolForm->isConfirmed()
                                                    ? 'Total Points ' . number_format((float) $schoolForm->school_grade, 2)
                                                    : 'Needs your check'),
                                ],
                                [
                                    'ok'    => $fsFinal !== null && $fsFinal >= $passingGrade,
                                    'label' => 'Final grade ' . number_format($passingGrade, 0) . ' or higher',
                                    'note'  => $fsFinal !== null ? number_format($fsFinal, 2) : '—',
                                ],
                            ];
                        @endphp

                        <ul class="space-y-2.5 mb-5">
                            @foreach ($checks as $check)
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

                        @if ($canAct && $schoolForm && $schoolForm->submitted_at)
                            <p class="mb-4 text-xs text-slate-500">
                                <a href="{{ route('coordinator.field-study-forms.show', $student) }}" class="font-bold text-blue-600 hover:underline">
                                    {{ $schoolForm->isConfirmed() ? 'View the grading form' : 'Review and confirm the grading form' }}
                                </a>
                            </p>
                        @endif

                        @if ($canAct)
                        <form method="POST"
                              action="{{ route('coordinator.students.complete-field-study', $student) }}"
                              onsubmit="return confirm(@js($clearConfirm));"
                              class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-slate-100">
                            @csrf
                            @method('PATCH')

                            <p class="text-xs text-slate-500 max-w-md">Needs an approved deployment, the confirmed school grading form and a final grade of {{ number_format($passingGrade, 0) }} or higher. Passing completes Field Study</p>

                            <button type="submit" @disabled(! $canClearFieldStudy)
                                    class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-colors duration-150
                                           {{ $canClearFieldStudy
                                                ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow shadow-emerald-200'
                                                : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                                Pass Student
                            </button>
                        </form>
                        @endif

                        @if (! $activeFieldStudy)
                            <p class="mt-3 text-xs font-semibold text-amber-700">The student needs an approved Field Study deployment before this can be done.</p>
                        @elseif ($fieldStudyBlocker)
                            <p class="mt-3 text-xs font-semibold text-amber-700">
                                {{ $fieldStudyBlocker }}
                                @if ($canAct)<a href="{{ route('coordinator.grades.field-study', ['search' => $student->student_number]) }}" class="text-blue-600 hover:underline">Open grades</a>@endif
                            </p>
                        @endif
                    @endif
                </div>
            @endunless

            {{-- ══════════════ INTERNSHIP STUDENTS: Internship Clearance ══════════════ --}}
            @if ($isInternship)
                <div id="internship-clearance" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Internship Clearance</h2>

                    <ul class="space-y-2.5 mb-5">
                        @php
                            $internshipChecks = [
                                [
                                    'ok'    => $student->internship_status === 'accepted',
                                    'label' => 'Initial Internship requirements accepted',
                                    'note'  => $student->internship_status_label,
                                ],
                                [
                                    'ok'    => $internshipDeploymentApproved || $coordinatorPassed,
                                    'label' => 'Approved Internship deployment',
                                    'note'  => $internshipDeploymentApproved
                                                ? ($student->internshipDeployment->partnerSchool?->school_name ?? 'Deployed')
                                                : ($coordinatorPassed ? 'Completed' : 'Not deployed yet'),
                                ],
                                [
                                    'ok'    => $allInternshipApproved,
                                    'label' => 'All required initial Internship documents approved',
                                    'note'  => $requiredInternship->count() > 0
                                                ? $approvedInternship . ' of ' . $requiredInternship->count()
                                                : 'None required',
                                ],
                                [
                                    'ok'    => (bool) $internshipEvaluation,
                                    'label' => 'Final evaluation confirmed by the supervisor',
                                    'note'  => $internshipEvaluation ? 'Confirmed ' . $internshipEvaluation->confirmed_at->format('M d, Y') : 'Not confirmed yet',
                                ],
                                [
                                                                       'ok'    => $internshipActivities['checked'] > 0 && $internshipActivities['required_done'],
                                    'label' => 'Internship activities graded by you',
                                    'note'  => $internshipActivities['total'] > 0
                                                ? $internshipActivities['checked'] . ' of ' . $internshipActivities['total'] . ' graded'
                                                : 'None scheduled',
                                ],
                                [
                                    'ok'    => $evalPassed,
                                    'label' => 'Final grade',
                                    'note'  => $internshipEvaluation ? number_format((float) $internshipEvaluation->final_grade, 2) : '—',
                                ],
                                [
                                    // Informational only
                                    'ok'    => \App\Models\Student::reached($student->internship_hours, $internshipTarget),
                                    'label' => 'Internship hours',
                                    'note'  => \App\Models\Student::hm($student->internship_hours) . ' of ' . $internshipTarget . ' hrs',
                                ],
                            ];
                        @endphp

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

                    {{-- Final grade summary --}}
                    @if ($internshipEvaluation)
                        <div class="rounded-xl border p-4 mb-5 flex flex-wrap items-center justify-between gap-3
                                    {{ $evalPassed ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Final Grade</p>
                                <p class="text-2xl font-extrabold {{ $evalPassed ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ number_format((float) $internshipEvaluation->final_grade, 2) }}
                                </p>
                                <p class="text-[11px] text-slate-500">
                                    Supervisor {{ number_format((float) $internshipEvaluation->supervisor_total_score, 2) }}
                                    @if ($internshipEvaluation->other_evaluators_count > 0)
                                        &middot; {{ $internshipEvaluation->other_evaluators_count }} other evaluator{{ $internshipEvaluation->other_evaluators_count === 1 ? '' : 's' }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex flex-col items-end gap-2">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $evalPassed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                    {{ $evalPassed ? 'PASSED' : 'FAILED' }}
                                </span>
                                @if ($canAct)<a href="{{ route('coordinator.grades.internship.show', $student) }}" class="text-xs font-bold text-blue-600 hover:underline">View full result</a>@endif
                            </div>
                        </div>
                    @endif

                    {{-- Status --}}
                    <div class="rounded-xl border border-slate-100 overflow-hidden">
                        <div class="divide-y divide-slate-50">
                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                <span class="text-sm font-semibold text-slate-700">Coordinator pass (completion request)</span>
                                @if ($coordinatorPassed)
                                    <span class="text-xs font-semibold text-emerald-600">
                                        Sent on {{ \Carbon\Carbon::parse($student->internship_coordinator_passed_at)->format('M d, Y') }}
                                    </span>
                                @else
                                    <span class="text-xs font-semibold text-slate-500">Not yet passed</span>
                                @endif
                            </div>
                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                <span class="text-sm font-semibold text-slate-700">Supervisor pass</span>
                                @if ($student->internship_supervisor_passed_at)
                                    <span class="text-xs font-semibold text-emerald-600">
                                        Passed on {{ \Carbon\Carbon::parse($student->internship_supervisor_passed_at)->format('M d, Y') }}
                                    </span>
                                @elseif ($passPending)
                                    <span class="text-xs font-semibold text-amber-700">Waiting for the supervisor</span>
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
                        The supervisor confirms the final evaluation. You pass the student, which sends the completion request. The Internship is completed when the supervisor passes the student.
                    </p>

                    {{-- Pass action --}}
                    <div class="mt-5 pt-4 border-t border-slate-100">
                        @if ($student->internship_completed_at)
                            <div class="flex items-start gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                                <div class="w-9 h-9 rounded-xl bg-emerald-100 flex items-center justify-center flex-shrink-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><polyline points="20 6 9 17 4 12"/></svg>
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-emerald-700">Internship completed</p>
                                    <p class="text-xs text-emerald-600 mt-0.5">Both passes are done and the student is completed.</p>
                                </div>
                            </div>
                        @elseif ($passPending)
                            <div class="flex items-start gap-3 p-4 rounded-xl bg-amber-50 border border-amber-200">
                                <div>
                                    <p class="text-sm font-bold text-amber-800">Waiting for the supervisor</p>
                                    <p class="text-xs text-amber-700 mt-0.5">The completion request was sent. The Internship is completed when the supervisor passes the student.</p>
                                </div>
                            </div>
                        @elseif (! $canAct)
                            <p class="text-xs text-slate-500">The coordinator passes the student first, then the supervisor completes the Internship.</p>
                        @else
                            <form method="POST"
                                  action="{{ route('coordinator.students.pass-internship', $student) }}"
                                  onsubmit="return confirm('Pass this student and send the completion request to the supervisor? The Internship is completed when the supervisor passes the student.');"
                                  class="flex flex-wrap items-center justify-between gap-3">
                                @csrf
                                @method('PATCH')

                                <p class="text-xs text-slate-500 max-w-md">Allowed only when the evaluation is confirmed and the final grade passed. This sends the request to the supervisor.</p>

                                <button type="submit"
                                        @disabled(! $canCoordinatorPass)
                                        class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-colors duration-150
                                               {{ $canCoordinatorPass
                                                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow shadow-emerald-200'
                                                    : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                                    Pass Student
                                </button>
                            </form>

                            @unless ($canCoordinatorPass)
                                <p class="mt-3 text-xs font-semibold text-amber-700">{{ $internshipBlocker }}</p>
                            @endunless
                        @endif
                    </div>
                </div>
            @endif

            {{-- ── Deployment History (current stage only) ── --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">{{ $stageName }} Deployment</h2>

                @forelse ($stageDeployments as $dep)
                    @php
                        if ($dep->status === 'cancelled') {
                            $depLabel = 'Cancelled';
                            $depBadge = 'bg-slate-100 text-slate-500';
                            $depDot   = 'bg-slate-400';
                        } elseif ($dep->completed_at) {
                            $depLabel = 'Completed';
                            $depBadge = 'bg-emerald-50 text-emerald-700';
                            $depDot   = 'bg-emerald-500';
                        } elseif ($dep->supervisor_id) {
                            $depLabel = 'Deployed';
                            $depBadge = 'bg-blue-50 text-blue-700';
                            $depDot   = 'bg-blue-500';
                        } else {
                            $depLabel = 'Pending Approval';
                            $depBadge = 'bg-amber-50 text-amber-700';
                            $depDot   = 'bg-amber-500';
                        }
                    @endphp

                    <div class="rounded-xl border border-slate-100 p-4 {{ ! $loop->first ? 'mt-4' : '' }}">
                        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-slate-100 text-slate-600 border border-slate-200/50">{{ $dep->program }}</span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $depBadge }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $depDot }}"></span>{{ $depLabel }}
                                </span>
                            </div>
                            @if ($canAct)<a href="{{ route('coordinator.deployments.show', $dep->id) }}" class="text-xs font-bold text-blue-600 hover:underline">View</a>@endif
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Partner School</dt>
                                <dd class="text-sm font-semibold text-slate-800">{{ $dep->partnerSchool?->school_name ?? '—' }}</dd>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Supervisor</dt>
                                <dd class="text-sm font-semibold text-slate-800">
                                    @if ($dep->supervisor)
                                        {{ $dep->supervisor->first_name }} {{ $dep->supervisor->last_name }}
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">School Year / Semester</dt>
                                <dd class="text-sm font-semibold text-slate-800">{{ $dep->school_year ?? '—' }} &middot; {{ $dep->semester ?? '—' }}</dd>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $dep->completed_at ? 'Completed On' : 'Deployed On' }}</dt>
                                <dd class="text-sm font-semibold text-slate-800">
                                    @if ($dep->completed_at)
                                        {{ $dep->completed_at->format('F j, Y') }}
                                    @elseif ($dep->deployment_date)
                                        {{ $dep->deployment_date->format('F j, Y') }}
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>

                            @php
                                $assignedDays = $dep->assigned_days;
                                if (is_string($assignedDays)) {
                                    $decoded = json_decode($assignedDays, true);
                                    $assignedDays = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $assignedDays)));
                                }
                                $assignedDays = is_iterable($assignedDays) ? collect($assignedDays)->filter()->values() : collect();
                            @endphp

                            @if ($dep->supervisor_id && $dep->status !== 'cancelled' && $assignedDays->isNotEmpty())
                                <div class="flex flex-col gap-1 sm:col-span-2">
                                    <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Assigned Days</dt>
                                    <dd class="flex flex-wrap gap-1.5">
                                        @foreach ($assignedDays as $assignedDay)
                                            <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-blue-50 text-blue-600 border border-blue-100">{{ ucfirst(substr($assignedDay, 0, 3)) }}</span>
                                        @endforeach
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                @empty
                    <div class="flex flex-col items-center justify-center gap-4 py-10 text-slate-400">
                        <div class="text-center">
                            <p class="text-sm font-bold text-slate-500">Not Yet Deployed</p>
                            <p class="text-xs text-slate-400 mt-1 max-w-xs">This student has not been assigned to a partner school for {{ $stageName }} yet.</p>
                        </div>
                    </div>
                @endforelse

                @if ($canAct && ! $hasOpenDeployment && ! $stageDone)
                    <div class="mt-5 pt-4 border-t border-slate-100 flex justify-end">
                        <a href="{{ route('coordinator.deployments.create', ['student_id' => $student->id]) }}"
                           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors duration-150 shadow shadow-blue-200 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1">
                            Deploy This Student
                        </a>
                    </div>
                @endif
            </div>

        </div>
    </div>
