{{-- resources/views/coordinator/student-reports/pdf.blade.php  (dompdf: tables + inline CSS only, no Tailwind/flex/grid) --}}
@php
    $s    = $r['student'];
    $g    = $r['grades'];
    $fmt  = fn ($v) => $v === null ? '-' : number_format((float) $v, 2);
    $date = fn ($d) => $d ? $d->format('M j, Y') : '-';
    $statusLabel = fn ($st) => match ($st) {
        'missing' => 'NOT SUBMITTED', 'approved' => 'Approved', 'rejected' => 'Rejected',
        'resubmitted' => 'Resubmitted', default => 'Pending review',
    };
    $totalMissing = $r['counts']['missing_requirements'] + $r['counts']['missing_ongoing'];
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Student Report - {{ $s->student_number }}</title>
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1e293b; }
    h1 { font-size: 17px; margin: 0 0 2px; }
    h2 { font-size: 11px; margin: 16px 0 5px; padding-bottom: 3px; border-bottom: 1.5px solid #2563eb; color: #1e3a8a; text-transform: uppercase; letter-spacing: .5px; }
    .muted { color: #64748b; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #f1f5f9; text-align: left; font-size: 8.5px; text-transform: uppercase; color: #475569; padding: 4px 5px; border: 1px solid #e2e8f0; }
    td { padding: 4px 5px; border: 1px solid #e2e8f0; vertical-align: top; }
    .kv td { border: none; padding: 2px 4px; }
    .kv .k { color: #64748b; width: 18%; }
    .bad { color: #be123c; font-weight: bold; }
    .warn { color: #b45309; font-weight: bold; }
    .ok { color: #047857; font-weight: bold; }
    .box { border: 1px solid #fcd34d; background: #fffbeb; padding: 6px 8px; margin-top: 8px; }
    .tiles td { text-align: center; border: 1px solid #e2e8f0; padding: 6px; width: 25%; }
    .tiles .n { font-size: 15px; font-weight: bold; }
    .foot { margin-top: 14px; font-size: 8px; color: #94a3b8; }
</style>
</head>
<body>

<h1>Student Report</h1>
<div class="muted">InternTrack &middot; {{ $r['stage'] }} &middot; Generated {{ $r['generated_at']->format('M j, Y g:i A') }}</div>

<h2>Student data</h2>
<table class="kv">
    <tr><td class="k">Name</td><td><b>{{ $s->full_name }}</b></td><td class="k">Student no.</td><td>{{ $s->student_number }}</td></tr>
    <tr><td class="k">Program</td><td>{{ $s->program ?: '-' }}</td><td class="k">Year / Block</td><td>{{ $s->year_level ?: '-' }} / {{ $s->block ?: '-' }}</td></tr>
    <tr><td class="k">Email</td><td>{{ $s->email ?: '-' }}</td><td class="k">Mobile</td><td>{{ $s->mobile_number ?: '-' }}</td></tr>
    <tr><td class="k">Field Study status</td><td>{{ $s->field_study_status_label }}</td><td class="k">Internship status</td><td>{{ $s->internship_status_label }}</td></tr>
    <tr><td class="k">FS1 cleared</td><td>{{ $date($s->field_study_1_completed_at) }}</td><td class="k">FS completed</td><td>{{ $date($s->field_study_completed_at) }}</td></tr>
    <tr><td class="k">Internship completed</td><td>{{ $date($s->internship_completed_at) }}</td><td class="k">Partner school</td><td>{{ $r['school_name'] ?: '-' }}</td></tr>
    <tr><td class="k">Supervisor</td><td>{{ $r['supervisor'] ?: '-' }}</td>
        <td class="k">Deployment</td><td>{{ $r['deployment'] ? ucfirst($r['deployment']->status) . ' (' . $date($r['deployment']->start_date) . ' to ' . $date($r['deployment']->end_date) . ')' : 'None' }}</td></tr>
</table>

<h2>Summary</h2>
<table class="tiles">
    <tr>
        <td><div class="n {{ $totalMissing ? 'bad' : 'ok' }}">{{ $totalMissing }}</div>Missing requirements<br><span class="muted">{{ $r['counts']['missing_requirements'] }} docs / {{ $r['counts']['missing_ongoing'] }} ongoing</span></td>
        <td><div class="n {{ $r['counts']['activities_missing'] ? 'warn' : 'ok' }}">{{ $r['counts']['activities_missing'] }}</div>Activities not submitted<br><span class="muted">{{ $r['counts']['activities_waiting'] }} waiting for grading</span></td>
        <td><div class="n">{{ $r['hours']['label'] }}</div>Hours<br><span class="muted">{{ $r['hours']['percent'] }}% of {{ $r['hours']['required'] }}h</span></td>
        @php
            $headline = $r['is_internship'] ? ($g['internship']['final_grade'] ?? null) : ($g['fs_total']['grade'] ?? null);
            $headRes  = $r['is_internship'] ? ($g['internship']['result'] ?? null) : ($g['fs_total']['result'] ?? null);
        @endphp
        <td><div class="n">{{ $fmt($headline) }}</div>{{ $r['is_internship'] ? 'Internship final' : 'Field Study total' }}<br><span class="muted">{{ $headRes ? ucfirst($headRes) : 'Not final yet' }}</span></td>
    </tr>
</table>

@if (! empty($r['blockers']))
    <div class="box"><b>Why the student cannot be passed yet:</b>
        @foreach ($r['blockers'] as $b)<div>&bull; {{ $b }}</div>@endforeach
    </div>
@endif

<h2>Hours and attendance</h2>
<table>
    <tr><th>Hours rendered</th><th>Required</th><th>Progress</th><th>Days counted</th><th>Waiting</th><th>Expired</th><th>Cancelled</th></tr>
    <tr><td>{{ $r['hours']['label'] }}</td><td>{{ $r['hours']['required'] }}h</td><td>{{ $r['hours']['percent'] }}%</td>
        <td>{{ $r['attendance']['days_counted'] }}</td><td>{{ $r['attendance']['waiting'] }}</td><td>{{ $r['attendance']['expired'] }}</td><td>{{ $r['attendance']['cancelled'] }}</td></tr>
</table>

<h2>Requirements (documents)</h2>
@if (count($r['requirements']['once']))
<table>
    <tr><th>Requirement</th><th>Type</th><th>Status</th><th>Submitted</th><th>Remarks</th></tr>
    @foreach ($r['requirements']['once'] as $q)
        <tr>
            <td>{{ $q['name'] }}{{ $q['required'] ? '' : ' (optional)' }}</td>
            <td>{{ $q['phase'] }}</td>
            <td class="{{ $q['status'] === 'missing' ? 'bad' : ($q['status'] === 'approved' ? 'ok' : '') }}">{{ $statusLabel($q['status']) }}</td>
            <td>{{ $date($q['submitted']) }}</td>
            <td>{{ $q['remarks'] ?: '-' }}</td>
        </tr>
    @endforeach
</table>
@else
    <div class="muted">No requirements defined for this stage.</div>
@endif

<h2>Ongoing requirements (already due)</h2>
@if (count($r['requirements']['ongoing']))
<table>
    <tr><th>Requirement</th><th>Due</th><th>Submitted</th><th>Approved</th><th>Sent back</th><th>Not submitted</th></tr>
    @foreach ($r['requirements']['ongoing'] as $q)
        <tr>
            <td>{{ $q['name'] }}{{ $q['level'] ? ' (FS' . $q['level'] . ')' : '' }}{{ $q['required'] ? '' : ' (optional)' }}</td>
            <td>{{ $q['due'] }}</td><td>{{ $q['submitted'] }}</td><td>{{ $q['approved'] }}</td><td>{{ $q['rejected'] }}</td>
            <td>
                @if ($q['missing_count'])
                    <span class="bad">{{ $q['missing_count'] }}</span>
                    <div class="muted">{{ implode(', ', array_slice($q['missing'], 0, 15)) }}{{ $q['missing_count'] > 15 ? ' +' . ($q['missing_count'] - 15) . ' more' : '' }}</div>
                @else 0 @endif
            </td>
        </tr>
    @endforeach
</table>
@else
    <div class="muted">No ongoing requirements for this stage.</div>
@endif

<h2>Activities</h2>
@if (count($r['activities']['rows']))
<table>
    <tr><th>Activity</th><th>Due</th><th>Graded</th><th>Points</th><th>Waiting</th><th>Sent back</th><th>Not submitted</th></tr>
    @foreach ($r['activities']['rows'] as $a)
        <tr>
            <td>{{ $a['name'] }}{{ $a['level'] ? ' (FS' . $a['level'] . ')' : '' }}{{ $a['required'] ? '' : ' (optional)' }}</td>
            <td>{{ $a['due'] }}/{{ $a['slots'] }}</td><td>{{ $a['checked'] }}</td>
            <td>{{ $a['earned'] }}/{{ $a['possible'] }}</td><td>{{ $a['waiting'] }}</td><td>{{ $a['sent_back'] }}</td>
            <td class="{{ $a['not_submitted'] ? 'warn' : '' }}">{{ $a['not_submitted'] }}</td>
        </tr>
    @endforeach
</table>
@if ($r['activities']['overall'])
    <div class="muted" style="margin-top:3px">Internship activities grade: <b>{{ $fmt($r['activities']['overall']['grade']) }}</b>
        ({{ $r['activities']['overall']['checked'] }}/{{ $r['activities']['overall']['total'] }} checked)</div>
@endif
@else
    <div class="muted">No activities for this stage.</div>
@endif

<h2>Grades (passing {{ number_format((float) config('grading.passing_grade', 75), 0) }})</h2>
@if ($g['show_fs'])
<table>
    <tr><th>Level</th><th>Activities</th><th>School form</th><th>Final</th><th>Result</th></tr>
    @foreach ([1 => $g['fs1'], 2 => $g['fs2']] as $lvl => $b)
        <tr>
            <td>Field Study {{ $lvl }}</td>
            <td>{{ $fmt($b['activities'] ?? null) }}</td>
            <td>{{ $lvl === 2 ? $fmt($b['school'] ?? null) : 'n/a' }}</td>
            <td><b>{{ $fmt($b['final_grade'] ?? null) }}</b></td>
            <td>{{ ! empty($b['result']) ? ucfirst($b['result']) : '-' }}</td>
        </tr>
    @endforeach
    <tr><td colspan="3"><b>Field Study total (FS1 + FS2) / 2</b></td><td><b>{{ $fmt($g['fs_total']['grade']) }}</b></td>
        <td>{{ $g['fs_total']['result'] ? ucfirst($g['fs_total']['result']) : 'Needs FS1 + FS2' }}</td></tr>
</table>
@php($form = $r['form'])
@if (! $r['is_internship'])
    <div class="muted" style="margin-top:3px">School grading form:
        @if ($form && $form->confirmed_at) Confirmed {{ $date($form->confirmed_at) }}
        @elseif ($form && $form->returned_at) Returned to the Cooperating Teacher
        @elseif ($form && $form->submitted_at) Submitted, waiting for coordinator check
        @else <span class="bad">Not submitted</span> @endif
    </div>
@endif
@endif

@if ($r['is_internship'])
    @php($ib = $g['internship'])
    <div style="margin-top:8px"><b>Internship</b> (evaluators 60% + activities 40%)</div>
    @if ($ib && ($ib['evaluation'] ?? null))
    <table>
        <tr><th>Supervisor total</th><th>Evaluators average</th><th>Other evaluators</th><th>Activities grade</th><th>Final grade</th><th>Result</th><th>Confirmed by</th></tr>
        <tr><td>{{ $fmt($ib['supervisor_total'] ?? null) }}</td><td>{{ $fmt($ib['demo_average'] ?? null) }}</td><td>{{ $ib['others_count'] ?? 0 }}</td>
            <td>{{ $fmt($ib['activities_grade'] ?? null) }}</td><td><b>{{ $fmt($ib['final_grade'] ?? null) }}</b></td>
            <td>{{ ! empty($ib['result']) ? ucfirst($ib['result']) : '-' }}</td>
            <td>Supervisor: {{ $ib['evaluation']->isConfirmed() ? 'Yes' : 'No' }}<br>Coordinator: {{ $ib['evaluation']->isFinal() ? 'Yes' : 'No' }}</td></tr>
    </table>
    @else
        <div class="muted">The supervisor has not evaluated this student yet.</div>
    @endif
@endif

<div class="foot">InternTrack student report. Counts only include files and activities whose date has already arrived.</div>
</body>
</html>