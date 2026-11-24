{{-- resources/views/coordinator/internship-passing/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Internship Passing – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('components.coordinator-nav')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Internship Passing</h1>
        <p class="text-sm text-slate-400 mt-0.5">Pass students who have a grade. Your pass sends the Internship Passing Request to the supervisor, who gives the final pass.</p>
    </div>

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>
    @endif

    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <input type="search" name="q" id="q" value="{{ $q }}" placeholder="Search name or student number" autocomplete="off"
               oninput="clearTimeout(window.__t); window.__t = setTimeout(() => this.form.submit(), 400)"
               class="px-3 py-2 rounded-lg border border-slate-200 text-sm">

        <select name="status" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
            <option value="ready"     @selected($status === 'ready')>Ready to pass</option>
            <option value="sent"      @selected($status === 'sent')>Sent to supervisor</option>
            <option value="completed" @selected($status === 'completed')>Completed</option>
            <option value="all"       @selected($status === 'all')>All</option>
        </select>

        <select name="block" onchange="this.form.submit()" class="px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
            <option value="">All blocks</option>
            @foreach ($blocks as $b)
                <option value="{{ $b }}" @selected($block === (string) $b)>Block {{ $b }}</option>
            @endforeach
        </select>
    </form>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-100">
                        <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Program · Block</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">School</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Final Grade</th>
                        <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                        <th class="text-right px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    @forelse ($students as $s)
                        @php
                            $dep  = $s->deployments->where('program', 'Internship')->sortByDesc('id')->first();
                            $eval = $evaluations->get($s->id);
                        @endphp
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-slate-800">{{ $s->full_name }}</p>
                                <p class="font-mono text-xs text-slate-500">{{ $s->student_number }}</p>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $s->program ?? '—' }}{{ $s->block ? ' · Block ' . $s->block : '' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $dep?->partnerSchool?->school_name ?? '—' }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-700">
                                {{ $eval?->final_grade !== null ? number_format((float) $eval->final_grade, 2) : '—' }}
                                @if ($eval?->result)
                                    <span class="ml-1 text-[11px] font-semibold {{ $eval->result === 'passed' ? 'text-emerald-600' : 'text-rose-600' }}">{{ ucfirst($eval->result) }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($s->internship_completed_at)
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold ring-1 bg-emerald-50 text-emerald-700 ring-emerald-200">Completed {{ $s->internship_completed_at->format('M d, Y') }}</span>
                                @elseif ($s->internship_coordinator_passed_at)
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold ring-1 bg-amber-50 text-amber-700 ring-amber-200">Waiting for supervisor</span>
                                @else
                                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold ring-1 bg-slate-100 text-slate-600 ring-slate-200">Not passed yet</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($s->internship_completed_at || $s->internship_coordinator_passed_at)
                                    <a href="{{ route('coordinator.students.show', $s) }}" class="text-xs font-semibold text-blue-600 hover:underline">View</a>
                                @elseif ($s->pass_blocker)
                                    <p class="text-xs text-rose-600 max-w-xs ml-auto">{{ $s->pass_blocker }}</p>
                                    <a href="{{ route('coordinator.grades.internship.show', $s) }}" class="text-xs font-semibold text-blue-600 hover:underline">Open result</a>
                                @else
                                    <form method="POST" action="{{ route('coordinator.students.pass-internship', $s) }}"
                                          onsubmit="return confirm('Pass {{ e($s->full_name) }}? This sends the Internship Passing Request to the supervisor.');">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Pass Student</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-400 italic">No students match. Students appear here after the supervisor confirms their evaluation.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $students->links() }}</div>
</main>

<script>
    (function () {
        var el = document.getElementById('q');
        if (el && el.value) { el.focus(); el.setSelectionRange(el.value.length, el.value.length); }
    })();
</script>
</body>
</html>