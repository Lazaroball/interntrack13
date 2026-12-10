@php
    $date = fn ($d) => $d ? $d->format('M j, Y') : '-';
    $n = 0;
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

@if ($groups->isEmpty())
    <div class="empty">No placed student interns for this school year.</div>
@else
    <table>
        <thead>
            <tr>
                <th class="n" style="width: 3%;">#</th>
                <th style="width: 17%;">Host Training Establishment</th>
                <th style="width: 18%;">Address</th>
                <th style="width: 15%;">HTE supervisor and contact</th>
                <th style="width: 17%;">Student intern</th>
                <th style="width: 10%;">Degree program</th>
                <th style="width: 12%;">Period</th>
                <th style="width: 8%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $g)
                @php $s = $g['school']; $t = $g['teacher']; $rows = $g['interns']; $n++; @endphp
                @foreach ($rows as $d)
                    <tr>
                        @if ($loop->first)
                            <td class="n" rowspan="{{ $rows->count() }}">{{ $n }}</td>
                            <td rowspan="{{ $rows->count() }}"><strong>{{ $s->school_name }}</strong></td>
                            <td rowspan="{{ $rows->count() }}">{{ $s->address ?: '-' }}</td>
                            <td rowspan="{{ $rows->count() }}">
                                {{ $t ? trim($t->first_name . ' ' . $t->last_name) : ($s->principal_name ?: '-') }}
                                @if ($t?->position)<br><span class="muted">{{ $t->position }}</span>@endif
                                <br><span class="muted">{{ $t?->contact_number ?: ($s->contact_number ?: '') }}</span>
                            </td>
                        @endif
                        <td>{{ $d->student->last_name }}, {{ $d->student->first_name }}{{ $d->student->middle_name ? ' ' . mb_substr($d->student->middle_name, 0, 1) . '.' : '' }}</td>
                        <td>{{ $d->student->program }}</td>
                        <td>{{ $date($d->start_date) }} to {{ $date($d->end_date) }}</td>
                        <td>{{ $d->status === 'completed' ? 'Completed' : 'Ongoing' }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total">
                <td colspan="4">Total: {{ $groups->count() }} HTEs</td>
                <td colspan="4">{{ $groups->sum(fn ($g) => $g['interns']->count()) }} student interns</td>
            </tr>
        </tbody>
    </table>
@endif

@include('coordinator.intern-reports.pdf._sign')
</body>
</html>
