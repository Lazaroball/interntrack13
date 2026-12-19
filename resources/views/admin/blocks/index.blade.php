{{-- resources/views/admin/blocks/index.blade.php --}}
<x-admin-layout title="Blocks">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Blocks</h1>
        <p class="text-sm text-slate-400 mt-0.5">Set how many blocks each program has. The blocks are named Block 1, Block 2 and so on.</p>
    </x-slot>

    @php
        $field = 'w-24 rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500';
    @endphp

    <div class="py-8">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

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

            @foreach ($groups as $group)
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-100 bg-slate-50">
                        <h2 class="text-sm font-bold text-slate-800">{{ $group['label'] }}</h2>
                    </div>

                    <div class="divide-y divide-slate-100">
                        @foreach ($group['programs'] as $p)
                            <form method="POST" action="{{ route('admin.blocks.update') }}"
                                  class="px-6 py-4 flex flex-wrap items-center gap-4">
                                @csrf @method('PUT')
                                <input type="hidden" name="program" value="{{ $p['value'] }}">

                                <div class="flex-1 min-w-[12rem]">
                                    <p class="text-sm font-semibold text-slate-800">{{ $p['label'] }}</p>
                                    <p class="text-xs text-slate-400 mt-0.5">
                                        @if (count($p['names']))
                                            @foreach ($p['names'] as $n)
                                                Block {{ $n }} ({{ $p['students'][$n] ?? 0 }})@unless ($loop->last), @endunless
                                            @endforeach
                                            <span class="text-slate-300">· number of students in brackets</span>
                                        @else
                                            No blocks yet
                                        @endif
                                    </p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <label class="text-xs font-semibold text-slate-500" for="count-{{ $loop->parent->index }}-{{ $loop->index }}">Number of blocks</label>
                                    <input type="number" min="0" max="{{ \App\Models\ProgramBlock::MAX_BLOCKS }}" step="1" required
                                           id="count-{{ $loop->parent->index }}-{{ $loop->index }}"
                                           name="count" value="{{ count($p['names']) }}" class="{{ $field }}">
                                    <button class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700">Save</button>
                                </div>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endforeach

            <p class="text-xs text-slate-400">A block that still has students cannot be removed. Course codes are set on the Supervising Teacher account.</p>
        </div>
    </div>
</x-admin-layout>
