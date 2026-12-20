{{-- resources/views/coordinator/field-study-forms/show.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Review Grading Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $confirmed = (bool) $form->confirmed_at;
    $returned  = ! $confirmed && $form->returned_at !== null;
    $field = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar ?? 'coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6" x-data="{ returning: {{ $errors->has('reason') ? 'true' : 'false' }} }">

    <div>
        <a href="{{ route(($rp ?? 'coordinator.field-study-forms') . '.index') }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to Field Study Forms</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">{{ $roleLabel ?? 'Coordinator' }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Review Grading Form</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $student->full_name }} · {{ $student->student_number }}{{ $student->block ? ' · Block ' . $student->block : '' }}</p>
    </div>

    <x-flash />

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        @php $digital = $form->ctEvaluation()->with('version.criteria', 'scores')->first(); @endphp
        @if ($digital)
            <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Signed evaluation form</h2>
                @include('partials.ct-evaluation-sheet', ['evaluation' => $digital])
            </div>
        @endif
        @if ($form->form_photo_path)
    {{-- Photo --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Photo of the signed form</h2>
                <a href="{{ route(($rp ?? 'coordinator.field-study-forms') . '.photo', $student) }}" target="_blank">
                    <img src="{{ route(($rp ?? 'coordinator.field-study-forms') . '.photo', $student) }}" alt="Signed grading form"
                         class="w-full rounded-xl border border-slate-200">
                </a>
            </div>
        @endif

        {{-- Encoded grade + actions --}}
        <div class="space-y-6">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Encoded by the Cooperating Teacher</h2>
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Total Points</p>
                    <p class="text-4xl font-extrabold text-slate-800">{{ number_format((float) $form->school_grade, 2) }}</p>
                </div>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Teacher</dt><dd class="font-semibold text-slate-800">{{ $form->cooperating_teacher_name ?: '—' }}</dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">School</dt><dd class="font-semibold text-slate-800">{{ $form->cooperating_school ?: '—' }}</dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Principal</dt><dd class="font-semibold text-slate-800">{{ $form->principal_name ?: '—' }}</dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Submitted</dt><dd class="font-semibold text-slate-800">{{ $form->submitted_at->format('M d, Y · h:i A') }}</dd></div>
                </dl>
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Comment / Feedback</p>
                    <p class="text-sm text-slate-700 whitespace-pre-line">{{ $form->remarks ?: 'No comment.' }}</p>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Decision</h2>

                @if ($confirmed)
                    <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
                        Confirmed{{ $form->confirmer_name ? ' by ' . $form->confirmer_name : '' }}
                        on {{ $form->confirmed_at->format('M d, Y · h:i A') }}. 
                    </div>
                @elseif ($returned)
                    <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm space-y-1">
                        <p class="font-bold">Returned to the Cooperating Teacher{{ $form->returner_name ? ' by ' . $form->returner_name : '' }}
                            on {{ $form->returned_at->format('M d, Y · h:i A') }}.</p>
                        <p>Reason: {{ $form->return_reason }}</p>
                        <p class="text-rose-600">Waiting for the teacher to fix it and resubmit. It comes back to Needs checking when they do.</p>
                    </div>
                @elseif (! ($canReview ?? false))
                    <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                        Waiting for the Supervising Teacher to check it. {{ $viewOnlyNote ?? '' }}
                    </div>
                @else
                    <div x-show="! returning" class="flex flex-wrap gap-3">
                        <form method="POST" action="{{ route(($rp ?? 'coordinator.field-study-forms') . '.confirm', $student) }}"
                              onsubmit="return confirm('Confirm that the grade matches the signed form? The grade becomes final and visible to the student.');">
                            @csrf
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold shadow shadow-emerald-200">
                                Confirm (grade is correct)
                            </button>
                        </form>
                        <button type="button" @click="returning = true"
                                class="px-5 py-2.5 rounded-xl border-2 border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 text-sm font-semibold">
                            Return for changes
                        </button>
                    </div>

                    <form x-show="returning" x-cloak method="POST" action="{{ route(($rp ?? 'coordinator.field-study-forms') . '.return', $student) }}" class="space-y-4"
                          onsubmit="return confirm('Return this form to the Cooperating Teacher? They will be notified and must fix and resubmit it.');">
                        @csrf
                        <div>
                            <label for="reason" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">What needs to be fixed <span class="normal-case font-medium">(the teacher will see this)</span></label>
                            <textarea name="reason" id="reason" rows="4" maxlength="500" required
                                      placeholder="Example: The Total Points on the paper is 88, but 80 was encoded. Please correct it."
                                      class="{{ $field }} resize-none">{{ old('reason') }}</textarea>
                        </div>
                        <div class="flex gap-3">
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold">Return to teacher</button>
                            <button type="button" @click="returning = false" class="px-5 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Cancel</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- History --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100"><h2 class="text-sm font-bold text-slate-800">History (original grade and every change)</h2></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-100">
                        <th class="text-left px-5 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">When</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">What</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">Grade</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">By</th>
                        <th class="text-left px-4 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    @foreach ($history as $h)
                        <tr>
                            <td class="px-5 py-3 text-slate-500 whitespace-nowrap">{{ $h->created_at->format('M d, Y · h:i A') }}</td>
                            <td class="px-4 py-3 text-slate-700">{{ $h->action_label }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-800 whitespace-nowrap">
                                @if ($h->old_grade !== null && $h->new_grade !== null && (float) $h->old_grade !== (float) $h->new_grade)
                                    {{ number_format((float) $h->old_grade, 2) }} → {{ number_format((float) $h->new_grade, 2) }}
                                @elseif ($h->new_grade !== null)
                                    {{ number_format((float) $h->new_grade, 2) }}
                                @elseif ($h->old_grade !== null)
                                    {{ number_format((float) $h->old_grade, 2) }}
                                @else — @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $h->changed_by_name ?: '—' }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $h->reason ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</main>

</body>
</html>