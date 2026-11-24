{{-- resources/views/supervisor/observations/history.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Surprise Visit History – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Surprise Visit History</h1>
            <p class="text-sm text-slate-400 mt-0.5">Completed Field Study visits and the notes you recorded. Visits are not graded.</p>
        </div>
        <a href="{{ route('supervisor.observations.create') }}"
           class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200">
            Schedule a Visit
        </a>
    </div>

    <x-flash />

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($visits->isNotEmpty())
            <div class="px-6 py-4 border-b border-slate-100">
                <p class="text-xs text-slate-400">
                    Showing
                    <span class="font-semibold text-slate-700">{{ $visits->firstItem() }}</span>–<span class="font-semibold text-slate-700">{{ $visits->lastItem() }}</span>
                    of <span class="font-semibold text-slate-700">{{ $visits->total() }}</span> visits
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Cooperating School</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Visit Date</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Completed</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Note</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($visits as $visit)
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100 align-top">
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-xs font-bold flex-shrink-0">
                                            {{ strtoupper(substr($visit->student?->full_name ?? '?', 0, 1)) }}
                                        </div>
                                        <div class="leading-tight">
                                            <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $visit->student?->full_name ?? 'Unknown Student' }}</p>
                                            <span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $visit->student?->student_number }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $visit->block ? 'Block ' . $visit->block : '—' }}</td>
                                <td class="px-4 py-4 text-slate-700">{{ $visit->venue }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700 font-medium">{{ $visit->observation_date->format('M d, Y') }}</td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-500">{{ $visit->completed_at?->format('M d, Y · h:i A') ?? '—' }}</td>
                                <td class="px-4 py-4 text-slate-600 max-w-sm">
                                    @if ($visit->note)
                                        <p class="whitespace-pre-line">{{ $visit->note }}</p>
                                    @else
                                        <span class="text-slate-400">No note</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <a href="{{ route('supervisor.observations.show', $visit) }}"
                                       class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150">
                                        View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($visits->hasPages())
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $visits->links() }}</div>
            @endif
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">No completed visits yet.</p>
                <p class="text-xs text-slate-400 mt-1">Visits appear here after you mark a Field Study visit as completed.</p>
            </div>
        @endif
    </div>
</main>

</body>
</html>