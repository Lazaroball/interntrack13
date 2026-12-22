{{-- resources/views/dtr/review/index.blade.php (Coordinator and Supervising Teacher) --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Daily Time Records – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $tabs = [
        ['value' => 'pending',   'label' => 'Waiting (' . $counts['pending'] . ')'],
        ['value' => 'returned',  'label' => 'Returned (' . $counts['returned'] . ')'],
        ['value' => 'confirmed', 'label' => 'Validated (' . $counts['confirmed'] . ')'],
        ['value' => 'all',       'label' => 'All'],
    ];
    $pill = ['pending' => 'bg-amber-50 text-amber-700', 'returned' => 'bg-red-50 text-red-600', 'confirmed' => 'bg-emerald-50 text-emerald-700'];
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar)

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Daily Time Records</h1>
        <p class="text-sm text-slate-400 mt-0.5 max-w-3xl">
            The Cooperating Teachers sign the DTR of each student. Once it is confirmed, the student's hours are validated.
            Field Study is checked by the program's Supervising Teacher and Internship by the Coordinator. The other one can view.
        </p>
    </div>

    <x-flash />

    <div class="flex flex-wrap gap-2">
        @foreach ($tabs as $tab)
            <a href="{{ route($rp . '.index', array_filter(['status' => $tab['value'], 'stage' => $stage !== 'all' ? $stage : null, 'search' => $search ?: null])) }}"
               class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors {{ $status === $tab['value'] ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </div>

    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 flex flex-wrap items-end gap-3" data-autofilter>
        <input type="hidden" name="status" value="{{ $status }}">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Search</label>
            <input type="text" name="search" value="{{ $search }}" placeholder="Name or student number"
                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-300">
        </div>
        <div class="w-44">
            <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-400 mb-1">Stage</label>
            <select name="stage" class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm bg-white">
                <option value="">All stages</option>
                @foreach (['Field Study', 'Internship'] as $s)<option value="{{ $s }}" @selected($stage === $s)>{{ $s }}</option>@endforeach
            </select>
        </div>
        <button type="submit" class="sr-only" tabindex="-1">Filter</button>
    </form>
    @include('admin.partials.autofilter')

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($rows->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100 text-left text-[11px] font-bold uppercase tracking-widest text-slate-400">
                            <th class="px-5 py-3">Student</th><th class="px-4 py-3">Stage</th><th class="px-4 py-3">Teacher</th>
                            <th class="px-4 py-3">Hours</th><th class="px-4 py-3">Submitted</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($rows as $r)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-slate-800">{{ $r->student->full_name }}</p>
                                    <p class="text-xs text-slate-400">{{ $r->student->student_number }} · {{ $r->student->program }}{{ $r->student->block ? ' Block ' . $r->student->block : '' }}</p>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $r->stage }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $r->cooperating_teacher_name ?: '-' }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ \App\Models\Student::hm($r->total_hours) }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $r->submitted_at->format('M d, Y') }}</td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $pill[$r->status] }}">{{ $r->status_label }}</span>
                                    @if ($r->status === 'pending' && $r->isOutdated())<span class="block text-[11px] text-amber-600 mt-0.5">Hours changed</span>@endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route($rp . '.show', ['student' => $r->student, 'stage' => $r->stage]) }}" class="text-xs font-bold text-blue-600 hover:text-blue-700">
                                        {{ $checks($r->stage) && $r->status === 'pending' ? 'Check' : 'View' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-slate-100">{{ $rows->links() }}</div>
        @else
            <p class="px-6 py-10 text-center text-sm text-slate-400">No Daily Time Records here yet.</p>
        @endif
    </div>
</main>
</body>
</html>
