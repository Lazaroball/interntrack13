{{-- resources/views/admin/term/edit.blade.php --}}
<x-admin-layout title="Stage Dates">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Stage Dates</h1>
        <p class="text-sm text-slate-400 mt-0.5">Field Study and Internship dates for school year {{ $schoolYear }}.</p>
    </x-slot>

    @php
        $badge = [
            'upcoming' => ['Upcoming', 'bg-slate-100 text-slate-600'],
            'running'  => ['Running', 'bg-emerald-50 text-emerald-700'],
            'closing'  => ['Ended, closing week', 'bg-amber-50 text-amber-700'],
            'closed'   => ['Closed', 'bg-slate-100 text-slate-500'],
        ];
    @endphp

    <div class="py-8">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="max-w-3xl space-y-5">

                @if (session('success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
                @endif
                @if ($errors->any())
                    <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600 space-y-1">
                        @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
                    </div>
                @endif

                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Now</p>
                    <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $stage }} <span class="text-slate-400 font-semibold">&middot; {{ $semester }}</span></p>
                    <p class="text-xs mt-1 {{ $hasDates ? 'text-slate-400' : 'font-semibold text-amber-600' }}">
                        {{ $hasDates ? 'Student list imports go to this stage. It follows the dates below.' : 'No dates set yet. The calendar is used until you save the dates below.' }}
                    </p>
                </div>

                <form method="POST" action="{{ route('admin.term.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    @foreach ($stages as $name)
                        @php $w = $windows->get($name); @endphp
                        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                            <div class="flex items-center justify-between gap-3 mb-4">
                                <div>
                                    <h2 class="text-base font-extrabold text-slate-800">{{ $name }}</h2>
                                    <p class="text-xs text-slate-400">{{ $name === 'Field Study' ? '1st Semester (Field Study 1 and 2)' : '2nd Semester' }}</p>
                                </div>
                                @if ($w)
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $badge[$w->state()][1] }}">{{ $badge[$w->state()][0] }}</span>
                                @else
                                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-semibold text-amber-700">Not set</span>
                                @endif
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 mb-1">Start date</label>
                                    <input type="date" name="dates[{{ $name }}][start_date]"
                                           value="{{ old("dates.{$name}.start_date", $w?->start_date?->format('Y-m-d')) }}"
                                           class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 mb-1">End date</label>
                                    <input type="date" name="dates[{{ $name }}][end_date]"
                                           value="{{ old("dates.{$name}.end_date", $w?->end_date?->format('Y-m-d')) }}"
                                           class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                                </div>
                            </div>

                            @if ($w)
                                <p class="text-[11px] text-slate-400 mt-3">
                                    @if ($w->closed_at)
                                        Closed on {{ $w->closed_at->format('M d, Y') }}: students who finished were archived.
                                    @else
                                        Closes on {{ $w->graceEnd()->format('M d, Y') }} ({{ $grace }} days after the end date). Students who finished are archived then.
                                    @endif
                                </p>
                            @endif
                        </div>
                    @endforeach

                    <button class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Save dates</button>
                </form>

                <ul class="text-xs text-slate-400 space-y-1 list-disc list-inside">
                    <li>The coordinator's Requirements and Activities dates can only be set inside these dates.</li>
                    <li>To give more time, change the end date. The closing week moves with it.</li>
                    <li>{{ $grace }} days after the end date, the stage closes. Students who finished are archived. Students who have not finished stay active.</li>
                    <li>Every change is recorded in the activity log.</li>
                </ul>
            </div>
        </div>
    </div>
</x-admin-layout>
