{{-- resources/views/admin/student-blocks/index.blade.php --}}
<x-admin-layout title="Student Blocks">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Super Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Student Blocks</h1>
        <p class="text-sm text-slate-400 mt-0.5">Change a student's block. After the student is accepted, a reason is required.</p>
    </x-slot>

    <div class="py-8">
        <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">

            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">{{ $errors->first() }}</div>
            @endif

            <form method="GET" class="flex flex-wrap items-center gap-3">
                <input name="search" value="{{ $search }}" placeholder="Search student number or name"
                       class="w-full max-w-xs rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-300">

                <select name="program" aria-label="Program" onchange="this.form.elements.block.value=''; this.form.submit()"
                        class="rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-300">
                    <option value="">All programs</option>
                    @foreach ($programs as $p)<option value="{{ $p }}" @selected($program === $p)>{{ $p }}</option>@endforeach
                </select>

                <select name="block" aria-label="Block" onchange="this.form.submit()"
                        class="rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm outline-none focus:ring-2 focus:ring-blue-300">
                    <option value="">All blocks</option>
                    @foreach ($blockFilter as $b)<option value="{{ $b }}" @selected(strtoupper($block) === $b)>Block {{ $b }}</option>@endforeach
                    <option value="__none" @selected($block === '__none')>No block yet</option>
                </select>

                <button class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Search</button>
                @if ($search !== '' || $program !== '' || $block !== '')
                    <a href="{{ route('admin.student-blocks.index') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-800">Clear</a>
                @endif
                <span class="text-xs text-slate-400">{{ $students->total() }} student{{ $students->total() === 1 ? '' : 's' }}</span>
            </form>

            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100 text-left text-[11px] font-bold uppercase tracking-widest text-slate-400">
                            <th class="px-5 py-3">Student</th>
                            <th class="px-4 py-3">Program</th>
                            <th class="px-4 py-3">Block</th>
                            <th class="px-4 py-3">Change block</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @forelse ($students as $s)
                            @php $blocks = $choices[$s->program] ?? []; @endphp
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-slate-800">{{ $s->last_name }}, {{ $s->first_name }}</p>
                                    <p class="text-xs font-mono text-slate-500">{{ $s->student_number }}</p>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $s->program }}</td>
                                <td class="px-4 py-3">
                                    {{ $s->block ? 'Block ' . $s->block : '—' }}
                                    @if ($s->block_locked)
                                        <span class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-bold text-amber-600">Accepted</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if (empty($blocks))
                                        <span class="text-xs text-slate-400">No blocks for {{ $s->program }}</span>
                                    @else
                                        <form method="POST" action="{{ route('admin.student-blocks.update', $s) }}" class="flex flex-wrap items-center gap-2">
                                            @csrf @method('PUT')
                                            <select name="block" required class="rounded-lg border border-slate-200 px-2 py-1.5 text-sm">
                                                <option value="">Block</option>
                                                @foreach ($blocks as $b)<option value="{{ $b }}" @selected($s->block === $b)>{{ $b }}</option>@endforeach
                                            </select>
                                            <input name="reason" maxlength="255" placeholder="{{ $s->block_locked ? 'Reason (required)' : 'Reason (optional)' }}"
                                                   @required($s->block_locked)
                                                   class="w-56 rounded-lg border border-slate-200 px-2 py-1.5 text-sm">
                                            <button class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">Move</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-10 text-center text-sm text-slate-400">No students found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $students->links() }}
        </div>
    </div>
</x-admin-layout>
