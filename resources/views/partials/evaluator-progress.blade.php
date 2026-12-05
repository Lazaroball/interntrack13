{{-- resources/views/partials/evaluator-progress.blade.php
     Live evaluator progress for one student. Expects $p = EvaluatorProgress::forStudents(...)[studentId] (or null). --}}

@if (! $p || (! $p['has_code'] && $p['done'] === 0))
    <span class="text-slate-400 text-xs">—</span>
@else
    @php
        $pill = fn ($done, $expected) => $expected > 0 && $done >= $expected
            ? 'bg-emerald-50 text-emerald-700'
            : ($done > 0 ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-500');
        $tip = collect([
            $p['university']['names'] ? 'University: ' . implode(', ', $p['university']['names']) : null,
            $p['school']['names'] ? 'Cooperating school: ' . implode(', ', $p['school']['names']) : null,
            $p['waiting'] ? 'Joined, not graded yet: ' . implode(', ', $p['waiting']) : null,
        ])->filter()->implode(' | ');
    @endphp
    <div class="space-y-1" title="{{ $tip }}">
        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap {{ $pill($p['university']['done'], $p['university']['expected']) }}">
            University {{ $p['university']['done'] }} / {{ $p['university']['expected'] }}
        </span>
        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap {{ $pill($p['school']['done'], $p['school']['expected']) }}">
            Coop. school {{ $p['school']['done'] }} / {{ $p['school']['expected'] }}
        </span>
        @if (! empty($showNames))
            @foreach (array_merge($p['university']['names'], $p['school']['names']) as $n)
                <p class="text-[11px] text-slate-500">✓ {{ $n }}</p>
            @endforeach
            @foreach ($p['waiting'] as $n)
                <p class="text-[11px] text-amber-600">… {{ $n }}</p>
            @endforeach
        @endif
    </div>
@endif
