@php
    $date  = fn ($d) => $d ? $d->format('M j, Y') : '-';
    $label = ['active' => 'Active', 'expired' => 'Expired', 'renewal_needed' => 'Renewal needed'];
    $cls   = ['active' => 'ok', 'expired' => 'bad', 'renewal_needed' => 'warn'];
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

@if ($schools->isEmpty())
    <div class="empty">No Host Training Establishments are recorded yet.</div>
@else
    <table>
        <thead>
            <tr>
                <th class="n" style="width: 3%;">#</th>
                <th style="width: 19%;">Host Training Establishment</th>
                <th style="width: 8%;">Type</th>
                <th style="width: 20%;">Address</th>
                <th style="width: 13%;">Contact</th>
                <th style="width: 8%;">MOA status</th>
                <th style="width: 8%;">MOA start</th>
                <th style="width: 8%;">MOA expiry</th>
                <th style="width: 8%;">Division</th>
                <th class="n" style="width: 5%;">Interns</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($schools as $s)
                <tr>
                    <td class="n">{{ $loop->iteration }}</td>
                    <td><strong>{{ $s->school_name }}</strong></td>
                    <td>{{ $s->school_type ?: '-' }}</td>
                    <td>{{ $s->address ?: '-' }}</td>
                    <td>{{ $s->principal_name ?: '-' }}<br><span class="muted">{{ $s->contact_number ?: '' }}</span></td>
                    <td class="{{ $cls[$s->moa_status_display] ?? '' }}">{{ $label[$s->moa_status_display] ?? $s->moa_status_display }}</td>
                    <td>{{ $date($s->moa_started_at) }}</td>
                    <td>{{ $date($s->moa_expires_at) }}</td>
                    <td>{{ $s->moa_division ?: '-' }}</td>
                    <td class="n">{{ $s->interns_count }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="9">Total ({{ $schools->count() }} HTEs, {{ $schools->where('moa_status_display', 'active')->count() }} with an active MOA)</td>
                <td class="n">{{ $schools->sum('interns_count') }}</td>
            </tr>
        </tbody>
    </table>
@endif

@include('coordinator.intern-reports.pdf._sign')
</body>
</html>
