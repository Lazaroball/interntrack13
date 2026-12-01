<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Student Logs</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0 0 2px 0; }
        .muted { color: #64748b; }
        .head { margin-bottom: 12px; }
        .filters { margin: 6px 0 0 0; font-size: 9px; color: #475569; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f1f5f9; text-align: left; font-size: 9px; padding: 6px 7px; border: 1px solid #cbd5e1; }
        td { padding: 5px 7px; border: 1px solid #e2e8f0; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .small { font-size: 8px; color: #64748b; }
        .note { margin-top: 8px; font-size: 9px; color: #b45309; }
        .sign { margin-top: 36px; width: 240px; border-top: 1px solid #334155; padding-top: 3px; font-size: 9px; }
    </style>
</head>
<body>
@php $t = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('g:i A') : '-'; @endphp

<div class="head">
    <h1>Student Attendance Logs</h1>
    <div class="muted">
        {{ $teacher->partnerSchool?->school_name }}
        @if ($student && ! $showStudent)
            &middot; {{ $student->full_name }} ({{ $student->student_number }}){{ $student->program ? ', ' . $student->program . ($student->block ? ' ' . $student->block : '') : '' }}
        @endif
    </div>
    <div class="muted">Generated {{ now('Asia/Manila')->format('M j, Y g:i A') }} &middot; {{ $logs->count() }} {{ \Illuminate\Support\Str::plural('entry', $logs->count()) }}</div>
    @if (count($filters))
        <p class="filters">Filters: {{ implode(' | ', $filters) }}</p>
    @endif
</div>

<table>
    <thead>
        <tr>
            <th>Date</th>
            @if ($showStudent) <th>Student</th> @endif
            <th>Stage</th>
            <th>Time In</th>
            <th>Time Out</th>
            <th>Hours</th>
            <th>Status</th>
            <th>Reviewed by</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($logs as $log)
            <tr>
                <td>{{ $log->date->format('M j, Y') }}<br><span class="small">{{ $log->date->format('l') }}</span></td>
                @if ($showStudent)
                    <td>
                        {{ $log->student?->full_name ?? 'Unknown student' }}<br>
                        <span class="small">{{ $log->student?->student_number }}{{ $log->student?->program ? ' - ' . $log->student->program . ($log->student->block ? ' ' . $log->student->block : '') : '' }}</span>
                    </td>
                @endif
                <td>{{ $log->deployment?->program ?? '-' }}</td>
                <td>{{ $t($log->time_in) }}</td>
                <td>{{ $t($log->time_out) }}</td>
                <td>{{ $log->is_completed ? \App\Models\Student::hm($log->hours_rendered) : '-' }}</td>
                <td>{{ $log->status_label }}@if ($log->was_recorded)<br><span class="small">Recorded with camera</span>@endif</td>
                <td>
                    @if ($log->time_in_reviewer_name || $log->time_out_reviewer_name)
                        @if ($log->time_in_reviewer_name) In: {{ $log->time_in_reviewer_name }}<br> @endif
                        @if ($log->time_out_reviewer_name) Out: {{ $log->time_out_reviewer_name }} @endif
                    @elseif ($log->is_legacy)
                        <span class="small">Before approval was required</span>
                    @else
                        -
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ $showStudent ? 8 : 7 }}" style="text-align:center; padding:18px;" class="muted">No attendance entries match these filters.</td></tr>
        @endforelse
    </tbody>
</table>

@if ($truncated)
    <p class="note">Only the newest {{ $logs->count() }} entries are shown. Narrow the dates to print the rest.</p>
@endif

<div class="sign">{{ $teacher->full_name }}<br><span class="small">Cooperating Teacher</span></div>
</body>
</html>