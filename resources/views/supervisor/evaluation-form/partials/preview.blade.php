{{-- resources/views/supervisor/evaluation-form/partials/preview.blade.php
     Read-only view of an EvaluationFormVersion ($version). --}}

@php $num = 0; @endphp

<div class="space-y-4">
    @forelse ($version->loadedAreas() as $area)
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="flex items-center justify-between gap-3 px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h3 class="text-sm font-bold text-slate-800">{{ $area->title }}</h3>
                <span class="text-xs font-bold text-slate-500 whitespace-nowrap">
                    {{ $area->criteria->count() }} × {{ (float) $area->max_score + 0 }} = {{ $area->points() + 0 }} pts
                </span>
            </div>
            <ol class="divide-y divide-slate-50">
                @foreach ($area->criteria as $c)
                    <li class="flex gap-2 px-6 py-3 text-sm text-slate-700">
                        <span class="font-semibold text-slate-400">{{ ++$num }}.</span>
                        <span>{{ $c->text }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    @empty
        <p class="text-sm text-slate-400">This form has no areas yet.</p>
    @endforelse
</div>
