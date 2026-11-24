{{-- resources/views/student/head/reports/index.blade.php --}}
@extends('student.head.reports.layout')

@section('title', 'My reports')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student Head</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Reports to the coordinator</h1>
            <p class="text-sm text-slate-400 mt-1">{{ $assignment->program }} · Block {{ $assignment->block }}</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('student.head.index') }}" class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-sm font-semibold">Back</a>
            <a href="{{ route('student.head.reports.create') }}" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">New report</a>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @forelse ($reports as $r)
            @php
                $badge = match ($r->status) {
                    'resolved'     => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                    'acknowledged' => 'bg-blue-50 text-blue-700 ring-blue-200',
                    default        => 'bg-amber-50 text-amber-700 ring-amber-200',
                };
            @endphp
            <div class="p-5 border-b border-slate-50 last:border-0">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <a href="{{ route('student.head.reports.show', $r) }}" class="text-sm font-bold text-slate-800 hover:text-blue-600">{{ $r->subject }}</a>
                        <p class="text-xs text-slate-400 mt-0.5">
                            {{ $r->category_label }}
                            @if ($r->student) · {{ $r->student->full_name }} @endif
                            · {{ $r->created_at->diffForHumans() }}
                            @if ($r->has_attachment) · {{ $r->attachment_type === 'video' ? 'video' : 'photo' }} attached @endif
                        </p>
                    </div>
                    <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $badge }}">{{ $r->status_label }}</span>
                </div>

                <p class="text-sm text-slate-600 mt-2 line-clamp-2">{{ $r->note }}</p>

                <div class="mt-3 flex flex-wrap items-center gap-3 text-xs font-semibold">
                    <a href="{{ route('student.head.reports.show', $r) }}" class="text-blue-600 hover:underline">View</a>
                    @if ($r->can_teacher_change)
                        <a href="{{ route('student.head.reports.edit', $r) }}" class="text-slate-600 hover:underline">Edit</a>
                        <form method="POST" action="{{ route('student.head.reports.destroy', $r) }}"
                              onsubmit="return confirm('Delete this report? This cannot be undone.');">
                            @csrf @method('DELETE')
                            <button class="text-red-600 hover:underline">Delete</button>
                        </form>
                    @else
                        <span class="text-slate-400 font-normal">Locked: the coordinator reviewed it</span>
                    @endif
                    @if ($r->coordinator_note)
                        <span class="text-emerald-600">Coordinator replied</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-6 text-sm text-slate-400 italic">You have not sent any reports yet.</p>
        @endforelse

        @if ($reports->hasPages())
            <div class="border-t border-slate-100 px-6 py-4">{{ $reports->links() }}</div>
        @endif
    </div>
@endsection