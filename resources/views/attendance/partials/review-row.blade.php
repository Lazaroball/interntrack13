{{-- Shared review row. Vars: $log, $kind (in | out | running), $prefix (student.head | teacher) --}}
@php
    $s        = $log->student;
    $school   = $log->deployment?->partnerSchool;
    $fmt      = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('g:i A') : '—';
    $distance = $kind === 'in' ? $log->time_in_distance_m : $log->time_out_distance_m;
    $editTime = $kind === 'in' ? $log->time_in : $log->time_out;
    $field    = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none';
@endphp

<div class="p-5" x-data="{ mode: null }" :data-busy="mode ? 'true' : 'false'">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-sm font-bold text-slate-800">
                {{ $s?->full_name ?? 'Student' }}
                <span class="ml-1 text-xs font-normal text-slate-400">{{ $s?->student_number }}</span>
            </p>
            <p class="text-xs text-slate-500 mt-0.5">
                {{ $s?->program }} · Block {{ $s?->block ?: '—' }} · {{ $school?->school_name ?? '—' }}
            </p>

            <p class="text-sm text-slate-700 mt-2">
                {{ $log->date->format('D, M j, Y') }} ·
                @if ($kind === 'in')
                    Tapped Time In at <span class="font-semibold">{{ $fmt($log->requested_time_in ?: $log->time_in) }}</span>
                @elseif ($kind === 'out')
                    In <span class="font-semibold">{{ $fmt($log->time_in) }}</span>
                    → Out <span class="font-semibold">{{ $fmt($log->time_out) }}</span>
                @else
                    Timed in at <span class="font-semibold">{{ $fmt($log->time_in) }}</span>
                @endif
            </p>

            <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px] font-semibold">
                @if ($distance !== null)
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">{{ $distance }} m from school</span>
                @endif
                @if ($log->auto_closed)
                    <span class="px-2 py-0.5 rounded-full bg-violet-50 text-violet-700 ring-1 ring-violet-200">Closed automatically at 6:00 PM</span>
                @endif
                @if ($kind !== 'running' && $log->waiting_days !== null)
                    <span class="px-2 py-0.5 rounded-full ring-1
                        {{ $log->reminder_sent_at ? 'bg-amber-50 text-amber-700 ring-amber-200' : 'bg-blue-50 text-blue-700 ring-blue-200' }}">
                        Waiting {{ $log->waiting_days }} {{ \Illuminate\Support\Str::plural('day', $log->waiting_days) }},
                        expires in {{ $log->days_left }}
                    </span>
                @endif
            </div>

            @if ($log->edit_reason)
                <p class="text-xs text-slate-400 mt-2">{{ $log->edit_reason }}</p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($kind === 'running')
                <button type="button" @click="mode = mode === 'pause' ? null : 'pause'"
                        class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold">Pause</button>
            @else
                <form method="POST" action="{{ route($prefix . '.accept', $log) }}">
                    @csrf
                    <button class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Accept</button>
                </form>
                <button type="button" @click="mode = mode === 'edit' ? null : 'edit'"
                        class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold">Edit time</button>
                <button type="button" @click="mode = mode === 'cancel' ? null : 'cancel'"
                        class="px-4 py-2 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold">
                    {{ $kind === 'out' ? 'Reject' : 'Cancel' }}
                </button>
            @endif
        </div>
    </div>

    {{-- Edit --}}
    <form method="POST" action="{{ route($prefix . '.edit', $log) }}" x-show="mode === 'edit'" x-cloak
          class="mt-4 pt-4 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-3 max-w-3xl">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">{{ $kind === 'in' ? 'Exact arrival time' : 'Time Out' }}</label>
            <input type="time" name="time" required min="06:00" max="18:00"
                   value="{{ $editTime ? \Carbon\Carbon::parse($editTime)->format('H:i') : '' }}" class="{{ $field }}">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
            <input type="text" name="reason" required minlength="3" maxlength="255" class="{{ $field }}">
        </div>
        <div class="sm:col-span-3 flex gap-2">
            <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Save and accept</button>
            <button type="button" @click="mode = null" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
        </div>
    </form>

    {{-- Cancel / reject --}}
    <form method="POST" action="{{ route($prefix . '.cancel', $log) }}" x-show="mode === 'cancel'" x-cloak
          class="mt-4 pt-4 border-t border-slate-100 max-w-xl space-y-3">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
            <input type="text" name="reason" required minlength="3" maxlength="255" class="{{ $field }}">
        </div>
        <div class="flex gap-2">
            <button class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">
                {{ $kind === 'out' ? 'Reject Time Out' : 'Cancel Time In' }}
            </button>
            <button type="button" @click="mode = null" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
        </div>
    </form>

    {{-- Pause --}}
    <form method="POST" action="{{ route($prefix . '.pause', $log) }}" x-show="mode === 'pause'" x-cloak
          class="mt-4 pt-4 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-3 gap-3 max-w-3xl">
        @csrf
        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Pause time <span class="font-normal">(blank = now)</span></label>
            <input type="time" name="time" min="06:00" max="18:00" class="{{ $field }}">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
            <input type="text" name="reason" required minlength="3" maxlength="255" class="{{ $field }}">
        </div>
        <div class="sm:col-span-3 flex gap-2">
            <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Pause session</button>
            <button type="button" @click="mode = null" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
        </div>
    </form>
</div>