{{-- resources/views/supervisor/observations/show.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Observation Details – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $canModify    = $observation->status === 'scheduled';
    $isInternship = $observation->program === 'Internship';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <a href="{{ route('supervisor.observations.index') }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
            Back to Observations
        </a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">
            {{ $isInternship ? 'Final Observation' : 'Field Study Visit' }}
        </h1>
        <p class="text-sm text-slate-400 mt-0.5">
            {{ $isInternship ? 'Graded with the evaluation form after it is completed.' : 'Not graded. A note is optional when you complete the visit.' }}
        </p>
    </div>

    @foreach (['success' => 'emerald', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">
                {{ session($key) }}
            </div>
        @endif
    @endforeach

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Main --}}
        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">

            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-widest text-slate-400">Status</span>
                @if ($observation->status === 'completed')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-xs font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>{{ $observation->status_label }}</span>
                @elseif ($observation->status === 'cancelled')
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 text-slate-500 text-xs font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>{{ $observation->status_label }}</span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>{{ $observation->status_label }}</span>
                @endif
            </div>

            <div class="px-6 py-6 space-y-6">

                {{-- Student --}}
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-2">Student</p>
                    <div class="flex items-center gap-3">
                        <div class="w-11 h-11 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-sm font-bold flex-shrink-0">
                            {{ strtoupper(substr($observation->student->full_name, 0, 1)) }}
                        </div>
                        <div class="leading-tight">
                            <p class="font-semibold text-slate-800">{{ $observation->student->full_name }}</p>
                            <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $observation->student->student_number }}</span>
                        </div>
                    </div>
                </div>

                <div class="border-t border-slate-100"></div>

                {{-- Placement --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Type</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $isInternship ? 'Internship · Final' : 'Field Study · Visit' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Course / Major</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $observation->student->program ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Block</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $observation->block ? 'Block ' . $observation->block : '—' }}</p>
                    </div>
                </div>

                <div class="border-t border-slate-100"></div>

                {{-- Date / Time / Venue --}}
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Date</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $observation->observation_date->format('M d, Y') }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Time</p>
                        <p class="text-sm font-semibold text-slate-800">
                            {{ $observation->observation_time ? \Carbon\Carbon::parse($observation->observation_time)->format('h:i A') : '—' }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Venue (Cooperating School)</p>
                        <p class="text-sm font-semibold text-slate-800">{{ $observation->venue }}</p>
                    </div>
                </div>

                <div class="border-t border-slate-100"></div>

                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Remarks</p>
                    <p class="text-sm text-slate-600 leading-relaxed">{{ $observation->remarks ?? 'No remarks added.' }}</p>
                </div>

                @if ($observation->status === 'completed' && ! $isInternship)
                    <div class="border-t border-slate-100"></div>
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Visit Note</p>
                        <p class="text-sm text-slate-600 leading-relaxed whitespace-pre-line">{{ $observation->note ?: 'No note added.' }}</p>
                    </div>
                @endif

            </div>
        </div>

        {{-- Side --}}
        <div class="space-y-6">

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
                <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-4">Record Info</p>
                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-slate-400">Supervisor</span>
                        <span class="font-semibold text-slate-700 text-right">{{ $observation->supervisor?->full_name ?? 'You' }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Scheduled On</span>
                        <span class="font-semibold text-slate-700">{{ $observation->created_at->format('M d, Y') }}</span>
                    </div>
                    @if ($observation->completed_at)
                        <div class="flex items-center justify-between">
                            <span class="text-slate-400">Completed On</span>
                            <span class="font-semibold text-slate-700">{{ $observation->completed_at->format('M d, Y') }}</span>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Internship: link to the evaluation once completed --}}
            @if ($isInternship && $observation->status === 'completed')
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 space-y-3">
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1">Evaluation</p>

                    @if ($observation->evaluation)
                        <a href="{{ route('supervisor.evaluations.show', $observation->evaluation->id) }}"
                           class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 text-sm font-semibold transition-all duration-150">
                            View Evaluation
                        </a>
                    @else
                        <a href="{{ route('supervisor.evaluations.create', ['observationSchedule' => $observation->id, 'student' => $observation->student_id]) }}"
                           class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200">
                            Start Evaluation
                        </a>
                    @endif
                </div>
            @endif

            @if ($canModify)
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 space-y-3">
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-1">Actions</p>

                    <a href="{{ route('supervisor.observations.edit', $observation) }}"
                       class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200/60 hover:bg-indigo-600 hover:text-white hover:border-indigo-600 text-sm font-semibold transition-all duration-150">
                        Edit Observation
                    </a>

                    <form action="{{ route('supervisor.observations.complete', $observation) }}" method="POST"
                          onsubmit="return confirm('Mark this observation as completed?');" class="space-y-2">
                        @csrf
                        @method('PATCH')

                        @unless ($isInternship)
                            <label for="note" class="block text-[11px] font-bold uppercase tracking-widest text-slate-400">
                                Visit note <span class="normal-case font-medium">(optional)</span>
                            </label>
                            <textarea name="note" id="note" rows="3" maxlength="2000"
                                      placeholder="What did you observe during the visit?"
                                      class="w-full px-3 py-2 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 placeholder-slate-400 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400 resize-none"></textarea>
                        @endunless

                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200/60 hover:bg-emerald-600 hover:text-white hover:border-emerald-600 text-sm font-semibold transition-all duration-150">
                            Mark as Completed
                        </button>
                    </form>

                    <form action="{{ route('supervisor.observations.cancel', $observation) }}" method="POST"
                          onsubmit="return confirm('Cancel this observation?');">
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-rose-50 text-rose-600 border border-rose-200/60 hover:bg-rose-600 hover:text-white hover:border-rose-600 text-sm font-semibold transition-all duration-150">
                            Cancel Observation
                        </button>
                    </form>
                </div>
            @endif

        </div>
    </div>
</main>

</body>
</html>