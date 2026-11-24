@extends('teacher.layout')

@section('title', 'My Profile')

@php $field = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none'; @endphp

@section('content')
<div class="max-w-2xl mx-auto space-y-6">

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">My Profile</h1>
        <p class="text-sm text-slate-400 mt-1">School: {{ $teacher->partnerSchool?->school_name }} (set by the administrator)</p>
    </div>

    <form method="POST" action="{{ route('teacher.profile.update') }}"
          class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
        @csrf @method('PATCH')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">First name</label>
                <input type="text" name="first_name" required maxlength="100" value="{{ old('first_name', $user->first_name) }}" class="{{ $field }}">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Last name</label>
                <input type="text" name="last_name" required maxlength="100" value="{{ old('last_name', $user->last_name) }}" class="{{ $field }}">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Middle name <span class="font-normal">(optional)</span></label>
                <input type="text" name="middle_name" maxlength="100" value="{{ old('middle_name', $user->middle_name) }}" class="{{ $field }}">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Email</label>
                <input type="email" name="email" required maxlength="255" value="{{ old('email', $user->email) }}" class="{{ $field }}">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Mobile number</label>
                <input type="text" name="mobile_number" maxlength="20" value="{{ old('mobile_number', $user->mobile_number) }}" class="{{ $field }}">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Position</label>
                <input type="text" name="position" maxlength="100" value="{{ old('position', $teacher->position) }}" class="{{ $field }}">
            </div>
        </div>

        <button class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Save profile</button>
    </form>

    <form method="POST" action="{{ route('teacher.profile.password') }}"
          class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
        @csrf @method('PUT')

        <h2 class="text-sm font-bold text-slate-800">Change password</h2>

        @if ($errors->passwordUpdate->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                @foreach ($errors->passwordUpdate->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Current password</label>
            <input type="password" name="current_password" required autocomplete="current-password" class="{{ $field }}">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">New password</label>
                <input type="password" name="password" required minlength="8" autocomplete="new-password" class="{{ $field }}">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-500 mb-1">Confirm new password</label>
                <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" class="{{ $field }}">
            </div>
        </div>

        <button class="px-5 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">Change password</button>
    </form>
</div>
@endsection