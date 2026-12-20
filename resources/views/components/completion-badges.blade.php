@props(['student'])
{{-- Shows when a student finished Field Study and/or Internship. Nothing yet -> a dash. --}}
@php
    $fs  = $student?->field_study_completed_at;
    $int = $student?->internship_completed_at;
@endphp
<div class="flex flex-col items-start gap-1">
    @if ($fs)
        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold whitespace-nowrap" title="Completed {{ $fs->format('M d, Y') }}">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>Field Study completed
        </span>
    @endif
    @if ($int)
        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-semibold whitespace-nowrap" title="Completed {{ $int->format('M d, Y') }}">
            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>Internship completed
        </span>
    @endif
    @unless ($fs || $int)
        <span class="text-xs text-slate-400">Not yet</span>
    @endunless
</div>
