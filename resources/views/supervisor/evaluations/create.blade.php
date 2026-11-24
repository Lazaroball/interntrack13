{{-- resources/views/supervisor/evaluations/create.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>New Evaluation – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php $areas = config('evaluation_form.areas'); @endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8"
      x-data="evaluationForm()">

    <div class="mb-4">
        <a href="{{ route('supervisor.evaluations.index') }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
            Back to Evaluations
        </a>
    </div>

    <div class="mb-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor · New Evaluation</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Final Teaching Demonstration</h1>
        <p class="text-sm text-slate-400 mt-0.5">Teaching Skills and Competencies of a Student Teacher</p>
    </div>

    <div x-show="showIncompleteWarning" x-cloak
         class="mb-6 flex items-start gap-2.5 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 flex-shrink-0 mt-0.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <p><span class="font-semibold">Incomplete form.</span> Please score every criterion (all 27) before saving.</p>
    </div>

    @if ($errors->any())
        <div class="mb-6 flex items-start gap-2.5 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 flex-shrink-0 mt-0.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div>
                <p class="font-semibold mb-1">Please fix the following before saving:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('supervisor.evaluations.store') }}" @submit="onSubmit">
        @csrf
        <input type="hidden" name="observation_schedule_id" value="{{ $observationSchedule->id }}">
        <input type="hidden" name="student_id" value="{{ $student->id }}">

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            {{-- ══ LEFT ══ --}}
            <div class="lg:col-span-2 space-y-6">

                {{-- Details --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-4">Evaluation Details</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Date of Evaluation</label>
                            <input type="date" name="evaluation_date" value="{{ old('evaluation_date', now()->format('Y-m-d')) }}" required
                                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-blue-400">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Student Teacher</label>
                            <input type="text" value="{{ $student->full_name }} ({{ $student->student_number }})" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Cooperating School</label>
                            <input type="text" value="{{ $cooperatingSchool ?? '—' }}" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Course / Major</label>
                            <input type="text" value="{{ $major ?? '—' }}" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Block</label>
                            <input type="text" value="{{ $block ? 'Block ' . $block : '—' }}" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Name of Evaluator</label>
                            <input type="text" value="{{ $supervisor->full_name }}" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>
                    </div>

                    <p class="mt-3 text-[11px] text-slate-400">
                        Observation on file: {{ $observationSchedule->observation_date->format('M d, Y') }}
                        @if ($observationSchedule->observation_time)
                            · {{ \Carbon\Carbon::parse($observationSchedule->observation_time)->format('h:i A') }}
                        @endif
                    </p>
                </div>

                <div class="flex items-start gap-2.5 px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 flex-shrink-0 mt-0.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <p><span class="font-semibold">Direction:</span> Kindly rate the student teacher using the given points in each area for the maximum score.</p>
                </div>

                {{-- Areas I - V --}}
                @foreach ($areas as $area)
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="flex items-center justify-between px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-sm font-bold text-slate-800">{{ $area['title'] }}</h3>
                            <span class="text-xs font-bold text-slate-400">
                                <span x-text="areaTotal({{ $area['start'] }}, {{ $area['end'] }})"></span> / {{ $area['points'] }} pts
                            </span>
                        </div>
                        <div class="divide-y divide-slate-50">
                            @foreach ($area['criteria'] as $num => $label)
                                @include('supervisor.evaluations.partials.criterion-row', [
                                    'num'   => $num,
                                    'label' => $label,
                                    'max'   => $area['max'],
                                ])
                            @endforeach
                        </div>
                    </div>
                @endforeach

                {{-- Comments --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <label class="block text-sm font-bold text-slate-700 uppercase tracking-wide mb-3">
                        Comments / Suggestions / Recommendations
                    </label>
                    <textarea name="comments" rows="5"
                              placeholder="Write your comments, suggestions, or recommendations here..."
                              class="w-full px-3 py-2.5 rounded-lg border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-blue-400">{{ old('comments') }}</textarea>
                </div>
            </div>

            {{-- ══ RIGHT ══ --}}
            <div class="lg:col-span-1">
                <div class="sticky top-24 space-y-6">

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-sm font-bold text-slate-800">To Be Accomplished by the Evaluator</h3>
                        </div>
                        <div class="p-6 space-y-3">
                            @foreach ($areas as $area)
                                <div class="flex items-center justify-between text-sm">
                                    <span class="text-slate-500">{{ $area['short'] }}</span>
                                    <span class="font-semibold text-slate-800"
                                          x-text="areaTotal({{ $area['start'] }}, {{ $area['end'] }}) + ' / {{ $area['points'] }}'"></span>
                                </div>
                            @endforeach

                            <div class="pt-3 mt-1 border-t border-slate-100 flex items-center justify-between">
                                <span class="text-sm font-bold text-slate-700">Total Score</span>
                                <span class="text-xl font-extrabold text-blue-600" x-text="grandTotal() + ' / 100'"></span>
                            </div>

                            <div class="flex items-center justify-between pt-1">
                                <span class="text-xs text-slate-400">Descriptive Equivalent</span>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                                      :class="descriptiveClass()" x-text="descriptiveEquivalent()"></span>
                            </div>

                            <p class="text-[11px] text-slate-400 pt-1">
                                This is only your score. The final grade and Passed / Failed are computed when you confirm, together with the other evaluators' grades.
                            </p>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wide">Grade Equivalent</h3>
                        </div>
                        <table class="w-full text-xs">
                            <tbody class="divide-y divide-slate-50">
                                <tr class="text-slate-600"><td class="px-6 py-2">96 above</td><td class="px-6 py-2 text-right font-medium">Excellent</td></tr>
                                <tr class="text-slate-600"><td class="px-6 py-2">90–95</td><td class="px-6 py-2 text-right font-medium">Very Satisfactory</td></tr>
                                <tr class="text-slate-600"><td class="px-6 py-2">82–88</td><td class="px-6 py-2 text-right font-medium">Satisfactory</td></tr>
                                <tr class="text-slate-600"><td class="px-6 py-2">75–81</td><td class="px-6 py-2 text-right font-medium">Needs Improvement</td></tr>
                                <tr class="text-slate-600"><td class="px-6 py-2">74 below</td><td class="px-6 py-2 text-right font-medium">Poor</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 transition-colors shadow shadow-blue-200">
                            Save Evaluation
                        </button>
                        <a href="{{ route('supervisor.evaluations.index') }}"
                           class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">
                            Cancel
                        </a>
                        <p class="text-[11px] text-slate-400 text-center pt-1">
                            All 27 criteria are required. Saving creates a draft. It is locked only after you confirm it.
                        </p>
                    </div>

                </div>
            </div>
        </div>
    </form>
</main>

<script>
    function evaluationForm() {
        return {
            scores: {},
            showIncompleteWarning: false,

            init() {
                for (let i = 1; i <= 27; i++) this.scores[i] = '';
            },

            areaTotal(start, end) {
                let total = 0;
                for (let i = start; i <= end; i++) total += Number(this.scores[i]) || 0;
                return Math.round(total * 100) / 100;
            },

            grandTotal() {
                return this.areaTotal(1, 27);
            },

            incompleteCriteria() {
                const missing = [];
                for (let i = 1; i <= 27; i++) {
                    if (this.scores[i] === '' || this.scores[i] === null || Number.isNaN(Number(this.scores[i]))) missing.push(i);
                }
                return missing;
            },

            descriptiveEquivalent() {
                const t = this.grandTotal();
                if (t >= 96) return 'Excellent';
                if (t >= 90) return 'Very Satisfactory';
                if (t >= 82) return 'Satisfactory';
                if (t >= 75) return 'Needs Improvement';
                return 'Poor';
            },

            descriptiveClass() {
                const t = this.grandTotal();
                if (t >= 96) return 'bg-emerald-50 text-emerald-700';
                if (t >= 90) return 'bg-blue-50 text-blue-700';
                if (t >= 82) return 'bg-indigo-50 text-indigo-700';
                if (t >= 75) return 'bg-amber-50 text-amber-700';
                return 'bg-rose-50 text-rose-700';
            },

            onSubmit(e) {
                if (this.incompleteCriteria().length > 0) {
                    e.preventDefault();
                    this.showIncompleteWarning = true;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                } else {
                    this.showIncompleteWarning = false;
                }
            }
        }
    }
</script>

</body>
</html>