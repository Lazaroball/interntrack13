{{-- resources/views/student/activities/partials/counter.blade.php  Needs $c = [graded, waiting, back, total] --}}
<span class="inline-flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
    <span class="px-2 py-0.5 rounded-full {{ $c['total'] > 0 && $c['graded'] === $c['total'] ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
        {{ $c['graded'] }}/{{ $c['total'] }} graded
    </span>
    @if ($c['waiting'] > 0)
        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">{{ $c['waiting'] }} waiting</span>
    @endif
    @if ($c['back'] > 0)
        <span class="px-2 py-0.5 rounded-full bg-red-50 text-red-600">{{ $c['back'] }} sent back</span>
    @endif
</span>