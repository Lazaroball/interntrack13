{{-- resources/views/supervisor/evaluations/partials/form-summary.blade.php
     Live per-area totals + total out of 100. Needs the evaluationForm() Alpine scope. --}}

@foreach ($form->loadedAreas() as $area)
    <div class="flex items-center justify-between gap-3 text-sm">
        <span class="text-slate-500 truncate">{{ $area->title }}</span>
        <span class="font-semibold text-slate-800 whitespace-nowrap"
              x-text="areaTotal({{ $area->id }}) + ' / {{ $area->points() + 0 }}'"></span>
    </div>
@endforeach

@if ($form->isScaled())
    <div class="flex items-center justify-between text-xs text-slate-400 pt-1">
        <span>Raw points</span>
        <span x-text="rawTotal() + ' / {{ $form->totalPoints() + 0 }}'"></span>
    </div>
@endif
