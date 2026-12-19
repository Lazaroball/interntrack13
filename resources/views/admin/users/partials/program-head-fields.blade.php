{{-- resources/views/admin/users/partials/program-head-fields.blade.php
     Used by admin/users/create and edit. Must sit inside the form's x-data (needs `role`).
     Vars: $catalog (ProgramHead::catalog()), $selected (array), $title (string|null),
           $blockData (blocks and course codes per program) --}}
@php
    $selected  = collect($selected ?? [])->map(fn ($p) => strtoupper($p))->all();
    $blockData = $blockData ?? [];
    $canSetBlocks = $canSetBlocks ?? false;
    $stages    = \App\Models\ProgramBlock::stages();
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
                            @php
                                $program     = $p['value'];
                                $blocks      = $blockData[$program] ?? [];
                                $blocksValue = old('blocks.' . $program, collect($blocks)->pluck('name')->implode(', '));
                            @endphp
                            <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-white"
                                 x-data="{ on: {{ in_array($program, $selected, true) ? 'true' : 'false' }} }">
                                <label class="flex items-center gap-2.5 px-3 py-2 text-sm text-slate-700 hover:text-blue-700 cursor-pointer">
                                    <input type="checkbox" name="programs[]" value="{{ $program }}"
                                           x-model="on"
                                           :disabled="role !== 'program_head' && role !== 'supervising_teacher'"
                                           class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-300">
                                    {{ $p['label'] }}
                                </label>

                                {{-- Program Head: how many blocks this program has (new account only) --}}
                                <div x-show="on && role === 'program_head'" style="display: none;" class="border-t border-slate-100 px-3 py-3">
                                    @if ($canSetBlocks)
                                        <label class="block text-xs font-semibold text-slate-600 mb-1">Number of blocks of {{ $p['label'] }}</label>
                                        <input type="number" min="0" max="{{ \App\Models\ProgramBlock::MAX_BLOCKS }}" step="1"
                                               name="block_counts[{{ $program }}]"
                                               value="{{ old('block_counts.' . $program, count($blocks) ?: '') }}"
                                               :disabled="!on || role !== 'program_head'"
                                               placeholder="e.g. 3"
                                               class="{{ $field }} sm:w-40">
                                        <p class="mt-1 text-[11px] text-slate-400">The blocks are named Block 1, Block 2 and so on. Leave empty to keep the blocks this program already has.</p>
                                    @else
                                        <p class="text-xs text-slate-500">
                                            Blocks: <span class="font-semibold text-slate-700">{{ count($blocks) ? count($blocks) : 'none yet' }}</span>.
                                            Change them on the <a href="{{ route('admin.blocks.index') }}" class="font-semibold text-blue-600 hover:underline">Blocks</a> page.
                                        </p>
                                    @endif
                                </div>

                                {{-- Supervising Teacher: a course code for each block and stage --}}
                                <div x-show="on && role === 'supervising_teacher'" style="display: none;" class="border-t border-slate-100 px-3 py-3">
                                    @if (count($blocks))
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-left text-xs">
                                                <thead>
                                                    <tr class="text-slate-500">
                                                        <th class="py-1 pr-3 font-semibold">Block</th>
                                                        @foreach ($stages as $label)
                                                            <th class="py-1 pr-3 font-semibold">{{ $label }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($blocks as $block)
                                                        <tr class="border-t border-slate-100">
                                                            <td class="py-2 pr-3 font-semibold text-slate-700 whitespace-nowrap">Block {{ $block['name'] }}</td>
                                                            @foreach ($stages as $key => $label)
                                                                <td class="py-2 pr-3">
                                                                    <input type="text" name="codes[{{ $block['id'] }}][{{ $key }}]"
                                                                           value="{{ old('codes.' . $block['id'] . '.' . $key, $block['codes'][$key] ?? '') }}"
                                                                           maxlength="20" placeholder="e.g. C211"
                                                                           :disabled="!on || role !== 'supervising_teacher'"
                                                                           aria-label="{{ $label }} course code, Block {{ $block['name'] }}"
                                                                           class="{{ $field }} uppercase placeholder:normal-case">
                                                                </td>
                                                            @endforeach
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                        <p class="mt-1 text-[11px] text-slate-400">Leave a box empty if that block has no code for that stage yet.</p>
                                    @else
                                        <p class="text-xs text-amber-600 font-semibold">
                                            {{ $p['label'] }} has no blocks yet. Add them first on the Blocks page, then come back to assign the course codes.
                                        </p>
                                    @endif
                                </div>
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
        @error('blocks')
            <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
        @enderror
        @error('codes')
            <p class="mt-1 text-xs font-medium text-red-500">{{ $message }}</p>
        @enderror
    </div>
</div>