<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
@include('coordinator.intern-reports.pdf._style')
</head>
<body>

@include('coordinator.intern-reports.pdf._header')

<h2>I. Student interns per program</h2>
@if ($c['per_program']->isEmpty())
    <div class="empty">No placed student interns for this school year.</div>
@else
    <table>
        <thead>
            <tr>
                <th>Program</th>
                <th class="n">HTEs</th>
                <th class="n">Student interns</th>
                <th class="n">Male</th>
                <th class="n">Female</th>
                <th class="n">Not specified</th>
                <th class="n">Completed</th>
                <th class="n">Ongoing</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($c['per_program'] as $row)
                <tr>
                    <td>{{ $row['program'] }}</td>
                    <td class="n">{{ $row['htes'] }}</td>
                    <td class="n">{{ $row['total'] }}</td>
                    <td class="n">{{ $row['male'] }}</td>
                    <td class="n">{{ $row['female'] }}</td>
                    <td class="n">{{ $row['other'] }}</td>
                    <td class="n">{{ $row['completed'] }}</td>
                    <td class="n">{{ $row['ongoing'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td>Total</td>
                <td class="n">{{ $c['totals']['htes'] }}</td>
                <td class="n">{{ $c['totals']['students'] }}</td>
                <td class="n">{{ $c['totals']['male'] }}</td>
                <td class="n">{{ $c['totals']['female'] }}</td>
                <td class="n">{{ $c['totals']['other'] }}</td>
                <td class="n">{{ $c['totals']['completed'] }}</td>
                <td class="n">{{ $c['totals']['ongoing'] }}</td>
            </tr>
        </tbody>
    </table>

    <table style="margin-top: 14px;">
        <tr>
            <td style="width: 50%; border: none; padding: 0 8px 0 0;">
                <h2 style="margin-top: 0;">II. Host Training Establishments by type</h2>
                <table>
                    <thead><tr><th>Type</th><th class="n">HTEs</th></tr></thead>
                    <tbody>
                        @foreach ($c['by_type'] as $type => $count)
                            <tr><td>{{ $type }}</td><td class="n">{{ $count }}</td></tr>
                        @endforeach
                        <tr class="total"><td>Total</td><td class="n">{{ $c['totals']['htes'] }}</td></tr>
                    </tbody>
                </table>
            </td>
            <td style="width: 50%; border: none; padding: 0 0 0 8px;">
                <h2 style="margin-top: 0;">III. Memorandum of Agreement of these HTEs</h2>
                <table>
                    <thead><tr><th>MOA status</th><th class="n">HTEs</th></tr></thead>
                    <tbody>
                        <tr><td>Active</td><td class="n">{{ $c['moa']['active'] }}</td></tr>
                        <tr><td>Expired</td><td class="n">{{ $c['moa']['expired'] }}</td></tr>
                        <tr><td>Renewal needed</td><td class="n">{{ $c['moa']['renewal'] }}</td></tr>
                    </tbody>
                </table>
                <p class="muted" style="margin-top: 8px;">
                    Required hours: Internship {{ $c['hours']['internship'] }} hours, Field Study {{ $c['hours']['field_study'] }} hours.
                </p>
            </td>
        </tr>
    </table>
@endif

@include('coordinator.intern-reports.pdf._sign')
</body>
</html>
