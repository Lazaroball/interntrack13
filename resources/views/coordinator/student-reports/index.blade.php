{{-- resources/views/coordinator/student-reports/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Student Reports – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $hasFilters = $search !== '' || $stage !== '' || ($program ?? '') !== '' || ($block ?? '') !== '' || ($year ?? '') !== '';
    $sel = 'px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-blue-300';
    $lbl = 'block text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-1';
    $th  = 'text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500';
@endphp

@php
    $rp = $rp ?? 'coordinator';
    $navbar = $navbar ?? 'coordinator.partials.navbar';
    $roleLabel = $roleLabel ?? 'Coordinator';
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include($navbar)

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $roleLabel }}</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Student Reports</h1>
        <p class="text-sm text-slate-500 mt-0.5">
            One report per student: profile, missing requirements, activities, grades and hours for the stage they are in.
            Archived students are not listed.
        </p>
    </div>

    <x-flash />

    <form method="GET" x-data class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label for="search" class="{{ $lbl }}">Search</label>
            <input type="text" name="search" id="search" value="{{ $search }}" placeholder="Name or student number" autocomplete="off"
                   @input.debounce.500ms="$root.requestSubmit()"
                   @if ($search !== '') x-init="$el.focus(); $el.setSelectionRange($el.value.length, $el.value.length)" @endif
                   class="w-full px-3 py-2 rounded-lg border border-slate-200 text-sm placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-300">
        </div>
        <div>
            <label for="stage" class="{{ $lbl }}">Stage</label>
            <select name="stage" id="stage" @change="$root.requestSubmit()" class="{{ $sel }}">
                <option value="">All stages</option>
                <option value="Field Study" @selected($stage === 'Field Study')>Field Study</option>
                <option value="Internship"  @selected($stage === 'Internship')>Internship</option>
            </select>
        </div>
        <div>
            <label for="program" class="{{ $lbl }}">Program</label>
            <select name="program" id="program" @change="$root.requestSubmit()" class="{{ $sel }}">
                <option value="">All programs</option>
                @foreach ($programs as $p)
                    <option value="{{ $p }}" @selected((string) $program === (string) $p)>{{ $p }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="year" class="{{ $lbl }}">Year level</label>
            <select name="year" id="year" @change="$root.requestSubmit()" class="{{ $sel }}">
                <option value="">All years</option>
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected((string) $year === (string) $y)>Year {{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="block" class="{{ $lbl }}">Block</label>
            <select name="block" id="block" @change="$root.requestSubmit()" class="{{ $sel }}">
                <option value="">All blocks</option>
                @foreach ($blocks as $b)
                    <option value="{{ $b }}" @selected((string) $block === (string) $b)>Block {{ $b }}</option>
                @endforeach
            </select>
        </div>
        @if ($hasFilters)
            <a href="{{ route($rp . '.student-reports.index') }}"
               class="px-4 py-2 rounded-lg border border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-colors">Reset</a>
        @endif
    </form>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($students->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="{{ $th }} px-5">Student</th>
                            <th class="{{ $th }}">Program</th>
                            <th class="{{ $th }}">Stage</th>
                            <th class="{{ $th }}">Hours</th>
                            <th class="{{ $th }}">Missing requirements</th>
                            <th class="{{ $th }}">Activities</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-500">Report</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($students as $student)
                            @php($r = $rows[$student->id])
                            <tr class="hover:bg-blue-50/40 transition-colors">
                                <td class="px-5 py-4">
                                    <a href="{{ route($rp . '.student-reports.show', $student) }}" class="font-semibold text-slate-800 hover:text-blue-600 whitespace-nowrap">{{ $student->last_name }}, {{ $student->first_name }}</a>
                                    <div class="mt-1"><span class="text-xs font-mono font-semibold text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded-md">{{ $student->student_number }}</span></div>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">
                                    {{ $student->program ?: '—' }}
                                    <span class="text-slate-500">{{ $student->year_level ? '· Year ' . $student->year_level : '' }}{{ $student->block ? ' · Block ' . $student->block : '' }}</span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $r['is_internship'] ? 'bg-violet-50 text-violet-700' : 'bg-blue-50 text-blue-700' }}">{{ $r['stage'] }}</span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <p class="font-bold text-slate-800">{{ $r['hours']['label'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $r['hours']['percent'] }}% of {{ $r['hours']['required'] }}h</p>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @php($mr = $r['counts']['missing_requirements'] + $r['counts']['missing_ongoing'])
                                    @if ($mr > 0)
                                        <span class="inline-flex px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 text-[11px] font-bold">{{ $mr }} missing</span>
                                        <p class="text-xs text-slate-500 mt-0.5">{{ $r['counts']['missing_requirements'] }} documents · {{ $r['counts']['missing_ongoing'] }} ongoing</p>
                                    @else
                                        <span class="inline-flex px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">Complete</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($r['counts']['activities_missing'] > 0)
                                        <span class="inline-flex px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[11px] font-bold">{{ $r['counts']['activities_missing'] }} not submitted</span>
                                    @else
                                        <span class="text-xs text-slate-500">Up to date</span>
                                    @endif
                                    @if ($r['counts']['activities_waiting'] > 0)
                                        <p class="text-xs text-slate-500 mt-0.5">{{ $r['counts']['activities_waiting'] }} waiting for grading</p>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <a href="{{ route($rp . '.student-reports.show', $student) }}"
                                       class="inline-flex px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white transition-all">View</a>
                                    <a href="{{ route($rp . '.student-reports.pdf', $student) }}" target="_blank"
                                       class="inline-flex px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-50 text-slate-700 border border-slate-200 hover:bg-slate-700 hover:text-white transition-all">PDF</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($students->hasPages())
                <div class="px-6 py-4 border-t border-slate-100 bg-slate-50">{{ $students->links() }}</div>
            @endif
        @else
            <div class="text-center py-16 px-6"><p class="text-slate-500 text-sm font-medium">No students found.</p></div>
        @endif
    </div>
</main>
</body>
</html>