{{-- resources/views/student/grades/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Grades and Evaluation – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-screen-lg mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student · {{ $grades['stage'] }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Grades and Evaluation</h1>
        <p class="text-sm text-slate-400 mt-1">These grades were released by your coordinator. Passing grade is {{ number_format((float) config('grading.passing_grade', 75), 2) }}.</p>
    </div>

    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>
    @endif

    @include('student.partials.grade-summary', ['student' => $student, 'grades' => $grades])

</main>

</body>
</html>