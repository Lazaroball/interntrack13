{{-- resources/views/coordinator/partner-schools/show.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ $partnerSchool->school_name }} – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>

@php
    $teacher = $partnerSchool->cooperatingTeacher;
@endphp
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    @if (session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm font-semibold px-4 py-3 rounded-xl">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm font-semibold px-4 py-3 rounded-xl">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm px-4 py-3 rounded-xl">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-slate-400 mb-2">
                <a href="{{ route('coordinator.partner-schools.index') }}" class="hover:text-blue-600 font-medium">Partner Schools</a>
                <span>/</span>
                <span class="text-slate-500 font-medium">Profile</span>
            </nav>
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-2xl bg-blue-100 flex items-center justify-center text-blue-700 text-lg font-bold flex-shrink-0">
                    {{ strtoupper(substr($partnerSchool->school_name ?? 'S', 0, 1)) }}
                </div>
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">{{ $partnerSchool->school_name }}</h1>
                    <p class="text-xs text-slate-400 mt-1">{{ $partnerSchool->school_type }}</p>
                </div>
            </div>
        </div>

        <a href="{{ route('coordinator.partner-schools.transfer', $partnerSchool) }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-700 text-sm font-semibold self-start">
            Transfer students
        </a>

        <a href="{{ route('coordinator.partner-schools.edit', $partnerSchool) }}"
           class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 text-sm font-semibold self-start">
            Edit school
        </a>
    </div>

    {{-- Summary --}}
    <div class="grid grid-cols-2 gap-4">
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $assignedStudents->count() }}</p>
            <p class="text-xs font-semibold text-slate-400">Students deployed</p>
        </div>
        <div class="bg-white rounded-2xl border border-slate-100 p-4">
            <p class="text-2xl font-extrabold text-slate-800">{{ $assignedSupervisors->count() }}</p>
            <p class="text-xs font-semibold text-slate-400">Supervisors</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- School information --}}
        <div class="lg:col-span-1 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 space-y-5 h-fit">
            <h2 class="text-sm font-bold uppercase tracking-widest text-slate-400">School Information</h2>

            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Address</p>
                <p class="text-sm text-slate-700 leading-snug">{{ $partnerSchool->address ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Division</p>
                <p class="text-sm text-slate-700">{{ $partnerSchool->moa_division ?: 'N/A' }}</p>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Principal</p>
                <p class="text-sm text-slate-700">{{ $partnerSchool->principal_name ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Contact Number</p>
                <p class="text-sm text-slate-700">{{ $partnerSchool->contact_number ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Email</p>
                <p class="text-sm text-slate-700 break-words">{{ $partnerSchool->email ?? 'N/A' }}</p>
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Cooperating Teacher</p>
                @if ($teacher)
                    <p class="text-sm font-semibold text-slate-700">{{ $teacher->full_name }}</p>
                    <p class="text-xs text-slate-400">
                        {{ $teacher->position ?: 'Teacher' }}
                        @if ($teacher->contact_number) · {{ $teacher->contact_number }} @endif
                        @unless ($teacher->status) · <span class="text-red-500">Inactive</span> @endunless
                    </p>
                @else
                    <p class="text-sm text-amber-600">No account yet. The administrator creates it.</p>
                @endif
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1">Registered On</p>
                <p class="text-sm text-slate-700">{{ optional($partnerSchool->created_at)->format('M d, Y') ?? 'N/A' }}</p>
            </div>
        </div>

        <div class="lg:col-span-2 space-y-6">

            {{-- Assigned students --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold uppercase tracking-widest text-slate-400">Assigned Students</h2>
                </div>
                @if ($assignedStudents->isNotEmpty())
                    <ul class="divide-y divide-slate-50">
                        @foreach ($assignedStudents as $student)
                            <li class="flex items-center gap-3 px-6 py-3">
                                <div class="w-8 h-8 rounded-xl bg-blue-100 flex items-center justify-center text-blue-700 text-xs font-bold flex-shrink-0">
                                    {{ strtoupper(substr($student->first_name ?? 'S', 0, 1)) }}
                                </div>
                                <div class="leading-tight">
                                    <p class="text-sm font-semibold text-slate-800">{{ $student->first_name }} {{ $student->last_name }}</p>
                                    <p class="text-xs text-slate-400">{{ $student->program ?? 'N/A' }} · Block {{ $student->block ?: '—' }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm text-slate-400 px-6 py-6">No students deployed here yet.</p>
                @endif
            </div>

            {{-- Assigned supervisors --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold uppercase tracking-widest text-slate-400">Assigned Supervisors</h2>
                </div>
                @if ($assignedSupervisors->isNotEmpty())
                    <ul class="divide-y divide-slate-50">
                        @foreach ($assignedSupervisors as $supervisor)
                            <li class="flex items-center gap-3 px-6 py-3">
                                <div class="w-8 h-8 rounded-xl bg-indigo-100 flex items-center justify-center text-indigo-700 text-xs font-bold flex-shrink-0">
                                    {{ strtoupper(substr($supervisor->first_name ?? 'S', 0, 1)) }}
                                </div>
                                <div class="leading-tight">
                                    <p class="text-sm font-semibold text-slate-800">{{ $supervisor->first_name }} {{ $supervisor->last_name }}</p>
                                    <p class="text-xs text-slate-400">{{ $supervisor->department ?? 'N/A' }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm text-slate-400 px-6 py-6">No supervisors assigned yet.</p>
                @endif
            </div>

            {{-- Recent deployments --}}
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold uppercase tracking-widest text-slate-400">Recent Deployments</h2>
                </div>
                @if ($recentDeployments->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100">
                                    <th class="text-left px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                                    <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Supervisor</th>
                                    <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Deployed</th>
                                    <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                @foreach ($recentDeployments as $d)
                                    @php
                                        [$label, $cls] = $d->completed_at
                                            ? ['Completed', 'bg-emerald-50 text-emerald-700']
                                            : match ($d->status) {
                                                'deployed'  => ['Deployed', 'bg-blue-50 text-blue-700'],
                                                'cancelled' => ['Cancelled', 'bg-slate-100 text-slate-500'],
                                                default     => ['Pending', 'bg-amber-50 text-amber-700'],
                                            };
                                    @endphp
                                    <tr class="hover:bg-blue-50/40">
                                        <td class="px-6 py-3 text-slate-700 whitespace-nowrap">{{ $d->student?->first_name }} {{ $d->student?->last_name }}</td>
                                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">{{ $d->supervisor ? $d->supervisor->first_name . ' ' . $d->supervisor->last_name : '—' }}</td>
                                        <td class="px-4 py-3 text-slate-500 whitespace-nowrap">{{ optional($d->deployment_date)->format('M d, Y') ?? '—' }}</td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $cls }}">{{ $label }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-sm text-slate-400 px-6 py-6">No deployment history for this school yet.</p>
                @endif
            </div>

        </div>
    </div>
</main>

</body>
</html>