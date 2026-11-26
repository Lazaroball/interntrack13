{{-- resources/views/student/profile-settings.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Profile Settings – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $input    = 'w-full px-3.5 py-2.5 rounded-xl border-2 text-sm text-slate-800 placeholder-slate-300 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $label    = 'text-sm font-semibold text-slate-700 tracking-wide';
    $photoUrl = $user->profile_photo ? asset('storage/' . $user->profile_photo) : null;
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<main class="max-w-xl mx-auto px-4 sm:px-6 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Profile Settings</h1>
        <p class="text-sm text-slate-400 mt-1">Update your photo and contact details.</p>
    </div>

    @if (session('success'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">
            {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-600">
            Please fix the highlighted fields. Nothing was saved.
        </div>
    @endif

    <form method="POST" action="{{ route('student.profile.settings.update') }}" enctype="multipart/form-data" novalidate
          class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
        @csrf
        @method('PUT')

        <div class="flex flex-col gap-5">

            <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm text-slate-600">
                <p class="font-bold text-slate-800">{{ $student->full_name }}</p>
                <p class="text-xs mt-0.5">
                    Student ID {{ $student->student_number }} · {{ $student->program }} ·
                    Year {{ $student->year_level }} · Block {{ $student->block ?? '—' }}
                </p>
            </div>

            {{-- Photo --}}
            <div class="flex flex-col gap-1.5" x-data="{ preview: null }">
                <label for="photo" class="{{ $label }}">Profile Photo</label>
                <div class="flex items-center gap-4">
                    <div class="w-20 h-20 rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center text-slate-300 text-xs flex-shrink-0">
                        <img x-show="preview" x-cloak :src="preview" class="w-full h-full object-cover" alt="New photo preview">
                        @if ($photoUrl)
                            <img x-show="!preview" src="{{ $photoUrl }}" class="w-full h-full object-cover" alt="Current photo">
                        @else
                            <span x-show="!preview">No photo</span>
                        @endif
                    </div>
                    <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png"
                           @change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null"
                           class="text-sm text-slate-600 min-w-0">
                </div>
                <p class="text-xs text-slate-400">JPG or PNG, max 2MB. Leave empty to keep your current photo.</p>
                @error('photo') <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
            </div>

            {{-- Email --}}
            <div class="flex flex-col gap-1.5">
                <label for="email" class="{{ $label }}">Email <span class="text-blue-500">*</span></label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                       class="{{ $input }} @error('email') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                <p class="text-xs text-slate-400">Used to reset your password.</p>
                @error('email') <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
            </div>

            {{-- Mobile --}}
            <div class="flex flex-col gap-1.5">
                <label for="mobile_number" class="{{ $label }}">Mobile Number <span class="text-blue-500">*</span></label>
                <input id="mobile_number" name="mobile_number" type="tel" required placeholder="09123456789"
                       value="{{ old('mobile_number', $user->mobile_number) }}"
                       class="{{ $input }} @error('mobile_number') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                @error('mobile_number') <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
            </div>

            <button type="submit"
                    class="w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors">
                Save Changes
            </button>

            <a href="{{ route('student.profile') }}" class="text-center text-xs text-slate-400 hover:text-slate-600 hover:underline">
                Back to profile
            </a>
        </div>
    </form>

</main>

</body>
</html>