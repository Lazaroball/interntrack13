{{-- resources/views/coordinator/activities/students.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Activities – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $fmt   = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $label = $stage === 'Internship' ? 'Internship' : 'Field Study ' . $level;
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar ?? 'coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel ?? 'Coordinator' }}</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Student Activities</h1>
            <p class="text-sm text-slate-400 mt-0.5">
                {{ ($canGrade ?? true) ? 'Check what students submitted in ' . $label . ' and give their grades.' : 'See what students submitted in ' . $label . ' and their grades.' }}
            </p>
        </div>
        @if ($isCoordinator ?? true)
            <div class="flex items-center gap-3">
                <a href="{{ route('coordinator.activities.index') }}"
                   class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Manage Activities</a>
                <a href="{{ route('coordinator.activities.create', array_filter(['stage' => $stage, 'level' => $level])) }}"
                   class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">+ Add Activity</a>
            </div>
        @endif
    </div>

    @if (! empty($viewOnlyNote))
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium">{{ $viewOnlyNote }}</div>
    @endif

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>
    @endif

    {{-- Field Study 1 / Field Study 2 / Internship --}}
    @include('coordinator.activities._tabs', ['route' => ($rp ?? 'coordinator.activities') . '.students'])

    <p class="text-xs text-slate-400 -mt-3">
        <b class="text-slate-600">{{ $allStats['total'] }}</b> student{{ $allStats['total'] === 1 ? '' : 's' }} in {{ $label }}
        ({{ $show === 'all' ? 'everyone on this stage' : 'accepted students who can submit' }}),
        <b class="text-slate-600">{{ $allStats['to_check'] }}</b> with files waiting for you, across every program and block.
        Files to check are at the top, the earliest first. Students who have not submitted are at the bottom.
    </p>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4" x-data="{ search: '' }">

        <div class="flex flex-wrap items-end gap-3 mb-4">
            <div class="flex-1 min-w-[220px]">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Search (this page)</label>
                <input type="text" x-model="search" placeholder="Name or student number..."
                       class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
            </div>

            <form method="GET" action="{{ route(($rp ?? 'coordinator.activities') . '.students') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="stage" value="{{ $stage }}">
                @if ($level) <input type="hidden" name="level" value="{{ $level }}"> @endif

                <div class="min-w-[170px]">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Students</label>
                    <select name="show" onchange="this.form.elements['program'].disabled = true; this.form.elements['block'].disabled = true; this.form.requestSubmit();"
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                        <option value="accepted" @selected($show === 'accepted')>Accepted (can submit)</option>
                        <option value="all" @selected($show === 'all')>Everyone on this stage</option>
                    </select>
                </div>

                <div class="min-w-[300px]">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Program <span class="font-normal text-slate-400">(to check · not submitted)</span></label>
                    <select name="program"
                            onchange="this.form.elements['block'].disabled = true; this.form.requestSubmit();"
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                        <option value="all" @selected($selectedProgram === 'all')>
                            All programs — {{ $allStats['to_check'] }} to check · {{ $allStats['not_submitted'] }} not submitted
                        </option>
                        @foreach ($programs as $program)
                            @php $ps = $programStats[$program] ?? ['to_check' => 0, 'not_submitted' => 0]; @endphp
                            <option value="{{ $program }}" @selected($selectedProgram === $program)>
                                {{ $program }} — {{ $ps['to_check'] }} to check · {{ $ps['not_submitted'] }} not submitted
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="min-w-[200px]">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Block</label>
                    <select name="block" onchange="this.form.requestSubmit();"
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                        <option value="all" @selected($selectedBlock === 'all')>All blocks — {{ $scopeStats['to_check'] }} to check</option>
                        @foreach ($blocks as $b)
                            @php $bs = $blockStats[$b] ?? ['to_check' => 0, 'not_submitted' => 0]; @endphp
                            <option value="{{ $b }}" @selected($selectedBlock === $b)>Block {{ $b }} — {{ $bs['to_check'] }} to check</option>
                        @endforeach
                    </select>
                </div>
            </form>
        </div>

        <div class="rounded-xl border border-slate-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student No.</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Program</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Submission</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Submitted</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Graded</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Grade</th>
                            <th class="text-right px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @forelse ($students as $s)
                            @php
                                $sum = $summaries[$s->id];
                                $q   = strtolower($s->full_name . ' ' . $s->student_number . ' ' . $s->block . ' ' . $s->program_code);
                            @endphp
                            <tr x-show="!search.trim() || $el.dataset.q.includes(search.trim().toLowerCase())" data-q="{{ $q }}">
                                <td class="px-4 py-3 font-semibold text-slate-800 whitespace-nowrap">{{ $s->full_name }}</td>
                                <td class="px-4 py-3 font-mono text-slate-600">{{ $s->student_number ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600 whitespace-nowrap">{{ $s->program_code ?: '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $s->block ?: '—' }}</td>

                                <td class="px-4 py-3">
                                    @if ($s->act_waiting > 0)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">{{ $s->act_waiting }} to check</span>
                                    @elseif ($s->act_submitted > 0)
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-700">All checked</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">Not Submitted</span>
                                    @endif
                                    @if ($s->act_submitted > 0)
                                        <span class="ml-1 text-xs text-slate-500">{{ $s->act_submitted }} file{{ $s->act_submitted === 1 ? '' : 's' }}</span>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-xs">
                                    @if ($s->act_waiting_since)
                                        <p class="font-semibold text-blue-700">Waiting since {{ $s->act_waiting_since->format('M d, g:i A') }}</p>
                                    @endif
                                    @if ($s->act_last_submitted)
                                        <p class="text-slate-400">Last submitted {{ $s->act_last_submitted->format('M d, g:i A') }}</p>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-slate-600">{{ $sum['checked'] }} / {{ $sum['total'] }}</td>
                                <td class="px-4 py-3">
                                    <span class="font-bold text-slate-800">{{ $sum['grade'] !== null ? number_format($sum['grade'], 2) : '—' }}</span>
                                    @if ($sum['possible'] > 0)
                                        <span class="block text-[11px] text-slate-400">{{ $fmt($sum['earned']) }} / {{ $fmt($sum['possible']) }} pts</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route(($rp ?? 'coordinator.activities') . '.student', array_filter(['student' => $s->id, 'stage' => $stage, 'level' => $level])) }}"
                                       class="text-blue-600 hover:text-blue-700 font-semibold text-xs">Grade</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-8 text-center text-sm text-slate-400 italic">
                                    No students found here.
                                    @if ($show === 'accepted') Try "Everyone on this stage" to include students who are not accepted yet. @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{ $students->links() }}

</main>

</body>
</html>