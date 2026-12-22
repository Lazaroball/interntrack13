@extends('teacher.layout')

@section('title', 'Daily Time Record')

@php
    $confirmed = (bool) $submission?->isConfirmed();
    $returned  = (bool) $submission?->isReturned();
    $outdated  = $submission && ! $confirmed && $submission->isOutdated();
    $hasSig    = filled($submission?->teacher_signature_path);
    $hasPhoto  = filled($submission?->form_photo_path);
    $isOpen    = $schedule?->isOpen() ?? false;
    $t         = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('g:i A') : '-';
@endphp

@section('content')
<div class="space-y-6 max-w-5xl">

    <div>
        <a href="{{ route('teacher.logs.student', $student) }}" class="text-xs font-semibold text-slate-400 hover:text-blue-600">&larr; Back to the student's logs</a>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mt-2 mb-0.5">Cooperating Teacher · {{ $stage }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Daily Time Record</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $student->full_name }} · {{ $student->student_number }}</p>
    </div>

    @if (session('success'))<div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">{{ session('error') }}</div>@endif

    @if ($confirmed)
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            <span class="font-bold">Hours validated.</span> Checked by {{ $submission->confirmed_by_name }} on {{ $submission->confirmed_at->format('M d, Y') }}. This DTR is final.
        </div>
    @elseif ($returned)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            <span class="font-bold">Returned for changes</span> by {{ $submission->returned_by_name }}: {{ $submission->return_reason }}
            <span class="block mt-1">Fix it below and submit again.</span>
        </div>
    @elseif ($submission)
        <div class="px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-800 text-sm">
            <span class="font-bold">Submitted</span> {{ $submission->submitted_at->format('M d, Y · h:i A') }} for {{ \App\Models\Student::hm($submission->total_hours) }}. It is waiting to be checked. You can still sign again or replace the photo.
        </div>
    @endif

    @if (! $confirmed && ! $schedule)
        <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">The supervisor has not set the opening date of the DTR for your school yet. You can sign it once it is set.</div>
    @elseif (! $confirmed && ! $isOpen)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">The DTR opens on <span class="font-semibold">{{ $schedule->opens_on->format('F j, Y') }}</span>. You can sign and submit it from that date.</div>
    @endif

    @if ($outdated)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium">
            The hours changed after you signed ({{ \App\Models\Student::hm($submission->total_hours) }} then, {{ \App\Models\Student::hm($report['total']) }} now). Please submit again so the signature matches the hours.
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-bold text-slate-800">{{ $report['school'] ?: 'Cooperating school' }}</p>
                <p class="text-xs text-slate-400">Only confirmed and counted attendance is listed.</p>
            </div>
            <a href="{{ route('teacher.logs.student.dtr', ['student' => $student, 'stage' => $stage]) }}" target="_blank"
               class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-semibold">Print DTR (sign by hand)</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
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
                        <tr><td colspan="4" class="px-6 py-8 text-center text-slate-400">No confirmed attendance yet.</td></tr>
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

    @if (! $confirmed && $isOpen && $report['logs']->isNotEmpty())
        <form method="POST" action="{{ route('teacher.dtr.submit', $student) }}" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-5">
            @csrf
            <input type="hidden" name="stage" value="{{ $stage }}">

            <div>
                <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500">Sign and submit</h2>
                <p class="text-xs text-slate-500 mt-1">Sign in the box, or print the DTR, sign it by hand and take a photo of it. You only need one. Both are fine too.</p>
            </div>

            <div x-data="signaturePad()" class="space-y-2 max-w-md">
                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Signed: Cooperating Teacher ({{ $teacher->full_name }})</p>
                <canvas x-ref="pad" class="w-full h-40 rounded-xl border-2 border-dashed border-slate-300 bg-white touch-none"></canvas>
                <input type="hidden" name="teacher_signature" :value="data">
                @if ($hasSig)<p class="text-xs text-emerald-600" x-show="! data">Already signed. Sign again only to replace it.</p>@endif
                <div class="flex items-center gap-4">
                    <button type="button" @click="undo()" :disabled="! strokes.length" :class="strokes.length ? 'text-slate-600 hover:text-blue-600' : 'text-slate-300 cursor-not-allowed'" class="text-xs font-semibold">↶ Undo</button>
                    <button type="button" @click="clear()" class="text-xs font-semibold text-slate-500 hover:text-red-600">Clear</button>
                </div>
            </div>

            <div x-data="cameraCapture()" class="rounded-xl border border-slate-200 p-4 space-y-3">
                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Photo of the printed DTR (live camera only)</p>
                <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                    Optional when you signed above. <span class="font-semibold">Required if you did not sign above.</span>
                </p>
                <input type="hidden" name="photo_data" :value="photo">
                @if ($hasPhoto)
                    <div x-show="! photo && ! active">
                        <p class="text-xs text-slate-500 mb-2">Current photo. Take a new one only to replace it.</p>
                        <img src="{{ route('teacher.dtr.photo', ['student' => $student, 'stage' => $stage]) }}" alt="Current signed DTR" class="max-h-72 rounded-xl border border-slate-200">
                    </div>
                @endif
                <div x-show="active" x-cloak class="space-y-3">
                    <video x-ref="video" playsinline muted class="w-full max-h-96 rounded-xl bg-black"></video>
                    <div class="flex gap-3">
                        <button type="button" @click="capture()" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Take Photo</button>
                        <button type="button" @click="stop()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Cancel</button>
                    </div>
                </div>
                <div x-show="photo" x-cloak class="space-y-3">
                    <img :src="photo" alt="Captured DTR" class="max-h-96 rounded-xl border border-slate-200">
                    <button type="button" @click="retake()" class="px-4 py-2.5 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Retake</button>
                </div>
                <canvas x-ref="canvas" class="hidden"></canvas>
                <div x-show="! active && ! photo">
                    <button type="button" @click="start()" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">{{ $hasPhoto ? 'Take a New Photo' : 'Open Camera' }}</button>
                </div>
                <p x-show="error" x-cloak x-text="error" class="text-xs font-semibold text-rose-600"></p>
            </div>

            @error('teacher_signature')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
            @error('photo_data')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror

            <label class="flex items-start gap-2 text-sm text-slate-600">
                <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-slate-300">
                <span>I confirm that the hours listed above are correct for this student. It will be checked, and once confirmed the student's hours are validated.</span>
            </label>
            @error('confirm')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror

            <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">{{ $submission ? 'Submit again' : 'Sign and submit DTR' }}</button>
        </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
    function signaturePad() {
        return {
            data: '', drawing: false, strokes: [], sized: false,
            init() {
                const c = this.$refs.pad;
                const pos = e => { const r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
                c.addEventListener('pointerdown', e => {
                    e.preventDefault();
                    if (! this.sized) { this.size(); }
                    c.setPointerCapture(e.pointerId);
                    this.drawing = true;
                    this.strokes.push([pos(e)]);
                });
                c.addEventListener('pointermove', e => {
                    if (! this.drawing) return;
                    const stroke = this.strokes[this.strokes.length - 1];
                    stroke.push(pos(e));
                    this.paint(stroke);
                });
                const end = () => { if (! this.drawing) return; this.drawing = false; this.save(); };
                c.addEventListener('pointerup', end); c.addEventListener('pointercancel', end);
            },
            size() {
                const c = this.$refs.pad, ratio = window.devicePixelRatio || 1, r = c.getBoundingClientRect();
                c.width = r.width * ratio; c.height = r.height * ratio;
                const x = c.getContext('2d'); x.setTransform(ratio, 0, 0, ratio, 0, 0);
                x.lineWidth = 2.2; x.lineCap = 'round'; x.lineJoin = 'round'; x.strokeStyle = '#0f172a';
                this.sized = true;
            },
            paint(stroke) {
                const x = this.$refs.pad.getContext('2d');
                x.beginPath(); x.moveTo(...stroke[0]);
                if (stroke.length === 1) { x.lineTo(stroke[0][0] + 0.1, stroke[0][1]); }
                stroke.forEach(p => x.lineTo(...p));
                x.stroke();
            },
            redraw() {
                const c = this.$refs.pad;
                c.getContext('2d').save(); c.getContext('2d').setTransform(1, 0, 0, 1, 0, 0);
                c.getContext('2d').clearRect(0, 0, c.width, c.height); c.getContext('2d').restore();
                this.strokes.forEach(s => this.paint(s));
            },
            save() { this.data = this.strokes.length ? this.$refs.pad.toDataURL('image/png') : ''; },
            undo() { if (! this.strokes.length) return; this.strokes.pop(); this.redraw(); this.save(); },
            clear() { this.strokes = []; if (this.sized) { this.redraw(); } this.data = ''; },
        };
    }

    function cameraCapture() {
        return {
            stream: null, active: false, photo: '', error: '',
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
