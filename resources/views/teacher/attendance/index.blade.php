@extends('teacher.layout')

@section('title', 'Attendance Review')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Attendance Review</h1>
            <p class="text-sm text-slate-400 mt-1">
                {{ $teacher->partnerSchool?->school_name }} &middot; refreshes about every 30 seconds
            </p>
            <p class="text-xs text-slate-400 mt-1">
                You can accept any student's Time In and Time Out, even when the Student Head is not around.
                What a Student Head accepts is final and counts right away. You see it in Today's attendance below.
            </p>
        </div>
        <a href="{{ route('teacher.record') }}"
           class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Record for a student (camera)</a>
    </div>

    {{-- Summary --}}
    @php
        $buckets = [
            '0 to 4 days'  => $waiting->filter(fn ($l) => ($l->waiting_days ?? 0) < 5)->count(),
            '5 to 9 days'  => $waiting->filter(fn ($l) => ($l->waiting_days ?? 0) >= 5 && ($l->waiting_days ?? 0) < 10)->count(),
            '10+ days'     => $waiting->filter(fn ($l) => ($l->waiting_days ?? 0) >= 10)->count(),
        ];
    @endphp

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Waiting today and earlier</p>
            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $waiting->count() }}</p>
            <p class="text-xs text-slate-400 mt-1">
                @foreach ($buckets as $label => $n) {{ $label }}: {{ $n }}@if (! $loop->last) · @endif @endforeach
            </p>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Present today</p>
            <p class="text-2xl font-extrabold text-emerald-600 mt-1">
                {{ $roster['totals']['present'] }}<span class="text-base font-bold text-slate-400"> / {{ $roster['totals']['students'] }}</span>
            </p>
            <p class="text-xs text-slate-400 mt-1">
                Absent: {{ $roster['totals']['absent'] }}@if ($roster['totals']['pending']) · Waiting: {{ $roster['totals']['pending'] }}@endif
            </p>
        </div>
        <div class="bg-white rounded-2xl border {{ $expiringSoon ? 'border-amber-300' : 'border-slate-100' }} p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Expire within 15 days</p>
            <p class="text-2xl font-extrabold {{ $expiringSoon ? 'text-amber-600' : 'text-slate-800' }} mt-1">{{ $expiringSoon }}</p>
            <p class="text-xs text-slate-400 mt-1">After 15 days they go to the coordinator. Expired: {{ $expired }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Students at your school</p>
            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $covered }}</p>
            <p class="text-xs text-slate-400 mt-1">Student Heads and all other students deployed here.</p>
        </div>
    </div>

    @if ($expiringSoon)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            {{ $expiringSoon }} {{ \Illuminate\Support\Str::plural('entry', $expiringSoon) }} will expire soon. Review them below so they do not go to the coordinator.
        </div>
    @endif


    {{-- Today's attendance (read only) --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-800">Today's attendance &middot; {{ $roster['date']->format('D, M j, Y') }}</h2>
                <p class="text-xs text-slate-400 mt-0.5">Read only. Present = Time In accepted today by the Student Head or by you.</p>
            </div>
            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">
                {{ $roster['totals']['present'] }} / {{ $roster['totals']['students'] }} present
            </span>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse ($roster['programs'] as $program => $group)
                @php
                    $pct = $group['students'] ? round($group['present'] / $group['students'] * 100) : 0;
                @endphp
                <div x-data="rosterGroup(@js($program))">
                    <button type="button" @click="toggle()"
                            class="w-full px-6 py-4 flex flex-wrap items-center justify-between gap-3 text-left hover:bg-slate-50">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-slate-800">{{ $program }}</p>
                            <div class="mt-2 h-1.5 w-48 max-w-full rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full bg-emerald-500" style="width: {{ $pct }}%"></div>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-[11px] font-bold">
                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200">Present {{ $group['present'] }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-red-50 text-red-700 ring-1 ring-red-200">Absent {{ $group['absent'] }}</span>
                            @if ($group['pending'])
                                <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 ring-1 ring-amber-200">Waiting {{ $group['pending'] }}</span>
                            @endif
                            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">{{ $group['present'] }} / {{ $group['students'] }} students</span>
                            <span class="text-slate-400" x-text="open ? 'Hide' : 'Show'"></span>
                        </div>
                    </button>

                    <div x-show="open" x-cloak class="px-6 pb-4">
                        <div class="overflow-x-auto rounded-xl border border-slate-100">
                            <table class="min-w-full text-sm">
                                <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-400">
                                    <tr>
                                        <th class="px-4 py-2 text-left font-bold">Student</th>
                                        <th class="px-4 py-2 text-left font-bold">Block</th>
                                        <th class="px-4 py-2 text-left font-bold">Status</th>
                                        <th class="px-4 py-2 text-left font-bold">Time In</th>
                                        <th class="px-4 py-2 text-left font-bold">Time Out</th>
                                        <th class="px-4 py-2 text-left font-bold">Accepted by</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50">
                                    @foreach ($group['rows'] as $row)
                                        @php
                                            $st  = $row['student'];
                                            $log = $row['log'];
                                            $t   = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('g:i A') : '—';
                                        @endphp
                                        <tr>
                                            <td class="px-4 py-2">
                                                <span class="font-semibold text-slate-800">{{ $st->full_name }}</span>
                                                <span class="ml-1 text-xs text-slate-400">{{ $st->student_number }}</span>
                                                @if ($row['is_head'])
                                                    <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 ring-1 ring-blue-200">Student Head</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-slate-600">{{ $st->block ?: '—' }}</td>
                                            <td class="px-4 py-2">
                                                @if ($row['status'] === 'present')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700">Present</span>
                                                    @if ($row['status'] === 'present' && $row['last_out'] === null)
                                                        <span class="ml-1 text-xs text-slate-400">timed in now</span>
                                                    @endif
                                                @elseif ($row['status'] === 'pending')
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700">Time In waiting</span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-50 text-red-700">Absent</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-slate-600">{{ $row['status'] === 'absent' ? '—' : $t($row['status'] === 'pending' ? ($log?->requested_time_in ?: $log?->time_in) : $log?->time_in) }}</td>
                                            <td class="px-4 py-2 text-slate-600">
                                                {{ $row['status'] === 'present' ? $t($row['last_out']) : '—' }}
                                                @if ($row['sessions'] > 1)
                                                    <span class="text-xs text-slate-400">({{ $row['sessions'] }} sessions)</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-slate-600">
                                                @if ($row['accepted_by'])
                                                    {{ $row['accepted_by'] }}
                                                    <span class="text-xs text-slate-400">({{ $row['accepted_role'] }})</span>
                                                @else
                                                    —
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @empty
                <p class="p-6 text-sm text-slate-400 italic">No students are deployed at your school right now.</p>
            @endforelse
        </div>
    </div>

    @foreach ([
        ['key' => 'awaiting',    'title' => 'Older entries to confirm (collected by Student Heads before the change)', 'kind' => 'confirm', 'empty' => ''],
        ['key' => 'waiting_in',  'title' => 'Waiting: Time In',  'kind' => 'in',      'empty' => 'No Time In requests are waiting.'],
        ['key' => 'waiting_out', 'title' => 'Waiting: Time Out', 'kind' => 'out',     'empty' => 'No Time Out requests are waiting.'],
        ['key' => 'running',     'title' => 'Timed in now',      'kind' => 'running', 'empty' => 'Nobody is timed in right now.'],
    ] as $section)
        {{-- Leftovers only: hidden once the CT has cleared them. --}}
        @continue($section['key'] === 'awaiting' && $queue['awaiting']->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">{{ $section['title'] }}</h2>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">{{ $queue[$section['key']]->count() }}</span>
            </div>

            <div class="divide-y divide-slate-50">
                @forelse ($queue[$section['key']] as $log)
                    @include('attendance.partials.review-row', ['log' => $log, 'kind' => $section['kind'], 'prefix' => 'teacher'])
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">{{ $section['empty'] }}</p>
                @endforelse
            </div>
        </div>
    @endforeach
@endsection

@push('scripts')
<script>
    // Remembers which program groups are open, so the 30-second refresh keeps them open.
    function rosterGroup(key) {
        const storeKey = 'ct-roster-open';
        const read = () => { try { return JSON.parse(sessionStorage.getItem(storeKey) || '[]'); } catch (e) { return []; } };
        return {
            open: read().includes(key),
            toggle() {
                this.open = ! this.open;
                try {
                    const list = read().filter(k => k !== key);
                    if (this.open) list.push(key);
                    sessionStorage.setItem(storeKey, JSON.stringify(list));
                } catch (e) {}
            },
        };
    }

    // Refresh the queue every 30 seconds, but never while a row's form is open.
    setInterval(function () {
        if (document.hidden) return;
        if (document.querySelector('[data-busy="true"]')) return;
        location.reload();
    }, 30000);
</script>
@endpush