<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Edit Field Study Evaluation Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $field = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $label = 'block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5';
    $rows  = old('criteria', $draft->criteria->map->only(['section', 'name', 'description', 'points'])->all());
    $version = $draft;
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <a href="{{ route('supervisor.field-study-forms.template') }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to Field Study Evaluation Form</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">Supervisor · Field Study</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Edit the Evaluation Form (draft)</h1>
        <p class="text-sm text-slate-400 mt-0.5">Teachers keep using the published form until you publish this draft.</p>
    </div>

    <x-flash />

    @foreach (['info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))<div class="px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">{{ session($key) }}</div>@endif
    @endforeach

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm space-y-0.5">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="px-4 py-3 rounded-xl {{ $updatesInPlace ? 'bg-blue-50 border-blue-200 text-blue-700' : 'bg-amber-50 border-amber-200 text-amber-800' }} border text-sm">
        @if ($updatesInPlace)
            No teacher has used "{{ $current->name }}" yet, so publishing updates it directly. No new version is made.
        @else
            Publishing makes a <span class="font-bold">new version</span>. Forms already filled keep the version they were signed on.
        @endif
    </div>

    <form method="POST" action="{{ route('supervisor.field-study-forms.template.draft.save') }}" class="space-y-6"
          x-data="{ rows: {{ \Illuminate\Support\Js::from(array_values($rows)) }}, max: {{ \App\Models\CtFormVersion::MAX_CRITERIA }},
                    get sum() { return this.rows.reduce((a, r) => a + (parseInt(r.points) || 0), 0); },
                    add() { if (this.rows.length < this.max) this.rows.push({ section: '', name: '', description: '', points: '' }); },
                    remove(i) { this.rows.splice(i, 1); },
                    move(i, d) { const j = i + d; if (j < 0 || j >= this.rows.length) return; [this.rows[i], this.rows[j]] = [this.rows[j], this.rows[i]]; } }">
        @csrf
        @method('PUT')
        <input type="hidden" name="stamp" value="{{ $draft->updated_at?->timestamp }}">

        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
            <label class="{{ $label }}">Form name</label>
            <input type="text" name="name" required maxlength="255" value="{{ old('name', $draft->name) }}" class="{{ $field }}">
        </section>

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

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" name="action" value="save" class="px-6 py-2.5 rounded-xl text-sm font-semibold border-2 border-blue-200 text-blue-700 hover:bg-blue-50">Save draft</button>
            <button type="submit" name="action" value="publish" :disabled="sum !== {{ $total }}"
                    :class="sum === {{ $total }} ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                    class="px-6 py-2.5 rounded-xl text-sm font-semibold">Save &amp; publish</button>
            <span class="text-xs text-slate-400">The points must add up to {{ $total }} to publish. A draft can be saved at any time.</span>
        </div>
    </form>
</main>
</body>
</html>
