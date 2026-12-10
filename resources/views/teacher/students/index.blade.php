@extends('teacher.layout')

@section('title', 'Students')

@section('content')

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Students at your school</h1>
        <p class="text-sm text-slate-400 mt-1">{{ $teacher->partnerSchool?->school_name }} &middot; read-only</p>
    </div>

    {{-- Filters (apply automatically) --}}
    <form method="GET" id="studentFilters" class="flex flex-wrap gap-2 items-center">
        <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Search name or student number"
               class="flex-1 min-w-[12rem] max-w-sm px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none">

        <select name="program" aria-label="Program"
                class="px-3 py-2 rounded-xl border-2 border-slate-200 text-sm text-slate-700 focus:ring-2 focus:ring-blue-300 outline-none">
            <option value="">All programs</option>
            @foreach ($programs as $p)
                <option value="{{ $p }}" @selected($program === $p)>{{ $p }}</option>
            @endforeach
        </select>

        <noscript>
            <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Search</button>
        </noscript>

        @if ($search !== '' || $program !== '')
            <a href="{{ route('teacher.students.index') }}" class="px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 text-sm font-semibold">Clear</a>
        @endif
    </form>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($deployments->isEmpty())
            <p class="p-6 text-sm text-slate-400 italic">
                @if ($search !== '' || $program !== '')
                    No students match these filters.
                @else
                    No students are deployed at your school right now.
                @endif
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left text-slate-400 text-xs uppercase tracking-wide border-b border-slate-100">
                            <th class="py-3 px-6 font-semibold">Student</th>
                            <th class="py-3 px-4 font-semibold">Program</th>
                            <th class="py-3 px-4 font-semibold">Block</th>
                            <th class="py-3 px-4 font-semibold">Deployment</th>
                            <th class="py-3 px-4 font-semibold">Hours</th>
                            <th class="py-3 px-6 font-semibold">Last attendance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($deployments as $d)
                            @php $s = $d->student; @endphp
                            <tr>
                                <td class="py-3 px-6">
                                    <div class="flex items-center gap-3">
                                        <x-student-avatar :student="$s" />
                                        <div>
                                            <a href="{{ route('teacher.students.show', $s) }}" class="font-medium text-slate-700 hover:text-blue-600 hover:underline">{{ $s?->full_name }}</a>
                                            <p class="text-xs text-slate-400">{{ $s?->student_number }}@if ($s?->block_course_code) · {{ $s->block_course_code }}@endif</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-slate-600">{{ $s?->program ?: '—' }}</td>
                                <td class="py-3 px-4 text-slate-600">{{ $s?->block ?: '—' }}</td>
                                <td class="py-3 px-4 text-slate-600 whitespace-nowrap">
                                    {{ $d->program }}<br>
                                    <span class="text-xs text-slate-400">
                                        {{ $d->start_date?->format('M j, Y') ?? '—' }} – {{ $d->end_date?->format('M j, Y') ?? '—' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-700">{{ number_format((float) ($hours[$d->id] ?? 0), 2) }}</td>
                                <td class="py-3 px-6 text-slate-600 whitespace-nowrap">
                                    {{ isset($last[$d->student_id]) ? \Carbon\Carbon::parse($last[$d->student_id])->format('M j, Y') : '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($deployments->hasPages())
                <div class="border-t border-slate-100 px-6 py-4">{{ $deployments->links() }}</div>
            @endif
        @endif
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('studentFilters');
        if (!form) return;

        // Program: submit right away.
        form.querySelector('select[name="program"]').addEventListener('change', function () { form.submit(); });

        // Search: wait until the user stops typing.
        var search = document.getElementById('search');
        var timer;
        search.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { form.submit(); }, 500);
        });
    })();
</script>
@endpush