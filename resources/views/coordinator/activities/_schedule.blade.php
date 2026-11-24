{{-- Needs: $weekOptions. Optional: $ranges, $mode --}}
@php $first = ($ranges ?? [])[0] ?? null; @endphp

<div class="sm:col-span-6">
    @include('partials.schedule-range', [
        'weekOptions' => $weekOptions,
        'range'       => $first,
        'mode'        => $mode ?? 'per_day',
        'extraRanges' => max(0, count($ranges ?? []) - 1),
        'datesHint'   => 'Set the Activity stage dates on the Activities page first.',
    ])
</div>