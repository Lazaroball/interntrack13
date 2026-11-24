{{-- resources/views/program-head/dashboard.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Program Head Dashboard – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('program-head.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    {{-- ── Page Header ── --}}
    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Program Head</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">
            Welcome, {{ auth()->user()->first_name ?? 'Program Head' }}
        </h1>
        <p class="text-sm text-slate-400 mt-0.5">
            @if ($hasProgram)
                Program: <span class="font-semibold text-slate-600">{{ $courseCode }}</span>
            @else
                No program assigned yet.
            @endif
        </p>
    </div>

    @unless ($hasProgram)
        <div class="bg-amber-50 border border-amber-200 text-amber-700 text-sm font-medium px-4 py-3 rounded-xl">
            Your account has no program (course code) assigned. Please ask the administrator to set it.
        </div>
    @endunless

    {{-- ── Summary Cards ── --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach ([
            ['label' => 'Total Students',      'value' => $counts['total'],       'dot' => 'bg-blue-500',    'pill' => 'bg-blue-50 text-blue-700'],
            ['label' => 'Registered',          'value' => $counts['registered'],  'dot' => 'bg-emerald-500', 'pill' => 'bg-emerald-50 text-emerald-700'],
            ['label' => 'Pending Registration','value' => $counts['pending'],     'dot' => 'bg-amber-500',   'pill' => 'bg-amber-50 text-amber-700'],
            ['label' => 'Deployed',            'value' => $counts['deployed'],    'dot' => 'bg-teal-500',    'pill' => 'bg-teal-50 text-teal-700'],
            ['label' => 'Field Study',         'value' => $counts['field_study'], 'dot' => 'bg-indigo-500',  'pill' => 'bg-indigo-50 text-indigo-700'],
            ['label' => 'Internship',          'value' => $counts['internship'],  'dot' => 'bg-sky-500',     'pill' => 'bg-sky-50 text-sky-700'],
            ['label' => 'Internship Completed','value' => $counts['completed'],   'dot' => 'bg-violet-500',  'pill' => 'bg-violet-50 text-violet-700'],
        ] as $card)
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-4 py-4">
                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $card['pill'] }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $card['dot'] }}"></span>
                    {{ $card['label'] }}
                </span>
                <p class="text-2xl font-extrabold text-slate-800 mt-3">{{ $card['value'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- ── Recent Imports ── --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-sm font-bold text-slate-800 tracking-tight">My Recent Imports</h2>
        </div>

        @if ($recentImports->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">File</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Total</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Successful</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Failed</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($recentImports as $import)
                            <tr>
                                <td class="px-6 py-3 text-slate-700 font-medium">{{ basename($import->file_name) }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $import->total_records }}</td>
                                <td class="px-4 py-3 text-emerald-700 font-semibold">{{ $import->successful_records }}</td>
                                <td class="px-4 py-3 text-red-600 font-semibold">{{ $import->failed_records }}</td>
                                <td class="px-4 py-3 text-slate-500 whitespace-nowrap">{{ $import->created_at->format('M d, Y g:i A') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-center py-12">
                <p class="text-sm text-slate-400">No imports yet.</p>
            </div>
        @endif
    </div>

</main>

<footer class="mt-8 border-t border-slate-100 bg-white">
    <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex flex-col sm:flex-row items-center justify-between gap-2">
        <p class="text-[11px] text-slate-400">&copy; {{ date('Y') }} UCU · College of Teacher Education. All rights reserved.</p>
        <div class="flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
            <span class="text-[11px] font-semibold text-slate-400">InternTrack v1.0 — System Online</span>
        </div>
    </div>
</footer>

</body>
</html>