{{-- $counts = ['total','completed','waiting','rejected'].
     completed = approved by the coordinator (green), waiting = submitted and waiting for review (blue). --}}
@php
    $notStarted = max($counts['total'] - $counts['completed'] - $counts['waiting'] - $counts['rejected'], 0);
    $allDone    = $counts['total'] > 0 && $counts['completed'] === $counts['total'];
@endphp

<span class="inline-flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
    <span class="inline-flex items-center px-2 py-0.5 rounded-full ring-1
                 {{ $counts['completed'] > 0 ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-slate-50 text-slate-500 ring-slate-200' }}">
        {{ $counts['completed'] }} / {{ $counts['total'] }} completed
    </span>

    @if ($counts['waiting'] > 0)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full ring-1 bg-blue-50 text-blue-700 ring-blue-200">
            {{ $counts['waiting'] }} submitted
        </span>
    @endif

    @if ($counts['rejected'] > 0)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full ring-1 bg-red-50 text-red-600 ring-red-200">
            {{ $counts['rejected'] }} to resubmit
        </span>
    @endif

    @if ($notStarted > 0)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full ring-1 bg-slate-50 text-slate-500 ring-slate-200">
            {{ $notStarted }} to submit
        </span>
    @endif
</span>