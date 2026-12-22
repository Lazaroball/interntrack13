@extends('teacher.layout')

@section('title', 'Daily Time Records')

@php
    $pill = ['confirmed' => 'bg-emerald-50 text-emerald-700', 'returned' => 'bg-red-50 text-red-600', 'pending' => 'bg-blue-50 text-blue-700'];
    $ready = collect($rows)->filter(fn ($r) => ! $r['blocked'])->count();
@endphp

@section('content')
<div x-data="{ picked: [], all(on) { this.picked = on ? @js(collect($rows)->filter(fn ($r) => ! $r['blocked'])->map(fn ($r) => $r['student']->id . '|' . $r['stage'])->values()) : []; } }" class="space-y-6 max-w-6xl">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Daily Time Records</h1>
        <p class="text-sm text-slate-400 mt-0.5">Sign the DTR of many students with one signature. To sign with a photo of the paper DTR, open the student instead.</p>
    </div>

    @if (session('success'))<div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-semibold">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold space-y-1">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>@endif

    <div class="flex flex-wrap gap-2">
        @foreach ([null => 'All stages', 'Field Study' => 'Field Study', 'Internship' => 'Internship'] as $value => $label)
            <a href="{{ route('teacher.dtr.index', array_filter(['stage' => $value])) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold border {{ $stage === $value ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100' }}">{{ $label }}</a>
        @endforeach
    </div>

    <form method="POST" action="{{ route('teacher.dtr.bulk') }}" class="space-y-6">
        @csrf
        <input type="hidden" name="stage" value="{{ $stage }}">

        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-3 border-b border-slate-100 flex items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-600">
                    <input type="checkbox" class="rounded border-slate-300" @change="all($event.target.checked)" @disabled($ready === 0)>
                    Select all that can be signed ({{ $ready }})
                </label>
                <p class="text-xs text-slate-400"><span x-text="picked.length"></span> selected</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-widest text-slate-400">
                            <th class="px-6 py-3 w-10"></th><th class="px-3 py-3">Student</th><th class="px-3 py-3">Stage</th><th class="px-3 py-3">Hours</th><th class="px-3 py-3">Status</th><th class="px-3 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($rows as $r)
                            @php $key = $r['student']->id . '|' . $r['stage']; $c = $r['current']; @endphp
                            <tr class="{{ $r['blocked'] ? 'bg-slate-50/50 text-slate-400' : '' }}">
                                <td class="px-6 py-3"><input type="checkbox" name="items[]" value="{{ $key }}" x-model="picked" @disabled($r['blocked']) class="rounded border-slate-300"></td>
                                <td class="px-3 py-3">
                                    <p class="font-semibold {{ $r['blocked'] ? '' : 'text-slate-800' }}">{{ $r['student']->full_name }}</p>
                                    <p class="text-xs text-slate-400">{{ $r['student']->student_number }}</p>
                                </td>
                                <td class="px-3 py-3">{{ $r['stage'] }}</td>
                                <td class="px-3 py-3 font-semibold">{{ \App\Models\Student::hm($r['hours']) }}</td>
                                <td class="px-3 py-3">
                                    @if ($c && $c->submitted_at)
                                        <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $pill[$c->status] }}">{{ $c->status_label }}</span>
                                        @if ($c->status === 'pending' && $c->isOutdated())<span class="block text-[11px] text-amber-600">Hours changed, sign again</span>@endif
                                    @else
                                        <span class="text-xs">{{ $r['blocked'] ?: 'Not signed yet' }}</span>
                                    @endif
                                    @if ($c && $c->submitted_at && $r['blocked'] && $r['blocked'] !== 'Already confirmed')<span class="block text-[11px]">{{ $r['blocked'] }}</span>@endif
                                </td>
                                <td class="px-3 py-3 text-right"><a href="{{ route('teacher.dtr.form', ['student' => $r['student'], 'stage' => $r['stage']]) }}" class="text-xs font-bold text-blue-600 hover:text-blue-700">Open</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-6 py-10 text-center text-slate-400">No students yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div x-show="picked.length" x-cloak class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
            <div x-data="signaturePad()" class="space-y-2 max-w-md">
                <p class="text-xs font-bold uppercase tracking-widest text-slate-400">Signed: Cooperating Teacher ({{ $teacher->full_name }})</p>
                <canvas x-ref="pad" class="w-full h-40 rounded-xl border-2 border-dashed border-slate-300 bg-white touch-none"></canvas>
                <input type="hidden" name="teacher_signature" :value="data">
                <div class="flex items-center gap-4">
                    <button type="button" @click="undo()" :disabled="! strokes.length" :class="strokes.length ? 'text-slate-600 hover:text-blue-600' : 'text-slate-300 cursor-not-allowed'" class="text-xs font-semibold">↶ Undo</button>
                    <button type="button" @click="clear()" class="text-xs font-semibold text-slate-500 hover:text-red-600">Clear</button>
                </div>
            </div>

            <label class="flex items-start gap-2 text-sm text-slate-600">
                <input type="checkbox" name="confirm" value="1" required class="mt-1 rounded border-slate-300">
                <span>I confirm that the hours of every selected student are correct. Each DTR is signed and sent for checking, and the hours are validated once it is confirmed.</span>
            </label>

            <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Sign <span x-text="picked.length"></span> DTR(s) and submit</button>
        </div>
    </form>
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
</script>
@endpush
