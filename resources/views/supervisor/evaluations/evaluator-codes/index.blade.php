{{-- resources/views/supervisor/evaluations/evaluator-codes/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Evaluator Codes – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6"
      x-data="{ copied: false, async copy(t) { try { await navigator.clipboard.writeText(t); this.copied = true; setTimeout(() => this.copied = false, 2000); } catch (e) { window.prompt('Copy this code:', t); } } }">

    <div>
        <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to Evaluation</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Evaluator Codes & Results</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $evaluation->student?->full_name }} · {{ $evaluation->student?->student_number }}</p>
    </div>

    <x-flash />
    @if (session('error'))<div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm font-semibold">{{ session('error') }}</div>@endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    @if ($newCode)
        <div class="rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-6">
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-emerald-700 mb-1">New code · shown only once</p>
            <p class="text-sm text-emerald-800 mb-2">{{ $newCode['max_evaluators'] }} evaluator{{ (int) $newCode['max_evaluators'] === 1 ? '' : 's' }}</p>
            <div class="flex flex-wrap items-center gap-3">
                <code class="text-3xl font-extrabold tracking-[0.15em] text-emerald-900 bg-white px-5 py-3 rounded-xl border border-emerald-200 select-all">{{ $newCode['code'] }}</code>
                <button type="button" @click="copy('{{ $newCode['code'] }}')" class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white text-sm font-semibold">
                    <span x-show="! copied">Copy code</span><span x-show="copied" x-cloak>Copied!</span></button>
            </div>
            <p class="text-xs text-emerald-800 mt-3">Valid until <span class="font-semibold">{{ $newCode['expires_at'] }}</span>. Link: <span class="font-semibold break-all">{{ route('evaluator.login') }}</span></p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-1 bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-3 h-fit">
            <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide">Code for this student</h2>
            @if ($isLocked)
                <p class="px-4 py-3 rounded-xl bg-slate-100 text-slate-600 text-sm">This evaluation is confirmed. Ask the coordinator to reopen it to allow changes.</p>
            @else
                <form method="POST" action="{{ route('supervisor.evaluations.evaluator-codes.store', $evaluation->id) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 mb-1">How many evaluators?</label>
                        <input type="text" name="max_evaluators" inputmode="numeric" pattern="[0-9]*" maxlength="2" required
                               value="{{ old('max_evaluators', 10) }}"
                               oninput="this.value = this.value.replace(/\D/g, '').slice(0, 2)"
                               class="w-24 px-3 py-2 rounded-lg border border-slate-200 text-sm text-center font-semibold">
                    </div>
                    <button class="w-full px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700">Generate Code</button>
                </form>
            @endif
            <a href="{{ route('supervisor.evaluator-codes.index') }}" class="block text-xs font-bold text-blue-600 hover:underline">Generate one code for a whole block &rarr;</a>
        </div>

        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100"><h2 class="text-sm font-bold text-slate-800">Codes that include this student ({{ $codes->count() }})</h2></div>
                @forelse ($codes as $c)
                    @php $st = $c->status; @endphp
                    <div class="px-6 py-3 border-b border-slate-50 last:border-0 space-y-2 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span><span class="font-mono font-semibold">•••••-••{{ $c->code_hint }}</span>
                                <span class="text-slate-500">· {{ $c->profiles->count() }} / {{ $c->max_evaluators }} evaluators · {{ $c->students->count() }} student{{ $c->students->count() === 1 ? '' : 's' }}</span></span>
                            <span class="flex items-center gap-3">
                                <span class="text-xs font-semibold {{ $st === 'active' ? 'text-emerald-600' : 'text-slate-400' }}">{{ ucfirst($st) }} · {{ $c->expires_at->format('M d, h:i A') }}</span>
                                @if ($st === 'active')
                                    <form method="POST" action="{{ route('supervisor.evaluator-codes.revoke', $c->id) }}" onsubmit="return confirm('Revoke this code?');">@csrf @method('PATCH')
                                        <button class="text-xs font-bold text-rose-600 hover:underline">Revoke</button></form>
                                @endif
                            </span>
                        </div>

                        @if ($st === 'active')
                            <form method="POST" action="{{ route('supervisor.evaluator-codes.capacity', $c->id) }}" class="flex items-center gap-2">
                                @csrf @method('PATCH')
                                <input type="text" name="max_evaluators" inputmode="numeric" pattern="[0-9]*" maxlength="2" required
                                       value="{{ $c->max_evaluators }}"
                                       oninput="this.value = this.value.replace(/\D/g, '').slice(0, 2)"
                                       class="w-16 px-2 py-1 rounded-lg border border-slate-200 text-xs text-center font-semibold">
                                <button class="px-3 py-1 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-100">Update evaluators</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">No code includes this student yet.</p>
                @endforelse
            </div>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-800">Submitted grades ({{ $results->count() }})</h2>
                    <a href="{{ route('supervisor.evaluations.other-evaluator-results.index', $evaluation->id) }}" class="text-xs font-bold text-blue-600 hover:underline">Open with photos</a>
                </div>
                @forelse ($results as $r)
                    <div class="px-6 py-3 border-b border-slate-50 last:border-0 flex items-center justify-between text-sm">
                        <span class="text-slate-700">{{ $r->evaluator_name }} <span class="text-slate-400">· {{ $r->evaluator_role ?: '—' }}</span></span>
                        <span class="font-bold text-slate-800">{{ number_format((float) $r->final_grade, 2) }}</span>
                    </div>
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">No evaluator has submitted a grade for this student yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</main>
</body>
</html>