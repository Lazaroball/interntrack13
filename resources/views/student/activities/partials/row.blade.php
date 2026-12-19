{{-- resources/views/student/activities/partials/row.blade.php
     Needs $row (from Activity::buildWeeks) and $readOnly. --}}
@php
    $a   = $row['activity'];
    $sc  = $row['score'];
    $sub = $row['submission'];
    $max = (float) $a->max_points;

        $graded    = $sc !== null;
    $canUpload = ! $readOnly && ! $graded && ! ($sub?->is_locked) && $row['opened'] && ($row['can_submit'] ?? true);

    $meta = match (true) {
        $graded                                => ['Graded',        'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        $sub?->status === 'resubmitted'        => ['Resubmitted',   'bg-violet-50 text-violet-700 ring-violet-200'],
        $sub?->status === 'rejected'           => ['Sent back',     'bg-red-50 text-red-600 ring-red-200'],
        $sub !== null                          => ['Waiting for checking', 'bg-blue-50 text-blue-700 ring-blue-200'],
        default                                => ['Not submitted', 'bg-slate-50 text-slate-400 ring-slate-200'],
    };

    $payload = $sub && $sub->file_path ? [
        'title'       => $a->name . ' · Week ' . $row['week'] . ' · ' . \App\Models\RequirementSchedule::dayLabel($row['day']),
        'name'        => $sub->display_name,
        'ext'         => strtolower(pathinfo((string) $sub->file_path, PATHINFO_EXTENSION)),
        'url'         => route('student.activities.file', $sub),
        'downloadUrl' => route('student.activities.file', ['submission' => $sub, 'download' => 1]),
        'canReview'   => false,
        'status'      => $meta[0],
    ] : null;

    $accept = '.pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx';
@endphp

<div class="p-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div class="min-w-0">
            <p class="text-sm font-bold text-slate-800">{{ $a->name }}</p>
            <p class="text-xs font-semibold mt-0.5 flex flex-wrap items-center gap-x-1.5">
                <span class="{{ $a->is_required ? 'text-red-500' : 'text-slate-400' }}">{{ $a->is_required ? 'Required' : 'Optional' }}</span>
                <span class="text-slate-300">&middot;</span>
                <span class="text-slate-400">{{ rtrim(rtrim(number_format($max, 2), '0'), '.') }} points</span>
                @if ($a->is_per_week)
                    <span class="text-slate-300">&middot;</span><span class="text-slate-400">Once a week, any day</span>
                @endif
                @if ($a->student_id)
                    <span class="text-slate-300">&middot;</span>
                    <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 ring-1 ring-amber-200 text-[10px] font-bold uppercase tracking-wide">Only for you</span>
                @endif
            </p>
            @if (filled($a->description))
                <p class="text-xs text-slate-400 mt-1">{{ $a->description }}</p>
            @endif
        </div>

        <div class="text-right">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ring-1 {{ $meta[1] }}">{{ $meta[0] }}</span>
            @if ($sub?->submitted_at)
                <p class="text-xs text-slate-400 mt-1.5">Submitted {{ $sub->submitted_at->format('M d, Y') }}</p>
            @endif
        </div>
    </div>

    {{-- Grade, Google Classroom style --}}
    @if ($graded)
        <div class="mt-4 flex flex-wrap items-center gap-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200">
            <p class="text-2xl font-extrabold text-emerald-700 leading-none">
                {{ rtrim(rtrim(number_format((float) $sc->earned_points, 2), '0'), '.') }}
                <span class="text-sm font-bold text-emerald-600/70">/ {{ rtrim(rtrim(number_format($max, 2), '0'), '.') }}</span>
            </p>
            @if ((float) $sc->earned_points < (float) $a->passing_points)
                <span class="text-[11px] font-bold text-amber-600">Below passing ({{ rtrim(rtrim(number_format((float) $a->passing_points, 2), '0'), '.') }})</span>
            @endif
            @if (filled($sc->remarks))
                <p class="text-xs text-emerald-800 whitespace-pre-line basis-full">Coordinator: {{ $sc->remarks }}</p>
            @endif
        </div>
    @elseif ($sub?->status === 'rejected')
        <div class="mt-4 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-600">
            <p class="font-bold">Sent back by your coordinator. Please fix it and resubmit.</p>
            @if (filled($sub->remarks))<p class="mt-1 whitespace-pre-line">{{ $sub->remarks }}</p>@endif
        </div>
    @endif

    {{-- File --}}
    @if ($sub && $sub->file_path)
        <p class="mt-3 text-xs text-slate-500 break-all">{{ $sub->display_name }}</p>
        <div class="mt-2 flex items-center gap-3 flex-wrap">
            <button type="button" @click="$dispatch('open-file', @js($payload))"
                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Show</button>
            <a href="{{ $payload['downloadUrl'] }}"
               class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold">Download</a>
            @if ($graded)
                <span class="text-xs font-semibold text-emerald-600">Graded. Locked.</span>
            @endif
        </div>
    @endif

    {{-- Upload --}}
      @if ($canUpload)
        <form method="POST" action="{{ route('student.activities.store') }}" enctype="multipart/form-data"
              class="mt-4 flex flex-wrap items-center gap-3">
            @csrf
            <input type="hidden" name="activity_id" value="{{ $a->id }}">
            <input type="hidden" name="week_number" value="{{ $row['week'] }}">
            <input type="hidden" name="day_of_week" value="{{ $row['day'] }}">
            <input type="file" name="file" required accept="{{ $accept }}"
                   class="text-xs text-slate-600 file:mr-3 file:px-3 file:py-1.5 file:rounded-lg file:border-0 file:bg-slate-100 file:text-slate-700 file:font-semibold">
            <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">
                {{ $sub ? ($sub->status === 'rejected' ? 'Resubmit' : 'Replace file') : 'Submit' }}
            </button>
        </form>
        <p class="mt-1 text-[11px] text-slate-400">JPG, PNG, Word or Excel. Up to 5 MB.</p>
    @elseif (! $graded && ! $readOnly && ! ($sub?->is_locked))
        {{-- Locked by date: past day/week (not reopened) or not open yet --}}
        <p class="mt-3 text-xs font-semibold text-amber-600">
            {{ $row['submit_reason'] ?? 'Opens ' . $row['date']?->format('D, M d') . '.' }}
            @if (! $sub) No file was submitted. @endif
        </p>
    @elseif (! $sub && $readOnly)
        <p class="mt-3 text-xs text-slate-400 italic">No file was submitted.</p>
    @endif
</div>