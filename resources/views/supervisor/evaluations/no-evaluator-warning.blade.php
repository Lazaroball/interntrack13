{{-- resources/views/supervisor/evaluations/no-evaluator-warning.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Submit Without Other Evaluators? – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">

    <x-flash />

    <div class="bg-white rounded-2xl border border-amber-200 shadow-sm overflow-hidden">
        <div class="px-6 py-5 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center flex-shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
            <div>
                <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-amber-700 mb-0.5">Before you confirm</p>
                <h1 class="text-xl font-extrabold text-slate-800 leading-tight">Submit without other evaluators?</h1>
            </div>
        </div>

        <div class="px-6 py-6 space-y-5">
            <p class="text-sm text-slate-600 leading-relaxed">
                No other evaluator has submitted a grade for
                <span class="font-semibold text-slate-800">{{ $evaluation->student?->full_name }}</span>
                ({{ $evaluation->student?->student_number }}).
                If you continue, the final grade will be <span class="font-semibold">your score alone</span>:
                <span class="font-bold text-slate-800">{{ number_format((float) $evaluation->supervisor_total_score, 2) }}</span>.
            </p>

            <ul class="text-sm text-slate-600 space-y-2 list-disc list-inside">
                <li>After you confirm, the evaluation is <span class="font-semibold">locked</span> and cannot be edited.</li>
                <li>Evaluator codes that were never used are <span class="font-semibold">revoked</span>.</li>
                <li>If you still need other evaluators, generate their codes first and wait for their grades.</li>
            </ul>

            <div class="flex flex-wrap items-center gap-3 pt-2">
                <a href="{{ route('supervisor.evaluations.evaluator-codes.index', $evaluation->id) }}"
                   class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-sm shadow-blue-200 transition-all duration-150">
                    Generate Evaluator Codes
                </a>

                <a href="{{ route('supervisor.evaluations.review', ['evaluation' => $evaluation->id, 'acknowledged' => 1]) }}"
                   class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold shadow-sm shadow-amber-200 transition-all duration-150">
                    Yes, Continue Without Them
                </a>

                <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                   class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150">
                    Cancel
                </a>
            </div>
        </div>
    </div>
</main>

</body>
</html>