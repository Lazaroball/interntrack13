{{-- resources/views/program-head/grading-system/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Grading System – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>

@php
    $pct     = fn ($f) => \App\Models\GradingWeight::pct((float) $f);
    $input   = 'w-20 px-2 py-1.5 rounded-lg border-2 border-slate-200 text-sm text-center font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $editing = old('_year', session('editing'));
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('program-head.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Program Head</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Grading System</h1>
        <p class="text-sm text-slate-400 mt-0.5 max-w-3xl">
            How each final grade is computed, per batch (school year). You can change the percentages of a
            <span class="font-semibold text-slate-500">new batch</span> only, before any student is deployed in it,
            so the grades of students already in progress never change.
        </p>
    </div>

    @foreach (['success' => 'emerald', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">{{ session($key) }}</div>
        @endif
    @endforeach

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
        </div>
    @endif

    <div class="space-y-4">
        @foreach ($batches as $b)
            @php
                $w     = $b['weights'];
                $year  = $b['school_year'];
                $isOld = $editing === $year;
            @endphp

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
                 x-data="{
                    edit: {{ $isOld ? 'true' : 'false' }},
                    fs2a: {{ $isOld ? (float) old('fs2_activities') : $pct($w['field_study_2']['activities']) }},
                    ia:   {{ $isOld ? (float) old('internship_activities') : $pct($w['internship']['activities']) }},
                 }">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-6 py-4 bg-slate-50 border-b border-slate-100">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-800">
                            Batch {{ $year }}
                            @if ($b['is_current'])
                                <span class="ml-1 px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[10px] font-bold align-middle">CURRENT</span>
                            @endif
                        </h2>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ $b['source'] }}
                            · {{ $b['students'] }} {{ \Illuminate\Support\Str::plural('student', $b['students']) }}
                            @if ($b['own']?->updatedBy) · last changed by {{ $b['own']->updatedBy->name }} {{ $b['own']->updated_at->diffForHumans() }} @endif
                        </p>
                    </div>

                    @if ($b['locked'])
                        <span class="self-start sm:self-auto px-3 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-bold">Locked · students in progress</span>
                    @else
                        <div class="flex items-center gap-2" x-show="! edit">
                            <button type="button" @click="edit = true"
                                    class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700">Change percentages</button>
                            @if ($b['own'])
                                <form method="POST" action="{{ route('program-head.grading-system.destroy', $year) }}"
                                      onsubmit="return confirm('Use the earlier percentages again for {{ $year }}?')">
                                    @csrf @method('DELETE')
                                    <button class="px-3 py-2 rounded-xl text-xs font-semibold text-slate-500 border border-slate-200 hover:bg-slate-100">Reset</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>

                {{-- Read-only view --}}
                <div x-show="! edit" class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-slate-100">
                    <div class="px-6 py-4">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Field Study 1</p>
                        <p class="text-sm text-slate-700 mt-1"><b>100%</b> Activities</p>
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Field Study 2</p>
                        <p class="text-sm text-slate-700 mt-1"><b>{{ $pct($w['field_study_2']['activities']) }}%</b> Activities</p>
                        <p class="text-sm text-slate-700"><b>{{ $pct($w['field_study_2']['school']) }}%</b> Cooperating Teacher grade</p>
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Internship</p>
                        <p class="text-sm text-slate-700 mt-1"><b>{{ $pct($w['internship']['activities']) }}%</b> Activities</p>
                        <p class="text-sm text-slate-700"><b>{{ $pct($w['internship']['evaluators']) }}%</b> Evaluation (supervisor + evaluators)</p>
                    </div>
                </div>

                {{-- Edit form (new batches only) --}}
                @unless ($b['locked'])
                    <form x-show="edit" x-cloak method="POST" action="{{ route('program-head.grading-system.update', $year) }}" class="px-6 py-5 space-y-5">
                        @csrf @method('PUT')
                        <input type="hidden" name="_year" value="{{ $year }}">

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-2">Field Study 1</p>
                                <p class="text-sm text-slate-600">Activities <b>100%</b></p>
                                <p class="text-[11px] text-slate-400 mt-1">Field Study 1 is graded on activities only.</p>
                            </div>

                            <div class="space-y-2">
                                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Field Study 2</p>
                                <label class="flex items-center justify-between gap-3 text-sm text-slate-600">Activities
                                    <span class="flex items-center gap-1"><input type="number" name="fs2_activities" x-model.number="fs2a" min="0" max="100" step="0.5" class="{{ $input }}">%</span>
                                </label>
                                <label class="flex items-center justify-between gap-3 text-sm text-slate-600">Cooperating Teacher grade
                                    <span class="flex items-center gap-1"><input type="number" name="fs2_school" :value="Math.round((100 - fs2a) * 100) / 100" readonly class="{{ $input }} bg-slate-50">%</span>
                                </label>
                                <p class="text-[11px] text-slate-400">The second number fills in so the total is 100%.</p>
                            </div>

                            <div class="space-y-2">
                                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Internship</p>
                                <label class="flex items-center justify-between gap-3 text-sm text-slate-600">Activities
                                    <span class="flex items-center gap-1"><input type="number" name="internship_activities" x-model.number="ia" min="0" max="100" step="0.5" class="{{ $input }}">%</span>
                                </label>
                                <label class="flex items-center justify-between gap-3 text-sm text-slate-600">Evaluation
                                    <span class="flex items-center gap-1"><input type="number" name="internship_evaluation" :value="Math.round((100 - ia) * 100) / 100" readonly class="{{ $input }} bg-slate-50">%</span>
                                </label>
                                <p class="text-[11px] text-slate-400">Evaluation = average of the supervisor and every evaluator.</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <button type="submit" class="px-5 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700"
                                    onclick="return confirm('Save these percentages for the {{ $year }} batch?')">Save for {{ $year }}</button>
                            <button type="button" @click="edit = false" class="px-5 py-2.5 rounded-xl text-sm font-semibold text-slate-500 border-2 border-slate-200 hover:bg-slate-100">Cancel</button>
                        </div>
                    </form>
                @endunless
            </div>
        @endforeach
    </div>

    <p class="text-xs text-slate-400">
        A batch without its own percentages uses the newest earlier batch's percentages, or the default.
        The Field Study total stays (Field Study 1 + Field Study 2) ÷ 2.
    </p>
</main>

</body>
</html>
