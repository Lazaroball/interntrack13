{{-- resources/views/supervisor/evaluation-form/edit.blade.php
     Draft editor for the shared Internship evaluation form. --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Edit Evaluation Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>

@php
    // After a failed save, show what the supervisor typed instead of the stored draft.
    $oldPayload = old('payload') ? json_decode(old('payload'), true) : null;
    $initial    = is_array($oldPayload) ? $oldPayload : $draft->toEditorArray();

    $btn   = 'inline-flex items-center justify-center w-7 h-7 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 disabled:opacity-30 disabled:hover:bg-transparent';
    $input = 'w-full px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:border-blue-400';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8" x-data="formEditor(@js($initial), {{ $maxTotal }})">

    <a href="{{ route('supervisor.evaluation-form.index') }}"
       class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors mb-4">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
        Back to Evaluation Form
    </a>

    <div class="mb-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-amber-500 mb-0.5">Supervisor · Draft</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Edit Evaluation Form</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            Saving keeps this as a draft. The total cannot be more than {{ $maxTotal }} points when you publish.
        </p>
        @if ($current)
            <p class="text-sm mt-2 {{ $updatesInPlace ? 'text-emerald-700' : 'text-slate-500' }}">
                @if ($updatesInPlace)
                    No evaluation has used "{{ $current->name }}" yet, so publishing will update it. No new version is created.
                @else
                    "{{ $current->name }}" is already used by evaluations, so publishing creates a new version. Those evaluations keep the old one.
                @endif
            </p>
        @endif
    </div>

    <div class="space-y-3 mb-6">
        @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
            @if (session($key))
                <div class="px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">{{ session($key) }}</div>
            @endif
        @endforeach

        @if ($errors->any())
            <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
                <p class="font-semibold mb-1">Please fix the following:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    <form method="POST" action="{{ route('supervisor.evaluation-form.draft.save') }}" x-ref="form" @submit="beforeSubmit($event)">
        @csrf @method('PUT')
        <input type="hidden" name="payload" :value="JSON.stringify(payload())">
        <input type="hidden" name="stamp" value="{{ $draft->updated_at?->timestamp }}">
        <input type="hidden" name="action" x-ref="action" value="save">

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            {{-- ══ LEFT: name, areas, questions ══ --}}
            <div class="lg:col-span-2 space-y-6">

                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Form name</label>
                    <input type="text" x-model="name" maxlength="255" placeholder="e.g. Teaching Skills and Competencies (Revised 2027 Curriculum)"
                           class="{{ $input }} text-base font-semibold">
                    <p class="text-[11px] text-slate-400 mt-1.5">Shown on the evaluation pages and in the version list. You can rename it any time.</p>
                </div>

                <template x-for="(area, ai) in areas" :key="area.key">
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 space-y-3">
                            <div class="flex items-start gap-2">
                                <span class="mt-2 text-xs font-bold text-slate-400 whitespace-nowrap" x-text="'Area ' + (ai + 1)"></span>
                                <input type="text" x-model="area.title" maxlength="255" placeholder="Area title, e.g. Area I: Communication Skills"
                                       class="{{ $input }} font-bold">
                                <div class="flex items-center gap-0.5 flex-shrink-0 pt-1">
                                    <button type="button" class="{{ $btn }}" title="Move area up" :disabled="ai === 0" @click="moveArea(ai, -1)">▲</button>
                                    <button type="button" class="{{ $btn }}" title="Move area down" :disabled="ai === areas.length - 1" @click="moveArea(ai, 1)">▼</button>
                                    <button type="button" class="{{ $btn }} hover:!text-rose-600 hover:!bg-rose-50" title="Delete area" @click="removeArea(ai)">✕</button>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <label class="text-xs font-semibold text-slate-500">Max score per question</label>
                                <input type="number" x-model="area.max_score" min="0.5" step="0.5"
                                       class="w-20 px-2 py-1.5 rounded-lg border border-slate-200 text-sm text-center font-semibold focus:outline-none focus:ring-2 focus:ring-blue-400">
                                <span class="text-xs text-slate-400">
                                    <span x-text="area.criteria.length"></span> questions ×
                                    <span x-text="num(area.max_score)"></span> =
                                    <span class="font-bold text-slate-700" x-text="areaPoints(area) + ' pts'"></span>
                                </span>
                            </div>
                        </div>

                        <div class="divide-y divide-slate-50">
                            <template x-for="(c, ci) in area.criteria" :key="c.key">
                                <div class="flex items-start gap-2 px-6 py-3">
                                    <span class="mt-2 text-sm font-semibold text-slate-400 w-7 text-right" x-text="questionNumber(ai, ci) + '.'"></span>
                                    <textarea x-model="c.text" rows="2" maxlength="2000" placeholder="Type the question"
                                              class="{{ $input }} resize-y"></textarea>
                                    <div class="flex flex-col items-center gap-0.5 flex-shrink-0">
                                        <button type="button" class="{{ $btn }}" title="Move up" :disabled="ci === 0 && ai === 0" @click="moveCriterion(ai, ci, -1)">▲</button>
                                        <button type="button" class="{{ $btn }}" title="Move down" :disabled="ci === area.criteria.length - 1 && ai === areas.length - 1" @click="moveCriterion(ai, ci, 1)">▼</button>
                                        <button type="button" class="{{ $btn }} hover:!text-rose-600 hover:!bg-rose-50" title="Delete question" @click="area.criteria.splice(ci, 1)">✕</button>
                                    </div>
                                </div>
                            </template>
                            <p x-show="area.criteria.length === 0" class="px-6 py-3 text-xs text-amber-600">This area has no questions yet.</p>
                        </div>

                        <div class="px-6 py-3 border-t border-slate-100">
                            <button type="button" @click="addCriterion(ai)"
                                    class="text-xs font-bold text-blue-600 hover:underline">+ Add question</button>
                        </div>
                    </div>
                </template>

                <button type="button" @click="addArea()"
                        class="w-full px-4 py-3 rounded-2xl border-2 border-dashed border-slate-200 text-sm font-bold text-slate-500 hover:border-blue-300 hover:text-blue-600 transition-colors">
                    + Add area
                </button>
            </div>

            {{-- ══ RIGHT: totals and actions ══ --}}
            <div class="lg:col-span-1">
                <div class="sticky top-24 space-y-6">

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-sm font-bold text-slate-800">Points</h3>
                        </div>
                        <div class="p-6 space-y-3">
                            <template x-for="(area, ai) in areas" :key="'sum' + area.key">
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <span class="text-slate-500 truncate" x-text="area.title || ('Area ' + (ai + 1))"></span>
                                    <span class="font-semibold text-slate-800 whitespace-nowrap" x-text="areaPoints(area)"></span>
                                </div>
                            </template>

                            <div class="pt-3 mt-1 border-t border-slate-100 flex items-center justify-between">
                                <span class="text-sm font-bold text-slate-700">Total</span>
                                <span class="text-xl font-extrabold"
                                      :class="isHundred() ? 'text-emerald-600' : 'text-amber-600'"
                                      x-text="totalPoints() + ' points'"></span>
                            </div>
                            <p class="text-[11px] text-slate-400" x-text="totalQuestions() + ' questions'"></p>

                            <div x-show="isHundred()" class="px-3 py-2 rounded-lg bg-emerald-50 text-emerald-700 text-xs">
                                Adds up to 100. The supervisor total is the points given.
                            </div>
                            <div x-show="isOver()" x-cloak class="px-3 py-2 rounded-lg bg-rose-50 text-rose-700 text-xs">
                                <p class="font-bold">Over {{ $maxTotal }} points by <span x-text="round(totalPoints() - maxTotal)"></span>.</p>
                                <p>You can save the draft, but you cannot publish until you lower the max scores or remove questions.</p>
                            </div>
                            <div x-show="isUnder()" x-cloak class="px-3 py-2 rounded-lg bg-amber-50 text-amber-800 text-xs space-y-1">
                                <p>Under 100. You can raise the max scores to make it 100, or publish as is and the system scales the total to 100.</p>
                                <p>Example: a perfect score of <span x-text="totalPoints()"></span> counts as 100.</p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                        <button type="submit" @click="setAction('save')"
                                class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-100 transition-colors">
                            Save draft
                        </button>
                        <button type="submit" @click="setAction('publish')" :disabled="isOver()"
                                class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 transition-colors shadow shadow-blue-200 disabled:bg-slate-300 disabled:shadow-none disabled:cursor-not-allowed">
                            {{ $updatesInPlace ? 'Publish (update current form)' : 'Publish' }}
                        </button>
                        <p x-show="isOver()" x-cloak class="text-[11px] text-rose-600 text-center">Publishing is blocked: the total is over {{ $maxTotal }} points.</p>
                        <p class="text-[11px] text-slate-400 text-center">
                            Publishing applies to new evaluations only. Evaluations already started, and all confirmed grades, keep their current form.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <form method="POST" action="{{ route('supervisor.evaluation-form.draft.discard') }}" class="mt-6"
          onsubmit="return confirm('Discard this draft? The published form is not affected.')">
        @csrf @method('DELETE')
        <button type="submit" class="text-xs font-semibold text-rose-500 hover:underline">Discard draft</button>
    </form>
</main>

<script>
    function formEditor(initial, maxTotal) {
        let seq = 0;
        const key = () => ++seq;

        return {
            name: initial.name || '',
            areas: (initial.areas || []).map(a => ({
                key: key(),
                title: a.title || '',
                max_score: a.max_score ?? '',
                criteria: (a.criteria || []).map(c => ({ key: key(), text: c.text || '' })),
            })),
            action: 'save',
            maxTotal,

            num(v) { const n = Number(v); return Number.isFinite(n) ? n : 0; },
            round(n) { return Math.round(n * 100) / 100; },

            areaPoints(area) { return this.round(area.criteria.length * this.num(area.max_score)); },
            totalPoints() { return this.round(this.areas.reduce((t, a) => t + this.areaPoints(a), 0)); },
            totalQuestions() { return this.areas.reduce((t, a) => t + a.criteria.length, 0); },
            isHundred() { return Math.abs(this.totalPoints() - 100) < 0.001; },
            isOver()    { return this.totalPoints() > this.maxTotal + 0.001; },
            isUnder()   { return this.totalPoints() > 0 && this.totalPoints() < 100 - 0.001; },

            questionNumber(ai, ci) {
                let n = 0;
                for (let i = 0; i < ai; i++) n += this.areas[i].criteria.length;
                return n + ci + 1;
            },

            addArea() {
                this.areas.push({ key: key(), title: '', max_score: 5, criteria: [{ key: key(), text: '' }] });
            },

            removeArea(ai) {
                const a = this.areas[ai];
                if (a.criteria.length && ! confirm('Delete this area and its ' + a.criteria.length + ' question(s)?')) return;
                this.areas.splice(ai, 1);
            },

            moveArea(ai, dir) {
                const to = ai + dir;
                if (to < 0 || to >= this.areas.length) return;
                const [a] = this.areas.splice(ai, 1);
                this.areas.splice(to, 0, a);
            },

            addCriterion(ai) {
                this.areas[ai].criteria.push({ key: key(), text: '' });
            },

            // Moving past the top/bottom of an area moves the question into the next area.
            moveCriterion(ai, ci, dir) {
                const list = this.areas[ai].criteria;
                const to = ci + dir;

                if (to >= 0 && to < list.length) {
                    const [c] = list.splice(ci, 1);
                    list.splice(to, 0, c);
                    return;
                }

                const next = ai + dir;
                if (next < 0 || next >= this.areas.length) return;

                const [c] = list.splice(ci, 1);
                if (dir < 0) this.areas[next].criteria.push(c);
                else this.areas[next].criteria.unshift(c);
            },

            payload() {
                return {
                    name: this.name,
                    areas: this.areas.map(a => ({
                        title: a.title,
                        max_score: a.max_score === '' ? null : this.num(a.max_score),
                        criteria: a.criteria.map(c => ({ text: c.text })),
                    })),
                };
            },

            setAction(a) { this.action = a; this.$refs.action.value = a; },

            beforeSubmit(e) {
                if (this.action !== 'publish') return;

                if (this.isOver()) {
                    e.preventDefault();
                    this.setAction('save');
                    alert('The form adds up to ' + this.totalPoints() + ' points. It cannot be published above ' + this.maxTotal + ' points.');
                    return;
                }

                const msg = this.isHundred()
                    ? 'Publish "' + this.name + '"? New evaluations will use it.'
                    : 'This form adds up to ' + this.totalPoints() + ' points, so supervisor totals will be scaled to 100.\n\nPublish "' + this.name + '"? New evaluations will use it.';

                if (! confirm(msg)) {
                    e.preventDefault();
                    this.setAction('save');
                }
            },
        }
    }
</script>

</body>
</html>
