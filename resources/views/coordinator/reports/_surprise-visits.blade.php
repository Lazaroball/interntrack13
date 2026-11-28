{{-- Surprise Visits tab. Vars: $requests, $schools, $selectedSchool --}}
@php
    $fld = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all focus:ring-2 focus:ring-blue-300 focus:border-blue-400 disabled:bg-slate-50 disabled:text-slate-400';
    $lbl = 'block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1.5';

    $visitBadge = fn ($s) => match ($s) {
        'completed' => 'bg-emerald-50 text-emerald-700',
        'scheduled' => 'bg-blue-50 text-blue-700',
        'cancelled' => 'bg-slate-100 text-slate-500',
        default     => 'bg-amber-50 text-amber-700',
    };
@endphp

{{-- New request --}}
<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 max-w-3xl"
     x-data="{
         schools: {{ \Illuminate\Support\Js::from($schools) }},
         school: {{ \Illuminate\Support\Js::from((string) old('partner_school_id', $selectedSchool)) }},
         supervisor: {{ \Illuminate\Support\Js::from((string) old('supervisor_id', '')) }},
         get supers() {
             const s = this.schools.find(x => x.id === this.school);
             return s ? s.supervisors : [];
         },
         init() {
             this.$watch('school', () => {
                 this.supervisor = this.supers.length === 1 ? this.supers[0].id : '';
             });
             if (!this.supervisor && this.supers.length === 1) this.supervisor = this.supers[0].id;
         }
     }">
    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400 mb-4">New request</h2>

    @if ($schools->isEmpty())
        <p class="text-sm text-amber-600">No partner school has an assigned supervisor yet.</p>
    @else
        <form method="POST" action="{{ route('coordinator.surprise-visits.store') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="partner_school_id" class="{{ $lbl }}">Partner School <span class="text-red-500">*</span></label>
                    <select name="partner_school_id" id="partner_school_id" required x-model="school" class="{{ $fld }}">
                        <option value="" disabled>Select partner school…</option>
                        <template x-for="s in schools" :key="s.id">
                            <option :value="s.id" x-text="s.name" :selected="s.id === school"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label for="supervisor_id" class="{{ $lbl }}">Supervisor <span class="text-red-500">*</span></label>
                    <select name="supervisor_id" id="supervisor_id" required x-model="supervisor" :disabled="!school" class="{{ $fld }}">
                        <option value="" disabled>Select supervisor…</option>
                        <template x-for="p in supers" :key="p.id">
                            <option :value="p.id" x-text="p.name" :selected="p.id === supervisor"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div>
                <label for="note" class="{{ $lbl }}">Note for the supervisor <span class="text-red-500">*</span></label>
                <textarea name="note" id="note" rows="3" required minlength="3" maxlength="1000"
                          placeholder="Why is the visit needed?"
                          class="{{ $fld }} resize-none">{{ old('note') }}</textarea>
            </div>

            <button type="submit"
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition-colors">
                Send request
            </button>
        </form>
    @endif
</div>

{{-- Requests --}}
<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100">
        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-400">Requests</h2>
    </div>

    @forelse ($requests as $req)
        @php
            $visits = $req->observations->where('status', '!=', 'cancelled');
            $dates  = $visits->pluck('observation_date')->filter()->unique(fn ($d) => $d->toDateString())->sort()->map(fn ($d) => $d->format('M j, Y'))->implode(', ');
        @endphp
        <div class="px-6 py-4 border-b border-slate-50 last:border-0">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-slate-800">{{ $req->partnerSchool?->school_name ?? 'Unknown school' }}</p>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Supervisor: {{ $req->supervisor?->full_name ?? 'Unknown' }}
                        · Requested {{ $req->created_at->format('M j, Y g:i A') }}
                        @if ($req->report) · From report: {{ $req->report->display_title }} @endif
                    </p>
                </div>
                <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $visitBadge($req->status) }}">{{ $req->status_label }}</span>
            </div>

            <p class="text-sm text-slate-700 mt-2 whitespace-pre-line">{{ $req->note }}</p>

            @if ($visits->isNotEmpty())
                <p class="text-xs text-slate-500 mt-2">
                    {{ $visits->count() }} {{ \Illuminate\Support\Str::plural('student', $visits->count()) }} scheduled · {{ $dates }}
                </p>
            @endif

            @if ($req->status === 'pending')
                <form method="POST" action="{{ route('coordinator.surprise-visits.cancel', $req) }}" class="mt-3"
                      onsubmit="return confirm('Cancel this request?');">
                    @csrf @method('PATCH')
                    <button class="px-3 py-1.5 rounded-lg border-2 border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-semibold">Cancel request</button>
                </form>
            @endif
        </div>
    @empty
        <p class="p-6 text-sm text-slate-400 italic">No surprise visit requests yet.</p>
    @endforelse
</div>