@extends('teacher.layout')

@section('title', 'Field Study Form')

@php
    $confirmed = (bool) $form?->confirmed_at;
    $returned  = $submitted && ! $confirmed && (bool) $form?->returned_at;
    $editable  = $submitted && ! $confirmed;
    $mode      = $editable ? 'edit' : 'create';
    $level     = $student->current_field_study_level;
    $field     = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    $correction = $history->where('action', 'corrected_by_coordinator')->last();
@endphp

@section('content')
<div x-data="cameraCapture({ mode: '{{ $mode }}', startEditing: {{ ($errors->any() || $returned) && $editable ? 'true' : 'false' }} })"
     @beforeunload.window="stop()" class="space-y-6">

    <div>
        <a href="{{ route('teacher.field-study.index') }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to Field Study forms</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">Cooperating Teacher · Field Study</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">School Grading Form</h1>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <div class="lg:col-span-1 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
            <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Filled Automatically</h2>
            <dl class="space-y-3">
                <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</dt>
                    <dd class="text-sm font-semibold text-slate-800">{{ $student->full_name }}</dd>
                    <dd class="text-xs font-mono text-slate-500">{{ $student->student_number }}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</dt>
                    <dd class="text-sm font-semibold text-slate-800">{{ $deployment->partnerSchool?->school_name ?? '—' }}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating Principal</dt>
                    <dd class="text-sm font-semibold text-slate-800">{{ $deployment->partnerSchool?->principal_name ?: 'No principal on file' }}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Course / Major</dt>
                    <dd class="text-sm font-semibold text-slate-800">{{ $student->program ?? '—' }}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Block</dt>
                    <dd class="text-sm font-semibold text-slate-800">{{ $student->block ? 'Block ' . $student->block : '—' }}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Current Level</dt>
                    <dd class="text-sm font-semibold text-slate-800">{{ $level === null ? 'Field Study finished' : 'Field Study ' . $level }}</dd></div>
            </dl>
            <p class="mt-4 text-xs text-slate-400">The school grade counts toward the student's Field Study 2 final grade. The student sees it only after the coordinator confirms it.</p>
        </div>

        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">

            @if ($submitted)

                {{-- Status banner --}}
                @if ($confirmed)
                    <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
                        Confirmed{{ $form->confirmer_name ? ' by ' . $form->confirmer_name : '' }} on {{ $form->confirmed_at->format('M d, Y · h:i A') }}.
                        This grade is final and can no longer be edited or deleted.
                    </div>
                    @if ($correction)
                        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                            The coordinator corrected your grade from
                            <span class="font-bold">{{ number_format((float) $correction->old_grade, 2) }}</span> to
                            <span class="font-bold">{{ number_format((float) $correction->new_grade, 2) }}</span>.
                            Reason: {{ $correction->reason }}
                        </div>
                    @endif
                @elseif ($returned)
                    <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm space-y-1">
                        <p class="font-bold">{{ $form->returner_name ?: 'The Supervising Teacher' }} returned this form for changes ({{ $form->returned_at->format('M d, Y · h:i A') }}).</p>
                        <p>Reason: {{ $form->return_reason }}</p>
                        <p class="text-rose-600">Fix it below and save to send it back for checking.</p>
                    </div>
                @else
                    <div class="px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-sm">
                        Submitted on {{ $form->submitted_at->format('M d, Y · h:i A') }}. Waiting for the Supervising Teacher to check it.
                        You can edit or delete it until it is confirmed.
                    </div>
                @endif

                {{-- Current values --}}
                <div x-show="! editing" class="space-y-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div><p class="text-xs font-semibold text-slate-500 mb-1">Total Points</p>
                            <p class="text-2xl font-extrabold text-slate-800">{{ number_format((float) $form->school_grade, 2) }}</p></div>
                        <div><p class="text-xs font-semibold text-slate-500 mb-1">Cooperating Teacher</p>
                            <p class="text-sm text-slate-700">{{ $form->cooperating_teacher_name ?: '—' }}</p></div>
                    </div>
                    <div><p class="text-xs font-semibold text-slate-500 mb-1">Comment / Feedback</p>
                        <p class="text-sm text-slate-700 whitespace-pre-line">{{ $form->remarks ?: 'No comment.' }}</p></div>
                    @if ($form->form_photo_path)
                        <div><p class="text-xs font-semibold text-slate-500 mb-2">Photo of the signed form</p>
                            <img src="{{ route('teacher.field-study.photo', $student) }}" alt="Signed grading form" class="max-h-[28rem] rounded-xl border border-slate-200"></div>
                    @endif

                    @if ($editable)
                        <div class="flex flex-wrap items-center gap-3 pt-2">
                            <button type="button" @click="editing = true"
                                    class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">{{ $returned ? 'Fix and resubmit' : 'Edit' }}</button>

                            <form method="POST" action="{{ route('teacher.field-study.destroy', $student) }}"
                                  onsubmit="return confirm('Delete this submitted grade and photo? You can submit a new one afterwards.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-5 py-2.5 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-sm font-semibold">Delete</button>
                            </form>
                        </div>
                    @endif
                </div>

                {{-- Edit form --}}
                @if ($editable)
                    <form x-show="editing" x-cloak method="POST" action="{{ route('teacher.field-study.update', $student) }}" class="space-y-5">
                        @csrf
                        @method('PUT')

                        <div>
                            <label for="school_grade" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Total Points <span class="normal-case font-medium">(0 to 100)</span></label>
                            <input type="number" name="school_grade" id="school_grade" step="0.01" min="0" max="100" required
                                   value="{{ old('school_grade', $form->school_grade) }}" class="{{ $field }} sm:w-48">
                        </div>

                        <div>
                            <label for="remarks" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Comment / Feedback <span class="normal-case font-medium">(optional)</span></label>
                            <textarea name="remarks" id="remarks" rows="4" maxlength="2000" class="{{ $field }} resize-none">{{ old('remarks', $form->remarks) }}</textarea>
                        </div>

                        @include('teacher.field-study.partials.camera', [
                            'optional'        => true,
                            'currentPhotoUrl' => $form->form_photo_path ? route('teacher.field-study.photo', $student) : null,
                        ])

                        <div class="flex items-center gap-3 pt-1">
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">{{ $returned ? 'Save and resubmit' : 'Save changes' }}</button>
                            <button type="button" @click="editing = false; stop()" class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</button>
                        </div>
                    </form>
                @endif

            @elseif (! $schedule)
                <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">The supervisor has not set the opening date for your school yet.</div>

            @elseif (! $isOpen)
                <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                    This form opens on <span class="font-semibold">{{ $schedule->opens_on->format('F j, Y') }}</span>.
                </div>

            @elseif ($student->field_study_completed_at !== null)
                <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">Field Study is already completed for this student. No form was recorded.</div>

            @else
                <form method="POST" action="{{ route('teacher.field-study.save', $student) }}" class="space-y-5"
                      @submit="if (! canSubmit) { $event.preventDefault(); error = 'Take the photo and confirm first.'; }">
                    @csrf

                    <div>
                        <label for="school_grade" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Total Points <span class="normal-case font-medium">(0 to 100)</span></label>
                        <input type="number" name="school_grade" id="school_grade" step="0.01" min="0" max="100" required
                               value="{{ old('school_grade') }}" class="{{ $field }} sm:w-48">
                    </div>

                    <div>
                        <label for="remarks" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Comment / Feedback <span class="normal-case font-medium">(optional)</span></label>
                        <textarea name="remarks" id="remarks" rows="4" maxlength="2000" class="{{ $field }} resize-none">{{ old('remarks') }}</textarea>
                    </div>

                    @include('teacher.field-study.partials.camera', ['optional' => false, 'currentPhotoUrl' => null])

                    <label class="flex items-start gap-2 text-sm text-slate-600">
                        <input type="checkbox" name="confirm" value="1" x-model="confirmed" class="mt-1 rounded border-slate-300">
                        <span>I confirm the Total Points match the paper form. The Supervising Teacher will check it. I can edit or delete it until it is confirmed.</span>
                    </label>

                    <div class="flex items-center gap-3 pt-1">
                        <button type="submit" :disabled="! canSubmit"
                                :class="canSubmit ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                                class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-all">Submit Form</button>
                        <a href="{{ route('teacher.field-study.index') }}" class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
                    </div>
                </form>
            @endif

            {{-- History --}}
            @if ($history->isNotEmpty())
                <div class="pt-5 border-t border-slate-100">
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-3">History</p>
                    <ul class="space-y-2 text-sm">
                        @foreach ($history as $h)
                            <li class="flex flex-wrap items-center justify-between gap-2 text-slate-600">
                                <span>
                                    {{ $h->action_label }}
                                    @if ($h->old_grade !== null && $h->new_grade !== null && (float) $h->old_grade !== (float) $h->new_grade)
                                        <span class="font-semibold">({{ number_format((float) $h->old_grade, 2) }} → {{ number_format((float) $h->new_grade, 2) }})</span>
                                    @elseif ($h->new_grade !== null)
                                        <span class="font-semibold">({{ number_format((float) $h->new_grade, 2) }})</span>
                                    @endif
                                </span>
                                <span class="text-xs text-slate-400">{{ $h->created_at->format('M d, Y · h:i A') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function cameraCapture({ mode, startEditing }) {
        return {
            mode: mode,
            editing: mode === 'create' ? true : startEditing,
            stream: null, active: false, photo: '', error: '', confirmed: false,

            get canSubmit() {
                return this.mode === 'edit' ? true : (this.photo !== '' && this.confirmed);
            },

            async start() {
                this.error = '';
                if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) {
                    this.error = 'The camera is not available. Open this page over HTTPS in a supported browser.';
                    return;
                }
                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                    this.active = true;
                    this.$refs.video.srcObject = this.stream;
                    await this.$refs.video.play();
                } catch (e) {
                    this.stop();
                    this.error = 'Could not open the camera. Please allow camera access and try again.';
                }
            },

            capture() {
                const video = this.$refs.video;
                if (! video.videoWidth) { this.error = 'The camera is not ready yet. Try again in a moment.'; return; }
                const scale = Math.min(1, 1600 / video.videoWidth);
                const canvas = this.$refs.canvas;
                canvas.width = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                this.photo = canvas.toDataURL('image/jpeg', 0.85);
                this.error = '';
                this.stop();
            },

            retake() { this.photo = ''; this.start(); },

            stop() {
                if (this.stream) { this.stream.getTracks().forEach(t => t.stop()); }
                this.stream = null;
                this.active = false;
            },
        };
    }
</script>
@endpush