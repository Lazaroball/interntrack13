@extends('teacher.layout')

@section('title', 'Student Logs')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Student Logs</h1>
            <a href="{{ route('teacher.logs.pdf', request()->query()) }}" target="_blank"
               class="px-4 py-2 rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 text-sm font-semibold">Download PDF</a>
        </div>
        <p class="text-sm text-slate-400 mt-1">
            {{ $teacher->partnerSchool?->school_name }} &middot; attendance history of the students deployed at your school
        </p>
        <p class="text-xs text-slate-400 mt-1">
            View only. To accept, edit, or reject an entry, use the Attendance page.
        </p>
    </div>

    {{-- Filters (apply automatically) --}}
    <form method="GET" id="logFilters" action="{{ route('teacher.logs.index') }}"
          class="bg-white rounded-2xl border border-slate-100 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">

        <div class="lg:col-span-2">
            <label for="search" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Search</label>
            <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Name or student number"
                   class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
        </div>

        <div>
            <label for="student" class="block text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Student</label>
            <select id="student" name="student"
                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
                <option value="">All students</option>
                @foreach ($students as $s)
                    <option value="{{ $s->id }}" @selected((string) $studentId === (string) $s->id)>
                        {{ $s->last_name }}, {{ $s->first_name }}
                    </option>
                @endforeach
            </select>
        </div>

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

        <div class="sm:col-span-2 lg:col-span-6 flex gap-2">
            <noscript>
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-sm font-semibold">Apply filters</button>
            </noscript>
            <a href="{{ route('teacher.logs.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm font-semibold">Clear</a>
        </div>
    </form>

    @include('teacher.logs.partials.table', ['logs' => $logs, 'showStudent' => true])
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('logFilters');
        if (!form) return;

        // Dropdowns and dates: submit right away.
        form.querySelectorAll('select, input[type="date"]').forEach(function (el) {
            el.addEventListener('change', function () { form.submit(); });
        });

        // Search: wait until the user stops typing.
        var search = document.getElementById('search');
        var timer;
        if (search) {
            search.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () { form.submit(); }, 500);
            });
        }
    })();
</script>
@endpush