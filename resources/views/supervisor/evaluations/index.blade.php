{{-- resources/views/supervisor/evaluations/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Supervisor Evaluations – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Internship Evaluations</h1>
        <p class="text-sm text-slate-400 mt-0.5">Evaluate your Internship students once their final observation is completed. Field Study visits are not graded.</p>
    </div>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">
                {{ session($key) }}
            </div>
        @endif
    @endforeach

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">

        @if ($rows->isNotEmpty())
            <div class="px-6 py-4 border-b border-slate-100">
                <p class="text-xs text-slate-400">
                    <span class="font-semibold text-slate-700">{{ $rows->count() }}</span>
                    Internship student{{ $rows->count() === 1 ? '' : 's' }}
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Final Observation</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Evaluation</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">My Score</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Final Grade</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Result</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($rows as $row)
                            @php
                                $student             = $row['student'];
                                $deployment          = $row['deployment'];
                                $observationSchedule = $row['observationSchedule'];
                                $evaluation          = $row['evaluation'];
                                $isEvaluable         = $row['isEvaluable'];
                                $isLocked            = $row['isLocked'];
                            @endphp

                            <tr class="hover:bg-blue-50/40 transition-colors duration-100">

                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-xs font-bold flex-shrink-0">
                                            {{ strtoupper(substr($student->full_name, 0, 1)) }}
                                        </div>
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $student->full_name }}</p>
                                            <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student->student_number }}</span>
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-4 text-slate-700 whitespace-nowrap">{{ $student->block ? 'Block ' . $student->block : '—' }}</td>

                                <td class="px-4 py-4 text-slate-700">{{ $deployment->partnerSchool->school_name ?? '—' }}</td>

                                {{-- Final observation --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if (! $observationSchedule)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">Not scheduled</span>
                                    @else
                                        <p class="text-slate-700 font-medium text-xs mb-1">{{ $observationSchedule->observation_date->format('M d, Y') }}</p>
                                        @if ($observationSchedule->status === 'completed')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Completed</span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold capitalize">{{ $observationSchedule->status }}</span>
                                        @endif
                                    @endif
                                </td>

                                {{-- Evaluation state --}}
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if (! $evaluation)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">Not started</span>
                                    @elseif ($isLocked)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Confirmed</span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">Draft</span>
                                    @endif
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap text-slate-700 font-semibold">
                                    {{ $evaluation?->supervisor_total_score ?? '—' }}
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap text-slate-800 font-bold">
                                    {{ $isLocked ? number_format((float) $row['finalGrade'], 2) : '—' }}
                                </td>

                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($isLocked && $row['result'] === 'passed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Passed
                                        </span>
                                    @elseif ($isLocked && $row['result'] === 'failed')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Failed
                                        </span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>

                                {{-- Actions --}}
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center gap-2">
                                        @if (! $evaluation)
                                            @if ($isEvaluable)
                                                <a href="{{ route('supervisor.evaluations.create', ['observationSchedule' => $observationSchedule->id, 'student' => $student->id]) }}"
                                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                                    Start Evaluation
                                                </a>
                                            @elseif (! $observationSchedule)
                                                <a href="{{ route('supervisor.observations.create') }}"
                                                   class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-500 bg-slate-50 border border-slate-100 hover:bg-slate-100">
                                                    Schedule Final Observation
                                                </a>
                                            @else
                                                <a href="{{ route('supervisor.observations.show', $observationSchedule) }}"
                                                   class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold text-amber-600 bg-amber-50 border border-amber-100 hover:bg-amber-100">
                                                    Awaiting Completed Observation
                                                </a>
                                            @endif
                                        @else
                                            <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                                               class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                                View
                                            </a>

                                            @unless ($isLocked)
                                                <a href="{{ route('supervisor.evaluations.edit', $evaluation->id) }}"
                                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60 hover:bg-indigo-600 hover:text-white hover:border-indigo-600 transition-all duration-150">
                                                    Edit
                                                </a>
                                                <a href="{{ route('supervisor.evaluations.review', $evaluation->id) }}"
                                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 transition-all duration-150">
                                                    Confirm
                                                </a>
                                            @endunless
                                        @endif
                                    </div>
                                </td>

                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">You have no Internship students yet.</p>
            </div>
        @endif

    </div>
</main>

</body>
</html>