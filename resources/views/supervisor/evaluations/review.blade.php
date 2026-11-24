{{-- resources/views/supervisor/evaluations/review.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Review & Submit Evaluation – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $areas  = config('evaluation_form.areas');
    $passed = $breakdown['result'] === 'passed';
    $others = $evaluation->otherEvaluatorResults;
    $count  = $others->count() + 1;
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6"
      x-data="{ understood: false }">

    <div>
        <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
            Back to Evaluation
        </a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor · Final step</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Review &amp; Submit Evaluation</h1>
        <p class="text-sm text-slate-400 mt-0.5">Check everything below. Submitting locks the evaluation permanently.</p>
    </div>

    <x-flash />

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- LEFT --}}
        <div class="lg:col-span-2 space-y-6">

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-4">Student &amp; Placement</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <p class="text-xs font-semibold text-slate-500 mb-1">Student Teacher</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $evaluation->student?->full_name }} ({{ $evaluation->student?->student_number }})</p>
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
                </div>
            </div>

            {{-- Supervisor score by area --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-800">Your Score</h2>
                    <a href="{{ route('supervisor.evaluations.edit', $evaluation->id) }}" class="text-xs font-bold text-indigo-600 hover:underline">Edit scores</a>
                </div>
                <div class="p-6 space-y-3">
                    @foreach ($areas as $area)
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-slate-500">{{ $area['short'] }}</span>
                            <span class="font-semibold text-slate-800">{{ $evaluation->sumCriteriaPublic($area['start'], $area['end']) }} / {{ $area['points'] }}</span>
                        </div>
                    @endforeach
                    <div class="pt-3 mt-1 border-t border-slate-100 flex items-center justify-between">
                        <span class="text-sm font-bold text-slate-700">Total</span>
                        <span class="text-xl font-extrabold text-blue-600">{{ number_format($breakdown['supervisor_total'], 2) }} / 100</span>
                    </div>
                </div>
            </div>

            {{-- Other evaluators --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-800">Other Evaluators ({{ $others->count() }})</h2>
                    <a href="{{ route('supervisor.evaluations.evaluator-codes.index', $evaluation->id) }}" class="text-xs font-bold text-blue-600 hover:underline">Manage codes</a>
                </div>

                @forelse ($others as $result)
                    <div class="flex items-center justify-between gap-3 px-6 py-3.5 border-b border-slate-50 last:border-0">
                        <div class="flex items-center gap-3">
                            @if ($result->grade_image_url)
                                <img src="{{ $result->grade_image_url }}" alt="Photo" class="w-10 h-10 rounded-lg object-cover border border-slate-200">
                            @endif
                            <div class="leading-tight">
                                <p class="text-sm font-semibold text-slate-800">{{ $result->evaluator_name }}</p>
                                <p class="text-xs text-slate-400">{{ $result->evaluator_role ?: 'No role' }}</p>
                            </div>
                        </div>
                        <span class="text-sm font-bold text-slate-800">{{ number_format((float) $result->final_grade, 2) }}</span>
                    </div>
                @empty
                    <div class="px-6 py-8 text-center">
                        <p class="text-sm text-slate-500">No other evaluator results. Your score alone becomes the final grade.</p>
                    </div>
                @endforelse
            </div>

            @if (! empty($evaluation->comments))
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-3">Your Comments</h2>
                    <p class="text-sm text-slate-700 leading-relaxed whitespace-pre-line">{{ $evaluation->comments }}</p>
                </div>
            @endif
        </div>

        {{-- RIGHT --}}
        <div class="lg:col-span-1">
            <div class="sticky top-24 space-y-6">

                <div class="rounded-2xl border shadow-sm overflow-hidden {{ $passed ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                    <div class="px-6 py-4 border-b {{ $passed ? 'border-emerald-200' : 'border-rose-200' }} flex items-center justify-between">
                        <h3 class="text-sm font-bold text-slate-800">Computed Result</h3>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $passed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                            {{ $passed ? 'PASSED' : 'FAILED' }}
                        </span>
                    </div>
                    <div class="p-6 space-y-2">
                        <p class="text-4xl font-extrabold {{ $passed ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($breakdown['final_grade'], 2) }}</p>
                        <p class="text-xs text-slate-500">Passing grade: {{ number_format($breakdown['passing_grade'], 2) }}</p>

                        <div class="pt-3 mt-2 border-t border-black/5 text-xs text-slate-600 space-y-1">
                            <div class="flex justify-between">
                                <span>Your score</span>
                                <span class="font-semibold">{{ number_format($breakdown['supervisor_total'], 2) }}</span>
                            </div>
                            @foreach ($others as $result)
                                <div class="flex justify-between gap-3">
                                    <span class="truncate">{{ $result->evaluator_name }}</span>
                                    <span class="font-semibold">{{ number_format((float) $result->final_grade, 2) }}</span>
                                </div>
                            @endforeach
                            <p class="pt-1 text-[11px] text-slate-500">
                                Final grade = total of the {{ $count }} score{{ $count === 1 ? '' : 's' }} divided by {{ $count }}.
                            </p>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('supervisor.evaluations.confirm', $evaluation->id) }}"
                      class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
                    @csrf
                    <input type="hidden" name="acknowledge_no_others" value="{{ $acknowledged ? 1 : 0 }}">

                    <label class="flex items-start gap-2.5 text-xs text-slate-600 cursor-pointer">
                        <input type="checkbox" x-model="understood" class="mt-0.5 rounded border-slate-300">
                        <span>
                            I understand this evaluation will be <span class="font-semibold">calculated, locked and submitted</span>.
                            It cannot be edited afterwards.
                        </span>
                    </label>

                    <button type="submit" :disabled="! understood"
                            :class="understood ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow shadow-emerald-200' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition-colors">
                        Submit Evaluation
                    </button>

                    <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                       class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">
                        Cancel
                    </a>
                </form>

            </div>
        </div>
    </div>
</main>

</body>
</html>