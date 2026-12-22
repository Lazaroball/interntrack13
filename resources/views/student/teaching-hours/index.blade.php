{{-- resources/views/student/teaching-hours/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>Teaching Hours – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $programLabel = $stage;

    // Who the student is waiting for
    $reviewerWord = $isHead ? 'Cooperating Teacher' : 'Student Head or Cooperating Teacher';

    $badge = fn ($log) => match (true) {
        $log->status === 'completed' && $log->paused_at => 'bg-slate-100 text-slate-600 ring-slate-200',
        $log->status === 'completed'                    => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        $log->status === 'in_progress'                  => 'bg-blue-50 text-blue-700 ring-blue-200',
        in_array($log->status, ['waiting_head', 'waiting_timeout', 'awaiting_teacher'], true) => 'bg-amber-50 text-amber-700 ring-amber-200',
        $log->status === 'cancelled'                    => 'bg-red-50 text-red-600 ring-red-200',
        default                                         => 'bg-slate-50 text-slate-500 ring-slate-200',
    };

    $fmt = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('g:i A') : '—';

    $notes = function ($log) use ($fmt) {
        $out = [];
        if ($log->recorded_by_head) $out[] = 'Recorded by Student Head';
        if ($log->auto_closed)      $out[] = 'Closed automatically at ' . $fmt($log->time_out);
        if ($log->paused_at)        $out[] = 'Paused: ' . $log->pause_reason;
        if ($log->edit_reason)      $out[] = 'Edited: ' . $log->edit_reason;
        if ($log->cancel_reason)    $out[] = $log->cancel_reason;
        if ($log->is_legacy)        $out[] = 'Before approval was required';
        return $out;
    };
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<script>
    // Time In needs the phone's location. Time Out sends it when it can (never blocks).
    function clockForm(required) {
        return {
            submitting: false,
            message: '',
            fail(text) { this.submitting = false; this.message = text; },
            submit(event) {
                if (this.submitting) return;
                const form = event.target;
                this.submitting = true;
                this.message = 'Getting your location...';

                if (!navigator.geolocation) {
                    if (required) return this.fail('This device cannot share its location.');
                    return form.submit();
                }

                navigator.geolocation.getCurrentPosition(
                    (pos) => {
                        form.elements.lat.value = pos.coords.latitude;
                        form.elements.lng.value = pos.coords.longitude;
                        form.elements.accuracy.value = pos.coords.accuracy;
                        form.submit();
                    },
                    () => {
                        if (required) return this.fail('Allow location access in your browser, then try again.');
                        form.submit();
                    },
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
                );
            }
        };
    }
</script>

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

   

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Teaching Hours</h1>
            <a href="{{ route('student.teaching-hours.dtr') }}" target="_blank"
               class="inline-block mt-1 text-xs font-semibold text-blue-600 hover:text-blue-700">Download my Daily Time Record (DTR)</a>
            <p class="text-sm text-slate-400 mt-1">
                {{ $programLabel }} attendance and rendered-hours tracking.
                @if ($isHead)
                    Your Cooperating Teacher approves each of your Time Ins and Time Outs.
                @else
                    Your Student Head or Cooperating Teacher reviews each Time In and Time Out. Hours count once your Time Out is accepted.
                @endif
            </p>
        </div>
        @if ($isHead)
            <a href="{{ route('student.head.index') }}"
               class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Student Head Panel</a>
        @endif
    </div>

    @php $dtrs = \App\Models\DtrSubmission::where('student_id', auth()->user()->student?->id)->whereNotNull('submitted_at')->get(); @endphp
    @if ($dtrs->isNotEmpty())
        <div class="flex flex-wrap gap-3">
            @foreach ($dtrs as $d)
                <div class="rounded-xl border px-4 py-3 text-sm {{ $d->isConfirmed() ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : ($d->isReturned() ? 'bg-red-50 border-red-200 text-red-700' : 'bg-amber-50 border-amber-200 text-amber-800') }}">
                    <span class="font-bold">{{ $d->stage }} DTR:</span>
                    @if ($d->isConfirmed())
                        hours validated ({{ \App\Models\Student::hm($d->validated_hours) }}), {{ $d->confirmed_at->format('M d, Y') }}
                    @elseif ($d->isReturned())
                        returned to your Cooperating Teacher
                    @else
                        signed by your Cooperating Teacher, waiting to be checked
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @if (! $deployment)

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-10 text-center">
            <h3 class="text-base font-bold text-slate-800 mb-1.5">No Active Deployment Yet</h3>
            <p class="text-sm text-slate-500 max-w-sm mx-auto leading-relaxed">
                Once your deployment is approved, you can record your teaching hours here.
            </p>
            <a href="{{ route('student.deployment.select') }}"
               class="inline-flex items-center gap-1.5 mt-5 px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700">
                Go to Deployment Setup
            </a>
        </div>

    @else

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

            {{-- Hours Progress --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide">{{ $programLabel }} Hours</h2>
                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600 ring-1 ring-blue-200">{{ $progressPercent }}%</span>
                </div>
                <div class="flex items-end justify-between mb-2">
                    <span class="text-2xl font-extrabold text-slate-800">{{ \App\Models\Student::hm($totalHours) }}</span>
                    <span class="text-sm text-slate-400">of {{ $requiredHours }} hrs</span>
                </div>
                <div class="w-full h-2.5 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full rounded-full bg-blue-600 transition-all duration-500"
                         style="width: {{ min(100, max(0, (float) $progressPercent)) }}%"></div>
                </div>
                <p class="text-xs text-slate-400 mt-3">Only accepted time counts.</p>
            </div>

            {{-- Time Clock --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 flex flex-col">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-sm font-bold text-slate-700 uppercase tracking-wide">Time Clock</h2>
                    <span class="text-xs font-semibold text-slate-500">Today's Total: <span class="text-slate-800 font-bold">{{ \App\Models\Student::hm($todayTotalHours) }}</span></span>
                </div>

                <div class="flex-1 flex flex-col justify-center">

                    @if (! $canLogHours)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                            <p class="text-sm font-bold text-amber-700">Teaching hours are unavailable</p>
                            <p class="text-xs text-amber-600 mt-0.5">
                                @if ($stageCompleted)
                                    Your {{ $programLabel }} deployment is completed, so no more hours can be logged for this stage.
                                @else
                                    Your {{ $programLabel }} deployment needs to be approved before you can log teaching hours.
                                @endif
                            </p>
                        </div>

                    @elseif ($waitingLog)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-1">
                            <p class="text-sm font-bold text-amber-700">
                                {{ $waitingLog->status === 'waiting_head' ? 'Waiting for your ' . $reviewerWord : 'Time Out waiting for approval' }}
                            </p>
                            <p class="text-xs text-amber-600">
                                @if ($waitingLog->status === 'waiting_head')
                                    You tapped Time In at <strong>{{ $fmt($waitingLog->requested_time_in) }}</strong>. The clock starts when your {{ $reviewerWord }} accepts it.
                                @else
                                    You tapped Time Out at <strong>{{ $fmt($waitingLog->requested_time_out ?: $waitingLog->time_out) }}</strong>.
                                    Hours count after your {{ $reviewerWord }} accepts it.
                                @endif
                            </p>
                        </div>

                    @elseif ($activeTodayLog)
                        <div class="rounded-xl border border-red-200 bg-red-50 p-4 space-y-4">
                            <div>
                                <p class="text-sm font-bold text-red-700">Currently Timed In</p>
                                <p class="text-xs text-red-600">Session started at <strong>{{ $fmt($activeTodayLog->time_in) }}</strong>.</p>
                            </div>
                            <form method="POST" action="{{ route('student.teaching-hours.time-out') }}"
                                  x-data="clockForm(false)" @submit.prevent="submit($event)">
                                @csrf
                                <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
                                <button type="submit" :disabled="submitting"
                                        class="w-full bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-semibold px-5 py-2.5 rounded-xl text-sm">
                                    <span x-show="!submitting">Time Out</span>
                                    <span x-show="submitting" x-cloak>Please wait...</span>
                                </button>
                                <p x-show="message" x-text="message" x-cloak class="text-xs text-red-700 mt-2"></p>
                            </form>
                        </div>

                    @elseif ($reviewerProblem)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                            <p class="text-sm font-bold text-amber-700">You cannot Time In yet</p>
                            <p class="text-xs text-amber-600 mt-0.5">{{ $reviewerProblem }}</p>
                        </div>

                    @else
                        <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 space-y-4">
                            <div>
                                <p class="text-sm font-bold text-blue-700">Ready to start a session?</p>
                                <p class="text-xs text-blue-600">
                                    Time In works only at your school (within
                                    {{ $deployment->partnerSchool->radius_meters ?? 100 }} m), from 6:00 AM to 5:00 PM.
                                </p>
                            </div>
                            <form method="POST" action="{{ route('student.teaching-hours.time-in') }}"
                                  x-data="clockForm(true)" @submit.prevent="submit($event)">
                                @csrf
                                <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
                                <button type="submit" :disabled="submitting"
                                        class="w-full bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white font-semibold px-5 py-2.5 rounded-xl text-sm">
                                    <span x-show="!submitting">Time In</span>
                                    <span x-show="submitting" x-cloak>Please wait...</span>
                                </button>
                                <p x-show="message" x-text="message" x-cloak class="text-xs text-blue-700 mt-2"></p>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Deployment Information --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-800">Deployment Information</h2>
            </div>
            <div class="p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div><p class="text-xs font-semibold text-slate-500 mb-1">Partner School</p>
                    <p class="text-sm font-semibold text-slate-800">{{ $deployment->partnerSchool->school_name ?? 'Not yet assigned' }}</p></div>
                <div><p class="text-xs font-semibold text-slate-500 mb-1">Supervisor</p>
                    <p class="text-sm text-slate-700">{{ $deployment->supervisor->full_name ?? 'Not yet assigned' }}</p></div>
                <div><p class="text-xs font-semibold text-slate-500 mb-1">School Year</p>
                    <p class="text-sm text-slate-700">{{ $deployment->school_year ?? '—' }}</p></div>
                <div><p class="text-xs font-semibold text-slate-500 mb-1">Semester</p>
                    <p class="text-sm text-slate-700">{{ $deployment->semester ?? '—' }}</p></div>
                <div><p class="text-xs font-semibold text-slate-500 mb-1">Deployment Date</p>
                    <p class="text-sm text-slate-700">{{ optional($deployment->deployment_date)->format('M j, Y') ?? '—' }}</p></div>
            </div>
        </div>

        {{-- Today's Sessions --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-800">Today's Sessions</h2>
            </div>
            <div class="p-6">
                @forelse ($todayLogs as $index => $session)
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 {{ ! $loop->first ? 'mt-2.5' : '' }}">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-400">Session {{ $index + 1 }}</p>
                            <p class="text-sm font-semibold text-slate-800">{{ $fmt($session->time_in) }} &rarr; {{ $fmt($session->time_out) }}</p>
                            @foreach ($notes($session) as $note)
                                <p class="text-[11px] text-slate-400">{{ $note }}</p>
                            @endforeach
                        </div>
                        <div class="flex items-center gap-3 flex-shrink-0">
                            <span class="text-sm font-semibold text-slate-600 hidden sm:inline">{{ $session->status === 'completed' ? \App\Models\Student::hm($session->hours_rendered) : '—' }}</span>
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $badge($session) }}">{{ $session->status_label }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-400 italic">No sessions recorded today.</p>
                @endforelse
            </div>
        </div>

        {{-- Log History --}}
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <h2 class="text-sm font-bold text-slate-800">Log History</h2>
            </div>

            @if ($history->isEmpty())
                <p class="p-10 text-center text-sm text-slate-400 italic">No logs yet. Your recorded sessions will appear here.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-400 text-xs uppercase tracking-wide border-b border-slate-100">
                                <th class="py-3 px-6 font-semibold">Date</th>
                                <th class="py-3 px-4 font-semibold">Time In</th>
                                <th class="py-3 px-4 font-semibold">Time Out</th>
                                <th class="py-3 px-4 font-semibold">Hours</th>
                                <th class="py-3 px-4 font-semibold">Status</th>
                                <th class="py-3 px-6 font-semibold">Notes</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @foreach ($history as $log)
                                <tr>
                                    <td class="py-3 px-6 font-medium text-slate-700 whitespace-nowrap">{{ $log->date->format('M j, Y') }}</td>
                                    <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $fmt($log->time_in) }}</td>
                                    <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $fmt($log->time_out) }}</td>
                                    <td class="py-3 px-4 font-semibold text-slate-700 whitespace-nowrap">{{ $log->status === 'completed' ? \App\Models\Student::hm($log->hours_rendered) : '—' }}</td>
                                    <td class="py-3 px-4">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $badge($log) }}">{{ $log->status_label }}</span>
                                    </td>
                                    <td class="py-3 px-6 text-[11px] text-slate-400">{{ implode(' · ', $notes($log)) ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="px-6 py-4 border-t border-slate-100">{{ $history->links() }}</div>
            @endif
        </div>

        {{-- Report: Student Head unavailable (not for the Student Head himself) --}}
        @if (! $isHead)
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6" x-data="{ open: false }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-800">Student Head unavailable?</h2>
                        <p class="text-xs text-slate-400 mt-0.5">
                            Your Cooperating Teacher can still approve your attendance. Report it so your coordinator can assign another Student Head for your block. This is not a chat.
                        </p>
                    </div>
                    @if (! $reportProblem)
                        <button type="button" @click="open = !open"
                                class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Make a report</button>
                    @endif
                </div>

                @if ($reportProblem)
                    <p class="mt-3 text-xs text-slate-500">{{ $reportProblem }}</p>
                @else
                    <form method="POST" action="{{ route('student.teaching-hours.report-head') }}" x-show="open" x-cloak class="mt-4 space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
                            <select name="reason" required class="w-full sm:w-64 px-3 py-2 rounded-xl border-2 border-slate-200 text-sm">
                                @foreach ($reasons as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Note (optional, 200 characters)</label>
                            <input type="text" name="note" maxlength="200" class="w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm">
                        </div>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Send report</button>
                    </form>
                @endif
            </div>
        @endif

    @endif

</main>

</body>
</html>