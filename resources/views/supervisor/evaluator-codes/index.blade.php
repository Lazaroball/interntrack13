{{-- resources/views/supervisor/evaluator-codes/index.blade.php --}}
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
      x-data="{
          students: {{ \Illuminate\Support\Js::from($students) }},
          school: '', group: '', selected: [], copied: false,
          get schools() { return [...new Map(this.students.map(s => [String(s.school_id), s.school])).entries()]; },
          get groups()  { return [...new Set(this.students.filter(s => !this.school || String(s.school_id) === this.school).map(s => s.program + '|' + s.block))].sort(); },
          get list()    { return this.students.filter(s => (!this.school || String(s.school_id) === this.school) && (!this.group || (s.program + '|' + s.block) === this.group)); },
          get pickable(){ return this.list.filter(s => s.scheduled && !s.locked); },
          pickAll()     { this.selected = this.pickable.map(s => String(s.id)); },
          label(g)      { const [p, b] = g.split('|'); return p + ' · ' + (b ? 'Block ' + b : 'No block'); },
          async copy(t) { try { await navigator.clipboard.writeText(t); this.copied = true; setTimeout(() => this.copied = false, 2000); } catch (e) { window.prompt('Copy this code:', t); } },
          init() { this.$watch('school', () => { this.group = ''; this.selected = []; }); this.$watch('group', () => this.selected = []); }
      }">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Evaluator Codes</h1>
        <p class="text-sm text-slate-400 mt-0.5">One code covers one program and block. Pick the students it may grade. Many evaluators can use the same code. Each enters grades with a live photo.</p>
    </div>

    <x-flash />

    @if (session('error'))<div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm font-semibold">{{ session('error') }}</div>@endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    @if ($newCode)
        <div class="rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-6">
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-emerald-700 mb-1">New code · shown only once</p>
            <p class="text-sm text-emerald-800 mb-2">
                {{ $newCode['max_evaluators'] }} evaluator{{ (int) $newCode['max_evaluators'] === 1 ? '' : 's' }}
                · {{ $newCode['students'] }} student{{ $newCode['students'] === 1 ? '' : 's' }}
            </p>
            <div class="flex flex-wrap items-center gap-3">
                <code class="text-3xl font-extrabold tracking-[0.15em] text-emerald-900 bg-white px-5 py-3 rounded-xl border border-emerald-200 select-all">{{ $newCode['code'] }}</code>
                <button type="button" @click="copy('{{ $newCode['code'] }}')" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold">
                    <span x-show="! copied">Copy code</span><span x-show="copied" x-cloak>Copied!</span>
                </button>
            </div>
            <p class="text-xs text-emerald-800 mt-3">Valid until <span class="font-semibold">{{ $newCode['expires_at'] }}</span>. It opens on each student's final observation date. Link: <span class="font-semibold break-all">{{ route('evaluator.login') }}</span></p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">

        {{-- Generate --}}
        <form method="POST" action="{{ route('supervisor.evaluator-codes.store') }}"
              class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4 h-fit">
            @csrf
            <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide">Generate a code</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">School</label>
                    <select x-model="school" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
                        <option value="">All schools</option>
                        <template x-for="[id, name] in schools" :key="id"><option :value="id" x-text="name"></option></template>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Program · Block</label>
                    <select x-model="group" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
                        <option value="">Select…</option>
                        <template x-for="g in groups" :key="g"><option :value="g" x-text="label(g)"></option></template>
                    </select>
                </div>
            </div>

            <div x-show="group" x-cloak class="rounded-xl border border-slate-100 bg-slate-50">
                <div class="flex items-center justify-between px-4 py-2.5 border-b border-slate-100">
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Students <span class="normal-case font-semibold text-slate-500" x-text="'(' + selected.length + ' picked)'"></span></p>
                    <div class="flex gap-2">
                        <button type="button" @click="pickAll()" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60">Select all</button>
                        <button type="button" @click="selected = []" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-white text-slate-600 border border-slate-200">Clear</button>
                    </div>
                </div>
                <div class="p-3 space-y-2 max-h-80 overflow-auto">
                    <template x-for="s in list" :key="s.id">
                        <label class="flex items-center gap-3 px-3 py-2 rounded-xl border bg-white" :class="(!s.scheduled || s.locked) ? 'opacity-60' : 'border-slate-200 cursor-pointer'">
                            <input type="checkbox" name="student_ids[]" :value="s.id" x-model="selected" :disabled="!s.scheduled || s.locked" class="w-4 h-4 rounded border-slate-300 text-blue-600">
                            <div class="leading-tight flex-1 min-w-0">
                                <p class="text-sm font-semibold text-slate-800" x-text="s.name"></p>
                                <p class="text-xs text-slate-400 truncate"><span class="font-mono" x-text="s.student_number"></span> · <span x-text="s.school"></span></p>
                            </div>
                            <span class="text-[10px] font-semibold whitespace-nowrap" :class="s.locked ? 'text-slate-500' : (s.scheduled ? 'text-emerald-600' : 'text-amber-600')"
                                  x-text="s.locked ? 'Confirmed' : (s.scheduled ? s.date : 'Not scheduled')"></span>
                        </label>
                    </template>
                    <p x-show="list.length === 0" class="text-sm text-slate-400">No students here.</p>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">How many evaluators?</label>
                <input type="text" name="max_evaluators" inputmode="numeric" pattern="[0-9]*" maxlength="2" required
                       value="{{ old('max_evaluators', 10) }}"
                       oninput="this.value = this.value.replace(/\D/g, '').slice(0, 2)"
                       class="w-24 px-3 py-2 rounded-lg border border-slate-200 text-sm text-center font-semibold">
            </div>

            <button type="submit" :disabled="selected.length === 0" class="w-full px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">Generate Code</button>
            <p class="text-[11px] text-slate-400">Only students with a scheduled final observation can be picked. The code works on and after that date, and each evaluator can edit their grade until you confirm the evaluation.</p>
        </form>

        {{-- Codes --}}
        <div class="lg:col-span-3 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100"><h2 class="text-sm font-bold text-slate-800">Codes ({{ $codes->count() }})</h2></div>
            @forelse ($codes as $c)
                @php $st = $c->status; @endphp
                <div class="px-6 py-4 border-b border-slate-50 last:border-0 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm text-slate-800"><span class="font-mono font-semibold">•••••-••{{ $c->code_hint }}</span>
                            <span class="text-slate-500">· {{ $c->profiles->count() }} / {{ $c->max_evaluators }} evaluators</span></p>
                        <div class="flex items-center gap-3">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $st === 'active' ? 'bg-emerald-50 text-emerald-700' : ($st === 'revoked' ? 'bg-slate-100 text-slate-500' : 'bg-amber-50 text-amber-700') }}">{{ ucfirst($st) }}</span>
                            @if ($st === 'active')
                                <form method="POST" action="{{ route('supervisor.evaluator-codes.revoke', $c->id) }}" onsubmit="return confirm('Revoke this code?');">
                                    @csrf @method('PATCH')<button class="text-xs font-bold text-rose-600 hover:underline">Revoke</button></form>
                            @endif
                        </div>
                    </div>

                    <p class="text-xs text-slate-500">
                        {{ $c->program }}{{ $c->block !== null && $c->block !== '' ? ' · Block ' . $c->block : '' }}
                        · {{ $c->results->count() }} grade{{ $c->results->count() === 1 ? '' : 's' }} submitted for {{ $c->students->count() }} student{{ $c->students->count() === 1 ? '' : 's' }}
                        · expires {{ $c->expires_at->format('M d, h:i A') }}
                    </p>
                    <p class="text-[11px] text-slate-400">{{ $c->students->pluck('last_name')->take(8)->implode(', ') }}{{ $c->students->count() > 8 ? '…' : '' }}</p>

                    @if ($c->profiles->isNotEmpty())
                        <p class="text-[11px] text-slate-500">
                            Joined: {{ $c->profiles->map(fn ($p) => $p->name . ($p->role ? ' (' . $p->role . ')' : ''))->take(10)->implode(', ') }}{{ $c->profiles->count() > 10 ? '…' : '' }}
                        </p>
                    @endif

                    @if ($st === 'active')
                        <form method="POST" action="{{ route('supervisor.evaluator-codes.capacity', $c->id) }}" class="flex items-center gap-2 pt-1">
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
                <p class="p-6 text-sm text-slate-400 italic">No codes yet.</p>
            @endforelse
        </div>
    </div>
</main>
</body>
</html>