{{-- Read-only attendance table. Expects $logs (paginator) and $showStudent (bool). --}}
@php
    $badge = fn ($status) => match ($status) {
        \App\Models\DailyLog::STATUS_COMPLETED        => 'bg-emerald-50 text-emerald-700',
        \App\Models\DailyLog::STATUS_IN_PROGRESS      => 'bg-blue-50 text-blue-700',
        \App\Models\DailyLog::STATUS_WAITING_HEAD,
        \App\Models\DailyLog::STATUS_WAITING_TIMEOUT,
        \App\Models\DailyLog::STATUS_AWAITING_TEACHER => 'bg-amber-50 text-amber-700',
        \App\Models\DailyLog::STATUS_CANCELLED        => 'bg-slate-100 text-slate-500',
        \App\Models\DailyLog::STATUS_EXPIRED          => 'bg-red-50 text-red-600',
        default                                       => 'bg-slate-100 text-slate-600',
    };
    $t = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('g:i A') : '—';
@endphp

<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-100">
                <tr class="text-left text-[11px] font-bold uppercase tracking-wider text-slate-400">
                    <th class="px-5 py-3">Date</th>
                    @if ($showStudent)
                        <th class="px-5 py-3">Student</th>
                    @endif
                    <th class="px-5 py-3">Stage</th>
                    <th class="px-5 py-3">Time In</th>
                    <th class="px-5 py-3">Time Out</th>
                    <th class="px-5 py-3">Hours</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3">Reviewed by</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-50">
                @forelse ($logs as $log)
                    <tr class="hover:bg-slate-50/60">
                        <td class="px-5 py-3 whitespace-nowrap text-slate-700 font-medium">
                            {{ $log->date->format('M j, Y') }}
                            <span class="block text-[11px] font-normal text-slate-400">{{ $log->date->format('l') }}</span>
                        </td>

                        @if ($showStudent)
                            <td class="px-5 py-3">
                                <a href="{{ route('teacher.logs.student', $log->student_id) }}"
                                   class="font-semibold text-slate-800 hover:text-blue-600">
                                    {{ $log->student?->full_name ?? 'Unknown student' }}
                                </a>
                                <span class="block text-[11px] text-slate-400">
                                    {{ $log->student?->student_number }}
                                    @if ($log->student?->program) &middot; {{ $log->student->program }}{{ $log->student->block ? ' ' . $log->student->block : '' }} @endif
                                </span>
                            </td>
                        @endif

                        <td class="px-5 py-3 text-slate-600">{{ $log->deployment?->program ?? '—' }}</td>
                        <td class="px-5 py-3 whitespace-nowrap text-slate-600">{{ $t($log->time_in) }}</td>
                        <td class="px-5 py-3 whitespace-nowrap text-slate-600">{{ $t($log->time_out) }}</td>
                        <td class="px-5 py-3 whitespace-nowrap text-slate-600">
                            {{ $log->is_completed ? \App\Models\Student::hm($log->hours_rendered) : '—' }}
                        </td>
                        <td class="px-5 py-3">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badge($log->status) }}">
                                {{ $log->status_label }}
                            </span>
                            @if ($log->was_recorded)
                                <span class="block text-[11px] text-slate-400 mt-1">Recorded with camera</span>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-xs text-slate-500">
                            @if ($log->time_in_reviewer_name || $log->time_out_reviewer_name)
                                @if ($log->time_in_reviewer_name)
                                    <span class="block">In: {{ $log->time_in_reviewer_name }}</span>
                                @endif
                                @if ($log->time_out_reviewer_name)
                                    <span class="block">Out: {{ $log->time_out_reviewer_name }}</span>
                                @endif
                            @elseif ($log->is_legacy)
                                <span class="italic text-slate-400">Before approval was required</span>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $showStudent ? 8 : 7 }}" class="px-5 py-10 text-center text-sm text-slate-400 italic">
                            No attendance entries match these filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($logs->hasPages())
        <div class="px-5 py-3 border-t border-slate-100">{{ $logs->links() }}</div>
    @endif
</div>