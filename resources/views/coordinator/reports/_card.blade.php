{{-- One report card. Vars: $r, $readonly (default false), $onHeadsPage (default false),
     $schoolSupervisors and $visitRequests (only passed by the Reports page) --}}
@php
    $readonly    = $readonly ?? false;
    $onHeadsPage = $onHeadsPage ?? false;

    $isHeadUnavailable = $r->category === \App\Models\HeadUnavailabilityReport::CATEGORY_HEAD_UNAVAILABLE;
    $badge = match ($r->status) {
        'resolved'     => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'acknowledged' => 'bg-blue-50 text-blue-700 ring-blue-200',
        default        => 'bg-amber-50 text-amber-700 ring-amber-200',
    };
    $field = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none';

    // Surprise visit (only for Cooperating Teacher reports on the Reports page)
    $canRequestVisit = ! $readonly
        && $r->reporter_type === \App\Models\HeadUnavailabilityReport::REPORTER_TEACHER
        && filled($r->partner_school_id)
        && isset($schoolSupervisors);

    $supers       = $canRequestVisit ? ($schoolSupervisors[$r->partner_school_id] ?? []) : [];
    $myVisits     = $canRequestVisit ? ($visitRequests->get($r->id) ?? collect()) : collect();
    $hasOpenVisit = $myVisits->contains(fn ($v) => in_array($v->status, ['pending', 'scheduled'], true));

    $visitBadge = fn ($s) => match ($s) {
        'completed' => 'bg-emerald-50 text-emerald-700',
        'scheduled' => 'bg-blue-50 text-blue-700',
        'cancelled' => 'bg-slate-100 text-slate-500',
        default     => 'bg-amber-50 text-amber-700',
    };
@endphp

