{{-- resources/views/coordinator/partials/navbar.blade.php --}}
{{-- The ONLY coordinator navigation. Usage: @include('coordinator.partials.navbar') --}}

@php
    $navUser = auth()->user();

    // [label, route name, active route pattern(s)]
    $link = fn (string $label, string $route, string|array $patterns) => [
        'label'  => $label,
        'url'    => route($route),
        'active' => request()->routeIs(...(array) $patterns),
    ];

    $coordinatorNav = [
        $link('Dashboard', 'coordinator.dashboard', 'coordinator.dashboard'),

        ['label' => 'Students', 'children' => [
            [
                'label'  => 'Student List',
                'url'    => route('coordinator.students.index'),
                'active' => request()->routeIs('coordinator.students.*')
                    && ! request()->routeIs('coordinator.students.import*', 'coordinator.students.add*'),
            ],
            $link('Add Student', 'coordinator.students.add', 'coordinator.students.add*'),
            $link('Import Students', 'coordinator.students.import', 'coordinator.students.import*'),
            $link('Student Heads', 'coordinator.student-heads.index', 'coordinator.student-heads.*'),
        ]],

        ['label' => 'Requirements', 'children' => [
            $link('Review', 'coordinator.requirements.review.index', 'coordinator.requirements.review.*'),
            $link('Definitions', 'coordinator.requirements.definitions.index', 'coordinator.requirements.definitions.*'),
            $link('Field Study Forms', 'coordinator.field-study-forms.index', 'coordinator.field-study-forms.*'),
        ]],

        ['label' => 'Placement', 'children' => [
            $link('Partner Schools', 'coordinator.partner-schools.index', 'coordinator.partner-schools.*'),
            $link('Deployments', 'coordinator.deployments.index', 'coordinator.deployments.*'),
            $link('Course Codes', 'coordinator.course-codes.index', 'coordinator.course-codes.*'),
        ]],

        ['label' => 'Grading', 'children' => [
            $link('Activities', 'coordinator.activities.index', 'coordinator.activities.*'),
            $link('Grades Overview', 'coordinator.grades.index', 'coordinator.grades.index'),
            $link('Field Study Grades', 'coordinator.grades.field-study', 'coordinator.grades.field-study*'),
            $link('Internship Results', 'coordinator.grades.internship', 'coordinator.grades.internship*'),
            $link('Internship Passing', 'coordinator.internship-passing.index', 'coordinator.internship-passing.*'),
        ]],

        ['label' => 'Monitoring', 'children' => [
            $link('School Reports', 'coordinator.reports.index', ['coordinator.reports.*', 'coordinator.surprise-visits.*']),
            $link('Daily Time Records', 'coordinator.dtr.index', 'coordinator.dtr.*'),
            $link('Expired Attendance', 'coordinator.expired.index', 'coordinator.expired.*'),
        ]],

        ['label' => 'Reports', 'children' => [
            $link('InternTrack Reports', 'coordinator.intern-reports.index', 'coordinator.intern-reports.*'),
            $link('Student Reports', 'coordinator.student-reports.index', 'coordinator.student-reports.*'),
        ]],
    ];

    // A dropdown is highlighted when any of its links is active
    $coordinatorNav = array_map(function ($item) {
        if (isset($item['children'])) {
            $item['active'] = in_array(true, array_column($item['children'], 'active'), true);
        }

        return $item;
    }, $coordinatorNav);

    $topBase   = 'inline-flex items-center gap-1 h-9 px-3 rounded-lg text-sm whitespace-nowrap transition-colors duration-150';
    $topOn     = 'bg-blue-600 text-white font-semibold shadow-sm';
    $topOff    = 'font-medium text-slate-600 hover:text-slate-900 hover:bg-slate-100';
    $lastLogin = $navUser?->last_login_at
        ? \Carbon\Carbon::parse($navUser->last_login_at)->format('M d, Y · g:i A')
        : null;
@endphp

<style>[x-cloak] { display: none !important; }</style>

