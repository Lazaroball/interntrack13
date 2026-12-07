{{-- One requirement + its submission. $week / $day are null for initial requirements ($day = 'any' for whole-week). --}}
@php
    $week       = $week ?? null;
    $day        = $day ?? null;
    $submission = $submission ?? null;

    $statusMeta = [
        'pending'     => ['label' => 'Pending Review', 'class' => 'bg-blue-50 text-blue-700 ring-blue-200'],
        'resubmitted' => ['label' => 'Resubmitted',    'class' => 'bg-violet-50 text-violet-700 ring-violet-200'],
        'approved'    => ['label' => 'Approved',       'class' => 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'rejected'    => ['label' => 'Rejected',       'class' => 'bg-red-50 text-red-600 ring-red-200'],
    ];
    $notSubmittedMeta = ['label' => 'Not Submitted', 'class' => 'bg-slate-50 text-slate-400 ring-slate-200'];

    $meta     = $submission ? ($statusMeta[$submission->status] ?? $statusMeta['pending']) : $notSubmittedMeta;
    $status   = $submission?->status;
    $hasNotes = filled($submission?->remarks);

    $viewerTitle = $definition->name . ($week ? ' · Week ' . $week . ' · ' . \App\Models\RequirementSchedule::dayLabel($day) : '');

    $viewerPayload = $submission && $submission->file_path ? [
        'title'       => $viewerTitle,
        'name'        => $submission->display_name,
        'ext'         => $submission->file_extension,
        'url'         => route('coordinator.requirements.review.file', $submission),
        'downloadUrl' => route('coordinator.requirements.review.file', ['requirement' => $submission, 'download' => 1]),
        'updateUrl'   => route('coordinator.requirements.review.update-submission', $submission),
        'canReview'   => in_array($status, ['pending', 'resubmitted'], true),
        'status'      => $meta['label'],
    ] : null;

    $isFsOngoing = $definition->stage === 'Field Study' && $definition->phase === 'ongoing';
    $studentOnly = $definition->student_id !== null;
@endphp

<div class="p-6" x-data="{ reopen: false, notes: '' }">
    <div class="flex items-start justify-between gap-4 flex-wrap">
        <div>
            <p class="text-sm font-bold text-slate-800">{{ $definition->name }}</p>
            <p class="text-xs font-semibold mt-0.5 flex flex-wrap items-center gap-x-1.5">
                <span class="{{ $definition->is_required ? 'text-red-500' : 'text-slate-400' }}">
                    {{ $definition->is_required ? 'Required' : 'Optional' }}
                </span>
                @if ($isFsOngoing)
                    <span class="text-slate-300">&middot;</span>
                    <span class="text-slate-400">Field Study {{ $definition->level ?? 1 }}</span>
                @endif
                @if ($definition->is_ongoing && $definition->is_per_week)
                    <span class="text-slate-300">&middot;</span>
                    <span class="text-slate-400">Once a week, any day</span>
                @endif
                @if ($definition->gender)
                    <span class="text-slate-300">&middot;</span>
                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 ring-1 ring-sky-200 text-[10px] font-bold uppercase tracking-wide">
                        {{ $definition->gender_label }}
                    </span>
                @endif
                @if ($studentOnly)
                    <span class="text-slate-300">&middot;</span>
                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 ring-1 ring-amber-200 text-[10px] font-bold uppercase tracking-wide">
                        This student only
                    </span>
                @endif
            </p>
            @if (filled($definition->description))
                <p class="text-xs text-slate-400 mt-1">{{ $definition->description }}</p>
            @endif
            @if ($definition->is_terminal)
    @php $ts = $definition->state(); @endphp
    <p class="text-[11px] font-semibold text-slate-400 mt-1">
        Opens {{ $definition->start_date?->format('M d, Y') ?? '—' }}
        &middot; Deadline {{ $definition->end_date?->format('M d, Y') ?? '—' }}
        &middot; {{ ucfirst(str_replace('_', ' ', $ts)) }}
        @if ($ts === 'reopened')
            until {{ $definition->reopened_until->format('M d, Y') }}
        @endif
    </p>
@endif
        </div>

        <div class="text-right">
            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ring-1 {{ $meta['class'] }}">
                {{ $meta['label'] }}
            </span>
            @if ($submission)
                <p class="text-xs text-slate-400 mt-1.5">
                    {{ $status === 'resubmitted' ? 'Resubmitted' : 'Submitted' }}
                    {{ $submission->submitted_at?->format('M d, Y') }}
                </p>
            @endif
        </div>
    </div>

    @if ($submission)
        <p class="mt-2 text-xs text-slate-500 break-all">{{ $submission->display_name }}</p>

        @if ($hasNotes && in_array($status, ['rejected', 'resubmitted'], true))
            <div class="mt-3 px-4 py-3 rounded-xl border text-xs
                        {{ $status === 'rejected' ? 'bg-red-50 border-red-200 text-red-600' : 'bg-slate-50 border-slate-200 text-slate-500' }}">
                <p class="font-bold">
                    {{ $status === 'rejected' ? 'Notes sent to the student' : 'Your earlier notes (student has resubmitted)' }}
                </p>
                <p class="mt-1 whitespace-pre-line">{{ $submission->remarks }}</p>
            </div>
        @endif

        <div class="mt-4 flex items-center gap-3 flex-wrap">
            @if ($viewerPayload)
                <button type="button"
                        @click="$dispatch('open-file', @js($viewerPayload))"
                        class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold transition-colors duration-150">
                    Show
                </button>
                <a href="{{ $viewerPayload['downloadUrl'] }}"
                   class="px-3 py-1.5 rounded-lg border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-xs font-semibold transition-colors duration-150">
                    Download
                </a>
            @endif

            @if ($status === 'approved')
                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-600">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Approved. Locked for the student.
                </span>
                <button type="button" @click="reopen = !reopen"
                        class="text-xs font-semibold text-red-600 hover:underline">
                    Reopen for correction
                </button>

            @elseif ($status === 'rejected')
                <span class="text-xs font-semibold text-slate-400">Waiting for the student to resubmit.</span>

            @else
                <span class="text-xs text-slate-400">Open the file to approve it or request a resubmission.</span>
            @endif
        </div>

        @if ($status === 'approved')
            <form method="POST"
                  action="{{ route('coordinator.requirements.review.update-submission', $submission) }}"
                  x-show="reopen" x-cloak
                  onsubmit="return confirm('Reopen this approved document? The student will be able to replace the file.');"
                  class="mt-4 space-y-3">
                @csrf
                @method('PATCH')

                <textarea name="remarks" x-model="notes" rows="2" maxlength="1000"
                          placeholder="Tell the student what needs to be corrected"
                          class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-700 placeholder-slate-400
                                 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none"></textarea>

                <div class="flex items-center gap-2">
                    <button type="submit" name="status" value="rejected"
                            class="px-3 py-1.5 rounded-lg border-2 border-red-200 text-red-600 hover:bg-red-50 text-xs font-semibold transition-colors duration-150">
                        Reopen and Request Resubmission
                    </button>
                    <button type="button" @click="reopen = false"
                            class="px-3 py-1.5 rounded-lg text-slate-500 hover:text-slate-800 text-xs font-semibold">
                        Cancel
                    </button>
                </div>
            </form>
        @endif
    @else
        <p class="mt-2 text-xs text-slate-400 italic">The student has not submitted this yet.</p>
    @endif
</div>