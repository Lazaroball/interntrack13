{{-- resources/views/supervisor/field-study-forms/form.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Field Study Grading Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $hasPhoto = (bool) ($form && $form->form_photo_path);
    $level    = $student->current_field_study_level;
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6"
      x-data="cameraCapture({ hasExisting: {{ $hasPhoto ? 'true' : 'false' }} })"
      @beforeunload.window="stop()">

    <div>
        <a href="{{ route('supervisor.field-study-forms.index') }}"
           class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors mb-2">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
            Back to Field Study Forms
        </a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor · Field Study</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">School Grading Form</h1>
        <p class="text-sm text-slate-400 mt-0.5">Record the Total Points and Comment / Feedback from the signed paper form, then take a photo of it.</p>
    </div>

    <x-flash />

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            <p class="font-semibold mb-1">Please fix the following:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Context --}}
        <div class="lg:col-span-1 space-y-6">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-4">Filled Automatically</h2>
                <dl class="space-y-3">
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $student->full_name }}</dd>
                        <dd class="text-xs font-mono text-slate-500">{{ $student->student_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $cooperatingSchool ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Cooperating Principal</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $principalName ?: 'No principal on file' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Course / Major</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $major ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Block</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $block ? 'Block ' . $block : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Current Level</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ $level === null ? 'Field Study finished' : 'Field Study ' . $level }}</dd>
                    </div>
                </dl>
            </div>

            <div class="px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-xs leading-relaxed">
                <p class="font-semibold mb-1">How this works</p>
                <ol class="list-decimal list-inside space-y-1">
                    <li>The Cooperating Teacher grades the paper form.</li>
                    <li>The Cooperating Teacher and the Principal sign it on paper.</li>
                    <li>You copy the Total Points and Comment / Feedback here and photograph the signed form.</li>
                    <li>The coordinator checks the signatures on the photo.</li>
                </ol>
                <p class="mt-2">The school grade counts {{ \App\Models\GradingWeight::pct(\App\Models\GradingWeight::weightsFor(null)['field_study_2']['school']) }}% of the Field Study 2 final grade (this school year).</p>
            </div>
        </div>

        {{-- Form --}}
        <div class="lg:col-span-2">

            @if ($locked)
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">
                    <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">
                        Field Study is completed. This form is view only.
                    </div>

                    @if ($form)
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs font-semibold text-slate-500 mb-1">Total Points</p>
                                <p class="text-2xl font-extrabold text-slate-800">{{ number_format((float) $form->school_grade, 2) }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-semibold text-slate-500 mb-1">Cooperating Teacher</p>
                                <p class="text-sm text-slate-700">{{ $form->cooperating_teacher_name ?: '—' }}</p>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-slate-500 mb-1">Comment / Feedback</p>
                            <p class="text-sm text-slate-700 whitespace-pre-line">{{ $form->remarks ?: 'No comment.' }}</p>
                        </div>
                        @if ($hasPhoto)
                            <div>
                                <p class="text-xs font-semibold text-slate-500 mb-2">Photo of the signed form</p>
                                <img src="{{ route('supervisor.field-study-forms.photo', $student) }}" alt="Signed grading form"
                                     class="max-h-[28rem] rounded-xl border border-slate-200">
                            </div>
                        @endif
                    @else
                        <p class="text-sm text-slate-500">No grading form was recorded.</p>
                    @endif
                </div>

            @else
                <form method="POST" action="{{ route('supervisor.field-study-forms.save', $student) }}"
                      class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5"
                      @submit="if (! canSubmit) { $event.preventDefault(); error = 'Please take a photo of the signed form first.'; }">
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div>
                            <label for="school_grade" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                                Total Points <span class="normal-case font-medium text-slate-400">(0 to 100)</span>
                            </label>
                            <input type="number" name="school_grade" id="school_grade" step="0.01" min="0" max="100" required
                                   value="{{ old('school_grade', $form?->school_grade) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
                        </div>

                        <div>
                            <label for="cooperating_teacher_name" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                                Cooperating Teacher <span class="normal-case font-medium text-slate-400">(optional)</span>
                            </label>
                            <input type="text" name="cooperating_teacher_name" id="cooperating_teacher_name" maxlength="255"
                                   value="{{ old('cooperating_teacher_name', $form?->cooperating_teacher_name) }}"
                                   class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400" />
                        </div>
                    </div>

                    <div>
                        <label for="remarks" class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">
                            Comment / Feedback <span class="normal-case font-medium text-slate-400">(as written on the form)</span>
                        </label>
                        <textarea name="remarks" id="remarks" rows="4" maxlength="2000"
                                  class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 resize-none">{{ old('remarks', $form?->remarks) }}</textarea>
                    </div>

                    {{-- Camera --}}
                    <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Photo of the signed form</p>
                            <span class="text-[11px] text-slate-400">Live camera only</span>
                        </div>

                        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            Make sure the Cooperating Teacher and the Principal have <span class="font-semibold">both signed</span>
                            before you take the photo. Both signatures and the Total Points must be readable.
                        </p>

                        <input type="hidden" name="photo_data" :value="photo">

                        {{-- Existing photo --}}
                        @if ($hasPhoto)
                            <div x-show="! photo && ! active">
                                <p class="text-xs text-slate-500 mb-2">Current photo. Take a new one only if it needs to be replaced.</p>
                                <img src="{{ route('supervisor.field-study-forms.photo', $student) }}" alt="Current signed form"
                                     class="max-h-72 rounded-xl border border-slate-200">
                            </div>
                        @endif

                        {{-- Live preview --}}
                        <div x-show="active" x-cloak class="space-y-3">
                            <video x-ref="video" playsinline muted class="w-full max-h-96 rounded-xl bg-black"></video>
                            <div class="flex gap-3">
                                <button type="button" @click="capture()"
                                        class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow shadow-blue-200 transition-colors">
                                    Take Photo
                                </button>
                                <button type="button" @click="stop()"
                                        class="px-4 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors">
                                    Cancel
                                </button>
                            </div>
                        </div>

                        {{-- Captured --}}
                        <div x-show="photo" x-cloak class="space-y-3">
                            <img :src="photo" alt="Captured form" class="max-h-96 rounded-xl border border-slate-200">
                            <button type="button" @click="retake()"
                                    class="px-4 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors">
                                Retake
                            </button>
                        </div>

                        <canvas x-ref="canvas" class="hidden"></canvas>

                        <div x-show="! active && ! photo">
                            <button type="button" @click="start()"
                                    class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold transition-colors">
                                {{ $hasPhoto ? 'Take a New Photo' : 'Open Camera' }}
                            </button>
                        </div>

                        <p x-show="error" x-cloak x-text="error" class="text-xs font-semibold text-rose-600"></p>
                    </div>

                    <div class="flex items-center gap-3 pt-2">
                        <button type="submit" :disabled="! canSubmit"
                                :class="canSubmit ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-sm shadow-blue-200' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold transition-all duration-150">
                            {{ $form?->submitted_at ? 'Update Form' : 'Submit Form' }}
                        </button>

                        <a href="{{ route('supervisor.field-study-forms.index') }}"
                           class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150">
                            Cancel
                        </a>
                    </div>
                </form>
            @endif
        </div>
    </div>
</main>

<script>
    function cameraCapture({ hasExisting }) {
        return {
            stream: null,
            active: false,
            photo: '',
            error: '',
            hasExisting: hasExisting,

            get canSubmit() {
                return this.photo !== '' || this.hasExisting;
            },

            async start() {
                this.error = '';

                if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) {
                    this.error = 'The camera is not available. Open this page over HTTPS in a supported browser.';
                    return;
                }

                try {
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: 'environment' } },
                        audio: false,
                    });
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

                if (! video.videoWidth) {
                    this.error = 'The camera is not ready yet. Try again in a moment.';
                    return;
                }

                // Keep the image under about 1600px wide so the upload stays small.
                const scale  = Math.min(1, 1600 / video.videoWidth);
                const canvas = this.$refs.canvas;
                canvas.width  = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);

                this.photo = canvas.toDataURL('image/jpeg', 0.85);
                this.error = '';
                this.stop();
            },

            retake() {
                this.photo = '';
                this.start();
            },

            stop() {
                if (this.stream) {
                    this.stream.getTracks().forEach(t => t.stop());
                }
                this.stream = null;
                this.active = false;
            },
        };
    }
</script>

</body>
</html>