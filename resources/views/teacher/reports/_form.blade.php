@php
    $field = 'w-full px-3 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 outline-none';
    $current = old('category', $report?->category);
@endphp

<form method="POST" action="{{ $action }}" enctype="multipart/form-data"
      x-data="{ sending: false, category: @js($current ?? ''), tried: false }"
      @submit="tried = true; if (!category) { $event.preventDefault(); return; } sending = true"
      class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
    @csrf
    @if ($report) @method('PUT') @endif

    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">Category <span class="text-red-500">*</span></label>
        <select name="category" required x-model="category" class="{{ $field }}">
            <option value="" disabled hidden>Select a category</option>
            @foreach ($categories as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </select>
        <p x-show="tried && !category" x-cloak class="text-xs text-red-600 mt-1">Choose a category.</p>
    </div>

    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">Subject <span class="text-red-500">*</span></label>
        <input type="text" name="subject" required minlength="3" maxlength="150"
               value="{{ old('subject', $report?->subject) }}" class="{{ $field }}">
    </div>

    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">About a student <span class="font-normal">(optional)</span></label>
        <select name="student_id" class="{{ $field }}">
            <option value="">No specific student</option>
            @foreach ($students as $s)
                <option value="{{ $s->id }}" @selected((string) old('student_id', $report?->student_id) === (string) $s->id)>
                    {{ $s->last_name }}, {{ $s->first_name }} ({{ $s->student_number }})
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">Message <span class="text-red-500">*</span></label>
        <textarea name="note" required minlength="3" maxlength="500" rows="5" class="{{ $field }}">{{ old('note', $report?->note) }}</textarea>
        <p class="text-[11px] text-slate-400 mt-1">Up to 500 characters.</p>
    </div>

    <div>
        <label class="block text-xs font-semibold text-slate-500 mb-1">Photo or video <span class="font-normal">(optional, from your gallery, up to 20 MB)</span></label>

        @if ($report && $report->has_attachment)
            <div class="mb-2 rounded-xl border border-slate-100 bg-slate-50 px-4 py-3 text-sm text-slate-600 space-y-2">
                <p>
                    Current {{ $report->attachment_type === 'video' ? 'video' : 'photo' }}:
                    <a href="{{ route('teacher.reports.attachment', $report) }}" target="_blank" class="text-blue-600 font-semibold hover:underline">View</a>
                </p>
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                    <input type="checkbox" name="remove_attachment" value="1" class="rounded border-slate-300 text-red-600">
                    Remove it (choosing a new file below replaces it anyway)
                </label>
            </div>
        @endif

        <input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
               class="block w-full text-sm text-slate-600 file:mr-3 file:px-4 file:py-2 file:rounded-xl file:border-0 file:bg-slate-100 file:text-slate-700 file:text-sm file:font-semibold">
    </div>

    <div class="flex items-center gap-3 pt-2">
        <button type="submit" :disabled="sending" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-semibold">
            <span x-show="!sending">{{ $report ? 'Save changes' : 'Send report' }}</span>
            <span x-show="sending" x-cloak>{{ $report ? 'Saving...' : 'Sending...' }}</span>
        </button>
        <a href="{{ $report ? route('teacher.reports.show', $report) : route('teacher.reports.index') }}"
           class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
    </div>
</form>