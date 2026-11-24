{{-- resources/views/student/head/reports/form.blade.php --}}
@extends('student.head.reports.layout')

@php
    $editing = $report !== null;
    $field   = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none';
@endphp

@section('title', $editing ? 'Edit report' : 'New report')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Student Head</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $editing ? 'Edit report' : 'New report' }}</h1>
        <p class="text-sm text-slate-400 mt-1">
            Goes to the coordinator. You can change or delete it until the coordinator reviews it.
            Sent as {{ $assignment->program }} · Block {{ $assignment->block }}.
        </p>
    </div>

    <form method="POST"
          action="{{ $editing ? route('student.head.reports.update', $report) : route('student.head.reports.store') }}"
          enctype="multipart/form-data"
          class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Category</label>
            <select name="category" required class="{{ $field }}">
                <option value="">Choose a category</option>
                @foreach ($categories as $key => $label)
                    <option value="{{ $key }}" @selected(old('category', $report->category ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Subject</label>
            <input type="text" name="subject" required minlength="3" maxlength="{{ \App\Models\HeadUnavailabilityReport::SUBJECT_MAX }}"
                   value="{{ old('subject', $report->subject ?? '') }}" class="{{ $field }}">
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Message</label>
            <textarea name="note" required minlength="3" maxlength="{{ \App\Models\HeadUnavailabilityReport::TEACHER_NOTE_MAX }}" rows="5"
                      class="{{ $field }}">{{ old('note', $report->note ?? '') }}</textarea>
            <p class="text-[11px] text-slate-400 mt-1">Up to {{ \App\Models\HeadUnavailabilityReport::TEACHER_NOTE_MAX }} characters.</p>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">About a student (optional)</label>
            <select name="student_id" class="{{ $field }}">
                <option value="">No specific student</option>
                @foreach ($students as $s)
                    <option value="{{ $s->id }}" @selected((string) old('student_id', $report->student_id ?? '') === (string) $s->id)>
                        {{ $s->last_name }}, {{ $s->first_name }} ({{ $s->student_number }})
                    </option>
                @endforeach
            </select>
            <p class="text-[11px] text-slate-400 mt-1">Only students in your school, program and block.</p>
        </div>

        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Photo or short video (optional, up to 20 MB)</label>
            <input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
                   class="block w-full text-sm text-slate-600">

            @if ($editing && $report->has_attachment)
                <label class="mt-2 flex items-center gap-2 text-xs font-semibold text-slate-600">
                    <input type="checkbox" name="remove_attachment" value="1" class="rounded border-slate-300 text-blue-600">
                    Remove the current {{ $report->attachment_type === 'video' ? 'video' : 'photo' }}
                </label>
                <p class="text-[11px] text-slate-400 mt-1">Choosing a new file replaces the current one.</p>
            @endif
        </div>

        <div class="flex gap-2 pt-2">
            <button class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">
                {{ $editing ? 'Save changes' : 'Send report' }}
            </button>
            <a href="{{ $editing ? route('student.head.reports.show', $report) : route('student.head.reports.index') }}"
               class="px-4 py-2 rounded-xl text-slate-500 text-sm font-semibold">Cancel</a>
        </div>
    </form>
@endsection