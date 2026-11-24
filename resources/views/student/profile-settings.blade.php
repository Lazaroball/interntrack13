{{-- resources/views/student/profile-settings.blade.php --}}

<x-auth-layout title="Profile Settings" subtitle="Update your contact details and photo.">

    @if (session('success'))
        <div role="status" class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700 mb-4">
            {{ session('success') }}
        </div>
    @endif

    <form method="POST" action="{{ route('student.profile.settings.update') }}" enctype="multipart/form-data" novalidate>
        @csrf
        @method('PUT')

        @php
            $input = 'w-full px-3.5 py-2.5 rounded-xl border-2 text-sm text-slate-800 placeholder-slate-300 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
            $label = 'text-sm font-semibold text-slate-700 tracking-wide';
            $photoUrl = $user->profile_photo ? asset('storage/' . $user->profile_photo) : null;
        @endphp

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
                    <div class="w-20 h-20 rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center text-slate-300 text-xs">
                        <img x-show="preview" :src="preview" class="w-full h-full object-cover" alt="" x-cloak>
                        <template x-if="!preview">
                            @if ($photoUrl)
                                <img src="{{ $photoUrl }}" class="w-full h-full object-cover" alt="Current photo">
                            @else
                                <span>No photo</span>
                            @endif
                        </template>
                    </div>
                    <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png"
                           @change="preview = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null"
                           class="text-sm text-slate-600">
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

</x-auth-layout>