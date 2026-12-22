{{-- resources/views/dtr/review/show.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>DTR – {{ $student->full_name }} – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $confirmed = $submission->isConfirmed();
    $returned  = $submission->isReturned();
    $outdated  = ! $confirmed && $submission->isOutdated();
    $t = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('g:i A') : '-';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar)

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route($rp . '.index') }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to Daily Time Records</a>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">{{ $roleLabel }} · {{ $stage }}</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $student->full_name }}</h1>
            <p class="text-sm text-slate-400">{{ $student->student_number }} · {{ $student->program }}{{ $student->block ? ' Block ' . $student->block : '' }}</p>
        </div>
        <a href="{{ route($rp . '.pdf', ['student' => $student, 'stage' => $stage]) }}" target="_blank"
           class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-semibold">Download DTR (PDF)</a>
    </div>

    <x-flash />

    @unless ($canReview)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium">{{ $viewNote }}</div>
    @endunless

    @if ($confirmed)
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            <span class="font-bold">Hours validated: {{ \App\Models\Student::hm($submission->validated_hours) }}.</span>
            Checked by {{ $submission->confirmed_by_name }} on {{ $submission->confirmed_at->format('M d, Y · h:i A') }}.
        </div>
    @elseif ($returned)
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm">
            <span class="font-bold">Returned</span> by {{ $submission->returned_by_name }}: {{ $submission->return_reason }}. Waiting for the Cooperating Teacher.
        </div>
    @elseif ($outdated)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium">
            The hours changed after the teacher signed ({{ \App\Models\Student::hm($submission->total_hours) }} then, {{ \App\Models\Student::hm($submission->currentHours()) }} now).
            It cannot be confirmed until the teacher signs again.
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <p class="text-sm font-bold text-slate-800">{{ $report['school'] ?: 'Cooperating school' }}</p>
                <p class="text-xs text-slate-400">Counted attendance of the whole {{ $stage }}.</p>
            </div>
            <div class="overflow-x-auto max-h-[28rem] overflow-y-auto">
                <table class="w-full text-sm">
                    <thead class="sticky top-0">
                        <tr class="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-widest text-slate-400">
                            <th class="px-6 py-3">Date</th><th class="px-3 py-3">Time In</th><th class="px-3 py-3">Time Out</th><th class="px-3 py-3">Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($report['logs'] as $log)
                            <tr>
                                <td class="px-6 py-2.5">{{ $log->date->format('D, M j, Y') }}</td>
                                <td class="px-3 py-2.5">{{ $t($log->time_in) }}</td>
                                <td class="px-3 py-2.5">{{ $t($log->time_out) }}</td>
                                <td class="px-3 py-2.5 font-semibold">{{ \App\Models\Student::hm($log->hours_rendered) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-8 text-center text-slate-400">No counted attendance.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50 font-bold text-slate-800">
                            <td class="px-6 py-3" colspan="3">Total hours rendered</td>
                            <td class="px-3 py-3">{{ \App\Models\Student::hm($report['total']) }} <span class="text-xs font-normal text-slate-400">of {{ $report['required'] }}</span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="space-y-6">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">What the teacher signed</h2>
                <p class="text-sm text-slate-700"><span class="font-semibold">{{ $submission->cooperating_teacher_name ?: 'Cooperating Teacher' }}</span><br>
                    <span class="text-xs text-slate-400">Submitted {{ $submission->submitted_at->format('M d, Y · h:i A') }} for {{ \App\Models\Student::hm($submission->total_hours) }} ({{ $submission->days }} day(s))</span></p>

                @if ($signature)
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Digital signature</p>
                        <img src="{{ $signature }}" alt="Signature" class="h-24 rounded-xl border border-slate-200 bg-white p-2">
                    </div>
                @endif
                @if ($submission->form_photo_path)
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Photo of the signed paper DTR</p>
                        <a href="{{ route($rp . '.photo', ['student' => $student, 'stage' => $stage]) }}" target="_blank">
                            <img src="{{ route($rp . '.photo', ['student' => $student, 'stage' => $stage]) }}" alt="Signed DTR" class="max-h-64 rounded-xl border border-slate-200">
                        </a>
                    </div>
                @endif
            </div>

            @if ($canReview && ! $confirmed && ! $returned)
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
                    <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Check</h2>
                    <p class="text-xs text-slate-500">Compare the hours with the student's attendance. Confirming validates the student's {{ $stage }} hours.</p>

                    <form method="POST" action="{{ route($rp . '.confirm', $student) }}">
                        @csrf
                        <input type="hidden" name="stage" value="{{ $stage }}">
                        <button type="submit" @disabled($outdated)
                                class="w-full px-4 py-2.5 rounded-xl text-white text-sm font-semibold {{ $outdated ? 'bg-slate-300 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-700' }}">Confirm and validate hours</button>
                    </form>

                    <form method="POST" action="{{ route($rp . '.return', $student) }}" class="space-y-2 pt-3 border-t border-slate-100">
                        @csrf
                        <input type="hidden" name="stage" value="{{ $stage }}">
                        <label class="block text-xs font-semibold text-slate-500">Return to the Cooperating Teacher</label>
                        <textarea name="reason" rows="3" required minlength="5" maxlength="500" placeholder="What needs to be fixed?"
                                  class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-300">{{ old('reason') }}</textarea>
                        @error('reason')<p class="text-xs font-semibold text-red-600">{{ $message }}</p>@enderror
                        <button type="submit" class="w-full px-4 py-2.5 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-sm font-semibold">Return for changes</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</main>
</body>
</html>
