<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Evaluation Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $field = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $label = 'block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5';
    $rows  = old('criteria', $version->criteria->map->only(['section', 'name', 'description', 'points'])->all());
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor · Field Study</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Cooperating Teacher Evaluation Form</h1>
            <p class="text-sm text-slate-400 mt-0.5">The form the Cooperating Teacher fills in and the Principal signs. One form per school year.</p>
        </div>
        <form method="GET" action="{{ route('supervisor.field-study-forms.template') }}" class="flex items-center gap-2">
            <label class="text-xs font-semibold text-slate-500">School year</label>
            <select name="school_year" onchange="this.form.submit()" class="{{ $field }} !w-auto">
                @foreach ($years as $y)<option value="{{ $y }}" @selected($y === $schoolYear)>{{ $y }}</option>@endforeach
            </select>
        </form>
    </div>

    <x-flash />

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm space-y-0.5">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="px-4 py-3 rounded-xl {{ $used ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-blue-50 border-blue-200 text-blue-700' }} border text-sm">
        @if ($used)
            Version {{ $version->version }} was already used for {{ $usedCount }} student{{ $usedCount === 1 ? '' : 's' }}. Saving your changes makes <span class="font-bold">version {{ $version->version + 1 }}</span>. Forms already filled keep version {{ $version->version }}.
        @else
            Version {{ $version->version }} has not been used yet, so saving changes it directly.
        @endif
    </div>

    <form method="POST" action="{{ route('supervisor.field-study-forms.template.save') }}" class="space-y-6"
          x-data="{ rows: {{ \Illuminate\Support\Js::from(array_values($rows)) }}, max: {{ \App\Models\CtFormVersion::MAX_CRITERIA }},
                    get sum() { return this.rows.reduce((a, r) => a + (parseInt(r.points) || 0), 0); },
                    add() { if (this.rows.length < this.max) this.rows.push({ section: '', name: '', description: '', points: '' }); },
                    remove(i) { this.rows.splice(i, 1); },
                    move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; } }">
        @csrf
        @method('PUT')
        <input type="hidden" name="school_year" value="{{ $schoolYear }}">

        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Header and wording</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div><label class="{{ $label }}">Title</label><input type="text" name="title" required maxlength="150" value="{{ old('title', $version->title) }}" class="{{ $field }}"></div>
                <div><label class="{{ $label }}">Second line</label><input type="text" name="subtitle" maxlength="150" value="{{ old('subtitle', $version->subtitle) }}" class="{{ $field }}"></div>
            </div>
            <div><label class="{{ $label }}">Direction</label><textarea name="direction" rows="2" maxlength="1000" class="{{ $field }} resize-none">{{ old('direction', $version->direction) }}</textarea></div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div><label class="{{ $label }}">Teacher signature label</label><input type="text" name="teacher_signature_label" required maxlength="150" value="{{ old('teacher_signature_label', $version->teacher_signature_label) }}" class="{{ $field }}"></div>
                <div><label class="{{ $label }}">Principal heading</label><input type="text" name="principal_heading" required maxlength="100" value="{{ old('principal_heading', $version->principal_heading) }}" class="{{ $field }}"></div>
                <div><label class="{{ $label }}">Principal signature label</label><input type="text" name="principal_signature_label" required maxlength="150" value="{{ old('principal_signature_label', $version->principal_signature_label) }}" class="{{ $field }}"></div>
            </div>
        </section>

        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Criteria and points</h2>
                <p class="text-sm font-bold" :class="sum === {{ $total }} ? 'text-emerald-600' : 'text-rose-600'">Total: <span x-text="sum"></span> / {{ $total }}</p>
            </div>
            <p class="text-xs text-slate-400">Rows with the same section name are grouped under it. Put one bullet per line in the description. The total must be {{ $total }}: it becomes the student's school grade.</p>

            <template x-for="(row, i) in rows" :key="i">
                <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-4"><label class="{{ $label }}">Section <span class="normal-case font-medium">(optional)</span></label>
                            <input type="text" :name="`criteria[${i}][section]`" x-model="row.section" maxlength="150" class="{{ $field }}" placeholder="II. Competency Performance"></div>
                        <div class="sm:col-span-6"><label class="{{ $label }}">Name</label>
                            <input type="text" :name="`criteria[${i}][name]`" x-model="row.name" required maxlength="150" class="{{ $field }}"></div>
                        <div class="sm:col-span-2"><label class="{{ $label }}">Points</label>
                            <input type="number" :name="`criteria[${i}][points]`" x-model="row.points" required min="1" max="100" class="{{ $field }}"></div>
                    </div>
                    <div><label class="{{ $label }}">Description <span class="normal-case font-medium">(one bullet per line)</span></label>
                        <textarea :name="`criteria[${i}][description]`" x-model="row.description" rows="2" maxlength="1000" class="{{ $field }} resize-none"></textarea></div>
                    <div class="flex items-center gap-3 text-xs font-semibold">
                        <button type="button" @click="move(i, -1)" class="text-slate-500 hover:text-blue-600">↑ Up</button>
                        <button type="button" @click="move(i, 1)" class="text-slate-500 hover:text-blue-600">↓ Down</button>
                        <button type="button" @click="remove(i)" x-show="rows.length > 1" class="text-red-500 hover:text-red-700 ml-auto">Remove</button>
                    </div>
                </div>
            </template>

            <button type="button" @click="add()" class="px-4 py-2 rounded-xl border-2 border-blue-200 text-blue-600 hover:bg-blue-50 text-sm font-semibold">+ Add row</button>
        </section>

        <div class="flex items-center gap-3">
            <button type="submit" :disabled="sum !== {{ $total }}"
                    :class="sum === {{ $total }} ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                    class="px-6 py-2.5 rounded-xl text-sm font-semibold">Save form</button>
            <span class="text-xs text-slate-400">Version history of {{ $schoolYear }}: @foreach ($versions as $v)v{{ $v->version }}{{ $loop->last ? '' : ', ' }}@endforeach</span>
        </div>
    </form>
</main>
</body>
</html>
