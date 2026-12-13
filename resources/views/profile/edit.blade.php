@php
    $roleLabel = match ($user->role) {
        'coordinator'         => 'Coordinator',
        'supervisor'          => 'Supervisor',
        'program_head'        => 'Program Head',
        'supervising_teacher' => 'Supervising Teacher',
        'cooperating_teacher' => 'Cooperating Teacher',
        'student'             => 'Student',
        default               => ucfirst(str_replace('_', ' ', (string) $user->role)),
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Profile – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex flex-col bg-slate-50 text-slate-900 antialiased">

    @switch($user->role)
        @case('coordinator')         @include('coordinator.partials.navbar') @break
        @case('supervisor')          <x-supervisor-nav /> @break
        @case('program_head')        @include('program-head.partials.navbar') @break
        @case('supervising_teacher') @include('supervising-teacher.partials.navbar') @break
    @endswitch

    <div class="max-w-screen-xl mx-auto w-full px-4 sm:px-6 lg:px-8 pt-8">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Profile Settings</h1>
        <p class="text-sm text-slate-400 mt-0.5">Update your account details and password.</p>
    </div>

    <main class="flex-1 w-full">
        @include('profile._form')
    </main>

    <footer class="mt-8 border-t border-slate-100 bg-white">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row items-center justify-between gap-2">
            <p class="text-[11px] text-slate-400">&copy; {{ date('Y') }} UCU · College of Teacher Education. All rights reserved.</p>
            <div class="flex items-center gap-1.5">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                <span class="text-[11px] font-semibold text-slate-400">InternTrack v1.0 — System Online</span>
            </div>
        </div>
    </footer>

    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</body>
</html>
