{{-- resources/views/coordinator/students/mapping.blade.php (shared by Coordinator and Program Head) --}}
@php
    $labels = [
        'success'   => ['New account',                  'bg-emerald-50 text-emerald-700'],
        'moved'     => ['Moves to Internship',          'bg-blue-50 text-blue-700'],
        'restored'  => ['Reactivated for Internship',   'bg-blue-50 text-blue-700'],
        'duplicate' => ['Duplicate (skipped)',          'bg-amber-50 text-amber-600'],
        'held'      => ['Still in Field Study',         'bg-amber-50 text-amber-600'],
        'archived'  => ['Archived (skipped)',           'bg-slate-100 text-slate-600'],
        'failed'    => ['Error',                        'bg-red-50 text-red-600'],
    ];
    $willImport = $summary['success'] + $summary['moved'] + $summary['restored'];
    $skipped    = $summary['duplicate'] + $summary['held'] + $summary['archived'];
    $shown      = array_slice($summary['rows'], 0, 300);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Check Student Import – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($ctx['navbar'])

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <nav class="flex items-center gap-1.5 text-xs text-slate-400">
        <a href="{{ $ctx['homeRoute'] }}" class="hover:text-blue-600 font-medium">Dashboard</a>
        <span>/</span>
        <a href="{{ route($ctx['indexRoute']) }}" class="hover:text-blue-600 font-medium">Import Student Master List</a>
        <span>/</span>
        <span class="text-slate-500 font-medium">Check Import</span>
    </nav>

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $ctx['role'] }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Check Before Importing</h1>
        <p class="text-sm text-slate-400 mt-0.5">{{ $originalFileName }} — nothing is saved until you confirm.</p>
    </div>

    {{-- Counts --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-100 rounded-2xl shadow-sm p-5">
            <p class="text-2xl font-extrabold text-slate-800">{{ $summary['total'] }}</p>
            <p class="text-xs font-semibold text-slate-400 mt-1">Rows in file</p>
        </div>
        <div class="bg-emerald-50 border border-emerald-100 rounded-2xl shadow-sm p-5">
            <p class="text-2xl font-extrabold text-emerald-700">{{ $willImport }}</p>
            <p class="text-xs font-semibold text-emerald-600 mt-1">Will be imported
                @if ($summary['moved'] + $summary['restored'] > 0)
                    ({{ $summary['moved'] + $summary['restored'] }} to Internship)
                @endif
            </p>
        </div>
        <div class="bg-amber-50 border border-amber-100 rounded-2xl shadow-sm p-5">
            <p class="text-2xl font-extrabold text-amber-600">{{ $skipped }}</p>
            <p class="text-xs font-semibold text-amber-600 mt-1">Skipped</p>
        </div>
        <div class="bg-red-50 border border-red-100 rounded-2xl shadow-sm p-5">
            <p class="text-2xl font-extrabold text-red-600">{{ $summary['failed'] }}</p>
            <p class="text-xs font-semibold text-red-500 mt-1">Errors (not imported)</p>
        </div>
    </div>

    {{-- Detected columns --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
        <h2 class="text-sm font-bold text-slate-800 mb-3">Columns found</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-2 text-sm">
            @foreach ($summary['detected'] as $label => $header)
                <div class="flex items-center justify-between gap-2">
                    <span class="font-semibold text-slate-700">{{ $label }}</span>
                    <span class="{{ $header ? 'text-slate-500' : 'text-slate-300' }}">{{ $header ?? 'not in file' }}</span>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-slate-400 mt-3">Block: <span class="font-semibold text-slate-600">{{ $summary['program'] }} &middot; Block {{ $summary['block'] }}</span> (every student in this file). Current semester: <span class="font-semibold text-slate-600">{{ $summary['semester'] }}</span>. This list goes to <span class="font-semibold text-slate-600">{{ $summary['stage'] }}</span>. The Year column is ignored.</p>
    </div>

    {{-- The uploaded file, exactly as it was in the Excel/CSV --}}
    @if (!empty($summary['sheet']))
        @php $sheet = $summary['sheet']; @endphp
        <details class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <summary class="px-6 py-4 cursor-pointer flex items-center justify-between">
                <span class="text-sm font-bold text-slate-800">Uploaded file: {{ $originalFileName }}</span>
                <span class="text-xs text-slate-400">
                    {{ $sheet['total'] }} row(s){{ $sheet['total'] > count($sheet['rows']) ? ', showing the first ' . count($sheet['rows']) : '' }}. Click to open or close
                </span>
            </summary>
            <div class="overflow-x-auto max-h-[28rem] overflow-y-auto border-t border-slate-100">
                <table class="w-full text-xs">
                    <thead class="sticky top-0">
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-3 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-400">Row</th>
                            @foreach ($sheet['headers'] as $h)
                                <th class="text-left px-3 py-2.5 text-[11px] font-bold uppercase tracking-widest text-slate-500 whitespace-nowrap">{{ $h !== '' ? $h : '—' }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($sheet['rows'] as $r)
                            <tr>
                                <td class="px-3 py-2 text-slate-400">{{ $r['line'] }}</td>
                                @foreach ($sheet['headers'] as $i => $h)
                                    <td class="px-3 py-2 text-slate-600 whitespace-nowrap">{{ $r['cells'][$i] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    {{-- Rows --}}
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-sm font-bold text-slate-800">Row by row</h2>
            @if (count($summary['rows']) > count($shown))
                <p class="text-xs text-slate-400">Showing the first {{ count($shown) }} of {{ count($summary['rows']) }} rows</p>
            @endif
        </div>
        <div class="overflow-x-auto max-h-[32rem] overflow-y-auto">
            <table class="w-full text-sm">
                <thead class="sticky top-0">
                    <tr class="bg-slate-50 border-b border-slate-100">
                        @foreach (['Row', 'Student Id', 'Name', 'Course', 'Year', 'Result'] as $th)
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">{{ $th }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    @foreach ($shown as $row)
                        <tr>
                            <td class="px-4 py-2.5 text-slate-400">{{ $row['line'] }}</td>
                            <td class="px-4 py-2.5 font-medium text-slate-700">{{ $row['id'] ?: '—' }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $row['name'] }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $row['course'] }}</td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $row['year'] ?: '—' }}</td>
                            <td class="px-4 py-2.5">
                                <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $labels[$row['outcome']][1] }}">
                                    {{ $labels[$row['outcome']][0] }}
                                </span>
                                @if ($row['message'])
                                    <span class="block text-xs text-slate-400 mt-1">{{ $row['message'] }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Buttons --}}
    <form method="POST" action="{{ $ctx['processRoute'] }}" class="flex items-center justify-between gap-3">
        @csrf
        <input type="hidden" name="file_path" value="{{ $filePath }}">
        <input type="hidden" name="original_file_name" value="{{ $originalFileName }}">
        <input type="hidden" name="program" value="{{ $program }}">
        <input type="hidden" name="block" value="{{ $block }}">

        <a href="{{ route($ctx['indexRoute']) }}"
           class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors">
            Cancel
        </a>

        <button type="submit" @disabled($willImport === 0)
                class="px-5 py-2.5 rounded-xl text-white text-sm font-semibold transition-colors
                       {{ $willImport === 0 ? 'bg-slate-300 cursor-not-allowed' : 'bg-blue-600 hover:bg-blue-700' }}">
            Import {{ $willImport }} {{ \Illuminate\Support\Str::plural('student', $willImport) }}
        </button>
    </form>

</main>
</body>
</html>