{{-- Program + Block dropdowns. $choices = [program => [block names]]. $programField = form field name for the program. --}}
@php
    $programField = $programField ?? 'program';
    $selProgram   = old($programField, count($choices) === 1 ? array_key_first($choices) : '');
    $selBlock     = old('block', '');
    $selectCls    = 'w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
@endphp

@if (empty($choices))
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-700">
        No blocks have been added for your program yet. Ask the admin to add blocks first, then come back to upload.
    </div>
@else
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3"
         x-data="{ choices: @js($choices), program: @js((string) $selProgram), block: @js((string) $selBlock) }"
         x-init="if (!(choices[program] || []).includes(block)) block = ''">
        <div>
            <label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1">Program</label>
            <select name="{{ $programField }}" required x-model="program" @change="block = ''" class="{{ $selectCls }}">
                <option value="">Choose a program</option>
                @foreach (array_keys($choices) as $p)
                    <option value="{{ $p }}">{{ $p }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1">Block</label>
            <select name="block" required x-model="block" :disabled="!program" class="{{ $selectCls }}">
                <option value="">Choose a block</option>
                <template x-for="b in (choices[program] || [])" :key="b">
                    <option :value="b" x-text="'Block ' + b" :selected="b === block"></option>
                </template>
            </select>
        </div>
    </div>
    @error('block')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
    @error($programField)<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
@endif
