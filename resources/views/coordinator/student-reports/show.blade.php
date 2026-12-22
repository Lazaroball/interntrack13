{{-- resources/views/coordinator/student-reports/show.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Report – {{ $r['student']->last_name }} – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $s   = $r['student'];
    $g   = $r['grades'];
    $fmt = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
    $date = fn ($d) => $d ? $d->format('M j, Y') : '—';

    $statusLabel = fn ($st) => match ($st) {
        'missing' => 'Not submitted', 'approved' => 'Approved', 'rejected' => 'Rejected',
        'resubmitted' => 'Resubmitted', default => 'Pending review',
    };
    $statusClass = fn ($st) => match ($st) {
        'missing' => 'bg-rose-50 text-rose-700', 'approved' => 'bg-emerald-50 text-emerald-700',
        'rejected' => 'bg-amber-50 text-amber-700', default => 'bg-sky-50 text-sky-700',
    };
    $resultClass = fn ($res) => $res === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700';

    $th   = 'text-left px-4 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-500';
    $card = 'bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden';
    $h2   = 'px-5 py-3 border-b border-slate-100 text-sm font-extrabold text-slate-800';
    $totalMissing = $r['counts']['missing_requirements'] + $r['counts']['missing_ongoing'];
@endphp

@php
    $rp = $rp ?? 'coordinator';
    $navbar = $navbar ?? 'coordinator.partials.navbar';
    $roleLabel = $roleLabel ?? 'Coordinator';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar)

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route($rp . '.student-reports.index') }}" class="text-xs font-bold text-blue-600 hover:underline">← All student reports</a>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight mt-1">{{ $s->full_name }}</h1>
            <p class="text-sm text-slate-500">
                {{ $s->student_number }} · {{ $s->program ?: '—' }}
                {{ $s->year_level ? '· Year ' . $s->year_level : '' }}{{ $s->block ? ' · Block ' . $s->block : '' }}
                · <span class="font-semibold">{{ $r['stage'] }}</span>
            </p>
        </div>
        <div class="flex gap-2">
            @if ($rp === 'coordinator')<a href="{{ route('coordinator.students.show', $s) }}" class="px-4 py-2 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Student profile</a>@endif
            <a href="{{ route($rp . '.student-reports.dtr', ['student' => $s, 'stage' => $r['stage']]) }}" target="_blank" class="px-4 py-2 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-700 text-sm font-bold">DTR</a>
            <a href="{{ route($rp . '.student-reports.pdf', $s) }}" target="_blank"
               class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold">Download PDF</a>
        </div>
    </div>

    {{-- Summary tiles --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="{{ $card }} p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Missing requirements</p>
            <p class="text-2xl font-extrabold {{ $totalMissing ? 'text-rose-600' : 'text-emerald-600' }}">{{ $totalMissing }}</p>
            <p class="text-xs text-slate-500">{{ $r['counts']['missing_requirements'] }} documents · {{ $r['counts']['missing_ongoing'] }} ongoing</p>
        </div>
        <div class="{{ $card }} p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Activities not submitted</p>
            <p class="text-2xl font-extrabold {{ $r['counts']['activities_missing'] ? 'text-amber-600' : 'text-emerald-600' }}">{{ $r['counts']['activities_missing'] }}</p>
            <p class="text-xs text-slate-500">{{ $r['counts']['activities_waiting'] }} waiting for grading</p>
        </div>
        <div class="{{ $card }} p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Hours</p>
            <p class="text-2xl font-extrabold text-slate-800">{{ $r['hours']['label'] }}</p>
            <p class="text-xs text-slate-500">{{ $r['hours']['percent'] }}% of {{ $r['hours']['required'] }}h {{ $r['hours']['reached'] ? '· Reached' : '' }}</p>
        </div>
        <div class="{{ $card }} p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-slate-500">
                {{ $r['is_internship'] ? 'Internship final grade' : 'Field Study total' }}
            </p>
            @php
                $headline = $r['is_internship'] ? ($g['internship']['final_grade'] ?? null) : ($g['fs_total']['grade'] ?? null);
                $headRes  = $r['is_internship'] ? ($g['internship']['result'] ?? null) : ($g['fs_total']['result'] ?? null);
            @endphp
            <p class="text-2xl font-extrabold text-slate-800">{{ $fmt($headline) }}</p>
            @if ($headRes)
                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $resultClass($headRes) }}">{{ ucfirst($headRes) }}</span>
            @else
                <p class="text-xs text-slate-500">Not final yet</p>
            @endif
        </div>
    </div>

    {{-- Daily Time Records (signed by the Cooperating Teacher, checked by the stage's reviewer) --}}
    <div class="{{ $card }}">
        <p class="{{ $h2 }}">Daily Time Records</p>
        <div class="divide-y divide-slate-100">
            @foreach ($dtrs as $d)
                @php $sub = $d['submission']; @endphp
                <div class="px-5 py-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <div>
                        <p class="font-semibold text-slate-800">{{ $d['stage'] }}
                            <span class="font-normal text-slate-500">· {{ \App\Models\Student::hm($d['hours']) }} counted</span></p>
                        <p class="text-xs text-slate-500">
                            @if (! $sub || ! $sub->submitted_at)
                                Not signed by the Cooperating Teacher yet.
                            @elseif ($sub->isConfirmed())
                                Hours validated ({{ \App\Models\Student::hm($sub->validated_hours) }}) · signed by {{ $sub->cooperating_teacher_name }} · checked by {{ $sub->confirmed_by_name }} on {{ $sub->confirmed_at->format('M d, Y') }}
                            @elseif ($sub->isReturned())
                                Returned to the Cooperating Teacher: {{ $sub->return_reason }}
                            @else
                                Signed by {{ $sub->cooperating_teacher_name }} on {{ $sub->submitted_at->format('M d, Y') }} · waiting to be checked{{ $sub->isOutdated() ? ' (hours changed since)' : '' }}
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-3">
                        @if ($sub && $sub->isConfirmed())
                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">Validated</span>
                        @endif
                        @if ($rp === 'coordinator' && $sub && $sub->submitted_at)
                            <a href="{{ route('coordinator.dtr.show', ['student' => $s, 'stage' => $d['stage']]) }}" class="text-xs font-bold text-blue-600 hover:underline">Open</a>
                        @endif
                        <a href="{{ route($rp . '.student-reports.dtr', ['student' => $s, 'stage' => $d['stage']]) }}" target="_blank" class="text-xs font-bold text-blue-600 hover:underline">DTR (PDF)</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- What is holding the student back --}}
    @if (! empty($r['blockers']))
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm font-extrabold text-amber-800 mb-1">Why the student cannot be passed yet</p>
            <ul class="list-disc pl-5 text-sm text-amber-800 space-y-0.5">
                @foreach ($r['blockers'] as $b)<li>{{ $b }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Student data + deployment --}}
    <div class="grid lg:grid-cols-2 gap-6">
        <div class="{{ $card }}">
            <h2 class="{{ $h2 }}">Student data</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-3 p-5 text-sm">
                @foreach ([
                    'Student number' => $s->student_number,
                    'Reference number' => $s->reference_number,
                    'Email' => $s->email,
                    'Mobile' => $s->mobile_number,
                    'Gender' => $s->gender,
                    'Course code' => $s->block_course_code ?: $s->course_code,
                    'Program type' => $s->program_type,
                    'Field Study status' => $s->field_study_status_label,
                    'Internship status' => $s->internship_status_label,
                    'Field Study 1 cleared' => $date($s->field_study_1_completed_at),
                    'Field Study completed' => $date($s->field_study_completed_at),
                    'Internship completed' => $date($s->internship_completed_at),
                ] as $label => $value)
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ $label }}</dt>
                        <dd class="text-slate-800 break-words">{{ filled($value) ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="space-y-6">
            <div class="{{ $card }}">
                <h2 class="{{ $h2 }}">{{ $r['stage'] }} deployment</h2>
                @if ($r['deployment'])
                    @php($d = $r['deployment'])
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 p-5 text-sm">
                        <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Partner school</dt><dd>{{ $r['school_name'] ?: '—' }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Supervisor</dt><dd>{{ $r['supervisor'] ?: 'Not assigned' }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">School year</dt><dd>{{ $d->school_year ?: '—' }} {{ $d->semester ? '· ' . $d->semester : '' }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Status</dt><dd>{{ ucfirst($d->status) }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Start</dt><dd>{{ $date($d->start_date) }}</dd></div>
                        <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">End</dt><dd>{{ $date($d->end_date) }}</dd></div>
                    </dl>
                @else
                    <p class="p-5 text-sm text-slate-500">No {{ $r['stage'] }} deployment yet.</p>
                @endif
            </div>

            <div class="{{ $card }}">
                <h2 class="{{ $h2 }}">Hours and attendance</h2>
                <div class="p-5 space-y-3 text-sm">
                    <div>
                        <div class="flex justify-between text-xs text-slate-500 mb-1">
                            <span>{{ $r['hours']['label'] }} of {{ $r['hours']['required'] }}h</span><span>{{ $r['hours']['percent'] }}%</span>
                        </div>
                        <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                            <div class="h-2 {{ $r['hours']['reached'] ? 'bg-emerald-500' : 'bg-blue-500' }}" style="width: {{ $r['hours']['percent'] }}%"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-4 gap-2 text-center">
                        @foreach (['Days counted' => $r['attendance']['days_counted'], 'Waiting' => $r['attendance']['waiting'], 'Expired' => $r['attendance']['expired'], 'Cancelled' => $r['attendance']['cancelled']] as $k => $v)
                            <div class="rounded-lg bg-slate-50 py-2"><p class="font-extrabold text-slate-800">{{ $v }}</p><p class="text-[10px] uppercase tracking-wider text-slate-500">{{ $k }}</p></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Requirements --}}
    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">Requirements (documents)</h2>
        @if (count($r['requirements']['once']))
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="bg-slate-50 border-b border-slate-100">
                        <th class="{{ $th }}">Requirement</th><th class="{{ $th }}">Type</th><th class="{{ $th }}">Status</th><th class="{{ $th }}">Submitted</th><th class="{{ $th }}">Remarks</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($r['requirements']['once'] as $q)
                            <tr>
                                <td class="px-4 py-2.5 font-medium text-slate-800">{{ $q['name'] }} @unless ($q['required'])<span class="text-xs text-slate-400">(optional)</span>@endunless</td>
                                <td class="px-4 py-2.5 text-slate-600">{{ $q['phase'] }}</td>
                                <td class="px-4 py-2.5"><span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $statusClass($q['status']) }}">{{ $statusLabel($q['status']) }}</span></td>
                                <td class="px-4 py-2.5 text-slate-600 whitespace-nowrap">{{ $date($q['submitted']) }}</td>
                                <td class="px-4 py-2.5 text-slate-600">{{ $q['remarks'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="p-5 text-sm text-slate-500">No requirements defined for this stage.</p>
        @endif
    </div>

    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">Ongoing requirements (weekly / daily files that are already due)</h2>
        @if (count($r['requirements']['ongoing']))
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="bg-slate-50 border-b border-slate-100">
                        <th class="{{ $th }}">Requirement</th><th class="{{ $th }}">Due</th><th class="{{ $th }}">Submitted</th><th class="{{ $th }}">Approved</th><th class="{{ $th }}">Sent back</th><th class="{{ $th }}">Not submitted</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($r['requirements']['ongoing'] as $q)
                            <tr class="align-top">
                                <td class="px-4 py-2.5 font-medium text-slate-800">
                                    {{ $q['name'] }}
                                    @if ($q['level'])<span class="text-xs text-slate-400">· FS{{ $q['level'] }}</span>@endif
                                    @unless ($q['required'])<span class="text-xs text-slate-400">(optional)</span>@endunless
                                </td>
                                <td class="px-4 py-2.5">{{ $q['due'] }}</td>
                                <td class="px-4 py-2.5">{{ $q['submitted'] }}</td>
                                <td class="px-4 py-2.5">{{ $q['approved'] }}</td>
                                <td class="px-4 py-2.5">{{ $q['rejected'] }}</td>
                                <td class="px-4 py-2.5">
                                    @if ($q['missing_count'])
                                        <span class="inline-flex px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">{{ $q['missing_count'] }}</span>
                                        <p class="text-xs text-slate-500 mt-1">{{ implode(', ', array_slice($q['missing'], 0, 12)) }}{{ $q['missing_count'] > 12 ? ' +' . ($q['missing_count'] - 12) . ' more' : '' }}</p>
                                    @else
                                        <span class="text-slate-400">0</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="p-5 text-sm text-slate-500">No ongoing requirements for this stage.</p>
        @endif
    </div>

    {{-- Activities --}}
    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">Activities</h2>
        @if (count($r['activities']['rows']))
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="bg-slate-50 border-b border-slate-100">
                        <th class="{{ $th }}">Activity</th><th class="{{ $th }}">Due</th><th class="{{ $th }}">Graded</th><th class="{{ $th }}">Points</th><th class="{{ $th }}">Waiting</th><th class="{{ $th }}">Sent back</th><th class="{{ $th }}">Not submitted</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($r['activities']['rows'] as $a)
                            <tr>
                                <td class="px-4 py-2.5 font-medium text-slate-800">
                                    {{ $a['name'] }}
                                    @if ($a['level'])<span class="text-xs text-slate-400">· FS{{ $a['level'] }}</span>@endif
                                    @unless ($a['required'])<span class="text-xs text-slate-400">(optional)</span>@endunless
                                </td>
                                <td class="px-4 py-2.5">{{ $a['due'] }} / {{ $a['slots'] }}</td>
                                <td class="px-4 py-2.5">{{ $a['checked'] }}</td>
                                <td class="px-4 py-2.5">{{ $a['earned'] }} / {{ $a['possible'] }}</td>
                                <td class="px-4 py-2.5">{{ $a['waiting'] }}</td>
                                <td class="px-4 py-2.5">{{ $a['sent_back'] }}</td>
                                <td class="px-4 py-2.5">
                                    @if ($a['not_submitted'])<span class="inline-flex px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[11px] font-bold">{{ $a['not_submitted'] }}</span>@else<span class="text-slate-400">0</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($r['activities']['overall'])
                <p class="px-5 py-3 border-t border-slate-100 text-xs text-slate-500">
                    Internship activities grade: <span class="font-bold text-slate-800">{{ $fmt($r['activities']['overall']['grade']) }}</span>
                    ({{ $r['activities']['overall']['checked'] }}/{{ $r['activities']['overall']['total'] }} checked)
                </p>
            @endif
        @else
            <p class="p-5 text-sm text-slate-500">No activities for this stage.</p>
        @endif
    </div>

    {{-- Grades --}}
    <div class="{{ $card }}">
        <h2 class="{{ $h2 }}">Grades (passing {{ number_format((float) config('grading.passing_grade', 75), 0) }})</h2>
        <div class="p-5 space-y-5 text-sm">
            @if ($g['show_fs'])
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500 mb-2">Field Study {{ $r['is_internship'] ? '(earlier record)' : '' }}</p>
                    <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead><tr class="bg-slate-50"><th class="{{ $th }}">Level</th><th class="{{ $th }}">Activities</th><th class="{{ $th }}">School form</th><th class="{{ $th }}">Final</th><th class="{{ $th }}">Result</th></tr></thead>
                        <tbody class="divide-y divide-slate-50">
                            @foreach ([1 => $g['fs1'], 2 => $g['fs2']] as $lvl => $b)
                                <tr>
                                    <td class="px-4 py-2.5 font-medium">Field Study {{ $lvl }}</td>
                                    <td class="px-4 py-2.5">{{ $fmt($b['activities'] ?? null) }} @if ($b)<span class="text-xs text-slate-400">({{ $b['summary']['checked'] }}/{{ $b['summary']['total'] }})</span>@endif</td>
                                    <td class="px-4 py-2.5">{{ $lvl === 2 ? $fmt($b['school'] ?? null) : 'n/a' }}</td>
                                    <td class="px-4 py-2.5 font-bold">{{ $fmt($b['final_grade'] ?? null) }}</td>
                                    <td class="px-4 py-2.5">@if (! empty($b['result']))<span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $resultClass($b['result']) }}">{{ ucfirst($b['result']) }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                                </tr>
                            @endforeach
                            <tr class="bg-slate-50/60">
                                <td class="px-4 py-2.5 font-bold" colspan="3">Field Study total (average of FS1 and FS2)</td>
                                <td class="px-4 py-2.5 font-extrabold">{{ $fmt($g['fs_total']['grade']) }}</td>
                                <td class="px-4 py-2.5">@if ($g['fs_total']['result'])<span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $resultClass($g['fs_total']['result']) }}">{{ ucfirst($g['fs_total']['result']) }}</span>@else<span class="text-slate-400">Needs FS1 + FS2</span>@endif</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>

                    @php($form = $r['form'])
                    @if ($form)
                        <p class="text-xs text-slate-500 mt-2">
                            School grading form:
                            @if ($form->confirmed_at) <span class="font-semibold text-emerald-700">Confirmed {{ $date($form->confirmed_at) }}</span>
                            @elseif ($form->returned_at) <span class="font-semibold text-amber-700">Returned to the Cooperating Teacher</span>
                            @elseif ($form->submitted_at) <span class="font-semibold text-amber-700">Submitted, needs your check</span>
                            @else <span class="font-semibold text-rose-700">Not submitted</span> @endif
                            @if ($form->cooperating_teacher_name) · {{ $form->cooperating_teacher_name }} @endif
                        </p>
                    @elseif (! $r['is_internship'])
                        <p class="text-xs text-rose-700 font-semibold mt-2">School grading form not submitted.</p>
                    @endif
                </div>
            @endif

            @if ($r['is_internship'])
                @php($ib = $g['internship'])
                <div>
                    @php($iw = \App\Models\GradingWeight::forStudent($s, 'internship'))
                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-500 mb-2">Internship (evaluation {{ \App\Models\GradingWeight::pct($iw['evaluators']) }}% + activities {{ \App\Models\GradingWeight::pct($iw['activities']) }}%)</p>
                    @if ($ib && ($ib['evaluation'] ?? null))
                        <dl class="grid grid-cols-2 md:grid-cols-5 gap-3">
                            @foreach (['Supervisor total' => $ib['supervisor_total'] ?? null, 'Evaluators average' => $ib['demo_average'] ?? null, 'Activities grade' => $ib['activities_grade'] ?? null, 'Final grade' => $ib['final_grade'] ?? null] as $k => $v)
                                <div class="rounded-lg bg-slate-50 p-3"><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">{{ $k }}</dt><dd class="font-extrabold text-slate-800">{{ $fmt($v) }}</dd></div>
                            @endforeach
                            <div class="rounded-lg bg-slate-50 p-3"><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Result</dt>
                                <dd>@if (! empty($ib['result']))<span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $resultClass($ib['result']) }}">{{ ucfirst($ib['result']) }}</span>@else — @endif</dd></div>
                        </dl>
                        <p class="text-xs text-slate-500 mt-2">
                            {{ $ib['others_count'] ?? 0 }} other evaluator(s) ·
                            Supervisor {{ $ib['evaluation']->isConfirmed() ? 'confirmed' : 'has not confirmed' }} ·
                            Coordinator {{ $ib['evaluation']->isFinal() ? 'confirmed' : 'has not confirmed' }}
                        </p>
                    @else
                        <p class="text-slate-500">The supervisor has not evaluated this student yet.</p>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <p class="text-xs text-slate-400">Generated {{ $r['generated_at']->format('M j, Y g:i A') }}. Counts only include files and activities whose date has already arrived.</p>
</main>
</body>
</html>