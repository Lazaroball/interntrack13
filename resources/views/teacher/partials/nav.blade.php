
@php
    $navTeacher = request()->attributes->get('teacher') ?? auth()->user()->cooperatingTeacher;
    $navName = $navTeacher?->full_name ?? auth()->user()->name;
    $navFirst = $navTeacher?->first_name ?? explode(' ', trim($navName))[0];

    $teacherNav = [
        [
            'label' => 'Attendance',
            'url' => route('teacher.dashboard'),
            'active' => request()->routeIs('teacher.dashboard', 'teacher.record*'),
        ],
        [
            'label' => 'Students',
            'url' => route('teacher.students.index'),
            'active' => request()->routeIs('teacher.students.*'),
        ],
        [
    'label' => 'Student Logs',
    'url' => route('teacher.logs.index'),
    'active' => request()->routeIs('teacher.logs.*'),
],
        [
            'label' => 'Daily Time Records',
            'url' => route('teacher.dtr.index'),
            'active' => request()->routeIs('teacher.dtr.*'),
        ],
    ];

    // Only display Field Study Form if the route exists.
    if (\Illuminate\Support\Facades\Route::has('teacher.field-study.index')) {
        $teacherNav[] = [
            'label' => 'Field Study Form',
            'url' => route('teacher.field-study.index'),
            'active' => request()->routeIs('teacher.field-study.*'),
        ];
    }

    $teacherNav[] = [
        'label' => 'Reports',
        'url' => route('teacher.reports.index'),
        'active' => request()->routeIs('teacher.reports.*'),
    ];
@endphp

<header class="sticky top-0 z-50 bg-white border-b border-slate-100 shadow-sm shadow-blue-50"
        x-data="{ mobileOpen: false }">

    <div class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">

            <a href="{{ route('teacher.dashboard') }}" class="flex items-center gap-3">
                <img src="{{ asset('images/CTE.jpg') }}"
                     alt="CTE logo"
                     class="w-9 h-9 rounded-lg object-cover flex-shrink-0">

                <div class="leading-tight">
                    <span class="text-base font-extrabold text-slate-800 tracking-tight">InternTrack</span>
                    <span class="hidden sm:block text-[10px] font-semibold text-blue-500 tracking-widest uppercase -mt-0.5">
                        UCU · CTE
                    </span>
                </div>
            </a>

            <!-- Desktop Navigation -->
            <nav class="hidden md:flex items-center gap-1" aria-label="Teacher navigation">
                @foreach ($teacherNav as $item)
                    <a href="{{ $item['url'] }}"
                       @if ($item['active']) aria-current="page" @endif
                       class="px-3.5 py-1.5 rounded-lg text-sm transition-colors duration-150
                       {{ $item['active']
                            ? 'font-semibold text-white bg-blue-600'
                            : 'font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-100' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="flex items-center gap-3">

                <div class="hidden sm:flex flex-col items-end leading-tight">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-slate-400">
                        Cooperating Teacher
                    </span>
                    <span class="text-xs font-semibold text-slate-700">{{ $navName }}</span>
                </div>
                @php $navUnread = auth()->user()->unreadNotifications()->count(); @endphp
<a href="{{ route('teacher.notifications.index') }}" aria-label="Notifications"
   class="relative w-9 h-9 rounded-xl border border-slate-200 bg-white flex items-center justify-center text-slate-500 hover:bg-blue-50 hover:text-blue-600 transition-colors">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
    @if ($navUnread > 0)
        <span class="absolute -top-1 -right-1 min-w-[1.1rem] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold text-center">{{ $navUnread }}</span>
    @endif
</a>

                <!-- Profile Dropdown -->
                <div class="relative" x-data="{ open: false }">
                    <button @click="open = !open"
                            class="flex items-center gap-2 pl-1 pr-2.5 py-1 rounded-xl border border-slate-200 bg-white hover:bg-blue-50 hover:border-blue-200 transition-colors duration-150 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1">

                        <div class="w-7 h-7 rounded-lg bg-blue-600 flex items-center justify-center text-white text-xs font-bold select-none">
                            {{ strtoupper(substr($navFirst ?: 'T', 0, 1)) }}
                        </div>

                        <span class="hidden sm:block text-sm font-semibold text-slate-700">
                            {{ $navFirst }}
                        </span>
                    </button>

                    <div x-show="open" x-cloak @click.outside="open = false"
                         class="absolute right-0 mt-2 w-48 bg-white rounded-xl border border-slate-100 shadow-lg shadow-slate-200/60 py-1 z-50">

                        <a href="{{ route('teacher.profile.edit') }}"
                           class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-slate-600 hover:bg-blue-50 hover:text-blue-700 transition-colors">
                            My Profile
                        </a>

                        <div class="my-1 border-t border-slate-100"></div>

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                    class="w-full text-left px-4 py-2.5 text-sm text-red-500 hover:bg-red-50 transition-colors">
                                Sign Out
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Mobile Menu Button -->
                <button @click="mobileOpen = !mobileOpen"
                        class="md:hidden text-slate-500 hover:text-slate-800 p-1.5"
                        aria-label="Menu">
                    <svg xmlns="http://www.w3.org/2000/svg"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="2"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         class="w-6 h-6">
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Navigation -->
        <div x-show="mobileOpen" x-cloak x-transition
             class="md:hidden pb-4 space-y-1">

            @foreach ($teacherNav as $item)
                <a href="{{ $item['url'] }}"
                   @if ($item['active']) aria-current="page" @endif
                   class="block px-3.5 py-2 rounded-lg text-sm
                   {{ $item['active']
                        ? 'font-semibold text-white bg-blue-600'
                        : 'font-medium text-slate-500 hover:text-slate-800 hover:bg-slate-100' }}">
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    </div>
</header>
