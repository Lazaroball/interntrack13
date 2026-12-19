{{-- resources/views/partials/role-switcher.blade.php
     Inside a profile dropdown. Shows only when the Admin gave the account more than one staff role. --}}
@php $switchUser = auth()->user(); @endphp

@if ($switchUser && $switchUser->hasMultipleRoles())
    <p class="px-4 pt-1.5 pb-1 text-[10px] font-bold uppercase tracking-widest text-slate-400">Switch role</p>

    @foreach ($switchUser->authorizedRoles() as $switchRole)
        <form method="POST" action="{{ route('role.switch') }}">
            @csrf
            <input type="hidden" name="role" value="{{ $switchRole }}">
            <button type="submit"
                    @if ($switchRole === $switchUser->role) disabled aria-current="true" @endif
                    class="w-full flex items-center justify-between gap-2 px-4 py-2 text-sm text-left transition-colors
                           {{ $switchRole === $switchUser->role ? 'bg-blue-50 text-blue-700 font-semibold cursor-default' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                {{ \App\Models\User::roleLabel($switchRole) }}
                @if ($switchRole === $switchUser->role)<span class="text-[10px] font-bold uppercase text-blue-500">Current</span>@endif
            </button>
        </form>
    @endforeach
    <div class="my-1 border-t border-slate-100"></div>
@endif
