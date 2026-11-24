{{-- resources/views/coordinator/student-heads/list.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>List of Student Heads – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">List of Student Heads</h1>
            <p class="text-sm text-slate-400 mt-0.5">
                {{ $total }} current Student Head{{ $total === 1 ? '' : 's' }}, grouped by program, with their block and partner school.
            </p>
        </div>

        <a href="{{ route('coordinator.student-heads.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border-2 border-slate-200 text-slate-600 hover:bg-white text-xs font-semibold">
            &larr; Back to Student Heads
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @forelse ($headList as $program => $heads)
            <div x-data="{ open: true }" class="border-b border-slate-100 last:border-b-0">
                <button type="button" @click="open = !open"
                        class="w-full flex items-center justify-between gap-3 px-6 py-3 bg-slate-50 hover:bg-slate-100/70 text-left">
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-bold text-slate-800">{{ $program }}</h3>
                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 ring-1 ring-slate-200">
                            {{ $heads->count() }} head{{ $heads->count() === 1 ? '' : 's' }}
                        </span>
                    </div>
                    <svg class="w-4 h-4 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''"
                         xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>

                <div x-show="open" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-slate-400 text-xs uppercase tracking-wide border-b border-slate-100">
                                <th class="py-3 px-6 font-semibold">Block</th>
                                <th class="py-3 px-4 font-semibold">Student Head</th>
                                <th class="py-3 px-4 font-semibold">Partner School</th>
                                <th class="py-3 px-6 font-semibold">Type</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @foreach ($heads as $h)
                                <tr>
                                    <td class="py-3 px-6 font-semibold text-slate-700 whitespace-nowrap">Block {{ $h['block'] }}</td>
                                    <td class="py-3 px-4">
                                        <span class="font-medium text-slate-700">{{ $h['student'] }}</span>
                                        @if ($h['student_number'])
                                            <span class="block text-[11px] text-slate-400">{{ $h['student_number'] }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4 text-slate-600">{{ $h['school'] }}</td>
                                    <td class="py-3 px-6">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold ring-1
                                            {{ $h['temporary'] ? 'bg-violet-50 text-violet-700 ring-violet-200' : 'bg-emerald-50 text-emerald-700 ring-emerald-200' }}">
                                            {{ $h['temporary'] ? 'Temporary until ' . $h['ends_at'] : 'Permanent' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <p class="p-10 text-center text-sm text-slate-400 italic">No Student Heads assigned yet.</p>
        @endforelse
    </div>

</main>

</body>
</html>