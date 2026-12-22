@extends('teacher.layout')

@section('title', $student->full_name . ' · Logs')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <a href="{{ route('teacher.logs.index') }}" class="text-xs font-semibold text-blue-600 hover:text-blue-700">Back to Student Logs</a>
            <div class="flex items-center gap-2">
            <a href="{{ route('teacher.dtr.index') }}"
               class="px-4 py-2 rounded-xl border border-emerald-200 text-emerald-700 hover:bg-emerald-50 text-sm font-semibold">Sign several DTRs</a>
            <a href="{{ route('teacher.dtr.form', ['student' => $student, 'stage' => $deployment?->program]) }}"
               class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold">Sign &amp; submit DTR</a>
            <a href="{{ route('teacher.logs.student.dtr', ['student' => $student, 'stage' => $deployment?->program]) }}" target="_blank"
               class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Print DTR</a>
            <a href="{{ route('teacher.logs.student.pdf', ['student' => $student] + request()->query()) }}" target="_blank"
               class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-semibold">Download PDF</a>
            </div>
        </div>

        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight mt-2">{{ $student->full_name }}</h1>
        <p class="text-sm text-slate-400 mt-1">
            {{ $student->student_number }}
            @if ($student->program) &middot; {{ $student->program }}{{ $student->block ? ' ' . $student->block : '' }} @endif
            @if ($deployment) &middot; {{ $deployment->program }} @endif
            &middot; {{ $teacher->partnerSchool?->school_name }}
        </p>
        <p class="text-xs text-slate-400 mt-1">View only. Reviewing is done on the Attendance page.</p>
    </div>

    {{-- Filters --}}
    <form method="GET" action="{{ route('teacher.logs.student', $student) }}"
          class="bg-white rounded-2xl border border-slate-100 p-4 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">

        <div>
            <label for="status" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Status</label>
            <select id="status" name="status"
                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <option value="">All statuses</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="from" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">From</label>
            <input id="from" type="date" name="from" value="{{ $from }}"
                   class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>

        <div>
            <label for="to" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">To</label>
            <input id="to" type="date" name="to" value="{{ $to }}"
                   class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>

        <div class="sm:col-span-3 flex gap-2">
            <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Apply filters</button>
            <a href="{{ route('teacher.logs.student', $student) }}" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm font-semibold">Clear</a>
        </div>
    </form>

    @include('teacher.logs.partials.table', ['logs' => $logs, 'showStudent' => false])
@endsection