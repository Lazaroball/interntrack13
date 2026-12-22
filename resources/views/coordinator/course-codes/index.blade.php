{{-- resources/views/coordinator/course-codes/index.blade.php --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Course Codes – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak]{display:none!important}</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Course Codes</h1>
        <p class="text-sm text-slate-400 mt-0.5 max-w-3xl">Every block's course code for each stage, and whose it is. The Program Head sets the codes; the Supervising Teacher of the program handles the students of that code.</p>
    </div>

    @forelse ($programs as $p)
        <section class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 bg-slate-50 flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
                <h2 class="text-sm font-bold text-slate-800">{{ $p['program'] }}</h2>
                <p class="text-xs text-slate-500">
                    Supervising Teacher: <span class="font-semibold text-slate-700">{{ $p['teacher'] ?: 'not assigned' }}</span>
                    <span class="mx-2 text-slate-300">·</span>
                    Program Head: <span class="font-semibold text-slate-700">{{ $p['head'] ?: 'not assigned' }}</span>
                </p>
            </div>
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
                                <td class="px-6 py-3 font-semibold text-slate-700">Block {{ $b['name'] }}</td>
                                @foreach ($stages as $key => $label)
                                    <td class="px-3 py-3">
                                        @if (! empty($b['codes'][$key]))
                                            <span class="text-xs font-mono font-bold text-blue-700 bg-blue-50 px-1.5 py-0.5 rounded-md">{{ $b['codes'][$key] }}</span>
                                        @else
                                            <span class="text-slate-300">–</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <p class="text-sm text-slate-400">No blocks have been created yet.</p>
    @endforelse
</main>
</body>
</html>
