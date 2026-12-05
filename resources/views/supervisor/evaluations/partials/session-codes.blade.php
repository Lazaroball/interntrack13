{{-- resources/views/supervisor/evaluations/partials/session-codes.blade.php
     Evaluator codes of the Final Observation sessions (one per school + date), with a QR code.
     Expects: $sessionCodes, $schoolNames --}}

@if ($sessionCodes->isNotEmpty())
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
         x-data="{ qr: null, show(code, url, title) { this.qr = { code, url, title }; this.$nextTick(() => { const el = this.$refs.qrbox; el.innerHTML = ''; new QRCode(el, { text: url, width: 260, height: 260 }); }); } }">
        <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-800">Evaluator codes</h2>
            <p class="text-xs text-slate-400 mt-0.5">One code per session (school + date). On the day, show the QR code: University and Cooperating school evaluators scan it on their phones and grade every student of the session.</p>
        </div>

        <div class="divide-y divide-slate-50">
            @foreach ($sessionCodes as $code)
                @php
                    $plain   = $code->plainCode();
                    $url     = $plain ? route('evaluator.login', ['code' => $plain]) : null;
                    $school  = $schoolNames[$code->partner_school_id] ?? 'Cooperating school';
                    $uniIn   = $code->profiles->where('evaluator_type', \App\Models\EvaluatorAccessCode::TYPE_UNIVERSITY)->count();
                    $schIn   = $code->profiles->count() - $uniIn;
                    $isToday = $code->session_date?->isToday();
                @endphp
                <div class="px-6 py-4 flex flex-col lg:flex-row lg:items-center gap-4">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-slate-800">
                            {{ $code->session_date?->format('M d, Y') }} · {{ $school }}
                            @if ($isToday)
                                <span class="ml-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold align-middle">TODAY</span>
                            @endif
                        </p>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ $code->students->count() }} {{ \Illuminate\Support\Str::plural('student', $code->students->count()) }}
                            · joined: University {{ $uniIn }} / {{ $code->max_university_evaluators }},
                            Cooperating school {{ $schIn }} / {{ $code->max_school_evaluators }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        @if ($plain)
                            <span class="px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 font-mono font-bold tracking-widest text-slate-800">{{ $plain }}</span>
                            <button type="button"
                                    @click="show(@js($plain), @js($url), @js($code->session_date?->format('M d, Y') . ' · ' . $school))"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-600 text-white hover:bg-blue-700">
                                Show QR
                            </button>
                        @endif

                        <form method="POST" action="{{ route('supervisor.evaluator-codes.capacity', $code) }}" class="flex items-center gap-2">
                            @csrf @method('PATCH')
                            <label class="text-[11px] text-slate-500">Univ.</label>
                            <input type="number" name="university_evaluators" min="0" max="50" value="{{ $code->max_university_evaluators }}"
                                   class="w-14 px-2 py-1 rounded-lg border border-slate-200 text-sm text-center">
                            <label class="text-[11px] text-slate-500">Coop.</label>
                            <input type="number" name="school_evaluators" min="0" max="50" value="{{ $code->max_school_evaluators }}"
                                   class="w-14 px-2 py-1 rounded-lg border border-slate-200 text-sm text-center">
                            <button class="px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 text-slate-700 hover:bg-slate-200">Save</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- QR modal --}}
        <div x-show="qr" x-cloak @keydown.escape.window="qr = null"
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4" @click.self="qr = null">
            <div class="bg-white rounded-2xl shadow-xl p-6 w-full max-w-sm text-center space-y-3">
                <p class="text-xs font-bold uppercase tracking-widest text-blue-500">Evaluator code</p>
                <p class="text-sm font-semibold text-slate-700" x-text="qr?.title"></p>
                <div x-ref="qrbox" class="flex justify-center"></div>
                <p class="text-2xl font-mono font-extrabold tracking-[0.2em] text-slate-800" x-text="qr?.code"></p>
                <p class="text-[11px] text-slate-400">Scan with the phone camera, or open the evaluator page and type the code.</p>
                <button type="button" @click="qr = null" class="w-full px-4 py-2.5 rounded-xl border-2 border-slate-200 text-sm font-semibold text-slate-600 hover:bg-slate-100">Close</button>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
@endif
