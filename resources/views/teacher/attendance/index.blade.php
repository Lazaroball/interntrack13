@extends('teacher.layout')

@section('title', 'Attendance Review')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Attendance Review</h1>
            <p class="text-sm text-slate-400 mt-1">
                {{ $teacher->partnerSchool?->school_name }} &middot; refreshes about every 30 seconds
            </p>
            <p class="text-xs text-slate-400 mt-1">
                You can accept any student's Time In and Time Out, even when the Student Head is not around.
                Time Outs collected by a Student Head wait here for your confirmation. Hours count after you confirm.
            </p>
        </div>
        <a href="{{ route('teacher.record') }}"
           class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Record for a student (camera)</a>
    </div>

    {{-- Summary --}}
    @php
        $buckets = [
            '0 to 4 days'  => $waiting->filter(fn ($l) => ($l->waiting_days ?? 0) < 5)->count(),
            '5 to 9 days'  => $waiting->filter(fn ($l) => ($l->waiting_days ?? 0) >= 5 && ($l->waiting_days ?? 0) < 10)->count(),
            '10+ days'     => $waiting->filter(fn ($l) => ($l->waiting_days ?? 0) >= 10)->count(),
        ];
    @endphp

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Waiting today and earlier</p>
            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $waiting->count() }}</p>
            <p class="text-xs text-slate-400 mt-1">
                @foreach ($buckets as $label => $n) {{ $label }}: {{ $n }}@if (! $loop->last) · @endif @endforeach
            </p>
        </div>
        <div class="bg-white rounded-2xl border {{ $queue['awaiting']->count() ? 'border-emerald-300' : 'border-slate-100' }} p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Ready to confirm</p>
            <p class="text-2xl font-extrabold {{ $queue['awaiting']->count() ? 'text-emerald-600' : 'text-slate-800' }} mt-1">{{ $queue['awaiting']->count() }}</p>
            <p class="text-xs text-slate-400 mt-1">Collected by Student Heads.</p>
        </div>
        <div class="bg-white rounded-2xl border {{ $expiringSoon ? 'border-amber-300' : 'border-slate-100' }} p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Expire within 15 days</p>
            <p class="text-2xl font-extrabold {{ $expiringSoon ? 'text-amber-600' : 'text-slate-800' }} mt-1">{{ $expiringSoon }}</p>
            <p class="text-xs text-slate-400 mt-1">After 15 days they go to the coordinator. Expired: {{ $expired }}</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Students at your school</p>
            <p class="text-2xl font-extrabold text-slate-800 mt-1">{{ $covered }}</p>
            <p class="text-xs text-slate-400 mt-1">Student Heads and all other students deployed here.</p>
        </div>
    </div>

    @if ($expiringSoon)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            {{ $expiringSoon }} {{ \Illuminate\Support\Str::plural('entry', $expiringSoon) }} will expire soon. Review them below so they do not go to the coordinator.
        </div>
    @endif

    @foreach ([
        ['key' => 'awaiting',    'title' => 'Ready to confirm (collected by Student Heads)', 'kind' => 'confirm', 'empty' => 'Nothing is waiting for your confirmation.'],
        ['key' => 'waiting_in',  'title' => 'Waiting: Time In',  'kind' => 'in',      'empty' => 'No Time In requests are waiting.'],
        ['key' => 'waiting_out', 'title' => 'Waiting: Time Out', 'kind' => 'out',     'empty' => 'No Time Out requests are waiting.'],
        ['key' => 'running',     'title' => 'Timed in now',      'kind' => 'running', 'empty' => 'Nobody is timed in right now.'],
    ] as $section)
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-slate-800">{{ $section['title'] }}</h2>
                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600">{{ $queue[$section['key']]->count() }}</span>
            </div>

            <div class="divide-y divide-slate-50">
                @forelse ($queue[$section['key']] as $log)
                    @include('attendance.partials.review-row', ['log' => $log, 'kind' => $section['kind'], 'prefix' => 'teacher'])
                @empty
                    <p class="p-6 text-sm text-slate-400 italic">{{ $section['empty'] }}</p>
                @endforelse
            </div>
        </div>
    @endforeach
@endsection

@push('scripts')
<script>
    // Refresh the queue every 30 seconds, but never while a row's form is open.
    setInterval(function () {
        if (document.hidden) return;
        if (document.querySelector('[data-busy="true"]')) return;
        location.reload();
    }, 30000);
</script>
@endpush