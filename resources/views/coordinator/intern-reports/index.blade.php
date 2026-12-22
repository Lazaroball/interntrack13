{{-- resources/views/coordinator/intern-reports/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>InternTrack Reports – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $sel = 'px-3 py-2 rounded-lg border border-slate-200 text-sm text-slate-800 bg-white focus:outline-none focus:ring-2 focus:ring-blue-300';
    $lbl = 'block text-[10px] font-bold uppercase tracking-widest text-slate-500 mb-1';
    $q   = ['school_year' => $year, 'stage' => $stage];
    $btn = 'inline-flex items-center rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700';
    $btn2 = 'inline-flex items-center rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50';

    $cards = [
        ['title' => 'Student Reports', 'note' => 'One report per student: profile, requirements, activities, grades and hours.',
         'extra' => null, 'links' => [['Open Student Reports', route($rp . '.student-reports.index'), false]]],
        ['title' => 'List of HTEs and Student Interns', 'note' => 'Each Host Training Establishment with its student interns for the school year.',
         'extra' => "{$hteCount} HTEs · {$internCount} students", 'links' => [['Download PDF', route($rp . '.intern-reports.hte-interns', $q), true]]],
        ['title' => 'Updated List of HTEs with MOA', 'note' => 'All HTEs with MOA status, start and expiry dates and number of interns (landscape).',
         'extra' => "{$allHtes} HTEs recorded", 'links' => [['Download PDF', route($rp . '.intern-reports.hte-moa', $q), true]]],
        ['title' => 'Annex B: MOA Files', 'note' => 'All signed MOA PDFs of the HTEs, numbered, in one zip.',
         'extra' => "{$moaCount} MOA files", 'links' => [['Download zip', route($rp . '.intern-reports.moa-files'), true]]],
        ['title' => 'Program Internship Coordinators', 'note' => 'Coordinators, and the Program Heads and Supervising Teachers of each program.',
         'extra' => null, 'links' => [['Download PDF', route($rp . '.intern-reports.coordinators', $q), true]]],
        ['title' => 'Annex C: Annual Report', 'note' => 'Student interns per program and sex, HTEs by type and MOA status (landscape).',
         'extra' => null, 'links' => [['Download PDF', route($rp . '.intern-reports.annex-c', $q), true]]],
        ['title' => 'Annex D: HTEs and Student Interns', 'note' => 'One line per student intern with HTE address and supervisor contact (landscape).',
         'extra' => null, 'links' => [['Download PDF', route($rp . '.intern-reports.annex-d', $q), true]]],
    ];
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
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">InternTrack Reports</h1>
        <p class="text-sm text-slate-500 mt-0.5">
            Printable PDF reports for the school year. Students archived after finishing are included.
        </p>
    </div>

    <x-flash />

    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">
            {{ $errors->first() }}
        </div>
    @endif

    <form method="GET" class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-4 flex flex-wrap items-end gap-3">
        <div>
            <label for="school_year" class="{{ $lbl }}">School year</label>
            <select name="school_year" id="school_year" class="{{ $sel }}" onchange="this.form.submit()">
                @foreach ($years as $y)
                    <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="stage" class="{{ $lbl }}">Stage</label>
            <select name="stage" id="stage" class="{{ $sel }}" onchange="this.form.submit()">
                @foreach ($stages as $s)
                    <option value="{{ $s }}" @selected($s === $stage)>{{ $s === 'All' ? 'Field Study and Internship' : $s }}</option>
                @endforeach
            </select>
        </div>
        <p class="text-xs text-slate-500 pb-2">
            {{ $internCount }} placed {{ $internCount === 1 ? 'student' : 'students' }} in {{ $hteCount }} {{ $hteCount === 1 ? 'HTE' : 'HTEs' }} for this selection.
            Only placed and approved or completed students are counted.
        </p>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($cards as $card)
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-5 flex flex-col">
                <h2 class="text-sm font-extrabold text-slate-800">{{ $card['title'] }}</h2>
                <p class="text-xs text-slate-500 mt-1 flex-1">{{ $card['note'] }}</p>
                @if ($card['extra'])
                    <p class="text-[11px] font-semibold text-slate-400 mt-2">{{ $card['extra'] }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    @foreach ($card['links'] as [$label, $url, $newTab])
                        <a href="{{ $url }}" @if ($newTab) target="_blank" rel="noopener" @endif class="{{ $loop->first ? $btn : $btn2 }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

</main>
</body>
</html>