<div id="report-{{ $r->id }}" class="p-5 scroll-mt-24" x-data="{ reply: false, visit: false }">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-sm font-bold text-slate-800">{{ $r->display_title }}</p>
            <p class="text-xs text-slate-400 mt-0.5">
                <span class="font-semibold text-slate-500">{{ $r->category_label }}</span>
                · {{ $r->reporter_label }}: {{ $r->reporter_name }}
                @if ($r->program) · {{ $r->program }} Block {{ $r->block }} @endif
                @if ($r->student) · About {{ $r->student->full_name }} @endif
                · {{ $r->created_at->format('M j, Y g:i A') }}
            </p>
        </div>
        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $badge }}">{{ $r->status_label }}</span>
    </div>

    @if ($r->note)
        <p class="text-sm text-slate-700 mt-3 whitespace-pre-line">{{ $r->note }}</p>
    @endif

    @if ($r->has_attachment)
        <div class="mt-3">
            @if ($r->attachment_type === 'video')
                <video controls preload="metadata" class="w-full max-w-lg max-h-72 rounded-xl bg-slate-900"
                       src="{{ route('coordinator.reports.attachment', $r) }}"></video>
            @else
                <a href="{{ route('coordinator.reports.attachment', $r) }}" target="_blank">
                    <img src="{{ route('coordinator.reports.attachment', $r) }}" alt="Attachment"
                         class="max-h-72 rounded-xl border border-slate-100">
                </a>
            @endif
        </div>
    @endif

    @if ($r->coordinator_note)
        <div class="mt-3 rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm text-slate-700">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Coordinator reply</p>
            {{ $r->coordinator_note }}
        </div>
    @endif

    {{-- Actions --}}
    @if ($readonly)
        <a href="{{ route('coordinator.student-heads.index', ['status' => 'all']) }}#report-{{ $r->id }}"
           class="inline-block mt-3 text-xs font-semibold text-blue-600 hover:underline">
            Manage this report on the Student Heads page &rarr;
        </a>
    @elseif ($r->status !== 'resolved')
        <div class="mt-4 flex flex-wrap items-center gap-2">
            @if ($isHeadUnavailable)
                @if ($onHeadsPage)
                    <form method="POST" action="{{ route('coordinator.student-heads.reports.dismiss', $r) }}">
                        @csrf @method('PATCH')
                        <button class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold">Close without changing the head</button>
                    </form>
                    <span class="text-xs text-slate-400">Assigning a new head in the block cards above closes it automatically.</span>
                @else
                    <a href="{{ route('coordinator.student-heads.index') }}"
                       class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Assign a new head</a>
                @endif
            @else
                @if ($r->status === 'open')
                    <form method="POST" action="{{ route('coordinator.reports.acknowledge', $r) }}">
                        @csrf @method('PATCH')
                        <button class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold">Mark as reviewed</button>
                    </form>
                @endif
                <button type="button" @click="reply = !reply"
                        class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Reply</button>
                <form method="POST" action="{{ route('coordinator.reports.resolve', $r) }}"
                      onsubmit="return confirm('Mark this report as resolved? It cannot be reopened.');">
                    @csrf @method('PATCH')
                    <button class="px-4 py-2 rounded-xl border-2 border-emerald-200 text-emerald-700 hover:bg-emerald-50 text-xs font-semibold">Resolve</button>
                </form>
            @endif
        </div>

        @unless ($isHeadUnavailable)
            <form method="POST" action="{{ route('coordinator.reports.reply', $r) }}" x-show="reply" x-cloak
                  class="mt-3 max-w-xl space-y-2">
                @csrf @method('PATCH')
                <textarea name="note" required minlength="2" maxlength="500" rows="3"
                          placeholder="Your reply (the reporter can read it)" class="{{ $field }}">{{ $r->coordinator_note }}</textarea>
                <div class="flex flex-wrap gap-2">
                    <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold">Send reply</button>
                    <button name="resolve" value="1" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">Reply and resolve</button>
                    <button type="button" @click="reply = false" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
                </div>
            </form>
        @endunless
    @else
        <p class="mt-3 text-xs text-slate-400">Resolved {{ $r->resolved_at?->format('M j, Y') }}</p>
    @endif

    {{-- Surprise visit (Cooperating Teacher reports) --}}
    @if ($canRequestVisit)
        <div class="mt-4 pt-4 border-t border-slate-100">
            <div class="flex flex-wrap items-center gap-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Surprise visit</p>

                @foreach ($myVisits as $v)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $visitBadge($v->status) }}">
                        {{ $v->supervisor?->full_name ?? 'Supervisor' }} · {{ $v->status_label }}
                    </span>
                @endforeach

                @if (! $hasOpenVisit)
                    <button type="button" @click="visit = !visit"
                            class="px-3 py-1.5 rounded-xl border-2 border-indigo-200 text-indigo-700 hover:bg-indigo-50 text-xs font-semibold">
                        Request a surprise visit
                    </button>
                @endif
            </div>

            @if (! $hasOpenVisit)
                <form method="POST" action="{{ route('coordinator.surprise-visits.store') }}" x-show="visit" x-cloak
                      class="mt-3 max-w-xl space-y-2">
                    @csrf
                    <input type="hidden" name="partner_school_id" value="{{ $r->partner_school_id }}">
                    <input type="hidden" name="report_id" value="{{ $r->id }}">

                    @if (count($supers) === 0)
                        <p class="text-xs text-amber-600">No supervisor has students deployed at this school yet.</p>
                    @else
                        <select name="supervisor_id" required class="{{ $field }}">
                            @if (count($supers) > 1)
                                <option value="" disabled selected>Choose a supervisor…</option>
                            @endif
                            @foreach ($supers as $s)
                                <option value="{{ $s['id'] }}">{{ $s['name'] }}</option>
                            @endforeach
                        </select>
                        <textarea name="note" required minlength="3" maxlength="1000" rows="3"
                                  placeholder="Note for the supervisor: why the visit is needed"
                                  class="{{ $field }}">{{ old('note') }}</textarea>
                        <div class="flex flex-wrap gap-2">
                            <button class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">Send request</button>
                            <button type="button" @click="visit = false" class="px-4 py-2 rounded-xl text-slate-500 text-xs font-semibold">Close</button>
                        </div>
                    @endif
                </form>
            @endif
        </div>
    @endif
</div>