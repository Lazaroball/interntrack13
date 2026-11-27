{{-- resources/views/coordinator/requirements/review/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Requirement Review – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

@php
    // Keeps everything when switching tab or status. Null values are dropped from the URL.
    $base = [
        'stage'   => $stage,
        'tab'     => $tab,
        'program' => $selectedProgram,
        'block'   => $selectedBlock,
        'q'       => $search !== '' ? $search : null,
        'status'  => $status,
    ];

    $tabs = ['initial' => 'Initial', 'ongoing' => 'Ongoing', 'terminal' => 'Terminal'];

    $chips = [
        ''              => ['All',           'total',         'bg-slate-700 text-white',   'bg-slate-100 text-slate-600'],
        'to_check'      => ['To check',      'to_check',      'bg-blue-600 text-white',    'bg-blue-100 text-blue-700'],
        'not_submitted' => ["Didn't submit", 'not_submitted', 'bg-slate-600 text-white',   'bg-gray-100 text-gray-700'],
        'not_passed'    => ['Not passed',    'not_passed',    'bg-red-600 text-white',     'bg-red-100 text-red-700'],
        'completed'     => ['Completed',     'completed',     'bg-emerald-600 text-white', 'bg-emerald-100 text-emerald-700'],
    ];

    $badges = [
        'to_check'      => ['To check',      'bg-blue-100 text-blue-700'],
        'not_passed'    => ['Not passed',    'bg-red-100 text-red-700'],
        'not_submitted' => ["Didn't submit", 'bg-gray-100 text-gray-700'],
        'completed'     => ['Completed',     'bg-emerald-100 text-emerald-700'],
        'none'          => ['—',             'bg-gray-100 text-gray-500'],
    ];

    $tabTitle = ['initial' => 'Initial Requirements', 'ongoing' => 'Ongoing Files', 'terminal' => 'Terminal Requirements'][$tab];
@endphp

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div class="flex items-center justify-between">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Requirement Review</h1>
            <p class="text-sm text-slate-400 mt-0.5">See who still has to submit, who is waiting for your check, and who is completed.</p>
        </div>
        <a href="{{ route('coordinator.requirements.definitions.index') }}"
           class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">
            Manage Definitions
        </a>
    </div>

    @if (session('success'))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-600 text-sm font-semibold">
            {{ session('error') }}
        </div>
    @endif

    {{-- ── Tabs: number = students waiting for your check ── --}}
    <div class="flex flex-wrap items-center gap-2">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('coordinator.requirements.review.index', array_merge($base, ['tab' => $key, 'status' => null])) }}"
               class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold transition-colors duration-150
                      {{ $tab === $key ? 'bg-blue-600 text-white shadow-sm' : 'border-2 border-slate-200 bg-white text-slate-600 hover:bg-slate-100' }}">
                {{ $label }}
                <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold
                             {{ $tab === $key ? 'bg-white/20 text-white' : ($tabCounts[$key] > 0 ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-500') }}"
                      title="{{ $tabCounts[$key] }} student{{ $tabCounts[$key] === 1 ? '' : 's' }} with files waiting for your check">
                    {{ $tabCounts[$key] }}
                </span>
            </a>
        @endforeach
    </div>

    <p class="text-xs text-slate-400 -mt-3">
        The number on each tab is how many students have files waiting for your check
        ({{ $selectedProgram ?? 'all programs' }}{{ $selectedBlock ? ', Block ' . $selectedBlock : '' }}).
        @if ($tab === 'initial')
            Initial: documents submitted before the student is accepted. Completed means every required document is approved.
        @elseif ($tab === 'ongoing')
            Ongoing: deployed students only. It counts the required files whose date has already arrived.
        @else
            Terminal: deployed students only. Completed means every required terminal document is approved.
        @endif
    </p>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 space-y-4">

        {{-- ── Status buttons: real student counts ── --}}
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($chips as $value => [$label, $key, $on, $off])
                @php $active = ($status ?? '') === $value; @endphp
                <a href="{{ route('coordinator.requirements.review.index', array_merge($base, ['status' => $value ?: null])) }}"
                   class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl text-sm font-semibold transition-colors duration-150
                          {{ $active ? $on . ' shadow-sm' : 'border-2 border-slate-200 bg-white text-slate-600 hover:bg-slate-100' }}">
                    {{ $label }}
                    <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold {{ $active ? 'bg-white/20 text-white' : $off }}">
                        {{ $chipCounts[$key] }}
                    </span>
                </a>
            @endforeach
        </div>

        {{-- ── Stage, Program, Block, Search ── --}}
        <form method="GET" action="{{ route('coordinator.requirements.review.index') }}" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif

            <div class="min-w-[150px]">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Stage</label>
                <select name="stage"
                        onchange="this.form.elements['program'].disabled = true; this.form.elements['block'].disabled = true; this.form.requestSubmit();"
                        class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                               focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                    <option value="Field Study" @selected($stage === 'Field Study')>Field Study</option>
                    <option value="Internship" @selected($stage === 'Internship')>Internship</option>
                </select>
            </div>

            <div class="min-w-[330px]">
                <label class="block text-xs font-semibold text-slate-500 mb-1">
                    Program <span class="font-normal text-slate-400">(to check · didn't submit · completed)</span>
                </label>
                <select name="program"
                        onchange="this.form.elements['block'].disabled = true; this.form.requestSubmit();"
                        class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                               focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                    <option value="">All programs</option>
                    @foreach ($programs as $program)
                        @php $ps = $programStats[$program] ?? ['to_check' => 0, 'not_submitted' => 0, 'completed' => 0]; @endphp
                        <option value="{{ $program }}" @selected($selectedProgram === $program)>
                            {{ $program }} — {{ $ps['to_check'] }} to check · {{ $ps['not_submitted'] }} didn't submit · {{ $ps['completed'] }} completed
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-[260px]">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Block</label>
                <select name="block" onchange="this.form.requestSubmit();"
                        class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                               focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
                    <option value="">All blocks</option>
                    @foreach ($blocks as $block)
                        @php $bs = $blockStats[$block] ?? ['to_check' => 0, 'not_submitted' => 0, 'completed' => 0]; @endphp
                        <option value="{{ $block }}" @selected($selectedBlock === $block)>
                            Block {{ $block }} — {{ $bs['to_check'] }} to check · {{ $bs['not_submitted'] }} didn't submit · {{ $bs['completed'] }} completed
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex-1 min-w-[220px]">
                <label class="block text-xs font-semibold text-slate-500 mb-1">Search</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Name or student number..."
                       class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 outline-none
                              focus:ring-2 focus:ring-blue-300 focus:border-blue-400">
            </div>

            <button type="submit"
                    class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">
                Search
            </button>

            @if ($selectedProgram || $selectedBlock || $status || $search !== '')
                <a href="{{ route('coordinator.requirements.review.index', ['stage' => $stage, 'tab' => $tab]) }}"
                   class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">
                    Clear
                </a>
            @endif
        </form>

        <p class="text-[11px] text-slate-400">
            Showing {{ $students->count() }} of {{ $students->total() }} students
            @if ($students->hasPages()) (page {{ $students->currentPage() }} of {{ $students->lastPage() }}) @endif
            &middot; To check first, the oldest waiting file at the top. Completed students are at the bottom.
        </p>

        {{-- ── List ── --}}
        <div class="rounded-xl border border-slate-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Student No.</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Program · Block</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $stage }}</th>
                            <th class="text-left px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">{{ $tabTitle }}</th>
                            <th class="text-right px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @forelse ($students as $s)
                            @php
                                $p = $s['phases'][$tab];
                                [$badgeLabel, $badgeClass] = $badges[$p['state']] ?? $badges['none'];

                                if ($p['required'] === 0) {
                                    $progress = $tab === 'ongoing' ? 'Nothing due yet' : 'No required documents';
                                } else {
                                    $progress = $p['approved'] . ' of ' . $p['required']
                                        . ($tab === 'ongoing' ? ' due files approved' : ' required approved');
                                }
                            @endphp
                            <tr>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $s['name'] }}</td>
                                <td class="px-4 py-3 font-mono text-slate-600">{{ $s['studentNumber'] ?: '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $s['program'] ?: '—' }}{{ $s['block'] ? ' · ' . $s['block'] : '' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $s['statusLabel'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold {{ $badgeClass }}">{{ $badgeLabel }}</span>
                                        <span class="text-xs text-slate-500">{{ $progress }}</span>

                                        @if ($p['waiting'] > 0)
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">{{ $p['waiting'] }} to check</span>
                                        @endif
                                        @if ($p['rejected'] > 0)
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-red-50 text-red-600">{{ $p['rejected'] }} sent back</span>
                                        @endif
                                    </div>
                                    @if ($p['since'])
                                        <p class="mt-1 text-[11px] text-slate-400">Waiting since {{ $p['since'] }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a class="text-blue-600 hover:text-blue-700 font-semibold text-xs" href="{{ $s['reviewUrl'] }}">Review</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-slate-400 italic">
                                    @if ($tab !== 'initial' && $chipCounts['total'] === 0 && ! $selectedProgram && ! $selectedBlock && $search === '')
                                        No deployed students yet.
                                    @else
                                        No students match this filter.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{ $students->links() }}
    </div>

</main>

</body>
</html>