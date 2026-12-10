@php
    $date = fn ($d) => $d ? $d->format('M j, Y') : '-';
    $all  = $groups->flatMap(fn ($g) => $g['interns']);
    $byProgram = $all->groupBy(fn ($d) => $d->student->program)->map->count()->sortKeys();
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
@include('coordinator.intern-reports.pdf._style')
</head>
<body>

@include('coordinator.intern-reports.pdf._header')

@forelse ($groups as $g)
    @php $s = $g['school']; $t = $g['teacher']; @endphp
    <div class="hte">
        <div class="hte-head">
            <strong>{{ $loop->iteration }}. {{ $s->school_name }}</strong>
            <span class="muted">({{ $s->school_type ?: 'Type not specified' }})</span><br>
            {{ $s->address ?: '-' }}<br>
            <span class="muted">
                Contact: {{ $t ? trim($t->first_name . ' ' . $t->last_name) . ($t->position ? ', ' . $t->position : '') : ($s->principal_name ?: '-') }}
                &middot; {{ $t?->contact_number ?: ($s->contact_number ?: '-') }}
                &middot; MOA: {{ ucfirst(str_replace('_', ' ', $s->moa_status_display)) }}
                @if ($s->moa_expires_at) (until {{ $date($s->moa_expires_at) }}) @endif
            </span>
        </div>
        <table>
            <thead>
                <tr>
                    <th class="n" style="width: 5%;">#</th>
                    <th style="width: 30%;">Student intern</th>
                    <th style="width: 15%;">Student no.</th>
                    <th style="width: 14%;">Program</th>
                    <th style="width: 22%;">Period</th>
                    <th style="width: 14%;">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($g['interns'] as $d)
                    <tr>
                        <td class="n">{{ $loop->iteration }}</td>
                        <td>{{ $d->student->last_name }}, {{ $d->student->first_name }}{{ $d->student->middle_name ? ' ' . mb_substr($d->student->middle_name, 0, 1) . '.' : '' }}</td>
                        <td>{{ $d->student->student_number }}</td>
                        <td>{{ $d->student->program }}</td>
                        <td>{{ $date($d->start_date) }} to {{ $date($d->end_date) }}</td>
                        <td>{{ $d->status === 'completed' ? 'Completed' : 'Ongoing' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@empty
    <div class="empty">No placed student interns for this school year.</div>
@endforelse

@if ($groups->isNotEmpty())
    <h2>Summary</h2>
    <table style="width: 60%;">
        <thead><tr><th>Program</th><th class="n">Student interns</th></tr></thead>
        <tbody>
            @foreach ($byProgram as $program => $count)
                <tr><td>{{ $program }}</td><td class="n">{{ $count }}</td></tr>
            @endforeach
            <tr class="total"><td>Total ({{ $groups->count() }} HTEs)</td><td class="n">{{ $all->count() }}</td></tr>
        </tbody>
    </table>
@endif

@include('coordinator.intern-reports.pdf._sign')
</body>
</html>
