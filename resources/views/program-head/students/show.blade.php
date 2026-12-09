{{-- resources/views/program-head/students/show.blade.php --}}
{{-- Read-only. No pass, deploy, review or grading actions. --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $student->first_name }} {{ $student->last_name }} – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $stageDone = $isCompleted;
    $fmt = fn ($n) => $n === null ? '—' : number_format((float) $n, 2);

    $resultBadge = fn ($result) => $result === null
        ? ['—', 'bg-slate-100 text-slate-500']
        : (in_array(strtolower((string) $result), ['passed', 'pass'], true)
            ? ['PASSED', 'bg-emerald-100 text-emerald-700']
            : ['FAILED', 'bg-rose-100 text-rose-700']);
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include(($sp ?? 'program-head') . '.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- Breadcrumb --}}
    <nav class="flex items-center gap-2 text-xs text-slate-400" aria-label="Breadcrumb">
        <a href="{{ route(($sp ?? 'program-head') . '.students.index') }}" class="hover:text-blue-600 transition-colors">Students</a>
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
                        {{ $student->middle_name ? strtoupper(substr($student->middle_name, 0, 1)) . '.' : '' }}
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
                            @if ($student->field_study_completed_at)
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

            <a href="{{ route(($sp ?? 'program-head') . '.students.index') }}"
               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors duration-150">
                Back to Students
            </a>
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
                        ['label' => 'Full Name',     'value' => trim("{$student->first_name} " . ($student->middle_name ? $student->middle_name . ' ' : '') . $student->last_name)],
                        ['label' => 'Student No.',   'value' => $student->student_number],
                        ['label' => 'Reference No.', 'value' => $student->reference_number ?? '—'],
                        ['label' => 'Program',       'value' => $student->program ?: '—'],
                        ['label' => 'Program Type',  'value' => $student->program_type ? ucfirst(str_replace('_', ' ', $student->program_type)) : '—'],
                        ['label' => 'Year Level',    'value' => $student->year_level ?: '—'],
                        ['label' => 'Block',         'value' => $student->block ? 'Block ' . $student->block : 'No block yet'],
                        ['label' => 'Course code',   'value' => $student->block_course_code ?: ($student->block ? 'No code yet' : '—')],
                    ] as $row)
                        <div class="flex flex-col gap-0.5">
                            <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $row['label'] }}</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $row['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>

                {{-- Block: the Program Head can change it until the student is accepted --}}
                @if (($sp ?? 'program-head') === 'program-head')
                    <div class="mt-5 border-t border-slate-100 pt-4">
                        @if (session('success'))<p class="mb-2 text-xs font-semibold text-emerald-600">{{ session('success') }}</p>@endif
                        @if (session('error'))<p class="mb-2 text-xs font-semibold text-red-600">{{ session('error') }}</p>@endif

                        @if ($student->block_locked)
                            <p class="text-xs font-semibold text-amber-600">Accepted, so the block is locked. Only the admin can change it.</p>
                        @elseif (empty($studentBlocks))
                            <p class="text-xs font-semibold text-amber-600">The admin has not added blocks for {{ $student->program }} yet.</p>
                        @else
                            <form method="POST" action="{{ route('program-head.students.block', $student) }}" class="flex items-center gap-2">
                                @csrf @method('PUT')
                                <select name="block" required class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                    <option value="">Move to block</option>
                                    @foreach ($studentBlocks as $b)<option value="{{ $b }}" @selected($student->block === $b)>Block {{ $b }}</option>@endforeach
                                </select>
                                <button class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">Change block</button>
                            </form>
                        @endif

                        @if ($student->blockChanges->isNotEmpty())
                            <ul class="mt-3 space-y-1 text-[11px] text-slate-400">
                                @foreach ($student->blockChanges->take(5) as $ch)
                                    <li>{{ $ch->created_at->format('M d, Y g:i A') }}: {{ $ch->old_block ? 'Block ' . $ch->old_block : 'no block' }} &rarr; Block {{ $ch->new_block }}
                                        by {{ $ch->user?->name ?? 'unknown' }}{{ $ch->by_admin ? ' (admin)' : '' }}{{ $ch->reason ? ' · ' . $ch->reason : '' }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
            </div>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Account &amp; Contact</h2>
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

            {{-- ── Hours Progress ── --}}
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

            {{-- ── Requirements (read-only) ── --}}
            <div id="requirements" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">{{ $requirementTitle }}</h2>
                        <p class="text-xs text-slate-400 mt-1">
                            Review status: <span class="font-semibold text-slate-600">{{ $requirementStatus }}</span>
                        </p>
                    </div>

                    @if ($requirementSummary)
                        <span class="text-xs font-semibold {{ $requirementSummary['ok'] ? 'text-emerald-600' : 'text-slate-400' }}">{{ $requirementSummary['text'] }}</span>
                    @endif
                </div>

                @php $visibleGroups = collect($requirementGroups)->filter(fn ($g) => $g['defs']->isNotEmpty())->values(); @endphp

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

                                        @if ($submission)
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold ring-1
                                                {{ $submission->status === 'approved' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200'
                                                   : ($submission->status === 'rejected' ? 'bg-red-50 text-red-600 ring-red-200'
                                                   : 'bg-amber-50 text-amber-700 ring-amber-200') }}">
                                                {{ $submission->status === 'pending' ? 'Pending Review' : ucfirst($submission->status) }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-50 text-slate-400 ring-1 ring-slate-200">Not Submitted</span>
                                        @endif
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
                    <p class="px-4 py-6 text-sm text-slate-400 italic">No {{ $stageName }} requirements have been configured yet.</p>
                @endforelse
            </div>

            {{-- ── Grade Summary ── --}}
            <div id="grades" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">Grade Summary</h2>

                @if ($gradeSummary['type'] === 'field_study')
                    @php
                        $fs1   = $gradeSummary['fs1'];
                        $fs2   = $gradeSummary['fs2'];
                        $total = $gradeSummary['total'];
                        [$totalLabel, $totalClass] = $resultBadge($total['result']);
                    @endphp

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div class="rounded-xl border border-slate-100 p-4">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Field Study 1</p>
                            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $fmt($fs1['final_grade'] ?? null) }}</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">Activities {{ $fmt($fs1['activities'] ?? null) }}</p>
                        </div>
                        <div class="rounded-xl border border-slate-100 p-4">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Field Study 2</p>
                            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $fmt($fs2['final_grade'] ?? null) }}</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">
                                Activities {{ $fmt($fs2['activities'] ?? null) }} &middot; School {{ $fmt($fs2['school'] ?? null) }}
                            </p>
                        </div>
                        <div class="rounded-xl border p-4 {{ $total['result'] === null ? 'border-slate-100' : (strtolower((string) $total['result']) === 'passed' ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200') }}">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Field Study Total</p>
                            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $fmt($total['grade']) }}</p>
                            <span class="inline-flex mt-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $totalClass }}">{{ $totalLabel }}</span>
                        </div>
                    </div>
                    <p class="mt-3 text-[11px] text-slate-400">Passing grade: {{ number_format($passingGrade, 0) }}. The total needs both Field Study 1 and Field Study 2.</p>

                @else
                    @php
                        $evaluation = $gradeSummary['evaluation'];
                        $acts       = $gradeSummary['activities'];
                        $evalPassed = $gradeSummary['passed'];
                    @endphp

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="rounded-xl border border-slate-100 p-4">
                            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Activities</p>
                            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $fmt($acts['grade'] ?? null) }}</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">{{ $acts['checked'] }} of {{ $acts['total'] }} graded</p>
                        </div>

                        @if ($evaluation)
                            <div class="rounded-xl border p-4 {{ $evalPassed ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Final Grade</p>
                                        <p class="text-2xl font-extrabold mt-1 {{ $evalPassed ? 'text-emerald-700' : 'text-rose-700' }}">{{ $fmt($evaluation->final_grade) }}</p>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $evalPassed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                        {{ $evalPassed ? 'PASSED' : 'FAILED' }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    Supervisor {{ $fmt($evaluation->supervisor_total_score) }}
                                    @if ($evaluation->other_evaluators_count > 0)
                                        &middot; {{ $evaluation->other_evaluators_count }} other evaluator{{ $evaluation->other_evaluators_count === 1 ? '' : 's' }}
                                    @endif
                                </p>
                            </div>
                        @else
                            <div class="rounded-xl border border-slate-100 p-4">
                                <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Final Grade</p>
                                <p class="text-2xl font-extrabold text-slate-800 mt-1">—</p>
                                <p class="text-[11px] text-slate-400 mt-0.5">The final evaluation is not confirmed yet.</p>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- ── Completion Progress (status only) ── --}}
            <div id="progress" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-5">{{ $stageName }} Progress</h2>

                @if ($isCompleted)
                    <div class="flex items-start gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200 mb-5">
                        <div class="w-9 h-9 rounded-xl bg-emerald-100 flex items-center justify-center flex-shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><polyline points="20 6 9 17 4 12"/></svg>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-emerald-700">{{ $stageName }} {{ $isInternship ? 'completed' : 'passed' }}</p>
                            <p class="text-xs text-emerald-600 mt-0.5">Completed {{ \Carbon\Carbon::parse($completedAt)->format('F j, Y') }}.</p>
                        </div>
                    </div>
                @endif

                <ul class="space-y-2.5">
                    @foreach ($checks as $check)
                        <li class="flex items-center justify-between gap-3 text-sm">
                            <span class="flex items-center gap-2.5 text-slate-700 font-semibold">
                                @if ($check['ok'])
                                    <span class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center flex-shrink-0">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="20 6 9 17 4 12"/></svg>
                                    </span>
                                @else
                                    <span class="w-5 h-5 rounded-full bg-slate-100 flex items-center justify-center flex-shrink-0"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span></span>
                                @endif
                                {{ $check['label'] }}
                            </span>
                            <span class="text-xs text-right {{ $check['ok'] ? 'text-emerald-600' : 'text-slate-500' }} font-semibold">{{ $check['note'] }}</span>
                        </li>
                    @endforeach
                </ul>

                @if ($isInternship)
                    <div class="mt-5 rounded-xl border border-slate-100 overflow-hidden divide-y divide-slate-50">
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="text-sm font-semibold text-slate-700">Coordinator pass</span>
                            @if ($student->internship_coordinator_passed_at)
                                <span class="text-xs font-semibold text-emerald-600">Passed on {{ \Carbon\Carbon::parse($student->internship_coordinator_passed_at)->format('M d, Y') }}</span>
                            @else
                                <span class="text-xs font-semibold text-slate-500">Not yet passed</span>
                            @endif
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-3">
                            <span class="text-sm font-semibold text-slate-700">Supervisor pass</span>
                            @if ($student->internship_supervisor_passed_at)
                                <span class="text-xs font-semibold text-emerald-600">Passed on {{ \Carbon\Carbon::parse($student->internship_supervisor_passed_at)->format('M d, Y') }}</span>
                            @elseif ($student->is_internship_pass_pending)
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
                @endif

                @if ($blocker)
                    <p class="mt-4 text-xs font-semibold text-amber-700">Still needed: {{ $blocker }}</p>
                @endif

                <p class="mt-4 text-[11px] text-slate-400">This page is view only. The coordinator handles grading, review and passing.</p>
            </div>

            {{-- ── Deployment History ── --}}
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

                        $assignedDays = $dep->assigned_days;
                        if (is_string($assignedDays)) {
                            $decoded = json_decode($assignedDays, true);
                            $assignedDays = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $assignedDays)));
                        }
                        $assignedDays = is_iterable($assignedDays) ? collect($assignedDays)->filter()->values() : collect();
                    @endphp

                    <div class="rounded-xl border border-slate-100 p-4 {{ ! $loop->first ? 'mt-4' : '' }}">
                        <div class="flex flex-wrap items-center gap-2 mb-4">
                            <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-extrabold uppercase bg-slate-100 text-slate-600 border border-slate-200/50">{{ $dep->program }}</span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $depBadge }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $depDot }}"></span>{{ $depLabel }}
                            </span>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Partner School</dt>
                                <dd class="text-sm font-semibold text-slate-800">{{ $dep->partnerSchool?->school_name ?? '—' }}</dd>
                            </div>
                            <div class="flex flex-col gap-0.5">
                                <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Supervisor</dt>
                                <dd class="text-sm font-semibold text-slate-800">
                                    {{ $dep->supervisor ? $dep->supervisor->first_name . ' ' . $dep->supervisor->last_name : '—' }}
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

</body>
</html>