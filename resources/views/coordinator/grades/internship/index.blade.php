{{-- resources/views/coordinator/grades/internship/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Internship Results – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $tabs = [
        ['label' => 'All',                      'value' => null],
        ['label' => 'Waiting for supervisor',   'value' => 'pending'],
        ['label' => 'Passed · ready to pass',   'value' => 'passed'],
        ['label' => 'Failed',                   'value' => 'failed'],
        ['label' => 'Completed',                'value' => 'completed'],
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Internship Results</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            The final grade is computed after the supervisor confirms the evaluation. You pass a student based on that grade.
        </p>
    </div>

    <x-flash />

    {{-- Status tabs --}}
    <div class="flex flex-wrap gap-2">
        @foreach ($tabs as $tab)
            @php
                $active = $status === $tab['value'];
                $query  = array_filter(['status' => $tab['value'], 'search' => $search ?: null, 'block' => $block]);
            @endphp
            <a href="{{ route('coordinator.grades.internship', $query) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors
                      {{ $active ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </div>

    {{-- Filters --}}
    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 flex flex-wrap items-end gap-3">
        @if ($status) <input type="hidden" name="status" value="{{ $status }}"> @endif
        <div class="flex-1 min-w-[200px]">
            <label for="search" class="block text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Search</label>
            <input type="text" name="search" id="search" value="{{ $search }}" placeholder="Name or student number"
                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
        </div>
        <div>
            <label for="block" class="block text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Block</label>
            <select name="block" id="block" class="px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-300">
                <option value="">All blocks</option>
                @foreach ($blocks as $b)
                    <option value="{{ $b }}" @selected((string) $block === (string) $b)>Block {{ $b }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors">Filter</button>
        <a href="{{ route('coordinator.grades.internship') }}" class="px-4 py-2 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors">Reset</a>
    </form>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($rows->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Supervisor</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Evaluators</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Supervisor Score</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Final Grade</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($rows as $row)
                            @php
                                $student    = $row['student'];
                                $deployment = $row['deployment'];
                                $evaluation = $row['evaluation'];
                                $confirmed  = $evaluation?->isConfirmed() ?? false;
                                $b          = $row['breakdown'];
                                $completed  = (bool) $student->internship_completed_at;
                            @endphp
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100">
                                <td class="px-5 py-4">
                                    <a href="{{ route('coordinator.students.show', $student) }}" class="font-semibold text-slate-800 hover:text-blue-600 whitespace-nowrap">{{ $student->full_name }}</a>
                                    <div class="mt-1">
                                        <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student->student_number }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $student->block ? 'Block ' . $student->block : '—' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $deployment?->partnerSchool?->school_name ?? '—' }}</td>
                                <td class="px-4 py-4 text-slate-700 whitespace-nowrap">{{ $deployment?->supervisor?->full_name ?? '—' }}</td>
                                <td class="px-4 py-4">
                                    @include('partials.evaluator-progress', ['p' => $progress[$student->id] ?? null])
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap font-semibold text-slate-700">
                                    {{ $confirmed ? number_format((float) $evaluation->supervisor_total_score, 2) : '—' }}
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap font-bold text-slate-800">
                                    {{ $b ? number_format($b['final_grade'], 2) : '—' }}
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($completed)
                                        <span class="inline-flex px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">Completed </span>
                                    @elseif (! $confirmed)
                                        <span class="inline-flex px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">
                                            {{ $evaluation ? 'Draft · not confirmed' : 'No evaluation yet' }}
                                        </span>
                                         @elseif ($student->is_internship_pass_pending)
                                        <span class="inline-flex px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-bold">Waiting for supervisor</span>
                                    @elseif ($b['result'] === 'passed')
                                        <span class="inline-flex px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">Passed · ready</span>
                                    @else
                                        <span class="inline-flex px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">Failed</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <a href="{{ route('coordinator.grades.internship.show', $student) }}"
                                       class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                        View Result
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($students->hasPages())
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $students->links() }}</div>
            @endif
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">No Internship students match these filters.</p>
            </div>
        @endif
    </div>
</main>

</body>
</html>