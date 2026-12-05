{{-- resources/views/supervisor/evaluations/partials/form-areas.blade.php
     The scoring cards for every area of $form (an EvaluationFormVersion). --}}

@php $num = 0; @endphp

@foreach ($form->loadedAreas() as $area)
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 bg-slate-50 border-b border-slate-100">
            <h3 class="text-sm font-bold text-slate-800">{{ $area->title }}</h3>
            <span class="text-xs font-bold text-slate-400">
                <span x-text="areaTotal({{ $area->id }})"></span> / {{ $area->points() + 0 }} pts
            </span>
        </div>
        <div class="divide-y divide-slate-50">
            @foreach ($area->criteria as $criterion)
                @include('supervisor.evaluations.partials.criterion-row', [
                    'num'   => ++$num,
                    'id'    => $criterion->id,
                    'label' => $criterion->text,
                    'max'   => (float) $area->max_score,
                ])
            @endforeach
        </div>
    </div>
@endforeach
