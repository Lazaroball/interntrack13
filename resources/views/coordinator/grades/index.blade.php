{{-- resources/views/coordinator/grades/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Grades – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $cards = [
        [
            'title' => 'Field Study',
            'text'  => 'Field Study 1 and 2 grades, total grade, and passing students for Field Study.',
            'route' => route('coordinator.grades.field-study'),
            'card'  => 'hover:border-blue-300 focus:ring-blue-300',
            'btn'   => 'bg-blue-50 text-blue-700 border-blue-200/60 group-hover:bg-blue-600 group-hover:text-white group-hover:border-blue-600',
        ],
        [
            'title' => 'Internship',
            'text'  => 'Supervisor evaluation, final grade, and passing students for Internship.',
            'route' => route('coordinator.grades.internship'),
            'card'  => 'hover:border-emerald-300 focus:ring-emerald-300',
            'btn'   => 'bg-emerald-50 text-emerald-700 border-emerald-200/60 group-hover:bg-emerald-600 group-hover:text-white group-hover:border-emerald-600',
        ],
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Grades</h1>
        <p class="text-sm text-slate-500 mt-0.5">Choose which grades you want to open.</p>
    </div>

    <x-flash />

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 max-w-3xl">
        @foreach ($cards as $card)
            <a href="{{ $card['route'] }}"
               class="group bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 flex flex-col gap-3
                      hover:shadow-md transition-all duration-150 focus:outline-none focus:ring-2 {{ $card['card'] }}">
                <h2 class="text-lg font-extrabold text-slate-800">{{ $card['title'] }} Grades</h2>
                <p class="text-sm text-slate-500 flex-1">{{ $card['text'] }}</p>
                <span class="inline-flex items-center justify-center self-start px-4 py-2 rounded-xl text-sm font-bold border
                             transition-all duration-150 {{ $card['btn'] }}">
                    Open {{ $card['title'] }}
                </span>
            </a>
        @endforeach
    </div>

</main>

</body>
</html>