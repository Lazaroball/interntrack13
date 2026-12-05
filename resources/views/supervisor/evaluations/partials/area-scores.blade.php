{{-- resources/views/supervisor/evaluations/partials/area-scores.blade.php
     Saved score per area for $evaluation, using the form it was graded with. --}}

@php $evalForm = $evaluation->form(); @endphp

@foreach ($evaluation->areaScores() as $row)
    <div class="flex items-center justify-between gap-3 text-sm">
        <span class="text-slate-500 truncate">{{ $row['area']->title }}</span>
        <span class="font-semibold text-slate-800 whitespace-nowrap">{{ $row['score'] + 0 }} / {{ $row['points'] + 0 }}</span>
    </div>
@endforeach

@if ($evalForm)
    @if ($evalForm->isScaled())
        <p class="text-[11px] text-slate-400">
            Raw {{ $evaluation->rawSupervisorPoints() + 0 }} / {{ $evalForm->totalPoints() + 0 }} points, scaled to 100.
        </p>
    @endif
    <p class="text-[11px] text-slate-400">Form: {{ $evalForm->name }}</p>
@endif
