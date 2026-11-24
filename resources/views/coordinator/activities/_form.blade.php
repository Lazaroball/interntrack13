{{-- Needs: $action, $periodLimits, $rangesInit. Optional: $activity (edit), $stage, $level. --}}
@php
    $activity = $activity ?? null;
    $editing  = $activity !== null;
    $field    = 'w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none';

    $startStage = old('stage', $activity?->stage ?? ($stage ?? 'Field Study'));
    $startLevel = (string) old('level', $activity?->level ?? ($level ?? 1));
@endphp

<form method="POST" action="{{ $action }}" class="space-y-4"
      x-data="{ stage: @js($startStage), phase: 'ongoing', level: @js($startLevel) }">
    @csrf
    @if ($editing) @method('PUT') @endif

    <input type="hidden" name="school_year" value="{{ \App\Models\StagePeriod::currentSchoolYear() }}">

    <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Activity Name</label>
        <input type="text" name="name" value="{{ old('name', $activity?->name) }}" required maxlength="255" class="{{ $field }}">
    </div>

    <div>
        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Description / Instructions (optional)</label>
        <textarea name="description" rows="3" maxlength="2000" class="{{ $field }}">{{ old('description', $activity?->description) }}</textarea>
    </div>

    {{-- Stage: chosen when adding, fixed when editing --}}
    @if ($editing)
        <div>
            <label class="block text-sm font-semibold text-slate-700 mb-1.5">Stage</label>
            <div class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-100 bg-slate-50 text-sm font-semibold text-slate-600">
                {{ $activity->stage === 'Internship' ? 'Internship' : 'Field Study ' . ($activity->level ?? 1) }}
            </div>
            <p class="text-[11px] text-slate-400 mt-1">The stage of an activity cannot be changed. Add a new activity instead.</p>
        </div>
    @else
        <div>
            <label class="block text-sm font-semibold text-slate-700 mb-1.5">Stage</label>
            <select name="stage" x-model="stage" required class="{{ $field }}">
                <option value="Field Study">Field Study</option>
                <option value="Internship">Internship</option>
            </select>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-semibold text-slate-700 mb-1.5">Maximum Points</label>
            <input type="number" name="max_points" value="{{ old('max_points', $activity ? (float) $activity->max_points : '') }}"
                   min="1" max="1000" step="1" required placeholder="e.g. 100" class="{{ $field }}">
            <p class="text-[11px] text-slate-400 mt-1">Students are graded out of this number.</p>
        </div>
        <div>
            <label class="block text-sm font-semibold text-slate-700 mb-1.5">Passing Points</label>
            <input type="number" name="passing_points" value="{{ old('passing_points', $activity ? (float) $activity->passing_points : '') }}"
                   min="0" step="0.01" placeholder="75% of the maximum" class="{{ $field }}">
        </div>
    </div>

    {{-- Same schedule form as Requirements (Field Study level, per day / per week, week ranges, days) --}}
    @include('coordinator.requirements.definitions.partials.schedule-fields', [
        'definition'   => $activity,
        'periodLimits' => $periodLimits,
        'rangesInit'   => $rangesInit,
        'lockLevel'    => $editing,
        'datesHint' => 'Set them first on the Activities page.',
    ])

    <div class="flex items-center gap-6">
        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
            <input type="hidden" name="is_required" value="0">
            <input type="checkbox" name="is_required" value="1"
                   @checked(old('is_required', $activity?->is_required ?? true)) class="w-4 h-4 text-blue-600 rounded">
            Required
        </label>
    </div>

    <div class="flex justify-end gap-3 pt-2">
        <a href="{{ route('coordinator.activities.index') }}"
           class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">
            {{ $editing ? 'Update Activity' : 'Save Activity' }}
        </button>
    </div>
</form>