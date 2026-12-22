<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Daily Time Record</title>
    <style>
        @page { margin: 30px 36px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111827; }
        .center { text-align: center; }
        h1 { font-size: 15px; margin: 8px 0 2px 0; letter-spacing: 1px; }
        .hei { font-size: 12px; font-weight: bold; }
        .sub { font-size: 9px; color: #475569; }
        .info { width: 100%; margin: 10px 0 8px 0; }
        .info td { padding: 2px 0; border: 0; }
        .line { border-bottom: 1px solid #111827; padding: 0 4px; font-weight: bold; }
        table.log { width: 100%; border-collapse: collapse; }
        table.log th { background: #f1f5f9; border: 1px solid #334155; padding: 5px 6px; font-size: 9px; }
        table.log td { border: 1px solid #334155; padding: 4px 6px; }
        tr { page-break-inside: avoid; }
        .num { text-align: center; }
        .total td { font-weight: bold; background: #f8fafc; }
        .cert { margin-top: 14px; font-size: 9.5px; line-height: 1.5; }
        .sign { width: 100%; margin-top: 34px; }
        .sign td { width: 50%; text-align: center; vertical-align: bottom; padding: 0 14px; border: 0; }
        .sigline { border-top: 1px solid #111827; padding-top: 3px; font-weight: bold; }
        .role { font-size: 8.5px; color: #475569; }
        .small { font-size: 8px; color: #64748b; }
    </style>
</head>
<body>
@php
    $t = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('g:i A') : '-';
    $period = $from || $to
        ? ($from ? $from->format('M j, Y') : 'start') . ' to ' . ($to ? $to->format('M j, Y') : 'present')
        : ($logs->isNotEmpty() ? $logs->first()->date->format('M j, Y') . ' to ' . $logs->last()->date->format('M j, Y') : 'No entries yet');
@endphp

<div class="center">
    <div class="hei">{{ $hei }}</div>
    <div class="sub">College of Teacher Education &middot; Office of the Field Study &amp; Internship</div>
    <h1>DAILY TIME RECORD</h1>
    <div class="sub">{{ $stage }}</div>
</div>

<table class="info">
    <tr><td style="width:18%">Name:</td><td class="line" style="width:52%">{{ $student->full_name }}</td><td style="width:12%; text-align:right">Student No.:</td><td class="line">{{ $student->student_number }}</td></tr>
    <tr><td>Program / Block:</td><td class="line">{{ $student->program }}{{ $student->block ? ' - Block ' . $student->block : '' }}</td><td style="text-align:right">Stage:</td><td class="line">{{ $stage }}</td></tr>
    <tr><td>Cooperating School:</td><td class="line" colspan="3">{{ $school ?: '-' }}</td></tr>
    <tr><td>Period covered:</td><td class="line" colspan="3">{{ $period }}</td></tr>
</table>

<table class="log">
    <thead>
        <tr>
            <th style="width:18%">Date</th>
            <th style="width:12%">Day</th>
            <th style="width:14%">Time In</th>
            <th style="width:14%">Time Out</th>
            <th style="width:12%">Hours</th>
            <th>Checked by</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($logs as $log)
            <tr>
                <td>{{ $log->date->format('M j, Y') }}</td>
                <td class="num">{{ $log->date->format('D') }}</td>
                <td class="num">{{ $t($log->time_in) }}</td>
                <td class="num">{{ $t($log->time_out) }}</td>
                <td class="num">{{ \App\Models\Student::hm($log->hours_rendered) }}</td>
                <td>{{ $log->time_out_reviewer_name ?: ($log->time_in_reviewer_name ?: '-') }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="num" style="padding:16px; color:#64748b">No confirmed attendance for this period.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="4" style="text-align:right">Total hours rendered</td>
            <td class="num">{{ \App\Models\Student::hm($total) }}</td>
            <td class="small">of {{ $required }} required hours</td>
        </tr>
    </tbody>
</table>

<p class="cert">
    I certify on my honor that the above is a true and correct report of the hours rendered in the {{ $stage }},
    a record of which was made daily at the time of arrival and departure.
</p>

<table class="sign">
    <tr>
        <td>
            <div class="sigline">{{ $student->full_name }}</div>
            <div class="role">Student</div>
        </td>
        <td>
            @if ($signature ?? null)
                <img src="{{ $signature }}" alt="" style="height:38px; margin-bottom:-6px">
            @endif
            <div class="sigline">{{ ($submission->cooperating_teacher_name ?? null) ?: ($teacher ?: ' ') }}</div>
            <div class="role">Cooperating Teacher<br>Verified as to the hours rendered</div>
            @if ($submission && $submission->submitted_at)
                <div class="small">{{ $signature ?? null ? 'Signed digitally' : 'Submitted' }} {{ $submission->submitted_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</div>
            @endif
        </td>
    </tr>
</table>

@if ($submission && $submission->isConfirmed())
    <p style="margin-top:14px; font-size:9.5px; border:1px solid #16a34a; color:#166534; padding:5px 8px">
        Hours validated: {{ \App\Models\Student::hm($submission->validated_hours) }} checked by {{ $submission->confirmed_by_name }}
        on {{ $submission->confirmed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}.
    </p>
@endif

<p class="small" style="margin-top:22px">Generated {{ now('Asia/Manila')->format('M j, Y g:i A') }}. Only attendance that was checked and counted is listed.</p>
</body>
</html>
