{{-- resources/views/student/profile-complete.blade.php --}}

<x-auth-layout title="Complete Your Profile" subtitle="Confirm your details to continue.">

    <form method="POST" action="{{ route('student.profile.complete.store') }}" novalidate>
        @csrf

        @php
            $input = 'w-full px-3.5 py-2.5 rounded-xl border-2 text-sm text-slate-800 placeholder-slate-300 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
            $label = 'text-sm font-semibold text-slate-700 tracking-wide';
        @endphp

        <div class="flex flex-col gap-5">

            {{-- Who you are (read only) --}}
            <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm text-slate-600">
                <p class="font-bold text-slate-800">{{ $student->full_name }}</p>
                <p class="text-xs mt-0.5">
                    Student ID {{ $student->student_number }} ·
                    {{ $student->program }} ·
                    Year {{ $student->year_level }} ·
                    {{ $student->program_type }}
                </p>
            </div>

            {{-- Email --}}
            <div class="flex flex-col gap-1.5">
                <label for="email" class="{{ $label }}">
                    Email <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                </label>
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}"
                       placeholder="you@gmail.com" autocomplete="email" required autofocus
                       class="{{ $input }} @error('email') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                <p class="text-xs text-slate-400">Used to reset your password if you forget it.</p>
                @error('email')
                    <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p>
                @enderror
            </div>

            {{-- Block --}}
            <div class="flex flex-col gap-1.5">
                <label for="block" class="{{ $label }}">
                    Block <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                </label>
                <select id="block" name="block" required
                        class="{{ $input }} @error('block') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                    <option value="">Select Block</option>
                    @foreach (range(1, 10) as $number)
                        <option value="{{ $number }}" {{ (string) old('block', $student->block) === (string) $number ? 'selected' : '' }}>
                            {{ $number }}
                        </option>
                    @endforeach
                </select>
                @error('block')
                    <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p>
                @enderror
            </div>

            {{-- New password (first login only) --}}
            @if ($needsPassword)
                <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-700">
                    For your security, replace your default password before continuing.
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password" class="{{ $label }}">
                        New Password <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                    </label>
                    <div class="relative">
                        <input id="password" name="password" type="password" autocomplete="new-password" required
                               placeholder="Min. 8 characters"
                               class="{{ $input }} pr-10 @error('password') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                        <button type="button" data-toggle-password="password"
                                aria-label="Show password" aria-pressed="false"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600 focus:outline-none focus:text-blue-500">
                            {{-- eye --}}
                            <svg class="icon-eye w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            {{-- eye with slash --}}
                            <svg class="icon-eye-off w-5 h-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password_confirmation" class="{{ $label }}">
                        Confirm Password <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                    </label>
                    <div class="relative">
                        <input id="password_confirmation" name="password_confirmation" type="password"
                               autocomplete="new-password" required
                               class="{{ $input }} pr-10 border-slate-200 bg-white">
                        <button type="button" data-toggle-password="password_confirmation"
                                aria-label="Show password" aria-pressed="false"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600 focus:outline-none focus:text-blue-500">
                            <svg class="icon-eye w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <svg class="icon-eye-off w-5 h-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                        </button>
                    </div>
                </div>

                <script>
                    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
                        btn.addEventListener('click', function () {
                            var input = document.getElementById(btn.dataset.togglePassword);
                            var show = input.type === 'password';

                            input.type = show ? 'text' : 'password';
                            btn.querySelector('.icon-eye').classList.toggle('hidden', show);
                            btn.querySelector('.icon-eye-off').classList.toggle('hidden', !show);
                            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                        });
                    });
                </script>
            @endif

            {{-- Terms and Data Privacy Consent --}}
            <div class="flex flex-col gap-2">
                <p class="{{ $label }}">Terms and Data Privacy Consent</p>

                <div class="max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs leading-relaxed text-slate-600 space-y-2">
                    <p><strong>Data Privacy Notice (Republic Act No. 10173).</strong>
                       InternTrack is used by the College of Teacher Education to manage the
                       {{ $student->program_type }} program, including requirements, deployment,
                       attendance, activities, evaluations and grades.</p>
                    <p><strong>What we collect.</strong> Your name, Student ID, program, year level, block,
                       email address, mobile number, profile photo, attendance records and photos, submitted
                       requirements, and grades and evaluations.</p>
                    <p><strong>Why we collect it.</strong> To verify your identity, place you in a partner school,
                       record your teaching hours, evaluate your performance, communicate with you, and produce
                       academic records.</p>
                    <p><strong>Who can see it.</strong> The Coordinator, Supervisors, Program Heads and the
                       Cooperating Teacher and school of your assigned deployment, only as needed for their role.
                       We do not sell your data.</p>
                    <p><strong>How long we keep it.</strong> For as long as needed for your academic record and
                       as required by university policy. Archived records stay protected.</p>
                    <p><strong>Your rights.</strong> You may ask to see, correct or object to the processing of
                       your personal data by contacting the Coordinator.</p>
                    <p><strong>Your responsibilities.</strong> Keep your password private, submit only genuine
                       documents and attendance, and do not share your account.</p>
                </div>

                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" name="terms" value="1" {{ old('terms') ? 'checked' : '' }}
                           class="mt-0.5 w-4 h-4 rounded border-slate-300 text-blue-500 focus:ring-blue-400 focus:ring-2">
                    <span class="text-xs text-slate-600">
                        I have read and agree to the Terms and consent to the collection and processing of
                        my personal data as described above.
                    </span>
                </label>
                @error('terms')
                    <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white text-sm font-semibold
                           transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-2">
                Save and Continue
            </button>
        </div>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-xs text-slate-400 hover:text-slate-600 hover:underline">Sign out</button>
    </form>

</x-auth-layout>