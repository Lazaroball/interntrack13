{{-- resources/views/coordinator/partner-schools/transfer.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Transfer Students – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <nav class="flex items-center gap-1.5 text-xs text-slate-400 mb-2">
            <a href="{{ route('coordinator.partner-schools.index') }}" class="hover:text-blue-600 font-medium">Partner Schools</a>
            <span>/</span>
            <span class="text-slate-500 font-medium">Transfer students</span>
        </nav>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Transfer students from {{ $partnerSchool->school_name }}</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            Hours, attendance, grades and forms stay with the student. Only the school changes.
            The new school needs a valid MOA and a free slot for every student you move.
        </p>
    </div>

    @if (session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm font-semibold">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @if ($reduceTo !== null)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm">
            <p class="font-semibold">
                {{ $partnerSchool->school_name }} is going down to {{ $reduceTo }} {{ $reduceTo === 1 ? 'slot' : 'slots' }},
                but {{ $partnerSchool->deployedCount() }} students are deployed there.
            </p>
            <p class="text-xs mt-1">
                The {{ count($affectedIds) }} most recently deployed {{ count($affectedIds) === 1 ? 'student is' : 'students are' }} already ticked below.
                Choose a school with free slots and transfer them. If no single school has enough room, transfer in rounds.
                The slots are lowered automatically once the school fits.
            </p>
        </div>
    @endif

    @if ($deployments->isEmpty())
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-10 text-center">
            <p class="text-sm font-semibold text-slate-700">No students are at this school.</p>
            <p class="text-xs text-slate-400 mt-1">It can be deleted from the Partner Schools page.</p>
            <a href="{{ route('coordinator.partner-schools.index') }}"
               class="inline-flex mt-4 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold">Back to Partner Schools</a>
        </div>
    @else
        <form method="POST" action="{{ route('coordinator.partner-schools.transfer.store', $partnerSchool) }}"
              x-data="transferForm(@js($targets), @js($deployments->pluck('id')->values()), @js($affectedIds))"
              class="space-y-6">
            @csrf
            @if ($reduceTo !== null)
                <input type="hidden" name="reduce_to" value="{{ $reduceTo }}">
            @endif

            {{-- Target school --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-3">
                <label for="target_school_id" class="block text-xs font-bold uppercase tracking-widest text-slate-400">Transfer to</label>
                <select name="target_school_id" id="target_school_id" x-model="target" required
                        class="w-full max-w-xl px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                    <option value="" disabled>Choose a school...</option>
                    @foreach ($targets as $t)
                        <option value="{{ $t['id'] }}" @disabled(! $t['ok'])>
                            {{ $t['name'] }} · {{ $t['type'] }}{{ $t['address'] ? ' · ' . \Illuminate\Support\Str::limit($t['address'], 40) : '' }}
                            — {{ $t['ok'] ? $t['remaining'] . ' slots left' : $t['reason'] }}
                        </option>
                    @endforeach
                </select>

                <p class="text-xs text-slate-500">
                    <span class="font-semibold" x-text="selected.length"></span> of {{ $deployments->count() }} selected
                    <template x-if="remaining !== null">
                        <span> · target has <span class="font-semibold" x-text="remaining"></span> free slots</span>
                    </template>
                </p>
                <p x-show="remaining !== null && selected.length > remaining" x-cloak class="text-xs font-semibold text-rose-600">
                    Not enough free slots. Select fewer students or choose another school.
                </p>
            </div>

            {{-- Students --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100">
                                <th class="px-5 py-3 w-10">
                                    <input type="checkbox" :checked="allChecked" @change="toggleAll($event)"
                                           class="rounded border-slate-300" aria-label="Select all">
                                </th>
                                <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                                <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Program</th>
                                <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                                <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Deployment</th>
                                <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Supervisor</th>
                                <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @foreach ($deployments as $d)
                                @php $s = $d->student; @endphp
                                <tr class="hover:bg-blue-50/40">
                                    <td class="px-5 py-4">
                                        <input type="checkbox" name="deployment_ids[]" value="{{ $d->id }}" x-model="selected"
                                               class="rounded border-slate-300">
                                    </td>
                                    <td class="px-4 py-4">
                                        <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $s->full_name }}</p>
                                        <span class="text-xs font-mono text-slate-500">{{ $s->student_number }}</span>
                                    </td>
                                    <td class="px-4 py-4 text-slate-700">{{ $s->program ?? '—' }}</td>
                                    <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $s->block ? 'Block ' . $s->block : '—' }}</td>
                                    <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $d->program }}</td>
                                    <td class="px-4 py-4 text-slate-600">{{ $d->supervisor ? $d->supervisor->last_name . ', ' . $d->supervisor->first_name : '—' }}</td>
                                    <td class="px-4 py-4">
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $d->supervisor_id ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-700' }}">
                                            {{ $d->supervisor_id ? 'Deployed' : 'Waiting for approval' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" :disabled="! canSubmit"
                        :class="canSubmit ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'bg-slate-200 text-slate-400 cursor-not-allowed'"
                        class="px-5 py-2.5 rounded-xl text-sm font-bold transition-colors"
                        onclick="return confirm('Transfer the selected students to the new school?');">
                    Transfer selected students
                </button>
                <a href="{{ route('coordinator.partner-schools.index') }}"
                   class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
            </div>
        </form>
    @endif
</main>

<script>
    function transferForm(targets, ids, preselected) {
        return {
            targets, ids: ids.map(String), target: '', selected: (preselected || []).map(String),

            get remaining() {
                const t = this.targets.find(t => String(t.id) === String(this.target));
                return t ? t.remaining : null;
            },
            get allChecked() { return this.ids.length > 0 && this.selected.length === this.ids.length; },
            get canSubmit() {
                return this.target !== '' && this.selected.length > 0
                    && this.remaining !== null && this.selected.length <= this.remaining;
            },
            toggleAll(e) { this.selected = e.target.checked ? this.ids.slice() : []; },
        };
    }
</script>

</body>
</html>