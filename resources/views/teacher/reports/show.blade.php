@extends('teacher.layout')

@section('title', $report->subject)

@section('content')
@php
    $badge = match ($report->status) {
        'resolved'     => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'acknowledged' => 'bg-blue-50 text-blue-700 ring-blue-200',
        default        => 'bg-amber-50 text-amber-700 ring-amber-200',
    };
@endphp

<div class="max-w-3xl mx-auto space-y-6">
    <a href="{{ route('teacher.reports.index') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-800">&larr; All reports</a>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">{{ $report->category_label }}</p>
                <h1 class="text-xl font-extrabold text-slate-800 leading-tight">{{ $report->subject }}</h1>
                <p class="text-xs text-slate-400 mt-1">
                    Sent {{ $report->created_at->format('M j, Y g:i A') }}
                    @if ($report->updated_at->gt($report->created_at->copy()->addMinute())) · edited {{ $report->updated_at->diffForHumans() }} @endif
                    @if ($report->student) · About {{ $report->student->full_name }} @endif
                </p>
            </div>
            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1 {{ $badge }}">{{ $report->status_label }}</span>
        </div>

        <p class="text-sm text-slate-700 whitespace-pre-line">{{ $report->note }}</p>

        @if ($report->has_attachment)
            <div>
                @if ($report->attachment_type === 'video')
                    <video controls preload="metadata" class="w-full max-h-96 rounded-xl bg-slate-900"
                           src="{{ route('teacher.reports.attachment', $report) }}"></video>
                @else
                    <img src="{{ route('teacher.reports.attachment', $report) }}" alt="Attachment"
                         class="max-h-96 rounded-xl border border-slate-100">
                @endif
            </div>
        @endif

        @if ($report->coordinator_note)
            <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-3 text-sm text-slate-700">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Coordinator reply</p>
                {{ $report->coordinator_note }}
            </div>
        @endif

        <div class="pt-2 border-t border-slate-100">
            @if ($report->can_teacher_change)
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('teacher.reports.edit', $report) }}"
                       class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Edit</a>
                    <form method="POST" action="{{ route('teacher.reports.destroy', $report) }}"
                          onsubmit="return confirm('Delete this report? This cannot be undone.');">
                        @csrf @method('DELETE')
                        <button class="px-4 py-2 rounded-xl border-2 border-red-200 text-red-600 hover:bg-red-50 text-sm font-semibold">Delete</button>
                    </form>
                    <span class="text-xs text-slate-400">You can change it until the coordinator reviews it.</span>
                </div>
            @else
                <p class="text-sm text-slate-500">The coordinator reviewed this report, so it can no longer be edited or deleted.</p>
            @endif
        </div>
    </div>
</div>
@endsection