@props(['student' => null, 'size' => 'sm'])
@php
    $url  = $student?->photo_url;
    $box  = $size === 'lg' ? 'w-16 h-16 rounded-2xl text-2xl' : 'w-9 h-9 rounded-xl text-xs';
    $tone = $size === 'lg' ? 'bg-blue-600 text-white shadow shadow-blue-200 font-extrabold' : 'bg-blue-100 text-blue-700 font-bold';
@endphp
@if ($url)
    <img src="{{ $url }}" alt="" loading="lazy"
         class="{{ $box }} object-cover flex-shrink-0 bg-slate-100">
@else
    <div class="{{ $box }} {{ $tone }} flex items-center justify-center flex-shrink-0">
        {{ $student ? strtoupper(substr($student->first_name, 0, 1)) : '?' }}
    </div>
@endif
