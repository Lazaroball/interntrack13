{{-- Program Head only: move the student to another block until the student is accepted. --}}
<div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
    <h2 class="text-xs font-bold uppercase tracking-widest text-blue-500 mb-3">Block</h2>

    @if (session('error'))<p class="mb-2 text-xs font-semibold text-red-600">{{ session('error') }}</p>@endif

    @if ($student->block_locked)
        <p class="text-xs font-semibold text-amber-600">Accepted, so the block is locked. Only the admin can change it.</p>
    @elseif (empty($studentBlocks))
        <p class="text-xs font-semibold text-amber-600">The admin has not added blocks for {{ $student->program }} yet.</p>
    @else
        <form method="POST" action="{{ route('program-head.students.block', $student) }}" class="flex items-center gap-2">
            @csrf @method('PUT')
            <select name="block" required class="rounded-lg border border-slate-200 px-3 py-2 text-sm">
                <option value="">Move to block</option>
                @foreach ($studentBlocks as $b)<option value="{{ $b }}" @selected($student->block === $b)>Block {{ $b }}</option>@endforeach
            </select>
            <button class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700">Change block</button>
        </form>
    @endif

    @if ($student->blockChanges->isNotEmpty())
        <ul class="mt-3 space-y-1 text-[11px] text-slate-400">
            @foreach ($student->blockChanges->take(5) as $ch)
                <li>{{ $ch->created_at->format('M d, Y g:i A') }}: {{ $ch->old_block ? 'Block ' . $ch->old_block : 'no block' }} &rarr; Block {{ $ch->new_block }}
                    by {{ $ch->user?->name ?? 'unknown' }}{{ $ch->by_admin ? ' (admin)' : '' }}{{ $ch->reason ? ' · ' . $ch->reason : '' }}</li>
            @endforeach
        </ul>
    @endif
</div>
