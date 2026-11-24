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
                    <input id="password" name="password" type="password" autocomplete="new-password" required
                           placeholder="Min. 8 characters"
                           class="{{ $input }} @error('password') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                    @error('password')
                        <p role="alert" class="text-xs font-medium text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password_confirmation" class="{{ $label }}">
                        Confirm Password <span class="text-blue-500 font-bold" aria-hidden="true">*</span>
                    </label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           autocomplete="new-password" required
                           class="{{ $input }} border-slate-200 bg-white">
                </div>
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
                       your personal data by contacting the Coordinator or the University Data Protection Officer.</p>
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