<header class="sticky top-0 z-50 bg-white border-b border-slate-100 shadow-sm shadow-blue-50"
        x-data="{ mobileOpen: false }">
    <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between gap-4 h-16">

            {{-- Brand --}}
            <a href="{{ route('coordinator.dashboard') }}" class="flex items-center gap-3 flex-shrink-0">
                <img src="{{ asset('images/CTE.jpg') }}" alt="CTE logo"
                     class="w-9 h-9 rounded-lg object-cover flex-shrink-0">
                <div class="leading-tight">
                    <span class="block text-base font-extrabold text-slate-800 tracking-tight">InternTrack</span>
                    <span class="hidden sm:block text-[10px] font-semibold text-blue-500 tracking-widest uppercase">UCU · CTE</span>
                </div>
            </a>

            {{-- Desktop menu --}}
            <nav class="hidden lg:flex items-center gap-1" aria-label="Coordinator navigation">
                @foreach ($coordinatorNav as $item)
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
            <div class="flex items-center gap-2 sm:gap-3 flex-shrink-0">
                @if ($lastLogin)
                    <div class="hidden xl:flex flex-col items-end leading-tight">
                        <span class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Last Login</span>
                        <span class="text-xs font-medium text-slate-600 whitespace-nowrap">{{ $lastLogin }}</span>
                    </div>
                @endif

                {{-- Notification bell --}}
                @include('partials.staff-notification-bell')

                {{-- Profile dropdown --}}
                <div class="relative" x-data="{ open: false }"
                     @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" @click="open = !open" :aria-expanded="open" aria-label="Account menu"
                            class="flex items-center gap-2 h-9 pl-1 pr-2.5 rounded-xl border border-slate-200 bg-white
                                   hover:bg-blue-50 hover:border-blue-200 transition-colors duration-150
                                   focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1">
                        <span class="w-7 h-7 rounded-lg bg-blue-600 flex items-center justify-center text-white text-xs font-bold select-none">
                            {{ strtoupper(substr($navUser->first_name ?? 'C', 0, 1)) }}
                        </span>
                        <span class="hidden sm:block text-sm font-semibold text-slate-700 max-w-[8rem] truncate">
                            {{ $navUser->first_name ?? 'Coordinator' }}
                        </span>
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5 text-slate-400">
                            <polyline points="6 9 12 15 18 9"/>
                        </svg>
                    </button>

                    <div x-show="open" x-cloak x-transition
                         class="absolute right-0 mt-2 w-48 bg-white rounded-xl border border-slate-100
                                shadow-lg shadow-slate-200/60 py-1 z-50">
                        <a href="{{ route('profile.edit') }}"
                           class="block px-4 py-2.5 text-sm text-slate-600 hover:bg-blue-50 hover:text-blue-700">
                            My Profile
                        </a>
                        <div class="my-1 border-t border-slate-100"></div>
@include('partials.role-switcher')
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="w-full text-left px-4 py-2.5 text-sm text-red-500 hover:bg-red-50">
                                Sign Out
                            </button>
                        </form>
                    </div>
                </div>

                {{-- Mobile menu button --}}
                <button type="button" @click="mobileOpen = !mobileOpen" :aria-expanded="mobileOpen" aria-label="Toggle menu"
                        class="lg:hidden w-9 h-9 rounded-xl border border-slate-200 bg-white flex items-center justify-center
                               text-slate-500 hover:bg-blue-50 hover:text-blue-600">
                    <svg x-show="!mobileOpen" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4">
                        <path d="M3 6h18M3 12h18M3 18h18"/>
                    </svg>
                    <svg x-show="mobileOpen" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4">
                        <path d="M18 6L6 18M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Mobile menu --}}
        <div x-show="mobileOpen" x-cloak x-transition
             class="lg:hidden pb-4 space-y-1 max-h-[calc(100vh-4rem)] overflow-y-auto">
            @foreach ($coordinatorNav as $item)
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
        </div>
    </div>
</header>