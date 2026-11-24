@php $def = $definition ?? null; @endphp

<div x-show="phase === 'terminal'" x-cloak class="space-y-3 rounded-xl border border-slate-100 bg-slate-50/60 p-4">
    <p class="text-sm font-bold text-slate-800">Terminal dates</p>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Opens on</label>
            <input type="date" name="start_date" :required="phase === 'terminal'"
                   value="{{ old('start_date', $def?->start_date?->format('Y-m-d')) }}"
                   class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none @error('start_date') border-red-300 @enderror">
            @error('start_date')<p class="text-xs text-red-600 font-semibold mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-semibold text-slate-500 mb-1">Deadline</label>
            <input type="date" name="end_date" :required="phase === 'terminal'"
                   value="{{ old('end_date', $def?->end_date?->format('Y-m-d')) }}"
                   class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none @error('end_date') border-red-300 @enderror">
            @error('end_date')<p class="text-xs text-red-600 font-semibold mt-1">{{ $message }}</p>@enderror
        </div>
    </div>

    <p class="text-[11px] text-slate-400">
        Students submit once, between these dates, after they are deployed. After the deadline you can reopen it from the Requirement Definitions page.
    </p>
</div>