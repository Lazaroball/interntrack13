@php
    $dr_dep = \App\Models\Deployment::where('student_id', $student->id)->where('program', 'Internship')
        ->where('status', '!=', 'cancelled')->latest('id')->first();
    $dr_ev  = $dr_dep ? \App\Models\Evaluation::where('deployment_id', $dr_dep->id)->latest('id')->first() : null;
    $dr_sup = $dr_ev && $dr_ev->isConfirmed();
    $dr_fin = $dr_ev && $dr_ev->isFinal();
    $dr_b   = $dr_sup ? $dr_ev->breakdown() : null;
    $dr_res = $dr_sup ? $dr_ev->otherEvaluatorResults()->orderBy('id')->get() : collect();
    // Percentages of this student's batch (were wrongly shown as 50 / 50 before).
    $dr_w   = $dr_ev ? $dr_ev->gradingWeights() : \App\Models\GradingWeight::forStudent($student, 'internship');
    $dr_pe  = \App\Models\GradingWeight::pct($dr_w['evaluators']);
    $dr_pa  = \App\Models\GradingWeight::pct($dr_w['activities']);
@endphp

<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
        <h2 class="text-sm font-bold text-slate-800">Final Demo Grades</h2>
        <p class="text-xs text-slate-400 mt-0.5">Shown after your supervisor confirms the evaluation.</p>
    </div>

    @if (! $dr_sup)
        <p class="p-6 text-sm text-slate-400 italic">
            {{ $dr_ev?->reopened_at ? 'Your evaluation is being reviewed again. The grades will show after your supervisor confirms.' : 'Your final demo grades are not available yet.' }}
        </p>
    @else
        <div class="p-6 space-y-4">
            <div class="rounded-xl border border-slate-100 px-4 py-3 flex items-start justify-between gap-3">
                <div class="leading-tight">
                    <p class="text-sm font-semibold text-slate-800">Supervisor · {{ $dr_ev->supervisor?->full_name }}</p>
                    @if ($dr_ev->comments)<p class="text-xs text-slate-500 mt-1 whitespace-pre-line">“{{ $dr_ev->comments }}”</p>@endif
                </div>
                <span class="text-lg font-extrabold text-slate-800">{{ number_format($dr_b['supervisor_total'], 2) }}</span>
            </div>

            @foreach ($dr_res as $r)
                <div class="rounded-xl border border-slate-100 px-4 py-3 flex items-start justify-between gap-3">
                    <div class="leading-tight">
                        <p class="text-sm font-semibold text-slate-800">{{ $r->evaluator_name }}</p>
                        <p class="text-xs text-slate-400">{{ $r->evaluator_role ?: '—' }}{{ $r->evaluator_school ? ' · ' . $r->evaluator_school : '' }}</p>
                        @if ($r->remarks)<p class="text-xs text-slate-500 mt-1 whitespace-pre-line">“{{ $r->remarks }}”</p>@endif
                    </div>
                    <span class="text-lg font-extrabold text-slate-800">{{ number_format((float) $r->final_grade, 2) }}</span>
                </div>
            @endforeach

            <div class="rounded-xl bg-blue-50 border border-blue-100 px-4 py-3 flex items-center justify-between">
                <span class="text-sm font-semibold text-blue-800">Demo grade (average of {{ $dr_res->count() + 1 }}) · {{ $dr_pe }}%</span>
                <span class="text-xl font-extrabold text-blue-700">{{ number_format($dr_b['demo_average'], 2) }}</span>
            </div>

            @if ($dr_fin)
                @php $dr_pass = $dr_b['result'] === 'passed'; @endphp
                <div class="rounded-xl border px-4 py-3 space-y-1 {{ $dr_pass ? 'bg-emerald-50 border-emerald-200' : 'bg-rose-50 border-rose-200' }}">
                    <div class="flex items-center justify-between text-xs text-slate-600"><span>Activities grade · {{ $dr_pa }}%</span><span class="font-semibold">{{ $dr_b['activities_grade'] !== null ? number_format($dr_b['activities_grade'], 2) : '—' }}</span></div>
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-bold text-slate-800">Final grade</span>
                        <span class="text-2xl font-extrabold {{ $dr_pass ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($dr_b['final_grade'], 2) }} · {{ strtoupper($dr_b['result']) }}</span>
                    </div>
                </div>
            @else
                <p class="text-xs text-slate-400">Your final grade ({{ $dr_pe }}% demo + {{ $dr_pa }}% activities) shows after the coordinator confirms it.</p>
            @endif
        </div>
    @endif
</div>