@php
    $tabs = [
        ['Field Study 1', 'Field Study', 1],
        ['Field Study 2', 'Field Study', 2],
        ['Internship',    'Internship',  null],
    ];
@endphp
<div class="flex flex-wrap gap-2">
    @foreach ($tabs as [$label, $s, $l])
        <a href="{{ route($route, array_filter(['stage' => $s, 'level' => $l])) }}"
           class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors
                  {{ $stage === $s && $level === $l ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100' }}">
            {{ $label }}
        </a>
    @endforeach
</div>