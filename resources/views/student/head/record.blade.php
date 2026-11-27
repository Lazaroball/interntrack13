{{-- resources/views/student/head/record.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>Record for a student – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php $field = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none'; @endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('student.partials.nav')

<script>
    // Live camera only: there is no file picker, so nothing can be chosen from the gallery.
    function recorder() {
        return {
            stream: null,
            facing: 'environment',
            live: false,
            photo: '',
            error: '',
            submitting: false,

            async start() {
                this.error = '';
                this.photo = '';
                try {
                    this.stopStream();
                    this.stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: { ideal: this.facing }, width: { ideal: 1280 } },
                        audio: false
                    });
                    this.$refs.video.srcObject = this.stream;
                    this.live = true;
                } catch (e) {
                    this.live = false;
                    this.error = 'The camera could not be opened. Allow camera access and use the secure (https) site.';
                }
            },
            flip() { this.facing = this.facing === 'environment' ? 'user' : 'environment'; this.start(); },
            capture() {
                const video = this.$refs.video;
                if (!video.videoWidth) return;
                const scale = Math.min(1, 1024 / video.videoWidth);
                const canvas = this.$refs.canvas;
                canvas.width = Math.round(video.videoWidth * scale);
                canvas.height = Math.round(video.videoHeight * scale);
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
                this.photo = canvas.toDataURL('image/jpeg', 0.8);
                this.stopStream();
                this.live = false;
            },
            retake() { this.start(); },
            stopStream() {
                if (this.stream) { this.stream.getTracks().forEach(t => t.stop()); this.stream = null; }
            },
            submit(event) {
                if (!this.photo) { this.error = 'Take the photo with the camera first.'; return; }
                if (this.submitting) return;
                this.submitting = true;
                const form = event.target;
                const send = () => form.submit();

                // The head's location is saved for the record. It never blocks.
                if (!navigator.geolocation) return send();
                navigator.geolocation.getCurrentPosition(
                    (pos) => { form.elements.lat.value = pos.coords.latitude; form.elements.lng.value = pos.coords.longitude; send(); },
                    () => send(),
                    { enableHighAccuracy: true, timeout: 8000, maximumAge: 0 }
                );
            }
        };
    }
</script>

<main class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student Head</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Record for a student</h1>
        <p class="text-sm text-slate-400 mt-1">
            For a student who lost their phone. Take a photo with the camera, then enter the Time In and Time Out.
            It is sent to the Cooperating Teacher, and the hours count after the Cooperating Teacher confirms.
            Dates up to 7 days back are allowed.
        </p>
    </div>

    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('student.head.record.store') }}"
          x-data="recorder()" @submit.prevent="submit($event)" @beforeunload.window="stopStream()"
          class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">
        @csrf
        <input type="hidden" name="photo" :value="photo">
        <input type="hidden" name="lat">
        <input type="hidden" name="lng">

        {{-- Camera --}}
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">1. Photo of the student</p>

            <div class="rounded-2xl overflow-hidden bg-slate-900 aspect-video relative">
                <video x-ref="video" autoplay playsinline muted class="w-full h-full object-cover" x-show="live" x-cloak></video>
                <img :src="photo" alt="" class="w-full h-full object-cover" x-show="photo && !live" x-cloak>
                <div x-show="!live && !photo" class="absolute inset-0 flex items-center justify-center text-slate-300 text-sm">Camera is off</div>
                <canvas x-ref="canvas" class="hidden"></canvas>
            </div>

            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" x-show="!live && !photo" @click="start()" class="px-4 py-2 rounded-xl bg-slate-800 text-white text-sm font-semibold">Open camera</button>
                <button type="button" x-show="live" x-cloak @click="capture()" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Take photo</button>
                <button type="button" x-show="live" x-cloak @click="flip()" class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Switch camera</button>
                <button type="button" x-show="photo && !live" x-cloak @click="retake()" class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Retake</button>
            </div>
            <p x-show="error" x-text="error" x-cloak class="text-xs text-red-600 mt-2"></p>
        </div>

        {{-- Details --}}
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">2. Attendance</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Student</label>
                    <select name="student_id" required class="{{ $field }}">
                        <option value="">Select a student</option>
                        @foreach ($students as $s)
                            <option value="{{ $s->id }}" @selected(old('student_id') == $s->id)>
                                {{ $s->last_name }}, {{ $s->first_name }} ({{ $s->student_number }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Date</label>
                    <input type="date" name="date" required min="{{ $earliest }}" max="{{ $today }}" value="{{ old('date', $today) }}" class="{{ $field }}">
                </div>
                <div></div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Time In</label>
                    <input type="time" name="time_in" required min="06:00" max="17:00" value="{{ old('time_in') }}" class="{{ $field }}">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Time Out</label>
                    <input type="time" name="time_out" required min="06:00" max="17:00" value="{{ old('time_out') }}" class="{{ $field }}">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-500 mb-1">Reason</label>
                    <input type="text" name="reason" required maxlength="255" value="{{ old('reason') }}" placeholder="For example: lost phone" class="{{ $field }}">
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" :disabled="submitting"
                    class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-semibold">
                <span x-show="!submitting">Save attendance</span>
                <span x-show="submitting" x-cloak>Saving...</span>
            </button>
            <a href="{{ route('student.head.index') }}" class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
        </div>
    </form>

</main>

</body>
</html>