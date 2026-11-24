<x-auth-layout title="Complete Your Profile" subtitle="Add your photo and details before using InternTrack.">

    <form method="POST" action="{{ route('student.onboarding.store') }}" enctype="multipart/form-data" novalidate>
        @csrf
        <div class="flex flex-col gap-5">

            @php
                $input = 'w-full px-3.5 py-2.5 rounded-xl border-2 text-sm text-slate-800 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
                $label = 'text-sm font-semibold text-slate-700 tracking-wide';
            @endphp

            <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm">
                <p class="font-semibold text-slate-800">{{ $student->full_name }}</p>
                <p class="text-xs text-slate-500 mt-0.5">{{ $student->student_number }} · {{ $student->program }} · Year {{ $student->year_level }}</p>
            </div>

            {{-- Photo --}}
            <div class="flex flex-col gap-1.5" x-data="{ preview: null }">
                <label for="photo" class="{{ $label }}">Profile Picture <span class="text-blue-500">*</span></label>
                <div class="flex items-center gap-4">
                    <div class="w-20 h-20 rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center text-slate-300 text-xs">
                        <img x-show="preview" :src="preview" class="w-full h-full object-cover" alt="">
                        <span x-show="!preview">No photo</span>
                    </div>
                    <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png" required
                           @change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null"
                           class="text-sm text-slate-600">
                </div>
                <p class="text-xs text-slate-400">A clear face photo. JPG or PNG, max 2MB.</p>
                @error('photo') <p class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
            </div>

            {{-- Email --}}
            <div class="flex flex-col gap-1.5">
                <label for="email" class="{{ $label }}">Email <span class="text-blue-500">*</span></label>
                <input id="email" name="email" type="email" value="{{ old('email', $emailValue) }}" required
                       placeholder="you@gmail.com" class="{{ $input }} @error('email') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                @error('email') <p class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
            </div>

            {{-- Mobile --}}
            <div class="flex flex-col gap-1.5">
                <label for="mobile_number" class="{{ $label }}">Mobile Number <span class="text-blue-500">*</span></label>
                <input id="mobile_number" name="mobile_number" type="tel" value="{{ old('mobile_number', $user->mobile_number) }}" required
                       placeholder="09123456789" class="{{ $input }} @error('mobile_number') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                @error('mobile_number') <p class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
            </div>

            @if ($needsGender)
                <div class="flex flex-col gap-1.5">
                    <label for="gender" class="{{ $label }}">Sex <span class="text-blue-500">*</span></label>
                    <select id="gender" name="gender" required class="{{ $input }} border-slate-200 bg-white">
                        <option value="">Select</option>
                        @foreach (['Male', 'Female'] as $g)
                            <option value="{{ $g }}" @selected(old('gender') === $g)>{{ $g }}</option>
                        @endforeach
                    </select>
                    @error('gender') <p class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
                </div>
            @endif

            @if ($needsBlock)
                <div class="flex flex-col gap-1.5">
                    <label for="block" class="{{ $label }}">Block <span class="text-blue-500">*</span></label>
                    <select id="block" name="block" required class="{{ $input }} border-slate-200 bg-white">
                        <option value="">Select Block</option>
                        @foreach (range(1, 10) as $n)
                            <option value="{{ $n }}" @selected((string) old('block') === (string) $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                    @error('block') <p class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
                </div>
            @endif

            @if ($needsPassword)
                <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-700">
                    For your security, please replace your default password.
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="password" class="{{ $label }}">New Password <span class="text-blue-500">*</span></label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required
                           placeholder="Min. 8 characters" class="{{ $input }} @error('password') border-red-400 bg-red-50 @else border-slate-200 bg-white @enderror">
                    @error('password') <p class="text-xs font-medium text-red-500">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="password_confirmation" class="{{ $label }}">Confirm Password <span class="text-blue-500">*</span></label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required
                           class="{{ $input }} border-slate-200 bg-white">
                </div>
            @endif

            <button type="submit"
                    class="w-full py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-colors">
                Save &amp; Continue
            </button>
        </div>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-xs text-slate-400 hover:text-slate-600 hover:underline">Sign out</button>
    </form>

</x-auth-layout>