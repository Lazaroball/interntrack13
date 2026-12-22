{{-- resources/views/components/admin-nav.blade.php --}}
@php
    $link = fn (string $label, string $route, string|array $patterns) => [
        'label'  => $label,
        'url'    => route($route),
        'active' => request()->routeIs(...(array) $patterns),
    ];

    $adminNav = [
        $link('Dashboard', 'admin.dashboard', 'admin.dashboard'),
        ['label' => 'Users', 'children' => [
            $link('Manage Users', 'admin.users.index', 'admin.users.*'),
            $link('Role Access', 'admin.role-access.index', 'admin.role-access.*'),
        ]],

        ['label' => 'Students', 'children' => [
            $link('Student Records', 'admin.student-records.index', 'admin.student-records.*'),
            $link('Student Blocks', 'admin.student-blocks.index', 'admin.student-blocks.*'),
        ]],

        ['label' => 'Reports', 'children' => [
            $link('Student Reports', 'admin.student-reports.index', 'admin.student-reports.*'),
            $link('InternTrack Reports', 'admin.intern-reports.index', 'admin.intern-reports.*'),
        ]],

        ['label' => 'Programs', 'children' => [
            $link('Program List', 'admin.programs.index', 'admin.programs.*'),
        ]],

        ['label' => 'Settings', 'children' => [
            $link('Stage Dates', 'admin.term.edit', 'admin.term.*'),
            $link('SMS', 'admin.sms.edit', 'admin.sms.*'),
        ]],
    ];

    // A dropdown is highlighted when any of its links is active
    $adminNav = array_map(function ($item) {
        if (isset($item['children'])) {
            $item['active'] = in_array(true, array_column($item['children'], 'active'), true);
        }

        return $item;
    }, $adminNav);

    $topBase = 'inline-flex items-center gap-1 h-9 px-3 rounded-lg text-sm whitespace-nowrap transition-colors duration-150';
    $topOn   = 'bg-blue-600 text-white font-semibold shadow-sm';
    $topOff  = 'font-medium text-slate-600 hover:text-slate-900 hover:bg-slate-100';
    $user = auth()->user();
@endphp

<style>[x-cloak] { display: none !important; }</style>

