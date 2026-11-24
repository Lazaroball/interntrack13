{{-- resources/views/coordinator/student-heads/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Heads – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $field = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none';

    $typeStyle = [
        'Private School'    => 'bg-violet-50 text-violet-700 ring-violet-200',
        'Elementary School' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'Secondary School'  => 'bg-blue-50 text-blue-700 ring-blue-200',
        'Other'             => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6"
      x-data="{
          search: '',
          index: @js($searchIndex),
          q() { return this.search.trim().toLowerCase(); },
          matches(name) { return this.q() === '' || name.includes(this.q()); },
          visible(type) { return (this.index[type] || []).filter(s => this.matches(s.name)).length; },
          total() { return Object.keys(this.index).reduce((n, t) => n + this.visible(t), 0); }
      }">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Student Heads</h1>
            <p class="text-sm text-slate-400 mt-0.5">
                One Student Head per partner school, program and block checks Time In and Time Out. Only accepted students deployed at that school can be chosen.
            </p>
        </div>

        <a href="{{ route('coordinator.student-heads.list') }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-sm">
            List of Student Heads
        </a>
    </div>

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- Search (filters as you type) --}}
    @if ($typeSections->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4">
            <div class="relative max-w-xl">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 pointer-events-none text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.602 10.602Z" /></svg>
                </span>
                <input type="text" x-model="search" placeholder="Search a school by name..."
                       class="w-full pl-10 pr-20 py-2.5 rounded-xl border border-slate-200 text-sm text-slate-700 placeholder-slate-400 outline-none focus:ring-4 focus:ring-blue-100 focus:border-blue-500">
                <button type="button" x-show="search !== ''" x-cloak @click="search = ''"
                        class="absolute inset-y-0 right-0 pr-4 text-xs font-semibold text-slate-400 hover:text-slate-600">Clear</button>
            </div>
            <p class="text-[11px] text-slate-400 mt-2" x-show="search !== ''" x-cloak>
                <span x-text="total()"></span> school(s) match.
            </p>
        </div>
    @endif

    {{-- Sections by school type --}}
    @forelse ($typeSections as $section)
        <section x-show="visible(@js($section['type'])) > 0" class="space-y-3">

            <div class="flex items-center gap-2">
                <h2 class="text-sm font-bold uppercase tracking-widest text-slate-500">{{ $section['type'] }}</h2>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold ring-1 {{ $typeStyle[$section['type']] ?? $typeStyle['Other'] }}"
                      x-text="visible(@js($section['type']))"></span>
            </div>

            @foreach ($section['schools'] as $school)
                <div class="bg-white rounded-2xl border {{ $school['attention'] > 0 ? 'border-amber-300' : 'border-slate-100' }} shadow-sm shadow-blue-50 overflow-hidden"
                     x-data="{ open: {{ $school['attention'] > 0 ? 'true' : 'false' }} }"
                     x-show="matches(@js(mb_strtolower($school['name'])))">

                    {{-- School header (dropdown toggle) --}}
                    <button type="button" @click="open = !open"
                            class="w-full flex flex-wrap items-center justify-between gap-3 px-6 py-4 text-left hover:bg-slate-50/60">
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-slate-800 truncate">{{ $school['name'] }}</h3>
                            <p class="text-xs text-slate-400 mt-0.5">
                                {{ $school['with_head'] }} of {{ $school['total'] }} program/block{{ $school['total'] === 1 ? '' : 's' }} with a Student Head
                            </p>
                        </div>

                        <div class="flex items-center gap-2">
                            @if ($school['attention'] > 0)
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-700 ring-1 ring-amber-200">
                                    {{ $school['attention'] }} need attention
                                </span>
                            @endif
                            @if ($school['with_head'] < $school['total'])
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-50 text-red-600 ring-1 ring-red-200">
                                    {{ $school['total'] - $school['with_head'] }} without head
                                </span>
                            @endif
                            <svg class="w-4 h-4 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''"
                                 xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </div>
                    </button>

                    {{-- Program + block rows --}}
                    <div x-show="open" x-cloak class="border-t border-slate-100 divide-y divide-slate-100">
                        @foreach ($school['slots'] as $b)
                            @php $active = $b['active']; @endphp

                            <div class="px-6 py-4" x-data="{ formOpen: false, type: 'permanent' }">

                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">{{ $b['program'] }} · Block {{ $b['block'] }}</h4>
                                        <p class="text-xs text-slate-400 mt-0.5">{{ $b['students'] }} eligible student{{ $b['students'] === 1 ? '' : 's' }}</p>

                                        @foreach ($b['flagged'] as $f)
                                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs font-semibold text-red-600">
                                                <span>{{ $f->student?->full_name }} is no longer deployed at this school and was removed as Student Head. Assign a new head.</span>
                                                <form method="POST" action="{{ route('coordinator.student-heads.dismiss-flag', $f) }}">
                                                    @csrf @method('PATCH')
                                                    <button class="underline text-slate-400 hover:text-slate-600">Dismiss</button>
                                                </form>
                                            </div>
                                        @endforeach

                                        @if ($b['reports']->isNotEmpty())
                                            <div class="mt-2 space-y-1.5">
                                                <p class="text-xs font-semibold text-amber-600">
                                                    {{ $b['reports']->count() }} open "head unavailable" report{{ $b['reports']->count() === 1 ? '' : 's' }}. Assigning a head closes them.
                                                </p>
                                                @foreach ($b['reports'] as $hr)
                                                    <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                                        <span>{{ $hr->reporter?->full_name ?? 'A student' }}: {{ $hr->reason_label }}{{ $hr->note ? ' – ' . $hr->note : '' }} ({{ $hr->created_at->format('M j, g:i A') }})</span>
                                                        <form method="POST" action="{{ route('coordinator.student-heads.reports.dismiss', $hr) }}">
                                                            @csrf @method('PATCH')
                                                            <button class="underline text-slate-400 hover:text-slate-600">Close without changing the head</button>
                                                        </form>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if ($active)
                                            <p class="mt-2 text-sm text-slate-700">
                                                Head: <span class="font-semibold">{{ $active->student?->full_name }}</span>
                                                <span class="inline-flex ml-1 px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1
                                                    {{ $active->is_temporary ? 'bg-violet-50 text-violet-700 ring-violet-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200' }}">
                                                    {{ $active->is_temporary ? 'Temporary until ' . $active->ends_at?->format('M j, Y') : 'Permanent' }}
                                                </span>
                                            </p>
                                            @if ($b['suspended'])
                                                <p class="text-xs text-slate-400 mt-1">
                                                    {{ $b['suspended']->student?->full_name }} returns as head when the temporary period ends.
                                                </p>
                                            @endif
                                        @else
                                            <p class="mt-2 text-sm font-semibold text-red-600">No Student Head. A Cooperating Teacher reviews this block's attendance.</p>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="formOpen = !formOpen"
                                                class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">
                                            {{ $active ? 'Replace head' : 'Assign head' }}
                                        </button>
                                        @if ($active)
                                            <form method="POST" action="{{ route('coordinator.student-heads.end', $active) }}"
                                                  onsubmit="return confirm('Remove this Student Head?');">
                                                @csrf @method('PATCH')
                                                <button class="px-4 py-2 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold">Remove</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>

                                <form method="POST" action="{{ route('coordinator.student-heads.assign') }}" x-show="formOpen" x-cloak
                                      class="mt-4 pt-4 border-t border-slate-100 space-y-3 max-w-xl">
                                    @csrf
                                    <input type="hidden" name="partner_school_id" value="{{ $school['id'] }}">
                                    <input type="hidden" name="program" value="{{ $b['program'] }}">
                                    <input type="hidden" name="block" value="{{ $b['block'] }}">

                                    <div>
                                        <label class="block text-xs font-semibold text-slate-500 mb-1">Student</label>
                                        <select name="student_id" required class="{{ $field }}">
                                            <option value="">Select a student</option>
                                            @foreach ($b['candidates'] as $s)
                                                <option value="{{ $s->id }}">{{ $s->last_name }}, {{ $s->first_name }} ({{ $s->student_number }})</option>
                                            @endforeach
                                        </select>
                                        @if ($b['candidates']->isEmpty())
                                            <p class="text-xs text-amber-600 mt-1">No eligible student left in this block at this school.</p>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-5">
                                        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                            <input type="radio" name="type" value="permanent" x-model="type" class="text-blue-600"> Permanent
                                        </label>
                                        <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                                            <input type="radio" name="type" value="temporary" x-model="type" class="text-blue-600"> Temporary
                                        </label>
                                    </div>

                                    <div x-show="type === 'temporary'" x-cloak>
                                        <label class="block text-xs font-semibold text-slate-500 mb-1">Serves until</label>
                                        <input type="date" name="ends_at" min="{{ $today }}" class="{{ $field }}">
                                        <p class="text-[11px] text-slate-400 mt-1">The current head returns automatically after this date.</p>
                                    </div>

                                    <p class="text-[11px] text-slate-400" x-show="type === 'permanent'">
                                        A permanent head ends the current head's role for this block at this school.
                                    </p>

                                    <div class="flex gap-2">
                                        <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Save</button>
                                        <button type="button" @click="formOpen = false" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Cancel</button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @empty
        <div class="bg-white rounded-2xl border border-slate-100 p-10 text-center text-sm text-slate-400 italic">
            No schools yet. A school appears here once it has an accepted student deployed there with a program and a block.
        </div>
    @endforelse

    @if ($typeSections->isNotEmpty())
        <div x-show="total() === 0" x-cloak
             class="bg-white rounded-2xl border border-slate-100 p-10 text-center text-sm text-slate-400 italic">
            No school matches "<span x-text="search"></span>".
        </div>
    @endif

    {{-- Entries recorded by a head with the camera --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-800">Recorded by a Student Head (last 30 days)</h2>
            <p class="text-xs text-slate-400 mt-0.5">Lost-phone entries with the live-camera photo. Photos are deleted a month after the student finishes the stage.</p>
        </div>

        @if ($recorded->isEmpty())
            <p class="p-6 text-sm text-slate-400 italic">Nothing recorded yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-slate-400 text-xs uppercase tracking-wide border-b border-slate-100">
                            <th class="py-3 px-6 font-semibold">Student</th>
                            <th class="py-3 px-4 font-semibold">Date</th>
                            <th class="py-3 px-4 font-semibold">Time</th>
                            <th class="py-3 px-4 font-semibold">Hours</th>
                            <th class="py-3 px-4 font-semibold">Recorded by</th>
                            <th class="py-3 px-4 font-semibold">Reason</th>
                            <th class="py-3 px-6 font-semibold">Photo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($recorded as $log)
                            <tr>
                                <td class="py-3 px-6 font-medium text-slate-700">{{ $log->student?->full_name }}</td>
                                <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $log->date->format('M j, Y') }}</td>
                                <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
                                    {{ \Carbon\Carbon::parse($log->time_in)->format('g:i A') }} – {{ $log->time_out ? \Carbon\Carbon::parse($log->time_out)->format('g:i A') : '—' }}
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-700">{{ $log->hours_rendered }}</td>
                                <td class="py-3 px-4 text-slate-600">{{ $log->recorder?->full_name ?? '—' }}</td>
                                <td class="py-3 px-4 text-xs text-slate-500">{{ $log->edit_reason }}</td>
                                <td class="py-3 px-6">
                                    @if ($log->has_photo)
                                        <a href="{{ route('coordinator.student-heads.photo', $log) }}" target="_blank" class="text-blue-600 hover:underline text-xs font-semibold">View</a>
                                    @else
                                        <span class="text-xs text-slate-400">Removed</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

</main>

</body>
</html>