{{-- resources/views/admin/programs/index.blade.php --}}
<x-admin-layout title="Programs">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Programs</h1>
        <p class="text-sm text-slate-400 mt-0.5">Add a program here. It then shows when you create or edit a Program Head or Supervising Teacher.</p>
    </x-slot>

    @php
        $field = 'w-full rounded-xl border-slate-200 text-sm focus:border-blue-500 focus:ring-blue-500';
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

            {{-- Add a program --}}
            <form method="POST" action="{{ route('admin.programs.store') }}"
                  class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                @csrf
                <h2 class="text-base font-extrabold text-slate-800">Add a program</h2>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mt-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Code <span class="text-blue-500">*</span></label>
                        <input type="text" name="code" value="{{ old('code') }}" maxlength="100" required placeholder="e.g. BSED MAPEH" class="{{ $field }} uppercase">
                        <p class="text-[11px] text-slate-400 mt-1">Must match the "Course" column of the student list. It cannot be changed later.</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Name <span class="text-blue-500">*</span></label>
                        <input type="text" name="name" value="{{ old('name') }}" maxlength="100" required placeholder="e.g. BSEd MAPEH" class="{{ $field }}">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Group heading</label>
                        <input type="text" name="group_label" value="{{ old('group_label') }}" maxlength="100" list="group-options" placeholder="e.g. Human Kinetics" class="{{ $field }}">
                        <datalist id="group-options">
                            @foreach ($groups as $g)<option value="{{ $g }}"></option>@endforeach
                        </datalist>
                        <p class="text-[11px] text-slate-400 mt-1">Type a new one or pick an existing heading.</p>
                    </div>
                    <div class="flex items-end">
                        <button class="w-full rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">Add program</button>
                    </div>
                </div>
            </form>

            {{-- The list --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 bg-slate-50">
                    <h2 class="text-sm font-bold text-slate-800">All programs ({{ $programs->count() }})</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Switching a program off hides it from new accounts. Students and accounts that already use it stay as they are.</p>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($programs as $p)
                        @php $u = $usage[$p->id]; $used = array_sum($u) > 0; @endphp
                        <div class="px-6 py-4">
                            <form method="POST" action="{{ route('admin.programs.update', $p) }}"
                                  class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                                @csrf @method('PUT')
                                <div class="md:col-span-2">
                                    <p class="text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-1">Code</p>
                                    <p class="text-sm font-mono font-bold text-blue-700">{{ $p->code }}</p>
                                </div>
                                <div class="md:col-span-3">
                                    <label class="block text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-1">Name</label>
                                    <input type="text" name="name" value="{{ $p->name }}" maxlength="100" required class="{{ $field }}">
                                </div>
                                <div class="md:col-span-3">
                                    <label class="block text-[11px] font-bold uppercase tracking-widest text-slate-400 mb-1">Group heading</label>
                                    <input type="text" name="group_label" value="{{ $p->group_label }}" maxlength="100" list="group-options" class="{{ $field }}">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="inline-flex items-center gap-2 text-sm font-semibold text-slate-700">
                                        <input type="checkbox" name="is_active" value="1" @checked($p->is_active) class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                        Active
                                    </label>
                                    <p class="text-[11px] text-slate-400 mt-1">
                                        @if ($used)
                                            {{ collect($u)->filter()->map(fn ($n, $k) => $n . ' ' . $k)->implode(', ') }}
                                        @else
                                            Not used yet
                                        @endif
                                    </p>
                                </div>
                                <div class="md:col-span-2 flex gap-2 justify-end">
                                    <button class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700">Save</button>
                                </div>
                            </form>

                            @unless ($used)
                                <form method="POST" action="{{ route('admin.programs.destroy', $p) }}" class="mt-2 text-right"
                                      onsubmit="return confirm('Delete the program {{ $p->code }}? This cannot be undone.')">
                                    @csrf @method('DELETE')
                                    <button class="text-xs font-semibold text-red-500 hover:text-red-700">Delete</button>
                                </form>
                            @endunless
                        </div>
                    @empty
                        <p class="px-6 py-8 text-sm text-slate-400">No programs yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
