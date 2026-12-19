{{-- One requirement + its upload form. week/day are null for initial requirements ($day = 'any' for whole-week). --}}
@php
    $week     = $week ?? null;
    $day      = $day ?? null;
    $readOnly = $readOnly ?? false;

    $isOngoingRow = $week !== null;
    $isWholeWeek  = $day === \App\Models\RequirementSchedule::ANY_DAY;

    $meta = $submission ? ($statusMeta[$submission->status] ?? $statusMeta['pending']) : $notSubmittedMeta;

    // Ongoing pages: blue "Submitted" = waiting for review, green "Completed" = approved.
    if ($isOngoingRow && $submission) {
        $ongoingMeta = [
            'pending'     => ['label' => 'Submitted', 'class' => 'bg-blue-50 text-blue-700 ring-blue-200'],
            'resubmitted' => ['label' => 'Submitted', 'class' => 'bg-blue-50 text-blue-700 ring-blue-200'],
            'approved'    => ['label' => 'Completed', 'class' => 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
            'rejected'    => ['label' => 'Rejected',  'class' => 'bg-red-50 text-red-600 ring-red-200'],
        ];
        $meta = $ongoingMeta[$submission->status] ?? $ongoingMeta['pending'];
    }

    $isLocked   = $submission?->status === 'approved';
    $isRejected = $submission?->status === 'rejected';
    $hasNotes   = filled($submission?->remarks);

    $viewerTitle = $definition->name . ($week ? ' · Week ' . $week . ' · ' . \App\Models\RequirementSchedule::dayLabel($day) : '');

    $viewerPayload = $submission?->file_path ? [
        'title'       => $viewerTitle,
        'name'        => $submission->display_name,
        'ext'         => $submission->file_extension,
        'url'         => route('student.field-study.requirements.file', $submission),
        'downloadUrl' => route('student.field-study.requirements.file', ['requirement' => $submission, 'download' => 1]),
    ] : null;
@endphp

<div class="p-5 sm:p-6" x-data="{ editing: @js($isRejected) }">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <p class="text-sm font-bold text-slate-800">{{ $definition->name }}</p>
            <p class="text-xs font-semibold {{ $definition->is_required ? 'text-red-500' : 'text-slate-400' }} mt-0.5">
                {{ $definition->is_required ? 'Required' : 'Optional' }}
            </p>
            @if ($definition->description)
                <p class="text-xs text-slate-400 mt-1">{{ $definition->description }}</p>
            @endif
            @if ($isWholeWeek)
                <p class="text-[11px] font-semibold text-slate-400 mt-1">Upload one file for this week, on any day.</p>
            @endif
            
            @if ($definition->is_terminal)
    <p class="text-[11px] font-semibold text-slate-400 mt-1">
        Opens {{ $definition->start_date?->format('M d, Y') ?? '—' }}
        &middot; Deadline {{ $definition->end_date?->format('M d, Y') ?? '—' }}
        @if ($definition->state() === 'reopened')
            &middot; Reopened until {{ $definition->reopened_until->format('M d, Y') }}
        @endif
    </p>
    @if (! $isLocked && ($reason = $definition->terminalBlockReason()))
        <p class="text-[11px] font-semibold text-amber-600 mt-1">{{ $reason }}</p>
    @endif
@endif
        </div>

        <div class="text-right">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ring-1 {{ $meta['class'] }}">
                {{ $meta['label'] }}
            </span>
            @if ($submission)
                <p class="text-xs text-slate-400 mt-1.5">
                    @if ($isOngoingRow && $isLocked)
                        Completed {{ ($submission->reviewed_at ?? $submission->submitted_at)?->format('M d, Y') }}
                    @else
                        {{ $submission->status === 'resubmitted' ? 'Resubmitted' : 'Submitted' }}
                        {{ $submission->submitted_at?->format('M d, Y') }}
                    @endif
                </p>
            @endif
        </div>
    </div>

    @if ($isRejected)
        <div class="mt-3 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-600">
            <p class="font-bold">Coordinator notes. Please fix this and resubmit.</p>
            @if ($hasNotes)
                <p class="mt-1 whitespace-pre-line">{{ $submission->remarks }}</p>
            @endif
        </div>
    @endif

    @if ($submission?->status === 'resubmitted' && $hasNotes)
        <div class="mt-3 px-4 py-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-500">
            <p class="font-bold text-slate-600">Earlier notes from your coordinator</p>
            <p class="mt-1 whitespace-pre-line">{{ $submission->remarks }}</p>
        </div>
    @endif

    @if ($submission?->file_path)
        <p class="mt-3 text-xs text-slate-500 break-all">{{ $submission->display_name }}</p>
    @endif

    <div class="mt-3 flex items-center gap-3 flex-wrap">
        @if ($viewerPayload)
            <button type="button" @click="$dispatch('open-file', @js($viewerPayload))"
                    class="text-blue-600 hover:text-blue-700 font-semibold text-xs">View File</button>
            <a href="{{ $viewerPayload['downloadUrl'] }}" class="text-slate-500 hover:text-slate-700 font-semibold text-xs">Download</a>
        @endif

        @if ($isLocked)
            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-600">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                @if ($isOngoingRow)
                    Completed. Your coordinator approved this file, so it is locked.
                @else
                    Approved. This file is locked and can no longer be changed.
                @endif
            </span>

        @elseif ($readOnly)
            {{-- Stage or level finished: nothing to edit --}}

        @elseif (! $submission)
            <form method="POST" action="{{ $storeRoute }}" enctype="multipart/form-data" class="flex items-center gap-2 flex-wrap">
                @csrf
                <input type="hidden" name="requirement_definition_id" value="{{ $definition->id }}">
                @if ($week)
                    <input type="hidden" name="week_number" value="{{ $week }}">
                    <input type="hidden" name="day_of_week" value="{{ $day }}">
                @endif
                <input type="file" name="file" accept="{{ $acceptAttr }}" required
                       class="text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0
                              file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100
                              border border-slate-200 rounded-lg">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition-colors duration-150">Submit</button>
            </form>

        @else
            <button type="button" x-show="!editing" @click="editing = true"
                    class="px-3 py-1.5 rounded-lg border-2 {{ $isRejected ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-slate-200 text-slate-600 hover:bg-slate-100' }} text-xs font-semibold transition-colors duration-150">
                {{ $isRejected ? 'Resubmit File' : 'Change File' }}
            </button>

            <form method="POST" action="{{ $storeRoute }}" enctype="multipart/form-data"
                  x-show="editing" x-cloak
                  @if (! $isRejected) onsubmit="return confirm('Replace your current file? The old file will be removed.');" @endif
                  class="flex items-center gap-2 flex-wrap">
                @csrf
                <input type="hidden" name="requirement_definition_id" value="{{ $definition->id }}">
                @if ($week)
                    <input type="hidden" name="week_number" value="{{ $week }}">
                    <input type="hidden" name="day_of_week" value="{{ $day }}">
                @endif
                <input type="file" name="file" accept="{{ $acceptAttr }}" required
                       class="text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0
                              file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100
                              border border-slate-200 rounded-lg">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition-colors duration-150">
                    {{ $isRejected ? 'Resubmit' : 'Replace File' }}
                </button>
                <button type="button" @click="editing = false" class="px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 text-xs font-semibold">Cancel</button>
            </form>
        @endif
    </div>

    @if (! $isLocked && ! $readOnly)
        <p class="mt-2 text-[11px] text-slate-400">Accepted files: PDF, images (JPG, PNG), Word (DOC, DOCX) and Excel (XLS, XLSX), max 5 MB.</p>
    @endif
</div>