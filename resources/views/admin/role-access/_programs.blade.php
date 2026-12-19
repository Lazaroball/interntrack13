{{-- Program checklist. Vars: $name (input name), $catalog (ProgramHead::catalog()) --}}
<div class="space-y-2">
    @foreach ($catalog as $group)
        <div>
            <p class="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-1">{{ $group['label'] }}</p>
            <div class="flex flex-wrap gap-x-5 gap-y-1">
                @foreach ($group['programs'] as $p)
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="{{ $name }}" value="{{ $p['value'] }}"
                               class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-300">
                        {{ $p['label'] }}
                    </label>
                @endforeach
            </div>
        </div>
    @endforeach
    <p class="text-[11px] text-slate-400">A program can belong to only one holder of this role.</p>
</div>
