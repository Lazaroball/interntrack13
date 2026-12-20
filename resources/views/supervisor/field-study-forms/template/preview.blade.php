{{-- Read-only view of a Field Study evaluation form version. --}}
<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 space-y-4">
    <div class="text-center">
        <p class="font-extrabold text-slate-800">{{ $version->title }}</p>
        @if ($version->subtitle)<p class="font-bold text-slate-700">{{ $version->subtitle }}</p>@endif
    </div>
    @if ($version->direction)<p class="text-sm text-slate-600"><span class="font-semibold">Direction:</span> {{ $version->direction }}</p>@endif

    @foreach ($version->blocks() as $block)
        @if ($block['section'])
            <p class="text-sm font-bold text-slate-800 pt-1">{{ $block['section'] }} <span class="text-slate-400 font-semibold">({{ $block['points'] }} points)</span></p>
        @endif
        @foreach ($block['items'] as $c)
            <div class="rounded-xl border border-slate-200 px-4 py-3 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-slate-800">{{ $c->name }}</p>
                    @if ($c->description)<ul class="list-disc pl-5 mt-1 text-xs text-slate-500 space-y-0.5">@foreach ($c->bullets() as $b)<li>{{ $b }}</li>@endforeach</ul>@endif
                </div>
                <span class="shrink-0 text-sm font-bold text-slate-600">{{ $c->points }} pts</span>
            </div>
        @endforeach
    @endforeach

    <div class="flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 text-sm">
        <span class="font-bold text-slate-600">Total points</span>
        <span class="font-extrabold text-slate-800">{{ $version->totalPoints() }}</span>
    </div>
    <p class="text-xs text-slate-400">Signatures: {{ $version->teacher_signature_label }} · {{ $version->principal_heading }} {{ $version->principal_signature_label }}</p>
</div>
