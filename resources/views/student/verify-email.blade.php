{{-- resources/views/student/verify-email.blade.php --}}

<x-auth-layout title="Verify Your Email" subtitle="One more step before you can use InternTrack.">

    @php
        $input = 'w-full px-3.5 py-2.5 rounded-xl border-2 text-sm text-slate-800 placeholder-slate-300 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
        $label = 'text-sm font-semibold text-slate-700 tracking-wide';
    @endphp

    <div class="flex flex-col gap-5">

        @if (session('success'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm font-semibold text-emerald-700">
                {{ session('success') }}
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm font-semibold text-red-600">
                {{ session('error') }}
            </div>
        @endif

        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-700">
            We verify your email so you can reset your password yourself if you ever forget it.
            Enter your own email, open the link we send, and you are in.
        </div>

        <form method="POST" action="{{ route('student.email.send') }}" class="flex flex-col gap-5" novalidate>
            @csrf

            <div class="flex flex-col gap-1.5">
                <label for="email" class="{{ $label }}">
                    Email <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                </label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
                       placeholder="you@gmail.com" autocomplete="email" required autofocus
                       class="{{ $input }} @error('email') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                @error('email')
                    <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-xl bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700">
                {{ $email !== '' && session('success') ? 'Send the link again' : 'Send verification link' }}
            </button>
        </form>

        <p class="text-xs text-slate-400 text-center">
            Wrong address? Type the correct one above and send again.
            The link works for 24 hours.
        </p>

        <form method="POST" action="{{ route('logout') }}" class="text-center">
            @csrf
            <button type="submit" class="text-xs font-semibold text-slate-500 hover:text-slate-700">Log out</button>
        </form>
    </div>

</x-auth-layout>
