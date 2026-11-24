{{-- ONE week range (From week, To week, days). Used by Requirements AND Activities.
     Needs ONE of:  $weekOptions (fixed list)  or  $periodLimits (parent x-data has stage + level).
     Optional: $range ['from','to','days'], $mode, $extraRanges (int), $datesHint --}}
@php
    $dynamic     = isset($periodLimits);
    $defaultDays = \App\Models\RequirementSchedule::DEFAULT_DAYS;
    $datesHint   = $datesHint ?? 'Set the stage dates first.';
    $args        = $dynamic ? 'stage, level' : '';

    $old     = old('ranges.0');
    $initial = $old
        ? ['from' => (int) ($old['from'] ?? 1), 'to' => (int) ($old['to'] ?? 1), 'days' => array_values($old['days'] ?? [])]
        : ($range ?? null);
@endphp

<div class="space-y-4 rounded-2xl border border-slate-100 bg-slate-50/60 p-4"
     x-data="{
        dynamic: @js($dynamic),
        submission: @js(old('submission_mode', $mode ?? 'per_day')),
        range: @js($initial ?? ['from' => 1, 'to' => 1, 'days' => $defaultDays]),
        seeded: @js($initial !== null),
        limits: @js($periodLimits ?? []),
        fixed: @js($weekOptions ?? []),
        defaultDays: @js($defaultDays),
        lastKey: null,
        keyFor(stage, level) {
            return stage === 'Internship' ? 'internship' : (String(level) === '2' ? 'field_study_2' : 'field_study_1');
        },
        info(stage, level) {
            return this.dynamic ? (this.limits[this.keyFor(stage, level)] ?? {}) : { label: 'This stage', weeks: this.fixed };
        },
        weeks(stage, level) { return this.info(stage, level).weeks ?? []; },
        label(stage, level) { return this.info(stage, level).label ?? 'This stage'; },
        startOf(o) { return ((o.label || '').split(' · ')[1] || '').split(' – ')[0]; },
        endOf(o) { return ((o.label || '').split(' · ')[1] || '').split(' – ').pop(); },
        full(stage, level) {
            const w = this.weeks(stage, level);
            return { from: w.length ? w[0].n : 1, to: w.length ? w[w.length - 1].n : 1, days: [...this.defaultDays] };
        },
        sync(stage, level) {
            const key = this.dynamic ? this.keyFor(stage, level) : 'fixed';
            if (this.lastKey === null) {
                this.lastKey = key;
                if (!this.seeded) this.range = this.full(stage, level);
                return;
            }
            if (key !== this.lastKey) {
                this.lastKey = key;
                this.range = this.full(stage, level);
            }
        },
        setFrom(v) { this.range.from = Number(v); if (Number(this.range.to) < this.range.from) this.range.to = this.range.from; },
        setTo(v) { this.range.to = Number(v); },
        toggleDay(d) {
            const i = this.range.days.indexOf(d);
            if (i > -1) this.range.days.splice(i, 1); else this.range.days.push(d);
        }
     }"
     @if ($dynamic) x-effect="sync(stage, level)" @else x-init="sync()" @endif>

    {{-- Submission mode --}}
    <div>
        <p class="text-xs font-semibold text-slate-500 mb-1.5">Submit</p>
        <div class="flex flex-wrap items-center gap-5">
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                <input type="radio" name="submission_mode" value="per_day" x-model="submission" class="text-blue-600">
                Each scheduled day
            </label>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                <input type="radio" name="submission_mode" value="per_week" x-model="submission" class="text-blue-600">
                Once, any day of the week
            </label>
        </div>
        <p x-show="submission === 'per_week'" x-cloak class="mt-1.5 text-xs text-slate-400">
            One file per week, on any day, once that week has started. Late files are accepted until the stage end date.
        </p>
        @error('submission_mode')
            <p class="text-xs text-red-600 font-semibold mt-1.5">{{ $message }}</p>
        @enderror
    </div>

    {{-- Weeks --}}
    <div class="space-y-3">
        <p x-show="weeks({{ $args }}).length === 0" x-cloak
           class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-700"
           x-text="'The ' + label({{ $args }}) + ' dates are not set yet. {{ $datesHint }}'"></p>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">From week</label>
                <select name="ranges[0][from]" @change="setFrom($event.target.value)"
                        class="w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 bg-white focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                    <template x-for="o in weeks({{ $args }})" :key="o.n">
                        <option :value="o.n" :selected="o.n === Number(range.from)" x-text="'Week ' + o.n + ' · starts ' + startOf(o)"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">To week</label>
                <select name="ranges[0][to]" @change="setTo($event.target.value)"
                        class="w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 bg-white focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                    <template x-for="o in weeks({{ $args }}).filter(x => x.n >= Number(range.from))" :key="o.n">
                        <option :value="o.n" :selected="o.n === Number(range.to)" x-text="'Week ' + o.n + ' · ends ' + endOf(o)"></option>
                    </template>
                </select>
            </div>
        </div>

        {{-- Days --}}
        <div x-show="submission === 'per_day'" x-cloak>
            <p class="text-xs font-semibold text-slate-500 mb-1">Days</p>
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Models\RequirementSchedule::DAYS as $d)
                    <label class="cursor-pointer select-none" title="{{ ucfirst($d) }}">
                        <input type="checkbox" name="ranges[0][days][]" value="{{ $d }}"
                               :checked="range.days.includes('{{ $d }}')" @change="toggleDay('{{ $d }}')"
                               class="peer sr-only">
                        <span class="inline-flex items-center justify-center px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-500
                                     peer-checked:bg-blue-600 peer-checked:border-blue-600 peer-checked:text-white
                                     peer-focus-visible:ring-4 peer-focus-visible:ring-blue-100 transition">{{ ucfirst(substr($d, 0, 3)) }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        @if (($extraRanges ?? 0) > 0)
            <p class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-700">
                This item was saved with {{ $extraRanges + 1 }} week ranges. Only the first is shown here. Saving keeps only this one.
            </p>
        @endif

        @error('ranges')
            <p class="text-xs text-red-600 font-semibold">{{ $message }}</p>
        @enderror
    </div>
</div>