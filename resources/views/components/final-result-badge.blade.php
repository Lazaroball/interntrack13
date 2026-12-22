@props(['result' => null])
{{-- Passed / Failed once the grade is final; a dash until then. --}}
@if ($result === 'passed')
    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">
        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Passed
    </span>
@elseif ($result === 'failed')
    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">
        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Failed
    </span>
@else
    <span class="text-xs text-slate-400">&mdash;</span>
@endif
