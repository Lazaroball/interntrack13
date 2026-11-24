@foreach ([
    'success' => 'bg-emerald-50 border-emerald-200 text-emerald-700',
    'info'    => 'bg-blue-50 border-blue-200 text-blue-700',
    'error'   => 'bg-rose-50 border-rose-200 text-rose-600',
] as $key => $classes)
    @if (session($key))
        <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl border text-sm font-medium {{ $classes }}">
            {{ session($key) }}
        </div>
    @endif
@endforeach