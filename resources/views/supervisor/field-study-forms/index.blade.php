{{-- resources/views/supervisor/field-study-forms/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Field Study Grading Forms – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

@php
    $schoolMeta = $schools->map(fn ($s) => ['name' => $s['name'], 'type' => $s['type']])->values();

    $studentMeta = $rows->map(fn ($r) => [
        'text'    => strtolower($r['student']->full_name . ' ' . $r['student']->student_number),
        'program' => (string) $r['student']->program,
        'block'   => (string) $r['student']->block,
        'school'  => (string) ($r['deployment']->partnerSchool->school_name ?? ''),
    ])->values();

    $input = 'px-3 py-2 rounded-lg border border-slate-200 bg-white text-sm focus:outline-none focus:ring-2 focus:ring-blue-300';
@endphp

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Field Study Grading Forms</h1>
        <p class="text-sm text-slate-400 mt-0.5">
            Choose the date each school's form opens. On that date the Cooperating Teacher of that school fills it in.
            The grade shows here only after the coordinator confirms it.
        </p>
        <a href="{{ route('supervisor.field-study-forms.template') }}"
           class="inline-block mt-3 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Edit the Evaluation Form</a>
    </div>

    <x-flash />

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- Dates per school --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
         x-data="schoolFilter(@js($schoolMeta))">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-slate-800">Form opening date per school</h2>
            <div class="flex flex-wrap items-center gap-2">
                <input type="search" x-model="q" placeholder="Search school name…" class="{{ $input }} w-56">
                <select x-model="type" class="{{ $input }}">
                    <option value="">All school types</option>
                    @foreach ($schoolTypes as $t)
                        <option value="{{ $t }}">{{ $t }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        @foreach ($schools as $s)
            @php
                $schedule = $s['schedule'];
                $locked   = $s['submitted'] > 0;
            @endphp
            <form method="POST" action="{{ route('supervisor.field-study-forms.schedule') }}"
                  x-show="match({{ $loop->index }})"
                  class="flex flex-wrap items-center gap-4 px-6 py-4 border-b border-slate-50 last:border-0">
                @csrf
                @method('PUT')
                <input type="hidden" name="partner_school_id" value="{{ $s['id'] }}">

                <div class="w-36">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">School Type</p>
                    <span class="inline-flex mt-0.5 px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">{{ $s['type'] ?: '—' }}</span>
                </div>

                <div class="min-w-[220px] flex-1">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-slate-400">School Name</p>
                    <p class="text-sm font-bold text-slate-800">{{ $s['name'] }}</p>
                    <p class="text-xs text-slate-400">{{ $s['submitted'] }} of {{ $s['students'] }} submitted</p>
                </div>

                <input type="date" name="opens_on" required min="{{ $today }}"
                       value="{{ $schedule?->opens_on?->toDateString() }}" @disabled($locked)
                       class="px-3 py-2 rounded-lg border border-slate-200 text-sm disabled:bg-slate-50 disabled:text-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-300">

                @if ($locked)
                    <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-600 text-[11px] font-semibold">Date locked</span>
                @else
                    <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors">
                        {{ $schedule ? 'Change date' : 'Set date' }}
                    </button>
                @endif

                @if ($schedule)
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $schedule->isOpen() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">
                        {{ $schedule->isOpen() ? 'Open since ' : 'Opens ' }}{{ $schedule->opens_on->format('M d, Y') }}
                    </span>
                @else
                    <span class="text-xs text-slate-400">No date yet. The Cooperating Teacher cannot submit.</span>
                @endif
            </form>
        @endforeach

        @if ($schools->isEmpty())
            <p class="p-6 text-sm text-slate-400 italic">You have no Field Study students deployed at a school yet.</p>
        @else
            <p x-show="shown === 0" x-cloak class="p-6 text-sm text-slate-400 italic">No school matches your search.</p>
        @endif
    </div>

    {{-- Student list (read-only) --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden"
         x-data="studentFilter(@js($studentMeta))">

        @if ($rows->isNotEmpty())
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex flex-wrap items-center gap-2">
                <input type="search" x-model="q" placeholder="Search student name or number…" class="{{ $input }} w-64">

                <select x-model="program" class="{{ $input }}">
                    <option value="">All programs</option>
                    @foreach ($programs as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                </select>

                <select x-model="block" class="{{ $input }}">
                    <option value="">All blocks</option>
                    @foreach ($blocks as $b)<option value="{{ $b }}">Block {{ $b }}</option>@endforeach
                </select>

                <select x-model="school" class="{{ $input }} max-w-[16rem]">
                    <option value="">All cooperating schools</option>
                    @foreach ($schoolNames as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
                </select>

                <button type="button" x-show="active" x-cloak @click="clear()"
                        class="text-xs font-semibold text-slate-400 hover:text-blue-600">Clear</button>

                <span class="ml-auto text-xs text-slate-400"><span x-text="shown"></span> of {{ $rows->count() }} students</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Program</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Form</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Total Points</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Submitted by</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($rows as $row)
                            @php $student = $row['student']; $form = $row['form']; @endphp
                            <tr x-show="match({{ $loop->index }})" class="hover:bg-blue-50/40 transition-colors duration-100">
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $student->full_name }}</p>
                                    <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student->student_number }}</span>
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ $student->program ?? '—' }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $student->block ? 'Block ' . $student->block : '—' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $row['deployment']->partnerSchool->school_name ?? '—' }}</td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($form?->confirmed_at)
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Confirmed</span>
                                    @elseif ($form?->submitted_at && $form?->returned_at)
                                        <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-semibold">Returned for changes</span>
                                    @elseif ($form?->submitted_at)
                                        <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold">Submitted · awaiting coordinator</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">Waiting for teacher</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap font-bold text-slate-800">
                                    {{ $form?->confirmed_at ? number_format((float) $form->school_grade, 2) : '—' }}
                                </td>
                                <td class="px-4 py-4 text-slate-600">{{ $form?->cooperating_teacher_name ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p x-show="shown === 0" x-cloak class="p-6 text-sm text-slate-400 italic text-center">No student matches your filters.</p>
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">You have no Field Study students yet.</p>
            </div>
        @endif
    </div>
</main>

<script>
    function schoolFilter(items) {
        return {
            items, q: '', type: '',
            match(i) {
                const it = this.items[i];
                return (! this.type || it.type === this.type)
                    && (! this.q || it.name.toLowerCase().includes(this.q.trim().toLowerCase()));
            },
            get shown() { return this.items.filter((_, i) => this.match(i)).length; },
        };
    }

    function studentFilter(items) {
        return {
            items, q: '', program: '', block: '', school: '',
            match(i) {
                const it = this.items[i];
                return (! this.q || it.text.includes(this.q.trim().toLowerCase()))
                    && (! this.program || it.program === this.program)
                    && (! this.block || it.block === this.block)
                    && (! this.school || it.school === this.school);
            },
            get shown() { return this.items.filter((_, i) => this.match(i)).length; },
            get active() { return this.q || this.program || this.block || this.school; },
            clear() { this.q = ''; this.program = ''; this.block = ''; this.school = ''; },
        };
    }
</script>

</body>
</html>