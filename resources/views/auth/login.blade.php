{{-- resources/views/auth/login.blade.php --}}

<x-auth-layout title="Sign In" subtitle="Enter your credentials to continue.">

    {{-- Session error (e.g. invalid credentials from controller) --}}
    @if (session('error'))
        <div role="alert"
             class="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50
                    px-4 py-3 text-sm text-red-600 mb-4">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2" stroke-linecap="round"
                 stroke-linejoin="round" class="mt-0.5 w-4 h-4 flex-shrink-0 text-red-500" aria-hidden="true">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                <line x1="12" y1="9" x2="12" y2="13"/>
                <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
            <span class="font-medium leading-snug">{{ session('error') }}</span>
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <div class="flex flex-col gap-5">

            {{-- Student ID or Email (the field is still named "email") --}}
            <div class="flex flex-col gap-1.5">
                <label for="email" class="text-sm font-semibold text-slate-700 tracking-wide">
                    Student ID <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                </label>
                <input
                    id="email"
                    name="email"
                    type="text"
                    value="{{ old('email') }}"
                    placeholder="Student ID"
                    autocomplete="username"
                    autocapitalize="none"
                    autofocus
                    required
                    class="w-full px-3.5 py-2.5 rounded-xl border-2 text-sm text-slate-800
                           placeholder-slate-300 outline-none transition-all duration-200
                           focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                           @error('email') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror"
                />
                @error('email')
                    <p role="alert" class="flex items-center gap-1.5 text-xs font-medium text-red-500">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                             stroke-linejoin="round" class="w-3.5 h-3.5 flex-shrink-0" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Password --}}
            <div class="flex flex-col gap-1.5">
                <label for="password" class="text-sm font-semibold text-slate-700 tracking-wide">
                    Password <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                </label>

                <div class="relative">
                    <input
                        id="password"
                        name="password"
                        type="password"
                        placeholder="••••••••"
                        autocomplete="current-password"
                        required
                        class="w-full pl-3.5 pr-11 py-2.5 rounded-xl border-2 text-sm text-slate-800
                               placeholder-slate-300 outline-none transition-all duration-200
                               focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                               @error('password') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror"
                    />

                    {{-- Show / hide password --}}
                    <button
                        type="button"
                        id="toggle-password"
                        aria-label="Show password"
                        aria-controls="password"
                        aria-pressed="false"
                        class="absolute inset-y-0 right-0 flex items-center px-3.5 rounded-r-xl
                               text-slate-400 hover:text-blue-600 transition-colors duration-150
                               focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-300">

                        {{-- Eye (password hidden, click to show) --}}
                        <svg id="icon-eye" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" class="w-5 h-5" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>

                        {{-- Eye off (password visible, click to hide) --}}
                        <svg id="icon-eye-off" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" class="w-5 h-5 hidden" aria-hidden="true">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                            <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                            <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                            <line x1="1" y1="1" x2="23" y2="23"/>
                        </svg>
                    </button>
                </div>

                @error('password')
                    <p role="alert" class="flex items-center gap-1.5 text-xs font-medium text-red-500">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                             stroke-linejoin="round" class="w-3.5 h-3.5 flex-shrink-0" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        {{ $message }}
                    </p>
                @enderror
            </div>

            {{-- Remember Me --}}
            <div class="flex items-center gap-2">
                <input
                    id="remember"
                    name="remember"
                    type="checkbox"
                    {{ old('remember') ? 'checked' : '' }}
                    class="w-4 h-4 rounded border-slate-300 text-blue-500
                           focus:ring-blue-400 focus:ring-2 cursor-pointer"
                />
                <label for="remember" class="text-sm text-slate-500 cursor-pointer select-none">
                    Remember me
                </label>
            </div>

            {{-- Submit --}}
            <button
                type="submit"
                class="w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700
                       active:bg-blue-800 text-white text-sm font-semibold
                       transition-colors duration-200 focus:outline-none
                       focus:ring-2 focus:ring-blue-400 focus:ring-offset-2">
                Sign In
            </button>

            {{-- Forgot Password --}}
            <p class="text-center text-xs text-slate-400">
                <a href="{{ route('password.request') }}"
                   class="text-blue-500 font-semibold hover:text-blue-600
                          hover:underline transition-colors duration-150">
                    Forgot Password?
                </a>
            </p>

        </div>
    </form>

    {{-- Show / hide password --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const input   = document.getElementById('password');
            const button  = document.getElementById('toggle-password');
            const iconOn  = document.getElementById('icon-eye');
            const iconOff = document.getElementById('icon-eye-off');

            if (! input || ! button) return;

            button.addEventListener('click', function () {
                const show = input.type === 'password';

                input.type = show ? 'text' : 'password';

                iconOn.classList.toggle('hidden', show);
                iconOff.classList.toggle('hidden', ! show);

                button.setAttribute('aria-pressed', show ? 'true' : 'false');
                button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');

                // Keep the cursor in the field after toggling
                input.focus();
            });
        });
    </script>

</x-auth-layout>