{{-- resources/views/supervisor/evaluations/edit.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Edit Evaluation – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $initialScores = old('scores', $evaluation->scoreMap());
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8"
      x-data="evaluationForm(@js($form->toScoringLayout()), @js((object) $initialScores))">

    <div class="mb-4">
        <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
            Back to Evaluation
        </a>
    </div>

    <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor · Editing Evaluation</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Final Teaching Demonstration</h1>
            <p class="text-sm text-slate-400 mt-0.5">{{ $form->name }}</p>
        </div>
        <span class="inline-flex items-center gap-1.5 self-start px-3 py-1.5 rounded-full bg-amber-50 text-amber-700 text-xs font-bold border border-amber-100">
            Draft · not confirmed yet
        </span>
    </div>

    <div x-show="showIncompleteWarning" x-cloak
         class="mb-6 flex items-start gap-2.5 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
        <p><span class="font-semibold">Incomplete form.</span> Please score every question (all {{ $form->allCriteria()->count() }}) before saving.</p>
    </div>

    @if ($errors->any())
        <div class="mb-6 flex items-start gap-2.5 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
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

    <form method="POST" action="{{ route('supervisor.evaluations.update', $evaluation->id) }}" @submit="onSubmit">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <div class="lg:col-span-2 space-y-6">

                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide mb-4">Evaluation Details</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Date of Evaluation</label>
                            <input type="date" name="evaluation_date"
                                   value="{{ old('evaluation_date', optional($evaluation->evaluation_date)->format('Y-m-d')) }}" required
                                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-blue-400">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Student Teacher</label>
                            <input type="text"
                                   value="{{ $evaluation->student->full_name ?? '—' }} ({{ $evaluation->student->student_number ?? '—' }})" disabled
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
                            <input type="text" value="{{ $evaluation->block ? 'Block ' . $evaluation->block : '—' }}" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Observation</label>
                            <input type="text"
                                   value="{{ $evaluation->observationSchedule?->observation_date?->format('M d, Y') ?? '—' }}{{ $evaluation->observationSchedule?->observation_time ? ' · ' . \Carbon\Carbon::parse($evaluation->observationSchedule->observation_time)->format('h:i A') : '' }}"
                                   disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Name of Evaluator</label>
                            <input type="text" value="{{ $supervisor->full_name }}" disabled
                                   class="w-full px-3 py-2 rounded-lg border border-slate-100 bg-slate-50 text-sm text-slate-500">
                        </div>
                    </div>

                    <p class="mt-3 text-[11px] text-slate-400">
                        Student, school and observation cannot be changed on an existing evaluation.
                    </p>
                </div>

                <div class="flex items-start gap-2.5 px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-sm">
                    <p><span class="font-semibold">Direction:</span> Kindly rate the student teacher using the given points in each area for the maximum score.</p>
                </div>

                @include('supervisor.evaluations.partials.form-areas', ['form' => $form])

                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <label class="block text-sm font-bold text-slate-700 uppercase tracking-wide mb-3">
                        Comments / Suggestions / Recommendations
                    </label>
                    <textarea name="comments" rows="5"
                              placeholder="Write your comments, suggestions, or recommendations here..."
                              class="w-full px-3 py-2.5 rounded-lg border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-blue-400">{{ old('comments', $evaluation->comments) }}</textarea>
                </div>
            </div>

            <div class="lg:col-span-1">
                <div class="sticky top-24 space-y-6">

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-sm font-bold text-slate-800">Supervisor Total Score</h3>
                        </div>
                        <div class="p-6">
                            <div class="flex items-center justify-between">
                                <span class="text-xs text-slate-400">Currently saved</span>
                                <span class="text-xl font-extrabold text-blue-600">
                                    {{ $evaluation->supervisor_total_score ?? '—' }} / 100
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-2">
                                Calculated automatically on save. The final grade is computed when you confirm.
                            </p>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-sm font-bold text-slate-800">Live Preview</h3>
                        </div>
                        <div class="p-6 space-y-3">
                            @include('supervisor.evaluations.partials.form-summary', ['form' => $form])

                            <div class="pt-3 mt-1 border-t border-slate-100 flex items-center justify-between">
                                <span class="text-sm font-bold text-slate-700">Preview Total</span>
                                <span class="text-lg font-extrabold text-indigo-600" x-text="grandTotal() + ' / 100'"></span>
                            </div>

                            @if ($form->isScaled())
                                <p class="text-[11px] text-slate-400">This form has {{ $form->totalPoints() + 0 }} points, so the total is scaled to 100.</p>
                            @endif

                            <div class="flex items-center justify-between pt-1">
                                <span class="text-xs text-slate-400">Descriptive Equivalent</span>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                                      :class="descriptiveClass()" x-text="descriptiveEquivalent()"></span>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition-colors shadow shadow-indigo-200">
                            Update Evaluation
                        </button>
                        <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
                           class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-500 border border-slate-200 hover:bg-slate-50 transition-colors">
                            Back to Evaluation
                        </a>
                        <p class="text-[11px] text-slate-400 text-center pt-1">
                            All {{ $form->allCriteria()->count() }} questions are required. Scores are validated against each area's maximum.
                        </p>
                    </div>

                </div>
            </div>
        </div>
    </form>
</main>

@include('supervisor.evaluations.partials.form-script')

</body>
</html>