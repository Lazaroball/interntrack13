@php
    $dpSelected = collect($selected ?? \App\Models\RequirementSchedule::DEFAULT_DAYS);
@endphp

<div>
    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Days</label>

    <div class="flex flex-wrap gap-2">
        @foreach (\App\Models\RequirementSchedule::DAYS as $dayKey)
            <label class="cursor-pointer select-none" title="{{ ucfirst($dayKey) }}">
                <input type="checkbox"
                       name="days[]"
                       value="{{ $dayKey }}"
                       @checked($dpSelected->contains($dayKey))
                       class="peer sr-only">
                <span class="inline-flex items-center justify-center px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-500
                             peer-checked:bg-blue-600 peer-checked:border-blue-600 peer-checked:text-white
                             peer-focus-visible:ring-4 peer-focus-visible:ring-blue-100 transition">
                    {{ ucfirst(substr($dayKey, 0, 3)) }}
                </span>
            </label>
        @endforeach
    </div>

    <p class="mt-1.5 text-xs text-slate-400">Pick one or many days. The student sees this requirement on each picked day.</p>
</div>