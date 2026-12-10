{{-- Supervisor only: answer the coordinator's completion request. --}}
@php
    $evaluation  = $internshipEvaluation ?? null;
    $passPending = $student->is_internship_pass_pending;
    $completed   = (bool) $student->internship_completed_at;
    $canPassInternship     = $canPassInternship ?? false;
    $internshipPassBlocker = $internshipPassBlocker ?? null;
@endphp
@if ($isInternship || $completed)
<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
    <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Your pass</h2>
    @if ($completed)
        <div class="flex items-start gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
            <div>
                <p class="text-sm font-bold text-emerald-700">Internship completed</p>
                <p class="text-xs text-emerald-600 mt-0.5">The student is valid.</p>
            </div>
        </div>
    @elseif ($passPending)
        <form method="POST"
              action="{{ route('supervisor.students.pass-internship', $student) }}"
              onsubmit="return confirm('Pass this student for the Internship? This completes the Internship and makes the student valid.');"
              class="flex flex-wrap items-center justify-between gap-3">
            @csrf
            @method('PATCH')
            <p class="text-xs text-slate-600 max-w-md">The coordinator sent the completion request. Passing the student completes the Internship.</p>
            <button type="submit" @disabled(! $canPassInternship)
                    class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-colors duration-150
                           {{ $canPassInternship ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow shadow-emerald-200' : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                Pass Student
            </button>
        </form>
        @unless ($canPassInternship)
            <p class="mt-3 text-xs font-semibold text-amber-700">{{ $internshipPassBlocker ?? 'This student has no open Internship deployment under you.' }}</p>
        @endunless
    @elseif ($evaluation)
        <p class="text-xs text-slate-500">Waiting for the coordinator to send the completion request.</p>
    @else
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-500 max-w-md">The final observation and evaluation are done from the Evaluation page.</p>
            <a href="{{ route('supervisor.evaluations.index') }}"
               class="px-5 py-2.5 rounded-xl text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white shadow shadow-blue-200 transition-colors">Go to Evaluations</a>
        </div>
    @endif
</div>
@endif
