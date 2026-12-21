{{-- resources/views/program-head/blocks/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Blocks &amp; Course Codes – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php $field = 'rounded-lg border border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500'; @endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('program-head.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Program Head</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Blocks &amp; Course Codes</h1>
        <p class="text-sm text-slate-400 mt-0.5 max-w-3xl">Set how many blocks each of your programs has (Block 1, Block 2 …) and the course code of every block for each stage. Students see their code on their profile.</p>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600 space-y-1">
            @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
        </div>
    @endif

    @forelse ($programs as $p)
        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-slate-800">{{ $p['program'] }}</h2>
                <form method="POST" action="{{ route('program-head.blocks.count', $p['program']) }}" class="flex items-center gap-2">
                    @csrf @method('PUT')
                    <label class="text-xs font-semibold text-slate-500">Number of blocks</label>
                    <input type="number" name="count" min="0" max="{{ \App\Models\ProgramBlock::MAX_BLOCKS }}" required
                           value="{{ count($p['blocks']) }}" class="w-20 {{ $field }}">
                    <button class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-blue-700">Save</button>
                </form>
            </div>

            @if (count($p['blocks']))
                <form method="POST" action="{{ route('program-head.blocks.codes', $p['program']) }}">
                    @csrf @method('PUT')
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-[11px] font-bold uppercase tracking-wide text-slate-400 border-b border-slate-100">
                                    <th class="px-6 py-3">Block</th>
                                    @foreach ($stages as $label)<th class="px-3 py-3">{{ $label }}</th>@endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($p['blocks'] as $b)
                                    <tr>
                                        <td class="px-6 py-3 font-semibold text-slate-700 whitespace-nowrap">
                                            Block {{ $b['name'] }}
                                            <span class="block text-[11px] font-normal text-slate-400">{{ $b['students'] }} student(s)</span>
                                        </td>
                                        @foreach ($stages as $key => $label)
                                            <td class="px-3 py-2">
                                                <input type="text" name="codes[{{ $b['id'] }}][{{ $key }}]" maxlength="20"
                                                       value="{{ old("codes.{$b['id']}.{$key}", $b['codes'][$key] ?? '') }}"
                                                       placeholder="e.g. C211" class="w-28 uppercase {{ $field }}">
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-6 py-4 border-t border-slate-100 flex items-center justify-between gap-3">
                        <p class="text-xs text-slate-400">Each code can be used once. Leave a box empty for no code. Students of a block are told when their current stage's code changes.</p>
                        <button class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700">Save course codes</button>
                    </div>
                </form>
            @else
                <p class="px-6 py-6 text-sm text-slate-400">No blocks yet. Enter the number of blocks above.</p>
            @endif
        </section>
    @empty
        <p class="text-sm text-slate-400">No program is assigned to you yet.</p>
    @endforelse
</main>
</body>
</html>
