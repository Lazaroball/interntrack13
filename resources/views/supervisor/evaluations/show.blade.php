{{-- resources/views/supervisor/evaluations/show.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Evaluation Summary – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $areas = config('evaluation_form.areas');

    $total = (float) ($evaluation->supervisor_total_score ?? 0);
    $descriptive = match (true) {
        $total >= 96 => 'Excellent',
        $total >= 90 => 'Very Satisfactory',
        $total >= 82 => 'Satisfactory',
        $total >= 75 => 'Needs Improvement',
        default      => 'Poor',
    };
    $descriptiveClass = match (true) {
        $total >= 96 => 'bg-emerald-50 text-emerald-700',
        $total >= 90 => 'bg-blue-50 text-blue-700',
        $total >= 82 => 'bg-indigo-50 text-indigo-700',
        $total >= 75 => 'bg-amber-50 text-amber-700',
        default      => 'bg-rose-50 text-rose-700',
    };

    $passed = $breakdown['result'] === 'passed';
    $othersCount = $evaluation->otherEvaluatorResults->count();
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

    <div class="mb-4">
        <a href="{{ route('supervisor.evaluations.index') }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
            Back to Evaluations
        </a>
    </div>

    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor · Evaluation Summary</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Final Teaching Demonstration</h1>
            <p class="text-sm text-slate-400 mt-0.5">Teaching Skills and Competencies of a Student Teacher</p>
        </div>

        @if ($isLocked)
            <span class="inline-flex items-center gap-1.5 self-start px-3 py-1.5 rounded-full bg-emerald-50 text-emerald-700 text-xs font-bold border border-emerald-100">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Confirmed · view only
            </span>
        @else
            <span class="inline-flex items-center gap-1.5 self-start px-3 py-1.5 rounded-full bg-amber-50 text-amber-700 text-xs font-bold border border-amber-100">
                Draft · not confirmed yet
            </span>
        @endif
    </div>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="mb-6 flex items-center gap-2.5 px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">
                {{ session($key) }}
            </div>
        @endif
    @endforeach

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- ══ LEFT ══ --}}
        <div class="lg:col-span-2 space-y-6">

            {{-- Student + placement --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-4">Student Information</h2>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Student Teacher</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $evaluation->student->full_name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Student Number</p>
                        <p class="text-sm font-mono font-semibold text-slate-700">{{ $evaluation->student->student_number ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Cooperating School</p>
                        <p class="text-sm text-slate-700">{{ $cooperatingSchool ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Course / Major</p>
                        <p class="text-sm text-slate-700">{{ $major ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Block</p>
                        <p class="text-sm text-slate-700">{{ $evaluation->block ? 'Block ' . $evaluation->block : '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Date of Evaluation</p>
                        <p class="text-sm text-slate-700">{{ $evaluation->evaluation_date?->format('M d, Y') ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Observation</p>
                        <p class="text-sm text-slate-700">
                            {{ $evaluation->observationSchedule?->observation_date?->format('M d, Y') ?? '—' }}
                            @if ($evaluation->observationSchedule?->observation_time)
                                · {{ \Carbon\Carbon::parse($evaluation->observationSchedule->observation_time)->format('h:i A') }}
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Name of Evaluator</p>
                        <p class="text-sm text-slate-700">{{ $evaluation->supervisor?->full_name ?: '—' }}</p>
                    </div>
                </div>
            </div>

            <div class="flex items-start gap-2.5 px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-sm">
                <p>Ratings shown below reflect the points given in each area out of the maximum score.</p>
            </div>

            @foreach ($areas as $area)
                @php $areaScore = $evaluation->sumCriteriaPublic($area['start'], $area['end']); @endphp
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 bg-slate-50 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800">{{ $area['title'] }}</h3>
                        <span class="text-xs font-bold text-slate-500">{{ $areaScore }} / {{ $area['points'] }} pts</span>
                    </div>
                    <div class="divide-y divide-slate-50">
                        @foreach ($area['criteria'] as $num => $label)
                            @include('supervisor.evaluations.partials.criterion-row-readonly', [
                                'num'   => $num,
                                'label' => $label,
                                'max'   => $area['max'],
                                'value' => $evaluation->{"criterion_{$num}_score"},
                            ])
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-3">Comments / Suggestions / Recommendations</h2>
                @if (!empty($evaluation->comments))
                    <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $evaluation->comments }}</p>
                @else
                    <p class="text-sm text-slate-400 italic">No comments provided.</p>
                @endif
            </div>
        </div>

        {{-- ══ RIGHT ══ --}}
        <div class="lg:col-span-1">
            <div class="sticky top-24 space-y-6">

                {{-- Final grade --}}
                <div class="rounded-2xl border shadow-sm overflow-hidden
                            {{ $passed ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                    <div class="px-6 py-4 border-b {{ $passed ? 'border-emerald-200' : 'border-rose-200' }} flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-800">
                            {{ $breakdown['is_final'] ? 'Final Grade' : 'Final Grade (preview)' }}
                        </h3>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold
                                     {{ $passed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                            {{ $passed ? 'PASSED' : 'FAILED' }}
                        </span>
                    </div>
                    <div class="p-6 space-y-2">
                        <p class="text-4xl font-extrabold {{ $passed ? 'text-emerald-700' : 'text-rose-700' }}">
                            {{ number_format($breakdown['final_grade'], 2) }}
                        </p>
                        <p class="text-xs text-slate-500">Passing grade: {{ number_format($breakdown['passing_grade'], 2) }}</p>

                        <div class="pt-3 mt-2 border-t border-black/5 text-xs text-slate-600 space-y-1">
                            <div class="flex justify-between">
                                <span>Your score</span>
                                <span class="font-semibold">{{ number_format($breakdown['supervisor_total'], 2) }}</span>
                            </div>
                            @foreach ($evaluation->otherEvaluatorResults as $res)
                                <div class="flex justify-between gap-3">
                                    <span class="truncate">{{ $res->evaluator_name }}@if($res->evaluator_role) ({{ $res->evaluator_role }})@endif</span>
                                    <span class="font-semibold">{{ number_format((float) $res->final_grade, 2) }}</span>
                                </div>
                            @endforeach
                            <p class="pt-1 text-[11px] text-slate-500">
                                Average of {{ $othersCount + 1 }} score{{ $othersCount + 1 === 1 ? '' : 's' }}
                                (you{{ $othersCount ? ' + ' . $othersCount . ' other evaluator' . ($othersCount === 1 ? '' : 's') : '' }}).
                            </p>
                        </div>

                        @if (! $breakdown['is_final'])
                            <p class="text-[11px] text-amber-700 pt-2">
                                This is a preview. It becomes final and locked when you confirm.
                            </p>
                        @elseif ($evaluation->confirmed_at)
                            <p class="text-[11px] text-slate-500 pt-2">
                                Confirmed on {{ $evaluation->confirmed_at->format('M d, Y · h:i A') }}
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Area scores --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800">Supervisor Score</h3>
                    </div>
                    <div class="p-6 space-y-3">
                        @foreach ($areas as $area)
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-slate-500">{{ $area['short'] }}</span>
                                <span class="font-semibold text-slate-800">
                                    {{ $evaluation->sumCriteriaPublic($area['start'], $area['end']) }} / {{ $area['points'] }}
                                </span>
                            </div>
                        @endforeach

                        <div class="pt-3 mt-1 border-t border-slate-100 flex items-center justify-between">
                            <span class="text-sm font-bold text-slate-700">Total</span>
                            <span class="text-xl font-extrabold text-blue-600">{{ $evaluation->supervisor_total_score ?? '—' }} / 100</span>
                        </div>

                        <div class="flex items-center justify-between pt-1">
                            <span class="text-xs text-slate-400">Descriptive Equivalent</span>
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $descriptiveClass }}">{{ $descriptive }}</span>
                        </div>
                    </div>
                </div>

                {{-- Actions --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                    @if (! $isLocked)
                        <a href="{{ route('supervisor.evaluations.review', $evaluation->id) }}"
                           class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition-colors shadow shadow-emerald-200">
                            Confirm &amp; Submit
                        </a>

                        <a href="{{ route('supervisor.evaluations.edit', $evaluation->id) }}"
                           class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-100 transition-colors">
                            Edit Evaluation
                        </a>

                        <a href="{{ route('supervisor.evaluations.evaluator-codes.index', $evaluation->id) }}"
                           class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-blue-600 bg-blue-50 hover:bg-blue-100 border border-blue-100 transition-colors">
                            Generate Evaluator Codes
                        </a>
                    @else
                        <div class="px-4 py-3 rounded-xl bg-slate-50 border border-slate-100 text-xs text-slate-500">
                            This evaluation is confirmed, calculated and submitted. It can no longer be edited.
                        </div>
                    @endif

                    <a href="{{ route('supervisor.evaluations.other-evaluator-results.index', $evaluation->id) }}"
                       class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-blue-600 bg-white hover:bg-blue-50 border border-blue-100 transition-colors">
                        Other Evaluator Results
                        @if ($othersCount > 0)
                            <span class="ml-1 inline-flex items-center justify-center w-5 h-5 rounded-full bg-blue-600 text-white text-[11px] font-bold">{{ $othersCount }}</span>
                        @endif
                    </a>

                    <a href="{{ route('supervisor.evaluations.index') }}"
                       class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">
                        Back to Evaluations
                    </a>
                </div>

            </div>
        </div>
    </div>
</main>

</body>
</html>