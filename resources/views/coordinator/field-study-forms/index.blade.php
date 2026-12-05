{{-- resources/views/coordinator/field-study-forms/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Field Study Forms – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $tabs = [
        ['label' => 'Needs checking (' . $counts['pending'] . ')',  'value' => 'pending'],
        ['label' => 'Returned (' . $counts['returned'] . ')',       'value' => 'returned'],
        ['label' => 'Confirmed (' . $counts['confirmed'] . ')',     'value' => 'confirmed'],
        ['label' => 'All',                                           'value' => 'all'],
    ];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar ?? 'coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel ?? 'Coordinator' }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Field Study Forms</h1>
        <p class="text-sm text-slate-400 mt-0.5">Check the grade the Cooperating Teacher encoded against the photo of the signed form, then confirm it or return it for changes.</p>
    </div>

    @unless ($canReview ?? false)
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm font-medium">{{ $viewOnlyNote ?? 'View only.' }}</div>
    @endunless

    <x-flash />

    <div class="flex flex-wrap gap-2">
        @foreach ($tabs as $tab)
            <a href="{{ route(($rp ?? 'coordinator.field-study-forms') . '.index', array_filter(['status' => $tab['value'], 'search' => $search ?: null])) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors
                      {{ $status === $tab['value'] ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="flex-1 min-w-[200px]">
            <label for="search" class="block text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Search</label>
            <input type="text" name="search" id="search" value="{{ $search }}" placeholder="Name or student number"
                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-300">
        </div>
        <button type="submit" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Filter</button>
    </form>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($forms->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Teacher</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Encoded</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Submitted</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($forms as $f)
                            @php $isReturned = $f->returned_at !== null && $f->confirmed_at === null; @endphp
                            <tr class="hover:bg-blue-50/40">
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $f->student->full_name }}</p>
                                    <span class="text-xs font-mono text-slate-500">{{ $f->student->student_number }}</span>
                                    <span class="text-xs text-slate-400">{{ $f->student->block ? '· Block ' . $f->student->block : '' }}</span>
                                </td>
                                <td class="px-4 py-4 text-slate-700">{{ $f->cooperating_school ?: '—' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $f->cooperating_teacher_name ?: '—' }}</td>
                                <td class="px-4 py-4 font-bold text-slate-800">{{ number_format((float) $f->school_grade, 2) }}</td>
                                <td class="px-4 py-4 text-slate-500 whitespace-nowrap">{{ $f->submitted_at->format('M d, Y') }}</td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($f->confirmed_at)
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Confirmed</span>
                                    @elseif ($isReturned)
                                        <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-semibold">Returned · waiting for teacher</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">Needs checking</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <a href="{{ route(($rp ?? 'coordinator.field-study-forms') . '.show', $f->student) }}"
                                       class="inline-flex px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white transition-colors">
                                        {{ ($f->confirmed_at || $isReturned) ? 'View' : 'Review' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($forms->hasPages())
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $forms->links() }}</div>
            @endif
        @else
            <div class="text-center py-16 px-6"><p class="text-slate-500 text-sm font-medium">No forms here.</p></div>
        @endif
    </div>
</main>

</body>
</html>