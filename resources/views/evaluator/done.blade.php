{{-- resources/views/evaluator/done.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Grade Submitted – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex items-center justify-center px-4 py-10">

<div class="w-full max-w-md text-center space-y-5">
    <div class="w-16 h-16 rounded-2xl bg-emerald-100 flex items-center justify-center mx-auto">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-8 h-8"><polyline points="20 6 9 17 4 12"/></svg>
    </div>

    <div>
        <h1 class="text-2xl font-extrabold text-slate-800">Thank you!</h1>
        <p class="text-sm text-slate-500 mt-2 leading-relaxed">
            Your grade and photo were submitted. Your code has been used and can no longer be opened.
        </p>
    </div>

    <p class="text-xs text-slate-400">You can close this page. If a correction is needed, ask the supervisor for a new code.</p>
</div>

</body>
</html>