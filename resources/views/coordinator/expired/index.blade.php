{{-- resources/views/coordinator/expired/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Expired Attendance – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $field = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none';
    $fmt   = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('g:i A') : '—';
    $chip  = fn ($on) => $on ? 'bg-blue-600 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50';

    // Entries that already had a Time Out when they expired
    $outStatuses = [
        \App\Models\DailyLog::STATUS_WAITING_TIMEOUT,
        \App\Models\DailyLog::STATUS_AWAITING_TEACHER,
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Expired Attendance</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            Entries that waited 15 days for the Student Head or Cooperating Teacher. They count nothing until you decide.
        </p>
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

    {{-- Tabs and school filter --}}
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('coordinator.expired.index') }}"
           class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $chip($tab === 'pending') }}">
            Needs decision <span class="opacity-70">({{ $pendingCount }})</span>
        </a>
        <a href="{{ route('coordinator.expired.index', ['tab' => 'decided']) }}"
           class="px-3 py-1.5 rounded-lg text-xs font-semibold {{ $chip($tab === 'decided') }}">
            Decided (last 50)
        </a>

        @if ($tab === 'pending' && $schools->isNotEmpty())
            <form method="GET" class="ml-auto">
                <select name="school" onchange="this.form.submit()"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs text-slate-700 bg-white outline-none">
                    <option value="">All schools</option>
                    @foreach ($schools as $s)
                        <option value="{{ $s->id }}" @selected($schoolId === $s->id)>{{ $s->school_name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>

    @if ($tab === 'pending')

        @forelse ($pendingGroups as $schoolName => $logs)
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-800">{{ $schoolName }}</h2>
                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">{{ $logs->count() }}</span>
                </div>

                <div class="divide-y divide-slate-50">
                    @foreach ($logs as $log)
                        @php
                            $s          = $log->student;
                            $hasOut     = in_array($log->expired_from, $outStatuses, true) && $log->time_out;
                            $inValue    = \Carbon\Carbon::parse($log->requested_time_in ?: $log->time_in)->format('H:i');
                            $outValue   = $hasOut ? \Carbon\Carbon::parse($log->time_out)->format('H:i') : '';

                            $waitingLabel = match ($log->expired_from) {
                                \App\Models\DailyLog::STATUS_WAITING_TIMEOUT  => 'Time Out was waiting',
                                \App\Models\DailyLog::STATUS_AWAITING_TEACHER => 'Waiting for Cooperating Teacher to confirm',
                                default                                       => 'Time In was waiting',
                            };
                        @endphp

                        <div class="p-5" x-data="{ mode: null }">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-slate-800">
                                        {{ $s?->full_name ?? 'Student' }}
                                        <span class="ml-1 text-xs font-normal text-slate-400">{{ $s?->student_number }}</span>
                                    </p>
                                    <p class="text-xs text-slate-500 mt-0.5">{{ $s?->program }} · Block {{ $s?->block ?: '—' }}</p>

                                    <p class="text-sm text-slate-700 mt-2">
                                        {{ $log->date->format('D, M j, Y') }} ·
                                        @if ($hasOut)
                                            In <span class="font-semibold">{{ $fmt($log->time_in) }}</span>
                                            → Out <span class="font-semibold">{{ $fmt($log->time_out) }}</span>
                                        @else
                                            Tapped Time In at <span class="font-semibold">{{ $fmt($log->requested_time_in ?: $log->time_in) }}</span>
                                            <span class="text-xs text-slate-400">(no Time Out)</span>
                                        @endif
                                    </p>

                                    <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                                        <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
                                            Waited since {{ $log->review_started_at?->format('M j') }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 ring-1 ring-amber-200">
                                            Expired {{ $log->expired_at?->diffForHumans() }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 ring-1 ring-blue-200">
                                            {{ $waitingLabel }}
                                        </span>
                                        @if ($log->auto_closed)
                                            <span class="px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 ring-1 ring-violet-200">Closed automatically at {{ $fmt($log->time_out) }}</span>
                                        @endif
                                    </div>

                                    @if ($log->edit_reason)
                                        <p class="text-xs text-slate-400 mt-2">{{ $log->edit_reason }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($hasOut)
                                        <form method="POST" action="{{ route('coordinator.expired.accept', $log) }}"
                                              onsubmit="return confirm('Accept these times as they are?');">
                                            @csrf
                                            <button class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Accept as is</button>
                                        </form>
                                    @endif
                                    <button type="button" @click="mode = mode === 'edit' ? null : 'edit'"
                                            class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold">Edit times</button>
                                    <button type="button" @click="mode = mode === 'reject' ? null : 'reject'"
                                            class="px-4 py-2 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold">Reject</button>
                                </div>
                            </div>

                            @unless ($hasOut)
                                <p class="mt-3 text-xs text-slate-400">
                                    The student never sent a Time Out, so "Accept as is" is not possible. Enter both times or reject.
                                </p>
                            @endunless

                            {{-- Edit --}}
                            <form method="POST" action="{{ route('coordinator.expired.edit', $log) }}" x-show="mode === 'edit'" x-cloak
                                  class="mt-4 pt-4 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3 max-w-4xl">
                                @csrf
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 mb-1">Time In</label>
                                    <input type="time" name="time_in" required min="06:00" max="17:00" value="{{ $inValue }}" class="{{ $field }}">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 mb-1">Time Out</label>
                                    <input type="time" name="time_out" required min="06:00" max="17:00" value="{{ $outValue }}" class="{{ $field }}">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
                                    <input type="text" name="reason" required minlength="3" maxlength="255" class="{{ $field }}">
                                </div>
                                <div class="sm:col-span-4 flex gap-2">
                                    <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Save and count</button>
                                    <button type="button" @click="mode = null" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
                                </div>
                            </form>

                            {{-- Reject --}}
                            <form method="POST" action="{{ route('coordinator.expired.reject', $log) }}" x-show="mode === 'reject'" x-cloak
                                  class="mt-4 pt-4 border-t border-slate-100 max-w-xl space-y-3">
                                @csrf
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
                                    <input type="text" name="reason" required minlength="3" maxlength="255" class="{{ $field }}">
                                </div>
                                <div class="flex gap-2">
                                    <button class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">Reject entry</button>
                                    <button type="button" @click="mode = null" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
                                </div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-100 p-10 text-center text-sm text-slate-400 italic">
                Nothing is waiting for your decision.
            </div>
        @endforelse

    @else

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            @if ($decided->isEmpty())
                <p class="p-6 text-sm text-slate-400 italic">No expired entry has been decided yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-400 text-xs uppercase tracking-wide border-b border-slate-100">
                                <th class="py-3 px-6 font-semibold">Student</th>
                                <th class="py-3 px-4 font-semibold">School</th>
                                <th class="py-3 px-4 font-semibold">Date</th>
                                <th class="py-3 px-4 font-semibold">Time</th>
                                <th class="py-3 px-4 font-semibold">Hours</th>
                                <th class="py-3 px-4 font-semibold">Decision</th>
                                <th class="py-3 px-6 font-semibold">Decided</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @foreach ($decided as $log)
                                @php
                                    $cls = match ($log->expired_decision) {
                                        'rejected' => 'bg-red-50 text-red-700 ring-red-200',
                                        'edited'   => 'bg-blue-50 text-blue-700 ring-blue-200',
                                        default    => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                                    };
                                @endphp
                                <tr>
                                    <td class="py-3 px-6 font-medium text-slate-700">{{ $log->student?->full_name }}</td>
                                    <td class="py-3 px-4 text-slate-600">{{ $log->deployment?->partnerSchool?->school_name ?? '—' }}</td>
                                    <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $log->date->format('M j, Y') }}</td>
                                    <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $fmt($log->time_in) }} – {{ $fmt($log->time_out) }}</td>
                                    <td class="py-3 px-4 font-semibold text-slate-700">{{ $log->expired_decision === 'rejected' ? '—' : $log->hours_rendered }}</td>
                                    <td class="py-3 px-4">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $cls }}">{{ ucfirst($log->expired_decision) }}</span>
                                        @if ($log->edit_reason || $log->cancel_reason)
                                            <p class="text-[11px] text-slate-400 mt-1 max-w-xs">{{ $log->expired_decision === 'rejected' ? $log->cancel_reason : $log->edit_reason }}</p>
                                        @endif
                                    </td>
                                    <td class="py-3 px-6 text-xs text-slate-500 whitespace-nowrap">
                                        {{ $log->expired_decided_at?->format('M j, Y') }}<br>
                                        {{ $log->expiredDecider?->first_name }} {{ $log->expiredDecider?->last_name }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    @endif

</main>

</body>
</html>