{{-- resources/views/student/partials/grade-summary.blade.php
     Shows released grades. Pass ['student' => $student] (and optionally 'grades' => $grades).
     Prints nothing until the coordinator releases a grade. --}}
@php
    $gs       = $grades ?? $student->gradesForStudent();
    $gsIntern = $gs && $gs['stage'] === 'Internship';

    $gsFmt   = fn ($v) => $v !== null ? number_format((float) $v, 2) : '—';
    $gsPct   = fn ($w) => (int) round(((float) $w) * 100);
    $gsBadge = function (?string $result) {
        if (! $result) {
            return '';
        }
        $cls = $result === 'passed' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700';

        return '<span class="ml-2 px-2 py-0.5 rounded-full text-[11px] font-bold ' . $cls . '">' . ucfirst($result) . '</span>';
    };
@endphp

@if ($gs)

    {{-- ============================== FIELD STUDY ============================== --}}
    @unless ($gsIntern)
        @foreach ([1, 2] as $n)
            @php $b = $gs['levels'][$n] ?? null; @endphp

            <section class="space-y-3">
                <h2 class="text-lg font-bold text-slate-800">Field Study {{ $n }} Grade</h2>

                @if (! $b)
                    <div class="bg-white rounded-2xl border border-slate-100 p-5 text-sm text-slate-500">
                        @if ($n === 2)
                            Your Field Study 2 grade will appear here after your coordinator confirms your Cooperating Teacher's grade.
                        @else
                            No Field Study 1 grade yet.
                        @endif
                    </div>
                @else
                    <div class="bg-white rounded-2xl border border-slate-100 divide-y divide-slate-100 text-sm">
                        <div class="flex items-center justify-between px-5 py-3">
                            <span class="text-slate-600">Activities average grade
                                <span class="text-slate-400">({{ $gsPct($b['weights']['activities']) }}%)</span></span>
                            <span class="font-bold text-slate-800">{{ $gsFmt($b['activities']) }}</span>
                        </div>

                        @if ($n === 2)
                            <div class="flex items-center justify-between px-5 py-3">
                                <span class="text-slate-600">Cooperating Teacher grade
                                    <span class="text-slate-400">({{ $gsPct($b['weights']['school'] ?? 0.5) }}%)</span></span>
                                <span class="font-bold text-slate-800">{{ $gsFmt($b['school']) }}</span>
                            </div>
                        @endif

                        <div class="flex items-center justify-between px-5 py-4 bg-slate-50 rounded-b-2xl">
                            <span class="font-bold text-slate-800">Total Field Study {{ $n }} Grade</span>
                            <span class="text-base font-extrabold text-slate-800">{{ $gsFmt($b['final_grade']) }}{!! $gsBadge($b['result']) !!}</span>
                        </div>
                    </div>

                    @if ($n === 2)
                        <div class="bg-white rounded-2xl border border-slate-100 p-5">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Cooperating Teacher's suggestion</p>
                            @if (! empty($b['suggestion']))
                                <p class="text-sm text-slate-700 whitespace-pre-line">{{ $b['suggestion'] }}</p>
                            @else
                                <p class="text-sm text-slate-400 italic">No suggestion was written.</p>
                            @endif
                        </div>
                    @endif
                @endif
            </section>
        @endforeach
    @endunless

    {{-- ============================== INTERNSHIP ============================== --}}
    @if ($gsIntern)
        @php $i = $gs['internship']; @endphp

        <section class="space-y-3">
            <h2 class="text-lg font-bold text-slate-800">Internship Grade</h2>

            <div class="bg-white rounded-2xl border border-slate-100 divide-y divide-slate-100 text-sm">
                <div class="flex items-center justify-between px-5 py-3">
                    <span class="text-slate-600">Supervisor evaluation score</span>
                    <span class="font-bold text-slate-800">{{ $gsFmt($i['supervisor_total']) }}</span>
                </div>
                <div class="flex items-center justify-between px-5 py-3">
                    <span class="text-slate-600">Other evaluators' average
                        <span class="text-slate-400">({{ $i['others_count'] }} {{ \Illuminate\Support\Str::plural('evaluator', $i['others_count']) }})</span></span>
                    <span class="font-bold text-slate-800">{{ $gsFmt($i['others_average']) }}</span>
                </div>
                <div class="flex items-center justify-between px-5 py-3 bg-slate-50">
                    <span class="font-semibold text-slate-700">Evaluation Final Grade
                        <span class="text-slate-400 font-normal">({{ $gsPct($i['weights']['evaluators']) }}%)</span></span>
                    <span class="font-extrabold text-slate-800">{{ $gsFmt($i['evaluation_grade']) }}</span>
                </div>
                <div class="flex items-center justify-between px-5 py-3">
                    <span class="text-slate-600">Activities average grade
                        <span class="text-slate-400">({{ $gsPct($i['weights']['activities']) }}%)</span></span>
                    <span class="font-bold text-slate-800">{{ $gsFmt($i['activities_grade']) }}</span>
                </div>
                <div class="flex items-center justify-between px-5 py-4 bg-slate-50 rounded-b-2xl">
                    <span class="font-bold text-slate-800">Total Internship Grade</span>
                    <span class="text-base font-extrabold text-slate-800">{{ $gsFmt($i['final_grade']) }}{!! $gsBadge($i['result']) !!}</span>
                </div>
            </div>

            @if ($i['final_grade'] === null)
                <p class="text-xs text-amber-600 font-semibold">
                    Your Internship Grade will be computed once your coordinator has graded your Activities.
                </p>
            @endif

            <div class="bg-white rounded-2xl border border-slate-100 p-5 space-y-4">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Supervisor's comments</p>
                    @if (! empty($i['supervisor_comments']))
                        <p class="text-sm text-slate-700 whitespace-pre-line">{{ $i['supervisor_comments'] }}</p>
                    @else
                        <p class="text-sm text-slate-400 italic">No comments.</p>
                    @endif
                </div>

                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Evaluators' remarks</p>
                    @forelse ($i['evaluator_remarks'] as $remark)
                        <p class="text-sm text-slate-700 whitespace-pre-line {{ ! $loop->first ? 'mt-2 pt-2 border-t border-slate-100' : '' }}">{{ $remark }}</p>
                    @empty
                        <p class="text-sm text-slate-400 italic">No remarks.</p>
                    @endforelse
                </div>
            </div>
        </section>
    @endif
@endif