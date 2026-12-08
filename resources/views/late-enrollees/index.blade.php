<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Late Enrollees – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($prefix === 'coordinator' ? 'coordinator.partials.navbar' : 'program-head.partials.navbar')

@php
    $card  = 'bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6';
    $input = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
@endphp

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $prefix === 'coordinator' ? 'Coordinator' : 'Program Head' }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800">Late Enrollee Accounts</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            Username is the Student ID. Default password is LASTNAME + last 4 digits of the ID (e.g. COSTALES1168).
            Students add a photo and complete their info on first login.
        </p>
    </div>

    @if ($codes !== null && $codes === [])
        <div class="bg-amber-50 border border-amber-200 text-amber-700 text-sm font-medium px-4 py-3 rounded-xl">
            Your account has no program (course code) assigned. Please ask the administrator to set it.
        </div>
    @endif

    @if (session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold px-4 py-3 rounded-xl">{{ session('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm font-medium px-4 py-3 rounded-xl">
            <ul class="list-disc list-inside">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    @if (session('summary'))
        @php $s = session('summary'); @endphp
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-center">
            @foreach (['total' => 'Total', 'created' => 'Created', 'duplicate' => 'Duplicate', 'archived' => 'Archived', 'invalid' => 'Invalid'] as $k => $l)
                <div class="{{ $card }} !p-4"><p class="text-2xl font-extrabold text-slate-800">{{ $s[$k] + ($k === 'invalid' ? $s['failed'] : 0) }}</p><p class="text-xs font-semibold text-slate-400">{{ $l }}</p></div>
            @endforeach
        </div>
    @endif

    @if (session('rowErrors') && count(session('rowErrors')))
        <div class="{{ $card }}">
            <h2 class="text-sm font-bold text-slate-800 mb-2">Skipped rows</h2>
            <ul class="text-sm text-slate-600 space-y-1 max-h-64 overflow-y-auto">
                @foreach (session('rowErrors') as $e)<li>• {{ $e }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Excel --}}
        <div class="{{ $card }} space-y-4">
            <h2 class="text-sm font-bold text-slate-800">Upload Excel</h2>
            <p class="text-xs text-slate-400">Choose the program and block first. Columns: Student Id, Last name, First Name, Mi, Course, Sex Of birth (Year is optional). Max 5MB.</p>
            <form action="{{ route("$prefix.late-enrollees.upload") }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @include('partials.block-picker', ['choices' => $choices, 'programField' => 'program'])
                <input type="file" name="file" accept=".xlsx,.xls,.csv" required class="text-sm text-slate-600">
                <div class="flex gap-3">
                    <button @disabled(empty($choices)) class="disabled:bg-slate-300 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Upload &amp; Create</button>
                    <a href="{{ route("$prefix.late-enrollees.template") }}" class="px-5 py-2.5 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-sm font-semibold">Template</a>
                </div>
            </form>
        </div>

        {{-- Manual --}}
        <div class="{{ $card }}">
            <h2 class="text-sm font-bold text-slate-800 mb-4">Add Manually</h2>
            <form action="{{ route("$prefix.late-enrollees.store") }}" method="POST" class="grid grid-cols-2 gap-3">
                @csrf
                <input name="student_number" value="{{ old('student_number') }}" placeholder="Student ID" required class="{{ $input }} col-span-2">
                <input name="last_name" value="{{ old('last_name') }}" placeholder="Last name" required class="{{ $input }}">
                <input name="first_name" value="{{ old('first_name') }}" placeholder="First name" required class="{{ $input }}">
                <input name="middle_name" value="{{ old('middle_name') }}" placeholder="MI" class="{{ $input }}">
                <select name="gender" required class="{{ $input }}">
                    <option value="">Sex</option>
                    @foreach (['Male', 'Female'] as $g)<option value="{{ $g }}" @selected(old('gender') === $g)>{{ $g }}</option>@endforeach
                </select>
                <div class="col-span-2">
                    @include('partials.block-picker', ['choices' => $choices, 'programField' => 'course'])
                </div>
                <p class="rounded-lg bg-slate-50 px-3 py-2.5 text-xs font-semibold text-slate-500">
                    Stage: {{ \App\Models\TermSetting::stage() }} ({{ \App\Models\TermSetting::semester() }})
                </p>
                <button @disabled(empty($choices)) class="col-span-2 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:bg-slate-300 text-white text-sm font-semibold">Create Account</button>
            </form>
        </div>
    </div>

    {{-- Recent --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100"><h2 class="text-sm font-bold text-slate-800">Recent Late Enrollees</h2></div>
        @if ($recent->isEmpty())
            <p class="text-center text-sm text-slate-400 py-10">No late enrollees yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-widest text-slate-400">
                        <th class="px-6 py-3">Student ID</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Course</th><th class="px-4 py-3">Year</th><th class="px-4 py-3">First login</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($recent as $st)
                            <tr>
                                <td class="px-6 py-3 font-mono">{{ $st->student_number }}</td>
                                <td class="px-4 py-3">{{ $st->full_name }}</td>
                                <td class="px-4 py-3">{{ $st->program }}</td>
                                <td class="px-4 py-3">{{ $st->year_level }}</td>
                                <td class="px-4 py-3">
                                    @if ($st->profile_completed_at)
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Onboarded</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-600 text-[11px] font-semibold">Not yet</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

</main>
</body>
</html>