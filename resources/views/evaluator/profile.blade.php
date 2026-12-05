<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Your Details – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex items-center justify-center px-4 py-10">
<div class="w-full max-w-md space-y-5">
    <div class="text-center">
        <img src="{{ asset('images/CTE.jpg') }}" alt="CTE logo" class="w-14 h-14 rounded-xl object-cover mx-auto mb-3">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Final Teaching Demonstration</p>
        <h1 class="text-2xl font-extrabold text-slate-800">Your details</h1>
        <p class="text-sm text-slate-400 mt-1">The code is accepted. Enter your details once. They are used for every student you grade.</p>
    </div>

    @if (session('info'))
        <div class="px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-sm">{{ session('info') }}</div>
    @endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    @php $in = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 text-sm outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400'; @endphp
    <form method="POST" action="{{ route('evaluator.profile.save') }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
        @csrf
        @php
            $type = old('evaluator_type', $profile?->evaluator_type);
            $opt  = 'flex items-start gap-3 px-4 py-3 rounded-xl border-2 cursor-pointer has-[:checked]:border-blue-500 has-[:checked]:bg-blue-50/50 border-slate-200';
        @endphp
        <div>
            <p class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">I am a</p>
            <div class="space-y-2">
                <label class="{{ $opt }}">
                    <input type="radio" name="evaluator_type" value="university" required @checked($type === 'university') class="mt-1 text-blue-600">
                    <span><span class="block text-sm font-bold text-slate-800">University evaluator</span>
                          <span class="block text-xs text-slate-500">From the university (College of Teacher Education)</span></span>
                </label>
                <label class="{{ $opt }}">
                    <input type="radio" name="evaluator_type" value="school" required @checked($type === 'school') class="mt-1 text-blue-600">
                    <span><span class="block text-sm font-bold text-slate-800">Cooperating school evaluator</span>
                          <span class="block text-xs text-slate-500">From the partner school (teacher, principal, ...)</span></span>
                </label>
            </div>
            @if ($code->max_university_evaluators !== null)
                <p class="text-[11px] text-slate-400 mt-2">
                    This session allows {{ $code->max_university_evaluators }} University and {{ $code->max_school_evaluators }} Cooperating school {{ $code->max_school_evaluators === 1 ? 'evaluator' : 'evaluators' }}.
                </p>
            @endif
        </div>
        <div><label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Full name</label>
            <input type="text" name="evaluator_name" required maxlength="150" autofocus value="{{ old('evaluator_name', $profile?->name) }}" class="{{ $in }}"></div>
        <div><label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Position</label>
            <input type="text" name="evaluator_role" required maxlength="100" placeholder="e.g. Cooperating Teacher, Principal" value="{{ old('evaluator_role', $profile?->role) }}" class="{{ $in }}"></div>
        <div><label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">School</label>
            <input type="text" name="evaluator_school" required maxlength="255" value="{{ old('evaluator_school', $profile?->school) }}" class="{{ $in }}"></div>
        <button class="w-full px-5 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold">Continue</button>
    </form>

    <form method="POST" action="{{ route('evaluator.logout') }}" class="text-center">@csrf
        <button class="text-xs font-semibold text-slate-400 hover:text-slate-700">Use a different code</button>
    </form>
</div>
</body>
</html>