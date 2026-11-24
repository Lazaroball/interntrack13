{{-- Add an ongoing requirement for THIS student only. Needs $student, $stage, $section, $schoolYear. --}}
@php
    $addLevel = match ($section['key']) {
        'field_study_2' => 2,
        'field_study_1' => 1,
        default         => null,
    };

    $secPeriod   = $section['period'];
    $weekOptions = $secPeriod->isConfigured() ? $secPeriod->weekOptions() : [];
@endphp

<div class="px-6 py-4 bg-slate-50/60 border-t border-slate-100" x-data="{ adding: false }">

    <button type="button" x-show="!adding" @click="adding = true"
            class="text-xs font-semibold text-blue-600 hover:underline">
        + Add a requirement for this student
    </button>

    @if (! $secPeriod->isConfigured())
        <p x-show="adding" x-cloak class="text-xs font-semibold text-amber-600">
            The {{ $section['label'] }} dates are not set yet. Set them on the Requirement Definitions page first.
        </p>
    @else
        <form method="POST" action="{{ route('coordinator.requirements.review.store-ongoing-requirement', $student) }}"
              x-show="adding" x-cloak class="space-y-3">
            @csrf
            <input type="hidden" name="stage" value="{{ $stage }}">
            <input type="hidden" name="school_year" value="{{ $schoolYear }}">
            @if ($addLevel)
                <input type="hidden" name="level" value="{{ $addLevel }}">
            @endif

            <div>
                <p class="text-sm font-bold text-slate-800">Add a requirement for this student</p>
                <p class="text-xs text-slate-400 mt-0.5">
                    Only {{ $student->full_name }} will see it, under {{ $section['label'] }}. It is required.
                    {{ $section['label'] }} runs {{ $secPeriod->start_date->format('M d, Y') }} – {{ $secPeriod->endDate()->format('M d, Y') }}.
                </p>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Requirement name</label>
                <input type="text" name="name" required maxlength="255"
                       class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Instructions (optional)</label>
                <textarea name="description" rows="2" maxlength="2000"
                          class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none"></textarea>
            </div>

            @include('partials.schedule-range', [
                'weekOptions' => $weekOptions,
                'datesHint'   => 'Set them on the Requirement Definitions page first.',
            ])

            <div class="flex items-center gap-2">
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Add Requirement</button>
                <button type="button" @click="adding = false" class="px-4 py-2 rounded-xl text-slate-500 hover:text-slate-800 text-sm font-semibold">Cancel</button>
            </div>
        </form>
    @endif
</div>