{{-- resources/views/evaluator/form.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Students – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
<header class="bg-white border-b border-slate-100 shadow-sm">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <img src="{{ asset('images/CTE.jpg') }}" alt="CTE logo" class="w-9 h-9 rounded-lg object-cover">
            <div class="leading-tight"><span class="text-base font-extrabold text-slate-800">InternTrack</span>
                <span class="block text-[10px] font-semibold text-blue-500 tracking-widest uppercase -mt-0.5">Evaluator</span></div>
        </div>
        <form method="POST" action="{{ route('evaluator.logout') }}">@csrf
            <button class="text-xs font-semibold text-slate-500 hover:text-slate-800 px-3 py-1.5 rounded-lg hover:bg-slate-100">Leave</button></form>
    </div>
</header>

<main class="max-w-3xl mx-auto px-4 sm:px-6 py-8 space-y-6">
    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Final Teaching Demonstration</p>
        <h1 class="text-2xl font-extrabold text-slate-800">Students to grade</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $profile->name }} · {{ $profile->type_label }} · {{ $profile->role }} · {{ $profile->school }}
            · <a href="{{ route('evaluator.profile') }}" class="text-blue-600 hover:underline">edit details</a></p>
        <p class="text-xs text-slate-400 mt-1">Grade every student below. A check mark means you are done with that student.</p>
    </div>

    @if (session('success'))<div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm font-semibold">{{ session('error') }}</div>@endif

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden divide-y divide-slate-50">
        @forelse ($rows as $r)
            @php $s = $r['student']; $res = $r['result']; @endphp
            <div class="px-6 py-4 flex items-center justify-between gap-3">
                <div class="leading-tight">
                    <p class="text-sm font-semibold text-slate-800">{{ $s->full_name }}</p>
                    <p class="text-xs text-slate-400"><span class="font-mono">{{ $s->student_number }}</span> · {{ $s->program }}{{ $s->block ? ' · Block ' . $s->block : '' }}
                        @if ($r['deployment']?->partnerSchool) · {{ $r['deployment']->partnerSchool->school_name }}@endif</p>
                </div>
                <div class="flex items-center gap-3">
                    @if ($res)<span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">✓ Grade {{ number_format((float) $res->final_grade, 2) }}</span>@endif
                    @if ($r['locked'])
                        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">Locked</span>
                    @else
                        <a href="{{ route('evaluator.student', $s) }}" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">{{ $res ? 'Edit grade' : 'Enter grade' }}</a>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-6 text-sm text-slate-400 italic">No student is open for grading yet.</p>
        @endforelse
    </div>
</main>
</body>
</html>