{{-- resources/views/coordinator/activities/partials/row.blade.php
     Needs $row (Activity::buildWeeks), $student, $stage, $level, $locked; optional $canGrade, $rp. --}}
@php
    $a   = $row['activity'];
    $sc  = $row['score'];
    $sub = $row['submission'];
    $max = (float) $a->max_points;
    $k   = $a->id . '-' . $row['week'] . '-' . $row['day'];

    $rp       = $rp ?? 'coordinator.activities';
    $canScore = ! $locked && $row['opened'] && ($canGrade ?? true);
    $hasFile  = $sub && $sub->file_path;
    $fmt      = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');

    $meta = match (true) {
        $sc !== null                    => ['Graded',               'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        $sub?->status === 'resubmitted' => ['Resubmitted',          'bg-violet-50 text-violet-700 ring-violet-200'],
        $sub?->status === 'rejected'    => ['Sent back',            'bg-red-50 text-red-600 ring-red-200'],
        $sub !== null                   => ['Waiting for checking', 'bg-blue-50 text-blue-700 ring-blue-200'],
        default                         => ['Not submitted',        'bg-slate-50 text-slate-400 ring-slate-200'],
    };

    $payload = $hasFile ? [
        'title'       => $a->name . ' · Week ' . $row['week'] . ' · ' . \App\Models\RequirementSchedule::dayLabel($row['day']),
        'name'        => $sub->display_name,
        'ext'         => strtolower(pathinfo((string) $sub->file_path, PATHINFO_EXTENSION)),
        'url'         => route($rp . '.submissions.file', $sub),
        'downloadUrl' => route($rp . '.submissions.file', ['submission' => $sub, 'download' => 1]),
        'canReview'   => false,
        'status'      => $meta[0],
    ] : null;
@endphp

<div class="p-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div class="min-w-0">
            <p class="text-sm font-bold text-slate-800">{{ $a->name }}</p>
            <p class="text-xs font-semibold mt-0.5 flex flex-wrap items-center gap-x-1.5">
                <span class="{{ $a->is_required ? 'text-red-500' : 'text-slate-400' }}">{{ $a->is_required ? 'Required' : 'Optional' }}</span>
                <span class="text-slate-300">&middot;</span><span class="text-slate-400">{{ $fmt($max) }} points</span>
                @if ($a->is_per_week)<span class="text-slate-300">&middot;</span><span class="text-slate-400">Once a week, any day</span>@endif
                @if ($a->student_id)
                    <span class="text-slate-300">&middot;</span>
                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 ring-1 ring-amber-200 text-[10px] font-bold uppercase tracking-wide">This student only</span>
                @endif
            </p>
            @if (filled($a->description))<p class="text-xs text-slate-400 mt-1">{{ $a->description }}</p>@endif
        </div>
        <div class="text-right">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ring-1 {{ $meta[1] }}">{{ $meta[0] }}</span>
            @if ($sub?->submitted_at)<p class="text-xs text-slate-400 mt-1.5">{{ $sub->status === 'resubmitted' ? 'Resubmitted' : 'Submitted' }} {{ $sub->submitted_at->format('M d, Y') }}</p>@endif
        </div>
    </div>

    {{-- File --}}
    @if ($hasFile)
        <p class="mt-2 text-xs text-slate-500 break-all">{{ $sub->display_name }}</p>
        <div class="mt-3 flex items-center gap-3 flex-wrap">
            <button type="button" @click="$dispatch('open-file', @js($payload))"
                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Show</button>
            <a href="{{ $payload['downloadUrl'] }}"
               class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">Download</a>
        </div>
        @if ($sub->status === 'rejected' && filled($sub->remarks))
            <div class="mt-3 px-4 py-3 rounded-xl border bg-red-50 border-red-200 text-red-600 text-xs">
                <p class="font-bold">Notes sent to the student</p><p class="mt-1 whitespace-pre-line">{{ $sub->remarks }}</p>
            </div>
        @endif
    @else
        <p class="mt-2 text-xs text-slate-400 italic">The student has not submitted a file.</p>
    @endif

    {{-- Grade box --}}
    @if ($canScore)
        <form id="g-{{ $k }}" method="POST" action="{{ route($rp . '.score', $student) }}" class="hidden">
            @csrf
            <input type="hidden" name="stage" value="{{ $stage }}">
            @if ($level)<input type="hidden" name="level" value="{{ $level }}">@endif
            <input type="hidden" name="activity_id" value="{{ $a->id }}">
            <input type="hidden" name="week_number" value="{{ $row['week'] }}">
            <input type="hidden" name="day_of_week" value="{{ $row['day'] }}">
        </form>

        <div class="mt-4 flex flex-wrap items-end gap-3 p-4 rounded-xl bg-slate-50 border border-slate-100">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Points</label>
                <div class="flex items-center gap-1.5">
                    <input type="number" form="g-{{ $k }}" name="points" min="0" max="{{ $fmt($max) }}" step="1"
                           value="{{ $sc ? (float) $sc->earned_points : '' }}" placeholder="—"
                           class="w-24 px-3 py-2 rounded-xl border-2 border-slate-200 text-sm font-bold text-slate-800 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                    <span class="text-sm font-bold text-slate-400">/ {{ $fmt($max) }}</span>
                </div>
            </div>
            <div class="flex-1 min-w-[12rem]">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Remarks for the student</label>
                <input type="text" form="g-{{ $k }}" name="remarks" maxlength="1000"
                       value="{{ $sc?->remarks ?? ($sub?->status === 'rejected' ? '' : '') }}" placeholder="Optional"
                       class="w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
            </div>
            <button type="submit" form="g-{{ $k }}"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Save grade</button>
            @if ($hasFile && $sub->status !== 'rejected')
                <button type="submit" form="g-{{ $k }}" formaction="{{ route($rp . '.submissions.send-back', $sub) }}"
                        class="px-4 py-2 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold">Send back</button>
            @endif
        </div>
        <p class="mt-1.5 text-[11px] text-slate-400">Leave Points empty to clear the grade. Empty is never counted as zero. "Send back" needs a remark.</p>
    @elseif ($sc)
        <div class="mt-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-sm">
            <b class="text-emerald-700">{{ $fmt($sc->earned_points) }} / {{ $fmt($max) }}</b>
            @if (filled($sc->remarks))<span class="text-emerald-800"> · {{ $sc->remarks }}</span>@endif
        </div>
    @elseif (! $row['opened'])
        <p class="mt-3 text-xs text-slate-400 italic">Not open yet{{ ($canGrade ?? true) ? '. You can grade it from ' . $row['date']?->format('M d') : ' (opens ' . $row['date']?->format('M d') . ')' }}.</p>
    @elseif (! ($canGrade ?? true))
        <p class="mt-3 text-xs text-slate-400 italic">Not graded yet.</p>
    @endif
</div>