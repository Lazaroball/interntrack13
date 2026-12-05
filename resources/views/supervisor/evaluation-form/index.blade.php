{{-- resources/views/supervisor/evaluation-form/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Evaluation Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
        <div>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Evaluation Form</h1>
            <p class="text-sm text-slate-400 mt-0.5 max-w-2xl">
                The Internship final demo form. All supervisors share one form. Changes are made on a draft and only
                apply to <span class="font-semibold text-slate-500">new</span> evaluations once published. Evaluations already started keep their form.
            </p>
        </div>

        @unless ($draft)
            <form method="POST" action="{{ route('supervisor.evaluation-form.draft.start') }}">
                @csrf
                <button type="submit"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 transition-colors shadow shadow-blue-200">
                    {{ $current ? 'Edit form' : 'Create form' }}
                </button>
            </form>
        @endunless
    </div>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="flex items-center gap-2.5 px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">
                {{ session($key) }}
            </div>
        @endif
    @endforeach

    {{-- Draft in progress --}}
    @if ($draft)
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-5 py-4 rounded-2xl bg-amber-50 border border-amber-200">
            <div class="text-sm text-amber-800">
                <p class="font-bold">Draft in progress: {{ $draft->name }}</p>
                <p class="text-xs text-amber-700 mt-0.5">
                    {{ $draft->allCriteria()->count() }} questions · {{ $draft->totalPoints() + 0 }} points ·
                    last saved {{ $draft->updated_at?->diffForHumans() }}.
                    Not used for evaluations until it is published.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('supervisor.evaluation-form.draft') }}"
                   class="inline-flex items-center px-4 py-2 rounded-xl text-sm font-bold text-white bg-amber-600 hover:bg-amber-700 transition-colors">
                    Continue editing
                </a>
                <form method="POST" action="{{ route('supervisor.evaluation-form.draft.discard') }}"
                      onsubmit="return confirm('Discard this draft? The published form is not affected.')">
                    @csrf @method('DELETE')
                    <button type="submit"
                            class="inline-flex items-center px-4 py-2 rounded-xl text-sm font-semibold text-amber-800 border border-amber-300 hover:bg-amber-100 transition-colors">
                        Discard
                    </button>
                </form>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Current form --}}
        <div class="lg:col-span-2 space-y-4">
            @if ($current)
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700">In use</span>
                        <h2 class="text-lg font-extrabold text-slate-800">{{ $current->name }}</h2>
                    </div>
                    <p class="text-xs text-slate-400 mt-1">
                        In use since {{ $current->published_at?->format('M d, Y h:i A') }}
                        @if ($current->publishedBy) by {{ $current->publishedBy->name ?? $current->publishedBy->email }} @endif
                        · {{ $current->allCriteria()->count() }} questions · {{ $current->totalPoints() + 0 }} points
                        @if ($current->isScaled()) (scaled to 100) @endif
                    </p>
                </div>

                @include('supervisor.evaluation-form.partials.preview', ['version' => $current])
            @else
                <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6 text-sm text-slate-500">
                    No evaluation form has been published yet. Supervisors cannot start new evaluations until one is published.
                </div>
            @endif
        </div>

        {{-- History --}}
        <div class="lg:col-span-1">
            <div class="sticky top-24 bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                    <h3 class="text-sm font-bold text-slate-800">Published versions</h3>
                    <p class="text-[11px] text-slate-400 mt-0.5">Old versions are kept so past evaluations show the questions they were graded with. Open one and click "Use this version" to use it again.</p>
                </div>
                <ul class="divide-y divide-slate-50">
                    @forelse ($history as $v)
                        <li class="px-6 py-3">
                            <a href="{{ route('supervisor.evaluation-form.versions.show', $v) }}" class="block group">
                                <p class="text-sm font-semibold text-slate-700 group-hover:text-blue-600">
                                    {{ $v->name }}
                                    @if ($current && $v->id === $current->id)
                                        <span class="ml-1 text-[10px] font-bold text-emerald-600">IN USE</span>
                                    @endif
                                </p>
                                <p class="text-[11px] text-slate-400">
                                    {{ $v->published_at?->format('M d, Y') }} · {{ $v->evaluations_count }} {{ \Illuminate\Support\Str::plural('evaluation', $v->evaluations_count) }}
                                </p>
                            </a>
                        </li>
                    @empty
                        <li class="px-6 py-4 text-sm text-slate-400">None yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</main>

</body>
</html>
