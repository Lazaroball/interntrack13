{{-- resources/views/supervisor/dtr-dates/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DTR Dates – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Daily Time Record Dates</h1>
        <p class="text-sm text-slate-400 mt-0.5 max-w-3xl">Choose the date the Daily Time Record (DTR) opens for each school's Cooperating Teacher, for Field Study and Internship. Before that date the teacher cannot sign or submit it.</p>
    </div>

    <x-flash />

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @forelse ($schools as $s)
            @php $school = $s['school']; @endphp
            <div class="px-6 py-4 border-b border-slate-50 last:border-0">
                <p class="text-sm font-bold text-slate-800">{{ $school->school_name }} <span class="ml-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">{{ $school->school_type ?: '—' }}</span></p>

                <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach (\App\Services\DtrReport::STAGES as $stage)
                        @continue(! isset($s['stages'][$stage]))
                        @php
                            $schedule = $schedules[$school->id][$stage] ?? null;
                            $isLocked = in_array($stage, $locked[$school->id] ?? [], true);
                        @endphp
                        <form method="POST" action="{{ route('supervisor.dtr-dates.save') }}" class="rounded-xl border border-slate-200 p-4 space-y-2">
                            @csrf @method('PUT')
                            <input type="hidden" name="partner_school_id" value="{{ $school->id }}">
                            <input type="hidden" name="stage" value="{{ $stage }}">
                            <p class="text-xs font-bold uppercase tracking-widest text-slate-400">{{ $stage }} · {{ $s['stages'][$stage] }} student(s)</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <input type="date" name="opens_on" required min="{{ $today }}" value="{{ $schedule?->opens_on?->toDateString() }}" @disabled($isLocked)
                                       class="px-3 py-2 rounded-lg border border-slate-200 text-sm disabled:bg-slate-50 disabled:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-300">
                                @if ($isLocked)
                                    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">Date locked</span>
                                @else
                                    <button class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">{{ $schedule ? 'Change date' : 'Set date' }}</button>
                                @endif
                            </div>
                            @if ($schedule)
                                <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $schedule->isOpen() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                                    {{ $schedule->isOpen() ? 'Open since ' : 'Opens ' }}{{ $schedule->opens_on->format('M d, Y') }}
                                </span>
                            @else
                                <p class="text-xs text-slate-400">No date yet. The Cooperating Teacher cannot submit.</p>
                            @endif
                            @error('opens_on')<p class="text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                        </form>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="p-6 text-sm text-slate-400 italic">You have no students deployed at a school yet.</p>
        @endforelse
    </div>
</main>
</body>
</html>
