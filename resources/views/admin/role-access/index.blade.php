{{-- resources/views/admin/role-access/index.blade.php --}}
<x-admin-layout title="Role Access">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Role Access</h1>
        <p class="text-sm text-slate-400 mt-0.5">Let one account use more than one staff role. The account switches between them from its profile menu, and can only switch to the roles you tick here.</p>
    </x-slot>

    @php
        $field = 'w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:ring-2 focus:ring-blue-300 focus:border-blue-400';
    @endphp

    <div class="py-8">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600 space-y-1">
                    @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
                </div>
            @endif

            <form method="GET" class="flex gap-3">
                <input name="search" value="{{ $search }}" placeholder="Search name or email"
                       class="w-full max-w-md rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-300">
                <button class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Search</button>
            </form>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 divide-y divide-slate-100">
                @forelse ($users as $u)
                    @php
                        $authorized = $u->authorizedRoles();
                        $needsPh    = ! $u->programHead;
                        $needsSt    = ! $u->supervisingTeacher;
                    @endphp

                    <div class="px-6 py-4" x-data="{ open: false, roles: @js($authorized) }">
                        <div class="flex flex-wrap items-center gap-3 justify-between">
                            <div>
                                <p class="text-sm font-semibold text-slate-800">{{ $u->name }}</p>
                                <p class="text-xs text-slate-400">{{ $u->email }}</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach ($authorized as $r)
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold
                                                 {{ $r === $u->role ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $roles[$r] ?? $r }}@if ($r === $u->role) · in use @endif
                                    </span>
                                @endforeach
                            </div>

                            <button type="button" @click="open = !open"
                                    class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                                    x-text="open ? 'Close' : 'Edit access'"></button>
                        </div>

                        <form method="POST" action="{{ route('admin.role-access.update', $u) }}" x-show="open" x-cloak style="display:none"
                              class="mt-4 rounded-xl border border-slate-100 bg-slate-50 p-4 space-y-4">
                            @csrf @method('PUT')

                            <div>
                                <p class="text-xs font-bold uppercase tracking-widest text-slate-400 mb-2">This account can use</p>
                                <div class="flex flex-wrap gap-x-5 gap-y-2">
                                    @foreach ($roles as $key => $label)
                                        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                            <input type="checkbox" name="roles[]" value="{{ $key }}" x-model="roles"
                                                   class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-300">
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                                <p class="mt-2 text-[11px] text-slate-400">The account keeps working with the role in use. Taking that role away moves it to another ticked role.</p>
                            </div>

                            {{-- Program Head needs a title and programs the first time --}}
                            @if ($needsPh && ! in_array('program_head', $authorized, true))
                                <div x-show="roles.includes('program_head')" x-cloak style="display:none" class="space-y-2">
                                    <p class="text-sm font-semibold text-slate-700">Program Head setup</p>
                                    <input type="text" name="ph_title" maxlength="100" placeholder="Title, e.g. Human Kinetics" class="{{ $field }} max-w-sm">
                                    @include('admin.role-access._programs', ['name' => 'ph_programs[]', 'catalog' => $catalog])
                                </div>
                            @endif

                            @if ($needsSt && ! in_array('supervising_teacher', $authorized, true))
                                <div x-show="roles.includes('supervising_teacher')" x-cloak style="display:none" class="space-y-2">
                                    <p class="text-sm font-semibold text-slate-700">Supervising Teacher setup</p>
                                    @include('admin.role-access._programs', ['name' => 'st_programs[]', 'catalog' => $catalog])
                                </div>
                            @endif

                            <button class="rounded-xl bg-blue-600 px-5 py-2 text-sm font-bold text-white hover:bg-blue-700">Save access</button>
                        </form>
                    </div>
                @empty
                    <p class="px-6 py-10 text-center text-sm text-slate-400">No staff accounts found.</p>
                @endforelse
            </div>

            {{ $users->links() }}

            <p class="text-xs text-slate-400">Students and Cooperating Teachers cannot be combined with other roles.</p>
        </div>
    </div>
</x-admin-layout>
