{{-- Inputs of the on-screen evaluation form. $version, $student, $deployment, optional $evaluation, $needSignatures --}}
@php
    $ev     = $evaluation ?? null;
    $pts    = $ev ? $ev->pointsByCriterion() : [];
    $field  = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $label  = 'block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5';
    $limits = $version->criteria->pluck('points', 'id');
@endphp

<div x-data="{ limits: {{ $limits->toJson() }}, scores: {{ $version->criteria->mapWithKeys(fn ($c) => [$c->id => (string) old('scores.' . $c->id, $pts[$c->id] ?? '')])->toJson() }},
               get total() { return Object.values(this.scores).reduce((a, v) => a + (parseFloat(v) || 0), 0); } }" class="space-y-5">

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
            <label class="{{ $label }}">Date</label>
            <input type="date" name="evaluated_on" required value="{{ old('evaluated_on', $ev?->evaluated_on?->toDateString() ?? now()->toDateString()) }}" class="{{ $field }}">
        </div>
        <div>
            <label class="{{ $label }}">Grade level observed</label>
            <input type="text" name="grade_level_observed" maxlength="100" required value="{{ old('grade_level_observed', $ev?->grade_level_observed) }}" placeholder="e.g. Grade 7" class="{{ $field }}">
        </div>
        <div>
            <label class="{{ $label }}">FS subject code</label>
            <p class="px-3.5 py-2.5 rounded-xl bg-slate-50 border-2 border-slate-100 text-sm font-semibold text-slate-700">{{ $student->block_course_code ?: 'Not set for this block yet' }}</p>
        </div>

    </div>

    @if ($version->direction)
        <p class="text-sm text-slate-600"><span class="font-semibold">Direction:</span> {{ $version->direction }}</p>
    @endif

    <div class="space-y-3">
        @foreach ($version->blocks() as $block)
            @if ($block['section'])
                <p class="text-sm font-bold text-slate-800 pt-2">{{ $block['section'] }} <span class="text-slate-400 font-semibold">({{ $block['points'] }} points)</span></p>
            @endif
            @foreach ($block['items'] as $c)
                <div class="rounded-xl border border-slate-200 p-4 flex flex-col sm:flex-row sm:items-start gap-3 justify-between">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-slate-800">{{ $c->name }} <span class="text-slate-400 font-medium">(max {{ $c->points }})</span></p>
                        @if ($c->description)
                            <ul class="list-disc pl-5 mt-1 text-xs text-slate-500 space-y-0.5">@foreach ($c->bullets() as $b)<li>{{ $b }}</li>@endforeach</ul>
                        @endif
                    </div>
                    <input type="number" name="scores[{{ $c->id }}]" x-model="scores[{{ $c->id }}]" required min="0" max="{{ $c->points }}" step="0.5" inputmode="decimal"
                           class="{{ $field }} sm:w-28 shrink-0 text-center font-bold" placeholder="0–{{ $c->points }}">
                </div>
            @endforeach
        @endforeach
    </div>

    <div class="flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
        <span class="text-sm font-bold text-slate-600">Total points</span>
        <span class="text-2xl font-extrabold text-slate-800"><span x-text="total.toFixed(2)"></span> <span class="text-sm text-slate-400">/ {{ $version->totalPoints() }}</span></span>
    </div>

    <div>
        <label class="{{ $label }}">Comment / Feedback <span class="normal-case font-medium">(optional)</span></label>
        <textarea name="comment" rows="4" maxlength="2000" class="{{ $field }} resize-none">{{ old('comment', $ev?->comment) }}</textarea>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div x-data="signaturePad()" class="space-y-2">
            <p class="{{ $label }}">Signed: Cooperating Teacher</p>
            <canvas x-ref="pad" class="w-full h-40 rounded-xl border-2 border-dashed border-slate-300 bg-white touch-none"></canvas>
            <input type="hidden" name="teacher_signature" :value="data">
            <p class="text-xs text-slate-500">{{ $version->teacher_signature_label }} · {{ $teacher->full_name }}</p>
            @if (! $needSignatures && $ev?->teacher_signature_path)<p class="text-xs text-emerald-600" x-show="! data">Already signed. Sign again only to replace it.</p>@endif
            <div class="flex items-center gap-4">
                <button type="button" @click="undo()" :disabled="! strokes.length" :class="strokes.length ? 'text-slate-600 hover:text-blue-600' : 'text-slate-300 cursor-not-allowed'" class="text-xs font-semibold">↶ Undo</button>
                <button type="button" @click="clear()" class="text-xs font-semibold text-slate-500 hover:text-red-600">Clear</button>
            </div>
        </div>
        <div x-data="signaturePad()" class="space-y-2">
            <p class="{{ $label }}">{{ $version->principal_heading }} Cooperating Principal</p>
            <canvas x-ref="pad" class="w-full h-40 rounded-xl border-2 border-dashed border-slate-300 bg-white touch-none"></canvas>
            <input type="hidden" name="principal_signature" :value="data">
            <p class="text-xs text-slate-500">{{ $version->principal_signature_label }} · {{ $deployment->partnerSchool?->principal_name ?: 'No principal on file' }}</p>
            @if (! $needSignatures && $ev?->principal_signature_path)<p class="text-xs text-emerald-600" x-show="! data">Already signed. Sign again only to replace it.</p>@endif
            <div class="flex items-center gap-4">
                <button type="button" @click="undo()" :disabled="! strokes.length" :class="strokes.length ? 'text-slate-600 hover:text-blue-600' : 'text-slate-300 cursor-not-allowed'" class="text-xs font-semibold">↶ Undo</button>
                <button type="button" @click="clear()" class="text-xs font-semibold text-slate-500 hover:text-red-600">Clear</button>
            </div>
        </div>
    </div>

    <div x-data="cameraCapture()">
        @include('teacher.field-study.partials.camera', [
            'optional'        => true,
            'currentPhotoUrl' => ($form ?? null)?->form_photo_path ? route('teacher.field-study.photo', $student) : null,
        ])
    </div>

    <label class="flex items-start gap-2 text-sm text-slate-600">
        <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-slate-300">
        <span>I confirm that the scores are mine and that the Principal signed (here or on the paper form) in my presence. I can edit or delete it until it is confirmed.</span>
    </label>
</div>
