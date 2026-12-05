{{-- resources/views/supervisor/observations/edit.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Edit Observation – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    // Shared by visits (Observation page) and the Final Observation (Evaluation page).
    $isFinal      = $isFinal ?? $observation->is_internship;
    $isInternship = $isFinal; // time is required only for the Final Observation
    $formAction   = $formAction ?? route('supervisor.observations.update', $observation);
    $backUrl      = $backUrl ?? route('supervisor.observations.show', $observation);
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $isFinal ? 'Reschedule Final Observation' : 'Edit Visit' }}</h1>
            <p class="text-sm text-slate-400 mt-0.5">Change the date, time or remarks</p>
        </div>

        <a href="{{ $backUrl }}"
           class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150">
            Back
        </a>
    </div>

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            <p class="font-semibold mb-1">Please fix the following:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 max-w-2xl">

        @if (! empty($note))
            <p class="mb-4 px-4 py-3 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-700 text-xs">{{ $note }}</p>
        @endif

        <form method="POST" action="{{ $formAction }}" class="space-y-5">
            @csrf
            @method('PUT')

            {{-- Fixed info --}}
            <div class="rounded-xl border border-slate-100 bg-slate-50 p-4">
                <p class="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-3">Cannot be changed</p>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                    <div class="sm:col-span-2">
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</dt>
                        <dd class="font-semibold text-slate-800">
                            {{ $observation->student->full_name }} — {{ $observation->student->student_number }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Type</dt>
                        <dd class="font-semibold text-slate-800">
                            {{ $observation->type_label }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Venue (Cooperating School)</dt>
                        <dd class="font-semibold text-slate-800">{{ $observation->venue }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Course / Major</dt>
                        <dd class="font-semibold text-slate-800">{{ $observation->student->program ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Block</dt>
                        <dd class="font-semibold text-slate-800">{{ $observation->block ? 'Block ' . $observation->block : '—' }}</dd>
                    </div>
                </dl>
            </div>

            {{-- Date / Time --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="observation_date" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Date</label>
                    <input type="date" name="observation_date" id="observation_date"
                           value="{{ old('observation_date', $observation->observation_date->format('Y-m-d')) }}" required
                           class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
                </div>

                <div>
                    <label for="observation_time" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                        Time
                        @unless ($isInternship)
                            <span class="normal-case font-medium text-slate-400">(optional)</span>
                        @endunless
                    </label>
                    <input type="time" name="observation_time" id="observation_time"
                           value="{{ old('observation_time', $observation->observation_time ? \Carbon\Carbon::parse($observation->observation_time)->format('H:i') : '') }}"
                           @if ($isInternship) required @endif
                           class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
                </div>
            </div>

            {{-- Remarks --}}
            <div>
                <label for="remarks" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                    Remarks <span class="normal-case font-medium text-slate-400">(optional)</span>
                </label>
                <textarea name="remarks" id="remarks" rows="4" maxlength="2000"
                          placeholder="Any notes…"
                          class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 placeholder-slate-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 resize-none">{{ old('remarks', $observation->remarks) }}</textarea>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1">
                    {{ $isFinal ? 'Save New Schedule' : 'Update Visit' }}
                </button>

                <a href="{{ $backUrl }}"
                   class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</main>

</body>
</html>