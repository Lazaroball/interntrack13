{{-- resources/views/evaluator/student.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Enter Grade – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
<main class="max-w-3xl mx-auto px-4 sm:px-6 py-8 space-y-6" x-data="evaluatorCamera({{ $existing?->grade_image_path ? 'true' : 'false' }})" @beforeunload.window="stop()">
    <div>
        <a href="{{ route('evaluator.form') }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to students</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">Final Teaching Demonstration</p>
        <h1 class="text-2xl font-extrabold text-slate-800">{{ $student->full_name }}</h1>
        <p class="text-sm text-slate-400">{{ $student->student_number }} · {{ $student->program }}{{ $student->block ? ' · Block ' . $student->block : '' }}{{ $school ? ' · ' . $school : '' }}</p>
    </div>

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    @if ($locked)
        <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">The supervisor already confirmed this student, so the grade is locked.</div>
    @else
    <form method="POST" action="{{ route('evaluator.submit', $student) }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-5"
          @submit="if (! canSubmit) { $event.preventDefault(); error = 'Please take a live photo first.'; } else { sending = true; }">
        @csrf
        <p class="text-xs text-slate-500">Evaluating as <span class="font-semibold">{{ $code->evaluator_name }}</span>, {{ $code->evaluator_role }}, {{ $code->evaluator_school }}.</p>

        <div>
            <label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Final grade <span class="normal-case font-medium">(0 to 100)</span></label>
            <input type="number" name="final_grade" required step="0.01" min="0" max="100" inputmode="decimal" value="{{ old('final_grade', $existing?->final_grade !== null ? (float) $existing->final_grade : '') }}"
                   class="w-full sm:w-48 px-3.5 py-2.5 rounded-xl border-2 border-slate-200 text-lg font-bold outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
        </div>

        <div>
            <label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5">Remarks <span class="normal-case font-medium">(optional, the student can read it)</span></label>
            <textarea name="remarks" rows="3" maxlength="2000" class="w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 text-sm outline-none focus:ring-2 focus:ring-blue-300 resize-none">{{ old('remarks', $existing?->remarks) }}</textarea>
        </div>

        <div class="rounded-xl border border-slate-200 p-4 space-y-3">
            <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Live photo of your signed grade sheet{{ $existing?->grade_image_path ? ' · optional' : '' }}</p>
            <input type="hidden" name="photo_data" :value="photo">

            @if ($existing?->grade_image_url)
                <div x-show="! photo && ! active"><p class="text-xs text-slate-500 mb-2">Current photo. Take a new one only to replace it.</p>
                    <img src="{{ $existing->grade_image_url }}" alt="Current photo" class="max-h-64 rounded-xl border border-slate-200"></div>
            @endif

            <div x-show="active" x-cloak class="space-y-3">
                <video x-ref="video" playsinline muted class="w-full max-h-96 rounded-xl bg-black"></video>
                <div class="flex gap-3">
                    <button type="button" @click="capture()" class="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-sm font-semibold">Take Photo</button>
                    <button type="button" @click="stop()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Cancel</button>
                </div>
            </div>
            <div x-show="photo" x-cloak class="space-y-3">
                <img :src="photo" alt="Captured photo" class="max-h-96 rounded-xl border border-slate-200">
                <button type="button" @click="retake()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Retake</button>
            </div>
            <canvas x-ref="canvas" class="hidden"></canvas>
            <div x-show="! active && ! photo">
                <button type="button" @click="start()" class="px-4 py-2.5 rounded-xl bg-slate-800 text-white text-sm font-semibold">{{ $existing?->grade_image_path ? 'Take a New Photo' : 'Open Camera' }}</button>
            </div>
            <p x-show="error" x-cloak x-text="error" class="text-xs font-semibold text-rose-600"></p>
        </div>

        <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-800">
            You can change this grade until the supervisor confirms the evaluation. The coordinator checks it against the photo.
        </div>

        <button type="submit" :disabled="! canSubmit || sending"
                :class="canSubmit && ! sending ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                class="w-full px-5 py-3 rounded-xl text-sm font-bold">
            <span x-show="! sending">{{ $existing ? 'Save changes' : 'Submit Grade' }}</span><span x-show="sending" x-cloak>Saving…</span>
        </button>
    </form>
    @endif
</main>

<script>
function evaluatorCamera(hasExisting) {
    return {
        stream: null, active: false, photo: '', error: '', sending: false, hasExisting: hasExisting,
        get canSubmit() { return this.photo !== '' || this.hasExisting; },
        async start() {
            this.error = '';
            if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) { this.error = 'The camera is not available. Open this page over HTTPS.'; return; }
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
                this.active = true; this.$refs.video.srcObject = this.stream; await this.$refs.video.play();
            } catch (e) { this.stop(); this.error = 'Could not open the camera. Please allow camera access.'; }
        },
        capture() {
            const v = this.$refs.video;
            if (! v.videoWidth) { this.error = 'The camera is not ready yet.'; return; }
            const scale = Math.min(1, 1600 / v.videoWidth), c = this.$refs.canvas;
            c.width = Math.round(v.videoWidth * scale); c.height = Math.round(v.videoHeight * scale);
            c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
            this.photo = c.toDataURL('image/jpeg', 0.85); this.error = ''; this.stop();
        },
        retake() { this.photo = ''; this.start(); },
        stop() { if (this.stream) this.stream.getTracks().forEach(t => t.stop()); this.stream = null; this.active = false; },
    };
}
</script>
</body>
</html>