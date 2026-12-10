<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
@include('coordinator.intern-reports.pdf._style')
</head>
<body>

@include('coordinator.intern-reports.pdf._header')

<h2>Internship Coordinators</h2>
@if ($data['coordinators']->isEmpty())
    <div class="empty">No coordinator accounts.</div>
@else
    <table>
        <thead><tr><th class="n" style="width: 5%;">#</th><th>Name</th><th>Position</th><th>Department</th><th>Email</th></tr></thead>
        <tbody>
            @foreach ($data['coordinators'] as $c)
                <tr>
                    <td class="n">{{ $loop->iteration }}</td>
                    <td>{{ $c->full_name }}</td>
                    <td>{{ $c->position ?: '-' }}</td>
                    <td>{{ $c->department ?: '-' }}</td>
                    <td>{{ $c->user?->email ?: '-' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<h2>Program Heads and Supervising Teachers per program</h2>
@if ($data['programs']->isEmpty())
    <div class="empty">No programs are assigned yet.</div>
@else
    <table>
        <thead>
            <tr>
                <th style="width: 18%;">Program</th>
                <th style="width: 41%;">Program Head</th>
                <th style="width: 41%;">Supervising Teacher</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['programs'] as $row)
                <tr>
                    <td><strong>{{ $row['program'] }}</strong></td>
                    <td>
                        @forelse ($row['heads'] as $h)
                            {{ $h->full_name }}<br><span class="muted">{{ $h->user?->email }}</span><br>
                        @empty
                            <span class="muted">Not assigned</span>
                        @endforelse
                    </td>
                    <td>
                        @forelse ($row['teachers'] as $t)
                            {{ $t->full_name }}<br><span class="muted">{{ $t->user?->email }}</span><br>
                        @empty
                            <span class="muted">Not assigned</span>
                        @endforelse
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@include('coordinator.intern-reports.pdf._sign')
</body>
</html>
