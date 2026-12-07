{{-- resources/views/admin/term/edit.blade.php --}}
<x-admin-layout title="Current Semester">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Current Semester</h1>
        <p class="text-sm text-slate-400 mt-0.5">One setting for everyone. It decides which stage a student list import goes to.</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-2xl space-y-5">

                @if (session('success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
                @endif
                @error('semester')
                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">{{ $message }}</div>
                @enderror

                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Now</p>
                        <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $semester }} <span class="text-slate-400 font-semibold">&middot; {{ $stage }}</span></p>
                        @if ($setting)
                            <p class="text-xs text-slate-400 mt-1">
                                Set {{ $setting->updated_at->format('M d, Y g:i A') }}@if ($setting->updater) by {{ $setting->updater->name }}@endif
                            </p>
                        @else
                            <p class="text-xs font-semibold text-amber-600 mt-1">Not set yet. The calendar is being used until you save one.</p>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('admin.term.update') }}" class="space-y-3"
                          x-data="{ chosen: @js($semester), current: @js($semester) }"
                          @submit="if (chosen !== current && !confirm('Change the current semester to ' + chosen + '? Every student list import will follow it.')) { $event.preventDefault() }">
                        @csrf
                        @method('PUT')

                        @foreach ($options as $option)
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3 cursor-pointer hover:border-blue-300">
                                <input type="radio" name="semester" value="{{ $option }}" x-model="chosen" class="mt-1 text-blue-600 focus:ring-blue-300">
                                <span>
                                    <span class="block text-sm font-bold text-slate-800">{{ $option }}</span>
                                    <span class="block text-xs text-slate-500">
                                        {{ $option === \App\Models\TermSetting::FIRST ? 'Field Study (Field Study 1 and 2). New student lists become Field Study students.' : 'Internship. Students who finished Field Study move to Internship.' }}
                                    </span>
                                </span>
                            </label>
                        @endforeach

                        <button class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Save</button>
                    </form>
                </div>

                <p class="text-xs text-slate-400">
                    This does not open or close submissions. The coordinator's Field Study and Internship stage dates still decide when students can submit.
                    Every change is recorded in the activity log.
                </p>

            </div>
        </div>
    </div>
</x-admin-layout>