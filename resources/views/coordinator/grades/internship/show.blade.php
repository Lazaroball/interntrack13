{{-- resources/views/coordinator/grades/internship/show.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Internship Result – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>

@php
    $areas     = config('evaluation_form.areas');
    $completed = (bool) $student->internship_completed_at;
    $final     = (bool) $evaluation?->isFinal();
    $supConf   = (bool) $evaluation?->isConfirmed();
    $shown     = $evaluation ? ($final ? $evaluation->breakdown() : $evaluation->computeBreakdown()) : null;
    $passed    = $shown && $shown['result'] === 'passed';
    $finalBlk  = $evaluation && ! $final ? $evaluation->finalBlocker() : null;
    $act       = class_exists(\App\Models\Activity::class) ? \App\Models\Activity::summaryFor($student, 'Internship') : null;
    $in        = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm outline-none focus:ring-2 focus:ring-blue-300';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6" x-data="{ photo: null }">

    <div>
        <a href="{{ route('coordinator.grades.internship') }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to Internship Results</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Internship Result</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $student->full_name }} · {{ $student->student_number }}</p>
    </div>

    <x-flash />
    @if (session('error'))<div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm font-semibold">{{ session('error') }}</div>@endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Placement</h2>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $deployment?->partnerSchool?->school_name ?? $evaluation?->cooperating_school ?? '—' }}</dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Supervisor</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $deployment?->supervisor?->full_name ?? $evaluation?->supervisor?->full_name ?? '—' }}</dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Course / Major</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $evaluation?->major ?? $student->program ?? '—' }}</dd></div>
                    <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Block</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ ($evaluation?->block ?? $student->block) ? 'Block ' . ($evaluation?->block ?? $student->block) : '—' }}</dd></div>
                    @if ($evaluation?->observationSchedule)
                        <div class="sm:col-span-2"><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Final Observation</dt>
                            <dd class="text-sm font-semibold text-slate-800">{{ $evaluation->observationSchedule->observation_date->format('M d, Y') }}{{ $evaluation->observationSchedule->observation_time ? ' · ' . \Carbon\Carbon::parse($evaluation->observationSchedule->observation_time)->format('h:i A') : '' }}</dd></div>
                    @endif
                </dl>
            </div>

            @if (! $evaluation)
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-10 text-center">
                    <p class="text-sm font-semibold text-slate-600">No evaluation yet.</p>
                    <p class="text-xs text-slate-400 mt-1">The supervisor has not started the final evaluation.</p>
                </div>
            @else

                @if ($evaluation->reopened_at && ! $supConf)
                    <div class="px-4 py-3 rounded-xl bg-violet-50 border border-violet-200 text-violet-800 text-sm">
                        <span class="font-semibold">Reopened {{ $evaluation->reopened_at->format('M d, Y') }}.</span> {{ $evaluation->reopen_reason }}
                        The evaluators can edit and the supervisor must confirm again.
                    </div>
                @elseif (! $supConf)
                    <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                        The supervisor has not confirmed the evaluation yet. The numbers are a <span class="font-semibold">preview</span>.
                    </div>
                @endif

                {{-- Supervisor --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-slate-800">Supervisor Evaluation</h2>
                        <span class="text-sm font-extrabold text-blue-600">{{ number_format((float) $evaluation->supervisor_total_score, 2) }} / 100</span>
                    </div>
                    <div class="p-6 space-y-3">
                        @foreach ($areas as $area)
                            <div class="flex items-center justify-between text-sm"><span class="text-slate-500">{{ $area['short'] }}</span>
                                <span class="font-semibold text-slate-800">{{ $evaluation->sumCriteriaPublic($area['start'], $area['end']) }} / {{ $area['points'] }}</span></div>
                        @endforeach
                        @if ($evaluation->comments)
                            <div class="pt-3 mt-1 border-t border-slate-100"><p class="text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Supervisor Comments</p>
                                <p class="text-sm text-slate-600 whitespace-pre-line">{{ $evaluation->comments }}</p></div>
                        @endif
                    </div>
                </div>

                {{-- Evaluators --}}
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                        <h2 class="text-sm font-bold text-slate-800">Other Evaluators ({{ $results->count() }})</h2>
                        <p class="text-xs text-slate-400 mt-0.5">Check each grade against its photo. Correct it if it does not match.</p>
                    </div>

                    @forelse ($results as $result)
                        <div class="p-6 border-b border-slate-50 last:border-0 space-y-3" x-data="{ correcting: false }">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="flex items-start gap-3">
                                    @if ($result->grade_image_url)
                                        <button type="button" @click="photo = '{{ $result->grade_image_url }}'" class="block rounded-lg overflow-hidden border border-slate-200 hover:ring-2 hover:ring-blue-300 flex-shrink-0">
                                            <img src="{{ $result->grade_image_url }}" alt="Photo" class="w-20 h-20 object-cover"></button>
                                    @endif
                                    <div class="leading-tight">
                                        <p class="text-sm font-semibold text-slate-800">{{ $result->evaluator_name }}</p>
                                        <p class="text-xs text-slate-400">{{ $result->evaluator_role ?: 'No role' }}{{ $result->evaluator_school ? ' · ' . $result->evaluator_school : '' }}</p>
                                        @if ($result->remarks)<p class="text-xs text-slate-500 mt-1">“{{ $result->remarks }}”</p>@endif
                                    </div>
                                </div>
                                <span class="text-3xl font-extrabold text-slate-800">{{ number_format((float) $result->final_grade, 2) }}</span>
                            </div>

                            @unless ($final)
                                <button type="button" x-show="! correcting" @click="correcting = true" class="px-4 py-2 rounded-xl border-2 border-amber-300 bg-amber-50 text-amber-800 text-xs font-semibold">Grade does not match the photo, correct it</button>
                                <form x-show="correcting" x-cloak method="POST" action="{{ route('coordinator.internship-evaluations.correct', $result->id) }}" class="space-y-3 max-w-md"
                                      onsubmit="return confirm('Save the corrected grade? The original stays in the history.');">
                                    @csrf
                                    <input type="number" name="grade" step="0.01" min="0" max="100" required value="{{ (float) $result->final_grade }}" class="{{ $in }} sm:w-48" placeholder="Grade on the photo">
                                    <textarea name="reason" rows="2" maxlength="500" required class="{{ $in }} resize-none" placeholder="Reason (kept in the history)"></textarea>
                                    <div class="flex gap-2"><button class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-semibold">Save correction</button>
                                        <button type="button" @click="correcting = false" class="px-4 py-2 text-slate-500 text-xs font-semibold">Cancel</button></div>
                                </form>
                            @endunless

                            @if ($result->revisions->count() > 0)
                                <ul class="text-xs text-slate-500 space-y-0.5">
                                    @foreach ($result->revisions as $rev)
                                        <li>{{ $rev->created_at->format('M d, h:i A') }} · {{ $rev->label }}
                                            @if ($rev->old_grade !== null && $rev->new_grade !== null && (float) $rev->old_grade !== (float) $rev->new_grade) ({{ number_format((float) $rev->old_grade, 2) }} → {{ number_format((float) $rev->new_grade, 2) }})@elseif ($rev->new_grade !== null) ({{ number_format((float) $rev->new_grade, 2) }})@endif
                                            @if ($rev->reason) · {{ $rev->reason }}@endif · {{ $rev->changed_by_name }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @empty
                        <div class="px-6 py-8 text-center"><p class="text-sm text-slate-500">No other evaluator submitted a grade.</p></div>
                    @endforelse
                </div>
            @endif
        </div>

        {{-- RIGHT --}}
        <div class="lg:col-span-1">
            <div class="sticky top-24 space-y-6">

                @if ($shown)
                    <div class="rounded-2xl border shadow-sm overflow-hidden {{ $final ? ($passed ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200') : 'bg-white border-slate-100' }}">
                        <div class="px-6 py-4 border-b border-black/5 flex items-center justify-between">
                            <h3 class="text-sm font-bold text-slate-800">{{ $final ? 'Final Grade' : 'Final Grade (preview)' }}</h3>
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ $passed ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">{{ $passed ? 'PASSED' : 'FAILED' }}</span>
                        </div>
                        <div class="p-6 space-y-2 text-xs text-slate-600">
                            <p class="text-4xl font-extrabold {{ $passed ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($shown['final_grade'], 2) }}</p>
                            <p class="text-slate-500">Passing grade: {{ number_format($shown['passing_grade'], 2) }}</p>
                            <div class="pt-3 mt-2 border-t border-black/5 space-y-1">
                                <div class="flex justify-between"><span>Supervisor</span><span class="font-semibold">{{ number_format($shown['supervisor_total'], 2) }}</span></div>
                                @foreach ($results as $result)
                                    <div class="flex justify-between gap-3"><span class="truncate">{{ $result->evaluator_name }}</span><span class="font-semibold">{{ number_format((float) $result->final_grade, 2) }}</span></div>
                                @endforeach
                                <div class="flex justify-between pt-1 border-t border-black/5"><span>Demo grade (average of {{ $results->count() + 1 }}) · 50%</span><span class="font-semibold">{{ number_format($shown['demo_average'], 2) }}</span></div>
                                <div class="flex justify-between"><span>Activities · 50%</span><span class="font-semibold">{{ $shown['activities_grade'] !== null ? number_format($shown['activities_grade'], 2) : '—' }}</span></div>
                            </div>
                            @if ($final)<p class="text-[11px] text-slate-500 pt-2">Confirmed by the coordinator on {{ $evaluation->coordinator_confirmed_at->format('M d, Y · h:i A') }}</p>@endif
                        </div>
                    </div>
                @endif

                @if ($act)
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 text-sm space-y-1">
                        <p class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-2">Internship Activities</p>
                        <div class="flex justify-between"><span class="text-slate-500">Checked</span><span class="font-semibold">{{ $act['checked'] }} / {{ $act['total'] }}</span></div>
                        <div class="flex justify-between"><span class="text-slate-500">Points</span><span class="font-semibold">{{ $act['possible'] > 0 ? $act['earned'] . ' / ' . $act['possible'] : '—' }}</span></div>
                        <a href="{{ route('coordinator.activities.student', ['student' => $student->id, 'stage' => 'Internship']) }}" class="block pt-2 text-xs font-bold text-blue-600 hover:underline">Open activities</a>
                    </div>
                @endif

                {{-- Coordinator actions --}}
                @if ($evaluation)
                    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
                        <h3 class="text-xs font-bold uppercase tracking-widest text-blue-500">Final Evaluation</h3>

                        @if ($final)
                            <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">Confirmed. The student can see the final grade.</div>
                        @elseif ($supConf)
                            <form method="POST" action="{{ route('coordinator.internship-evaluations.confirm', $student) }}"
                                  onsubmit="return confirm('Confirm the final evaluation? The final grade becomes visible to the student.');">
                                @csrf
                                <button type="submit" @disabled($finalBlk !== null)
                                        class="w-full px-5 py-2.5 rounded-xl text-sm font-semibold {{ $finalBlk === null ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">Confirm Final Evaluation</button>
                            </form>
                            @if ($finalBlk)<p class="text-xs font-semibold text-amber-600">{{ $finalBlk }}</p>@endif
                        @endif

                        @if ($supConf && ! $completed)
                            <div x-data="{ open: false }">
                                <button type="button" x-show="! open" @click="open = true" class="w-full px-4 py-2.5 rounded-xl border-2 border-violet-200 bg-violet-50 text-violet-700 text-sm font-semibold">Reopen for correction</button>
                                <form x-show="open" x-cloak method="POST" action="{{ route('coordinator.internship-evaluations.reopen', $student) }}" class="space-y-2"
                                      onsubmit="return confirm('Reopen? The grade is cleared until the supervisor confirms again.');">
                                    @csrf
                                    <textarea name="reason" rows="3" maxlength="500" required class="{{ $in }} resize-none" placeholder="Reason for reopening"></textarea>
                                    <p class="text-[11px] text-slate-400">The evaluators' codes open again so they can edit. The supervisor can edit and must confirm again.</p>
                                    <div class="flex gap-2"><button class="px-4 py-2 rounded-xl bg-violet-600 text-white text-xs font-semibold">Reopen</button>
                                        <button type="button" @click="open = false" class="px-4 py-2 text-slate-500 text-xs font-semibold">Cancel</button></div>
                                </form>
                            </div>
                        @endif
                    </div>
                @endif

                 {{-- Pass --}}
                @php
                    $passPending = $student->is_internship_pass_pending;
                @endphp
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
                    <h3 class="text-xs font-bold uppercase tracking-widest text-blue-500">Pass Student</h3>

                    @if ($completed)
                        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                            <p class="text-sm font-bold text-emerald-700">Internship Valid</p>
                            <p class="text-xs text-emerald-600 mt-0.5">
                                Coordinator passed {{ $student->internship_coordinator_passed_at?->format('M j, Y') }}.
                                Supervisor passed {{ $student->internship_supervisor_passed_at?->format('M j, Y') }}.
                            </p>
                        </div>
                    @elseif ($passPending)
                        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200">
                            <p class="text-sm font-bold text-amber-800">Waiting for the supervisor</p>
                            <p class="text-xs text-amber-700 mt-0.5">
                                Completion request sent {{ $student->internship_coordinator_passed_at?->format('M j, Y') }}.
                                The Internship is completed when the supervisor passes the student.
                            </p>
                        </div>
                    @else
                        <form method="POST" action="{{ route('coordinator.students.pass-internship', $student) }}"
                              onsubmit="return confirm('Pass this student and send the completion request to the supervisor? The Internship is completed when the supervisor passes the student.');">
                            @csrf @method('PATCH')
                            <button type="submit" @disabled(! $canPass)
                                    class="w-full px-5 py-2.5 rounded-xl text-sm font-semibold {{ $canPass ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">Pass Student</button>
                        </form>
                        @if ($canPass)
                            <p class="text-xs text-slate-500">This sends the completion request to the supervisor.</p>
                        @else
                            <p class="text-xs font-semibold text-amber-700">{{ $blocker }}</p>
                        @endif
                    @endif

                    <a href="{{ route('coordinator.students.show', $student) }}" class="w-full inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-sm font-semibold text-slate-500 border border-slate-200 hover:bg-slate-50">Student Profile</a>
                </div>
            </div>
        </div>
    </div>

    <div x-show="photo" x-cloak @click="photo = null" @keydown.escape.window="photo = null" class="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4">
        <img :src="photo" alt="Evaluator photo" class="max-h-[90vh] max-w-full rounded-xl shadow-2xl">
    </div>
</main>
</body>
</html>