{{-- resources/views/admin/users/partials/program-head-fields.blade.php
     Used by admin/users/create and edit. Must sit inside the form's x-data (needs `role`).
     Vars: $catalog (ProgramHead::catalog()), $selected (array), $title (string|null), --}}
@php
    $selected  = collect($selected ?? [])->map(fn ($p) => strtoupper($p))->all();
    $field     = 'w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
@endphp

<div class="sm:col-span-2 space-y-5" x-show="role === 'program_head' || role === 'supervising_teacher'" style="display: none;">

    {{-- Title (Program Head only) --}}
    <div x-show="role === 'program_head'">
        <label for="program_title" class="block text-sm font-semibold text-slate-700 mb-1.5">
            Title <span class="text-blue-500">*</span>
        </label>
        <input type="text" id="program_title" name="program_title"
               value="{{ $title }}" list="program-title-options" maxlength="100"
               :required="role === 'program_head'"
               :disabled="role !== 'program_head'"
               placeholder="e.g. Human Kinetics"
               class="w-full rounded-lg border px-4 py-2.5 text-sm text-slate-800
                      placeholder:text-slate-400 outline-none transition-all duration-150
                      focus:ring-2 focus:ring-blue-300 focus:border-blue-400 hover:border-blue-300
                      {{ $errors->has('program_title') ? 'border-red-400 bg-red-50' : 'border-slate-200 bg-white' }}">
        <datalist id="program-title-options">
            @foreach ($catalog as $group)
                <option value="{{ $group['label'] }}"></option>
            @endforeach
        </datalist>
        <p class="mt-1 text-xs text-slate-400">Type any title or pick a suggestion. It is only a label.</p>
        @error('program_title')
            <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
        @enderror
    </div>

    {{-- Programs --}}
    <div>
        <p class="block text-sm font-semibold text-slate-700 mb-2">
            Programs <span class="text-blue-500">*</span>
        </p>

        <div class="space-y-4">
            @foreach ($catalog as $group)
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-2">{{ $group['label'] }}</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($group['programs'] as $p)
                            @php $program = $p['value']; @endphp
                            <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-white"
                                 x-data="{ on: {{ in_array($program, $selected, true) ? 'true' : 'false' }} }">
                                <label class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:text-blue-700 cursor-pointer">
                                    <input type="checkbox" name="programs[]" value="{{ $program }}"
                                           x-model="on"
                                           :disabled="role !== 'program_head' && role !== 'supervising_teacher'"
                                           class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-300">
                                    {{ $p['label'] }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <p class="mt-2 text-xs text-slate-400" x-show="role === 'program_head'">
            Tick one or many. A program can belong to only one Program Head. The Program Head only sees students of the ticked programs.
        </p>
        <p class="mt-2 text-xs text-slate-400" x-show="role === 'supervising_teacher'">
            Each program has exactly one Supervising Teacher. They grade the Field Study activities and confirm the Cooperating Teacher form
            of students in the ticked programs, and can view their Internship students.
        </p>
        @error('programs')
            <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
        @enderror
        @error('programs.*')
            <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
        @enderror
        <p class="mt-2 text-xs text-slate-400">Blocks and course codes are set by the Program Head on the Blocks &amp; Codes page.</p>
    </div>
</div>