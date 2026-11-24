@extends('teacher.layout')

@section('title', 'Field Study Form')

@php
    $canFill = $isOpen && ! $submitted && $student->field_study_completed_at === null;
    $level   = $student->current_field_study_level;
    $field   = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
@endphp

@section('content')
<div x-data="cameraCapture()" @beforeunload.window="stop()" class="space-y-6">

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
            <p class="mt-4 text-xs text-slate-400">The school grade counts 50% of the Field Study 2 final grade.</p>
        </div>

        <div class="lg:col-span-2 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">

            @if ($submitted)
                <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
                    Submitted on {{ $form->submitted_at->format('M d, Y · h:i A') }}. This form is final and cannot be changed.
                </div>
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

            @elseif (! $schedule)
                <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">
                    The supervisor has not set the opening date for this block yet.
                </div>

            @elseif (! $isOpen)
                <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                    This form opens on <span class="font-semibold">{{ $schedule->opens_on->format('F j, Y') }}</span>.
                </div>

            @elseif ($student->field_study_completed_at !== null)
                <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">
                    Field Study is already completed for this student. No form was recorded.
                </div>

            @else
                <form method="POST" action="{{ route('teacher.field-study.save', $student) }}" class="space-y-5"
                      @submit="if (! canSubmit) { $event.preventDefault(); error = 'Take the photo and confirm first.'; }">
                    @csrf

                    <div>
                        <label for="school_grade" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                            Total Points <span class="normal-case font-medium">(0 to 100)</span>
                        </label>
                        <input type="number" name="school_grade" id="school_grade" step="0.01" min="0" max="100" required
                               value="{{ old('school_grade') }}" class="{{ $field }} sm:w-48">
                    </div>

                    <div>
                        <label for="remarks" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                            Comment / Feedback <span class="normal-case font-medium">(optional)</span>
                        </label>
                        <textarea name="remarks" id="remarks" rows="4" maxlength="2000" class="{{ $field }} resize-none">{{ old('remarks') }}</textarea>
                    </div>

                    <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                        <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Photo of the signed form (live camera only)</p>
                        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            You and the Principal must have <span class="font-semibold">both signed</span> the paper form.
                            Both signatures and the Total Points must be readable.
                        </p>

                        <input type="hidden" name="photo_data" :value="photo">

                        <div x-show="active" x-cloak class="space-y-3">
                            <video x-ref="video" playsinline muted class="w-full max-h-96 rounded-xl bg-black"></video>
                            <div class="flex gap-3">
                                <button type="button" @click="capture()" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Take Photo</button>
                                <button type="button" @click="stop()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Cancel</button>
                            </div>
                        </div>

                        <div x-show="photo" x-cloak class="space-y-3">
                            <img :src="photo" alt="Captured form" class="max-h-96 rounded-xl border border-slate-200">
                            <button type="button" @click="retake()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Retake</button>
                        </div>

                        <canvas x-ref="canvas" class="hidden"></canvas>

                        <div x-show="! active && ! photo">
                            <button type="button" @click="start()" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">Open Camera</button>
                        </div>

                        <p x-show="error" x-cloak x-text="error" class="text-xs font-semibold text-rose-600"></p>
                    </div>

                    <label class="flex items-start gap-2 text-sm text-slate-600">
                        <input type="checkbox" name="confirm" value="1" x-model="confirmed" class="mt-1 rounded border-slate-300">
                        <span>I confirm the Total Points are correct. <span class="font-semibold">Once submitted, this cannot be changed.</span></span>
                    </label>

                    <div class="flex items-center gap-3 pt-1">
                        <button type="submit" :disabled="! canSubmit"
                                :class="canSubmit ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                                class="px-5 py-2.5 rounded-xl text-sm font-semibold transition-all">Submit Form</button>
                        <a href="{{ route('teacher.field-study.index') }}" class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function cameraCapture() {
        return {
            stream: null, active: false, photo: '', error: '', confirmed: false,

            get canSubmit() { return this.photo !== '' && this.confirmed; },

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