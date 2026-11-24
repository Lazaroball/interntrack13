{{-- Needs the parent form to have x-data="{ stage, phase, level }".
     Optional: $definition, $periodLimits, $rangesInit, $lockLevel, $datesHint. --}}
@php
    $definition   = $definition ?? null;
    $periodLimits = $periodLimits ?? [];
    $rangesInit   = $rangesInit ?? [];
    $firstRange   = $rangesInit[0] ?? null;
@endphp

@unless ($lockLevel ?? false)
{{-- Level: Field Study ongoing only --}}
<div x-show="stage === 'Field Study' && phase === 'ongoing'" x-cloak>
    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Field Study Level</label>
    <select name="level" x-model="level"
            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
        <option value="1" @selected((int) old('level', $definition?->level ?? 1) === 1)>Field Study 1</option>
        <option value="2" @selected((int) old('level', $definition?->level ?? 1) === 2)>Field Study 2</option>
    </select>
</div>
@endunless

{{-- Schedule: ongoing only --}}
<div x-show="phase === 'ongoing'" x-cloak class="space-y-2">
    <div>
        <p class="text-sm font-bold text-slate-800">When should students submit this?</p>
        <p class="text-xs text-slate-400 mt-0.5">Pick the weeks it appears in. The weeks follow the stage start and end dates.</p>
    </div>

    @include('partials.schedule-range', [
        'periodLimits' => $periodLimits,
        'range'        => $firstRange,
        'mode'         => $definition?->submission_mode ?? 'per_day',
        'extraRanges'  => max(0, count($rangesInit) - 1),
        'datesHint'    => $datesHint ?? 'Set them first on the Requirement Definitions page.',
    ])
</div>