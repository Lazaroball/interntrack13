{{-- resources/views/coordinator/students/add.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Add Student – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

@php
    $input = 'w-full rounded-xl border-2 border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $label = 'block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5';
    $creds = session('credentials');
@endphp

<main class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <nav class="flex items-center gap-1.5 text-xs text-slate-400 mb-2">
            <a href="{{ route('coordinator.students.index') }}" class="hover:text-blue-600 font-medium">Students</a>
            <span>/</span>
            <span class="text-slate-500 font-medium">Add Student</span>
        </nav>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Add a student</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            For one student who is not on the Excel list. The account is made the same way as an imported one,
            for the current stage ({{ $stage }}).
        </p>
    </div>

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif

    @if ($creds)
        <div class="px-5 py-4 rounded-xl bg-blue-50 border border-blue-200 text-sm text-slate-700 space-y-1">
            <p class="font-bold text-blue-800">Login for {{ $creds['name'] }}</p>
            <p>Username: <span class="font-mono font-bold">{{ $creds['username'] }}</span></p>
            <p>Password: <span class="font-mono font-bold">{{ $creds['password'] }}</span></p>
            <p class="text-xs text-slate-500">The student must set a new password at the first login. Give these to the student now.</p>
        </div>
    @endif

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm space-y-0.5">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @if (empty($choices))
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-8 text-center">
            <p class="text-sm font-semibold text-slate-700">No program has blocks yet.</p>
            <p class="text-xs text-slate-400 mt-1">Ask the Admin to set the blocks first (Admin &rarr; Programs &rarr; Blocks).</p>
        </div>
    @else
        <form method="POST" action="{{ route('coordinator.students.add.store') }}"
              x-data="{ choices: @js($choices), program: @js(old('program', '')), block: @js(old('block', '')) }"
              class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div class="sm:col-span-2">
                    <label for="student_id" class="{{ $label }}">Student Id <span class="text-red-500">*</span></label>
                    <input id="student_id" name="student_id" value="{{ old('student_id') }}" required maxlength="30"
                           placeholder="e.g. 2023-1168" class="{{ $input }} font-mono">
                    <p class="mt-1 text-[11px] text-slate-400">This is the student's username. It needs at least 4 digits.</p>
                </div>

                <div>
                    <label for="last_name" class="{{ $label }}">Last name <span class="text-red-500">*</span></label>
                    <input id="last_name" name="last_name" value="{{ old('last_name') }}" required maxlength="100" class="{{ $input }}">
                </div>
                <div>
                    <label for="first_name" class="{{ $label }}">First name <span class="text-red-500">*</span></label>
                    <input id="first_name" name="first_name" value="{{ old('first_name') }}" required maxlength="100" class="{{ $input }}">
                </div>
                <div>
                    <label for="middle" class="{{ $label }}">Middle initial</label>
                    <input id="middle" name="middle" value="{{ old('middle') }}" maxlength="20" class="{{ $input }}">
                </div>
                <div>
                    <label for="sex" class="{{ $label }}">Sex</label>
                    <select id="sex" name="sex" class="{{ $input }}">
                        <option value="">—</option>
                        <option value="Male" @selected(old('sex') === 'Male')>Male</option>
                        <option value="Female" @selected(old('sex') === 'Female')>Female</option>
                    </select>
                </div>

                <div>
                    <label for="program" class="{{ $label }}">Program <span class="text-red-500">*</span></label>
                    <select id="program" name="program" x-model="program" @change="block = ''" required class="{{ $input }}">
                        <option value="">Choose a program</option>
                        @foreach ($choices as $program => $blocks)
                            <option value="{{ $program }}">{{ $program }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="block" class="{{ $label }}">Block <span class="text-red-500">*</span></label>
                    <select id="block" name="block" x-model="block" required :disabled="!program" class="{{ $input }}">
                        <option value="">Choose a block</option>
                        <template x-for="b in (choices[program] || [])" :key="b">
                            <option :value="b" x-text="'Block ' + b" :selected="b === block"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-xs text-slate-500 space-y-1">
                <p class="font-semibold text-slate-600">Login the student gets (same as the Excel import)</p>
                <p>Username: the Student Id. Password: the last name in capital letters plus the last 4 digits of the Student Id, for example <span class="font-mono">COSTALES1168</span>.</p>
                <p>The student sets an email and a new password at the first login.</p>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold">Add student</button>
                <a href="{{ route('coordinator.students.index') }}" class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Back to students</a>
            </div>
        </form>
    @endif
</main>

</body>
</html>