<header class="sticky top-0 z-50 bg-white border-b border-slate-100 shadow-sm shadow-blue-50"
        x-data="{ mobile: false }">
    <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">

            {{-- Brand --}}
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
               <img src="{{ asset('images/CTE.jpg') }}" alt="CTE logo"
     class="w-9 h-9 rounded-lg object-cover flex-shrink-0">
                <div class="leading-tight">
                    <span class="text-base font-extrabold text-slate-800 tracking-tight">InternTrack</span>
                    <span class="hidden sm:block text-[10px] font-semibold text-blue-500 tracking-widest uppercase -mt-0.5">
                        UCU · CTE
                    </span>
                </div>
            </a>

            {{-- Desktop links --}}
            <nav class="hidden lg:flex items-center gap-1" aria-label="Main navigation">
                @foreach ($adminNav as $item)
                    @if (isset($item['children']))
                        <div class="relative" x-data="{ open: false }"
                             @click.outside="open = false" @keydown.escape.window="open = false">
                            <button type="button" @click="open = !open" :aria-expanded="open"
                                    class="{{ $topBase }} {{ $item['active'] ? $topOn : $topOff }}">
                                {{ $item['label'] }}
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                     stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"
                                     class="w-3.5 h-3.5 transition-transform duration-150" :class="open ? 'rotate-180' : ''">
                                    <polyline points="6 9 12 15 18 9"/>
                                </svg>
                            </button>

                            <div x-show="open" x-cloak x-transition
                                 class="absolute left-0 mt-2 w-56 bg-white rounded-xl border border-slate-100
                                        shadow-lg shadow-slate-200/60 py-1.5 z-50">
                                @foreach ($item['children'] as $child)
                                    <a href="{{ $child['url'] }}" @if ($child['active']) aria-current="page" @endif
                                       class="block px-4 py-2 text-sm transition-colors
                                              {{ $child['active']
                                                    ? 'bg-blue-50 text-blue-700 font-semibold'
                                                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                                        {{ $child['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                           class="{{ $topBase }} {{ $item['active'] ? $topOn : $topOff }}">
                            {{ $item['label'] }}
                        </a>
                    @endif
                @endforeach
            </nav>

            {{-- Right side --}}
            <div class="flex items-center gap-3">

                <div class="hidden sm:flex flex-col items-end leading-tight">
                    <span class="text-[10px] font-semibold uppercase tracking-widest text-slate-400">Last Login</span>
                    <span class="text-xs font-medium text-slate-600">
                        {{ $user?->last_login_at
                            ? \Carbon\Carbon::parse($user->last_login_at)->format('M d, Y · g:i A')
                            : 'Never Logged In' }}
                    </span>
                </div>

                {{-- Profile dropdown --}}
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open" type="button"
                            class="flex items-center gap-2 pl-1 pr-2.5 py-1 rounded-xl border border-slate-200
                                   bg-white hover:bg-blue-50 hover:border-blue-200 transition-colors duration-150
                                   focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1"
                            aria-haspopup="true" :aria-expanded="open">
                        <div class="w-7 h-7 rounded-lg bg-blue-600 flex items-center justify-center
                                    text-white text-xs font-bold select-none flex-shrink-0">
                            {{ strtoupper(substr($user->first_name ?? 'A', 0, 1)) }}
                        </div>
                        <span class="hidden sm:block text-sm font-semibold text-slate-700">
                            {{ $user->first_name ?? 'Admin' }}
                        </span>
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                             stroke-linejoin="round" class="w-3.5 h-3.5 text-slate-400">
                            <polyline points="6 9 12 15 18 9"/>
                        </svg>
                    </button>

                    <div x-show="open" @click.outside="open = false" x-transition style="display:none"
                         class="absolute right-0 mt-2 w-48 bg-white rounded-xl border border-slate-100
                                shadow-lg shadow-slate-200/60 py-1 z-50" role="menu">
                                <a href="{{ route('profile.edit') }}" role="menuitem"
   class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-600
          hover:bg-blue-50 hover:text-blue-700 transition-colors duration-100">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="2" stroke-linecap="round"
         stroke-linejoin="round" class="w-4 h-4">
        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
        <circle cx="12" cy="7" r="4"/>
    </svg>
    Profile
</a>
<div class="my-1 border-t border-slate-100"></div>
@include('partials.role-switcher')
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" role="menuitem"
                                    class="w-full flex items-center gap-2.5 px-4 py-2.5 text-sm
                                           text-red-500 hover:bg-red-50 transition-colors duration-100">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                     stroke-linejoin="round" class="w-4 h-4">
                                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                                    <polyline points="16 17 21 12 16 7"/>
                                    <line x1="21" y1="12" x2="9" y2="12"/>
                                </svg>
                                Sign Out
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Mobile menu button --}}
                <button type="button" @click="mobile = !mobile" aria-label="Toggle menu"
                        class="lg:hidden w-9 h-9 rounded-xl border border-slate-200 bg-white flex items-center
                               justify-center text-slate-500 hover:bg-blue-50">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2" stroke-linecap="round"
                         stroke-linejoin="round" class="w-5 h-5">
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile links --}}
    <nav x-show="mobile" x-cloak x-transition style="display:none"
         class="lg:hidden border-t border-slate-100 bg-white px-4 py-3 space-y-1 max-h-[calc(100vh-4rem)] overflow-y-auto" aria-label="Mobile navigation">
        @foreach ($adminNav as $item)
            @if (isset($item['children']))
                <p class="px-3.5 pt-3 pb-1 text-[11px] font-bold uppercase tracking-widest text-slate-500">{{ $item['label'] }}</p>
            @endif

            @foreach ($item['children'] ?? [$item] as $child)
                <a href="{{ $child['url'] }}" @if ($child['active']) aria-current="page" @endif
                   class="block px-3.5 py-2 rounded-lg text-sm
                          {{ $child['active'] ? 'font-semibold text-white bg-blue-600' : 'font-medium text-slate-600 hover:bg-slate-100' }}">
                    {{ $child['label'] }}
                </a>
            @endforeach
        @endforeach
    </nav>
</header>