{{-- resources/views/admin/users/edit.blade.php --}}
<x-admin-layout title="Edit Account">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Edit Account</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $user->name }}</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <form method="POST" action="{{ route('admin.users.update', $user) }}"
                  x-data="{ loading: false, role: '{{ old('role', $user->role) }}' }"
                  @submit="loading = true">
                @csrf
                @method('PUT')

                <div class="space-y-6">

                    {{-- ── Account summary strip ── --}}
                    <div class="flex items-center gap-4 bg-blue-50 border border-blue-100 rounded-2xl px-5 py-4">
                        <div class="w-12 h-12 rounded-full bg-blue-600 flex items-center justify-center
                                    flex-shrink-0 text-white font-bold text-sm">
                            {{ strtoupper(substr($user->first_name, 0, 1) . substr($user->last_name, 0, 1)) }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-slate-800 truncate">{{ $user->name }}</p>
                            <p class="text-xs text-slate-500 truncate">{{ $user->email }}</p>
                        </div>
                        <div class="flex items-center gap-2 flex-shrink-0">
                            @if($user->status)
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-green-700
                                             bg-green-50 border border-green-200 rounded-full px-2.5 py-0.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>Active
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-red-600
                                             bg-red-50 border border-red-200 rounded-full px-2.5 py-0.5">
                                    <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>Inactive
                                </span>
                            @endif

                            @php
                                $roleBadge = match ($user->role) {
                                    'coordinator'         => ['Coordinator',         'bg-purple-50 text-purple-700 border-purple-200'],
                                    'program_head'        => ['Program Head',        'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                    'cooperating_teacher' => ['Cooperating Teacher', 'bg-amber-50 text-amber-700 border-amber-200'],
                                    default               => ['Supervisor',          'bg-blue-50 text-blue-700 border-blue-200'],
                                };
                            @endphp
                            <span class="inline-flex items-center rounded-full border px-2.5 py-0.5
                                         text-xs font-semibold {{ $roleBadge[1] }}">
                                {{ $roleBadge[0] }}
                            </span>
                        </div>
                    </div>

                    {{-- ── Personal Information ── --}}
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                        <div class="flex items-center gap-2.5 px-6 py-4 border-b border-slate-100 bg-slate-50">
                            <div class="w-6 h-6 rounded-md bg-blue-100 flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                     stroke="#3b82f6" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" class="w-3.5 h-3.5">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                    <circle cx="12" cy="7" r="4"/>
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold uppercase tracking-widest text-blue-600">Personal Information</h3>
                        </div>
                        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">

                            {{-- First Name --}}
                            <div>
                                <label for="first_name" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    First Name <span class="text-blue-500">*</span>
                                </label>
                                <input type="text" id="first_name" name="first_name"
                                       value="{{ old('first_name', $user->first_name) }}" required
                                       class="w-full rounded-lg border px-4 py-2.5 text-sm text-slate-800
                                              outline-none transition-all duration-150
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                              hover:border-blue-300
                                              {{ $errors->has('first_name') ? 'border-red-400 bg-red-50' : 'border-slate-200 bg-white' }}">
                                @error('first_name')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Last Name --}}
                            <div>
                                <label for="last_name" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Last Name <span class="text-blue-500">*</span>
                                </label>
                                <input type="text" id="last_name" name="last_name"
                                       value="{{ old('last_name', $user->last_name) }}" required
                                       class="w-full rounded-lg border px-4 py-2.5 text-sm text-slate-800
                                              outline-none transition-all duration-150
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                              hover:border-blue-300
                                              {{ $errors->has('last_name') ? 'border-red-400 bg-red-50' : 'border-slate-200 bg-white' }}">
                                @error('last_name')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Middle Name --}}
                            <div class="sm:col-span-2">
                                <label for="middle_name" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Middle Name <span class="text-slate-400 font-normal text-xs">(optional)</span>
                                </label>
                                <input type="text" id="middle_name" name="middle_name"
                                       value="{{ old('middle_name', $user->middle_name) }}"
                                       class="w-full rounded-lg border border-slate-200 bg-white px-4 py-2.5
                                              text-sm text-slate-800 outline-none
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                              hover:border-blue-300 transition-all duration-150">
                            </div>

                        </div>
                    </div>

                    {{-- ── Contact, Role & Status ── --}}
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                        <div class="flex items-center gap-2.5 px-6 py-4 border-b border-slate-100 bg-slate-50">
                            <div class="w-6 h-6 rounded-md bg-blue-100 flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                     stroke="#3b82f6" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" class="w-3.5 h-3.5">
                                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.61 3.18 2 2 0 0 1 3.59 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.91a16 16 0 0 0 6 6l.91-.91a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 21.73 16.92z"/>
                                </svg>
                            </div>
                            <h3 class="text-xs font-bold uppercase tracking-widest text-blue-600">Contact, Role & Status</h3>
                        </div>
                        <div class="px-6 py-5 grid grid-cols-1 sm:grid-cols-2 gap-5">

                            {{-- Email --}}
                            <div class="sm:col-span-2">
                                <label for="email" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Email Address <span class="text-blue-500">*</span>
                                </label>
                                <input type="email" id="email" name="email"
                                       value="{{ old('email', $user->email) }}" required
                                       class="w-full rounded-lg border px-4 py-2.5 text-sm text-slate-800
                                              outline-none transition-all duration-150
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                              hover:border-blue-300
                                              {{ $errors->has('email') ? 'border-red-400 bg-red-50' : 'border-slate-200 bg-white' }}">
                                @error('email')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Mobile Number --}}
                            <div>
                                <label for="mobile_number" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Mobile Number <span class="text-slate-400 font-normal text-xs">(optional)</span>
                                </label>
                                <input type="text" id="mobile_number" name="mobile_number"
                                       value="{{ old('mobile_number', $user->mobile_number) }}"
                                       placeholder="e.g. 09XXXXXXXXX"
                                       class="w-full rounded-lg border border-slate-200 bg-white px-4 py-2.5
                                              text-sm text-slate-800 placeholder:text-slate-400 outline-none
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                              hover:border-blue-300 transition-all duration-150">
                            </div>

                            {{-- Role --}}
                            <div>
                                <label for="role" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Role <span class="text-blue-500">*</span>
                                </label>
                                <div class="relative">
                                    <select id="role" name="role" required x-model="role"
                                            class="w-full appearance-none rounded-lg border px-4 py-2.5 text-sm
                                                   text-slate-700 outline-none bg-white transition-all duration-150
                                                   focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                                   hover:border-blue-300
                                                   {{ $errors->has('role') ? 'border-red-400' : 'border-slate-200' }}">
                                        <option value="coordinator"         @selected(old('role', $user->role) === 'coordinator')>Coordinator</option>
                                        <option value="supervisor"          @selected(old('role', $user->role) === 'supervisor')>Supervisor</option>
                                        <option value="program_head"        @selected(old('role', $user->role) === 'program_head')>Program Head</option>
                                        <option value="cooperating_teacher" @selected(old('role', $user->role) === 'cooperating_teacher')>Cooperating Teacher</option>
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 right-3 flex items-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                             stroke-linejoin="round" class="w-3.5 h-3.5 text-slate-400">
                                            <polyline points="6 9 12 15 18 9"/>
                                        </svg>
                                    </div>
                                </div>
                                @error('role')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Course Codes (Program Head only) --}}
                            <div class="sm:col-span-2" x-show="role === 'program_head'" style="display: none;">
                                <label for="course_codes" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Course Codes <span class="text-blue-500">*</span>
                                </label>
                                <input type="text" id="course_codes" name="course_codes"
                                       value="{{ old('course_codes', $user->programHead?->courseCodes?->pluck('course_code')->implode(', ')) }}"
                                       :required="role === 'program_head'"
                                       :disabled="role !== 'program_head'"
                                       placeholder="e.g. C234, C235"
                                       class="w-full rounded-lg border px-4 py-2.5 text-sm text-slate-800 uppercase
                                              placeholder:text-slate-400 placeholder:normal-case outline-none transition-all duration-150
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400 hover:border-blue-300
                                              {{ $errors->has('course_codes') ? 'border-red-400 bg-red-50' : 'border-slate-200 bg-white' }}">
                                <p class="mt-1 text-xs text-slate-400">
                                    Separate several codes with commas. They must match the Course Code in the student import file. The Program Head only sees students with these codes.
                                </p>
                                @error('course_codes')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Partner School (Cooperating Teacher only) --}}
                            <div class="sm:col-span-2" x-show="role === 'cooperating_teacher'" style="display: none;">
                                <label for="partner_school_id" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Partner School <span class="text-blue-500">*</span>
                                </label>
                                <div class="relative">
                                    <select id="partner_school_id" name="partner_school_id"
                                            :required="role === 'cooperating_teacher'"
                                            :disabled="role !== 'cooperating_teacher'"
                                            class="w-full appearance-none rounded-lg border px-4 py-2.5 text-sm
                                                   outline-none transition-all duration-150 bg-white
                                                   focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                                   hover:border-blue-300
                                                   {{ $errors->has('partner_school_id') ? 'border-red-400 bg-red-50 text-slate-800' : 'border-slate-200 text-slate-700' }}">
                                        <option value="">Select a school…</option>
                                        @foreach ($schools as $school)
                                            <option value="{{ $school->id }}"
                                                    @selected((string) old('partner_school_id', $user->cooperatingTeacher?->partner_school_id) === (string) $school->id)>
                                                {{ $school->school_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 right-3 flex items-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                             stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                             stroke-linejoin="round" class="w-3.5 h-3.5 text-slate-400">
                                            <polyline points="6 9 12 15 18 9"/>
                                        </svg>
                                    </div>
                                </div>
                                <p class="mt-1 text-xs text-slate-400">
                                    One Cooperating Teacher per school. They review the attendance of the students deployed at that school.
                                </p>
                                @error('partner_school_id')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Position (Cooperating Teacher only) --}}
                            <div class="sm:col-span-2" x-show="role === 'cooperating_teacher'" style="display: none;">
                                <label for="position" class="block text-sm font-semibold text-slate-700 mb-1.5">
                                    Position <span class="text-slate-400 font-normal text-xs">(optional)</span>
                                </label>
                                <input type="text" id="position" name="position"
                                       value="{{ old('position', $user->cooperatingTeacher?->position) }}"
                                       :disabled="role !== 'cooperating_teacher'"
                                       placeholder="e.g. Teacher III"
                                       class="w-full rounded-lg border border-slate-200 bg-white px-4 py-2.5
                                              text-sm text-slate-800 placeholder:text-slate-400 outline-none
                                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400
                                              hover:border-blue-300 transition-all duration-150">
                                @error('position')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                            {{-- Status --}}
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-semibold text-slate-700 mb-2">
                                    Account Status <span class="text-blue-500">*</span>
                                </label>
                                <div class="flex gap-4">
                                    <label class="flex items-center gap-2.5 cursor-pointer group">
                                        <input type="radio" name="status" value="1"
                                               @checked(old('status', $user->status ? '1' : '0') === '1')
                                               class="w-4 h-4 text-blue-600 border-slate-300
                                                      focus:ring-blue-300 cursor-pointer">
                                        <span class="text-sm font-medium text-slate-700 group-hover:text-green-700
                                                     transition-colors duration-150">
                                            🟢 Active
                                        </span>
                                    </label>
                                    <label class="flex items-center gap-2.5 cursor-pointer group">
                                        <input type="radio" name="status" value="0"
                                               @checked(old('status', $user->status ? '1' : '0') === '0')
                                               class="w-4 h-4 text-blue-600 border-slate-300
                                                      focus:ring-blue-300 cursor-pointer">
                                        <span class="text-sm font-medium text-slate-700 group-hover:text-red-600
                                                     transition-colors duration-150">
                                            🔴 Inactive
                                        </span>
                                    </label>
                                </div>
                                @error('status')
                                    <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
                                @enderror
                            </div>

                        </div>
                    </div>

                    {{-- ── Actions ── --}}
                    <div class="flex items-center justify-between gap-3">
                        <a href="{{ route('admin.users.index') }}"
                           class="rounded-lg border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold
                                  text-slate-600 hover:bg-slate-50 transition-colors duration-150">
                            Cancel
                        </a>
                        <button type="submit" :disabled="loading"
                                class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5
                                       text-sm font-semibold text-white shadow-sm hover:bg-blue-700
                                       active:bg-blue-800 disabled:opacity-50 disabled:cursor-not-allowed
                                       transition-all duration-150">
                            <svg x-show="loading" class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg"
                                 fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
                            </svg>
                            <span x-text="loading ? 'Saving…' : 'Save Changes'">Save Changes</span>
                        </button>
                    </div>

                </div>
            </form>
        </div>
    </div>
</x-admin-layout>