<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Field Study Evaluation Form – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak]{display:none !important}</style>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-lg mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6" x-data="{ renaming: {{ $errors->has('name') ? 'true' : 'false' }} }">

    <a href="{{ route('supervisor.field-study-forms.template') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors">&larr; Back to Field Study Evaluation Form</a>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">{{ session($key) }}</div>
        @endif
    @endforeach

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
        <div x-show="! renaming" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($version->isCurrent())
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700">In use</span>
                    @else
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-500">Older version</span>
                    @endif
                    <h1 class="text-xl font-extrabold text-slate-800">{{ $version->name }}</h1>
                </div>
                <p class="text-xs text-slate-400 mt-1">
                    Last made active {{ $version->published_at?->format('M d, Y h:i A') }}
                    @if ($version->publishedBy) by {{ $version->publishedBy->name ?? $version->publishedBy->email }} @endif
                    · {{ $version->criteria->count() }} rows · {{ $version->totalPoints() }} points
                    · used by {{ $version->evaluations_count }} {{ \Illuminate\Support\Str::plural('form', $version->evaluations_count) }}
                </p>
            </div>
            <div class="flex items-center gap-2 self-start">
                @unless ($version->isCurrent())
                    <form method="POST" action="{{ route('supervisor.field-study-forms.template.versions.activate', $version) }}"
                          onsubmit="return confirm('Use &quot;{{ addslashes($version->name) }}&quot; for new forms again? Forms already filled keep their version.')">
                        @csrf
                        <button type="submit" class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700">Use this version</button>
                    </form>
                @endunless
                <button type="button" @click="renaming = true" class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-bold text-blue-600 bg-blue-50 hover:bg-blue-100 border border-blue-100">Rename</button>
            </div>
        </div>

        <form x-show="renaming" x-cloak method="POST" action="{{ route('supervisor.field-study-forms.template.versions.rename', $version) }}" class="flex flex-col sm:flex-row gap-2">
            @csrf @method('PATCH')
            <input type="text" name="name" value="{{ old('name', $version->name) }}" maxlength="255" required class="flex-1 px-3 py-2 rounded-lg border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-blue-400">
            <button type="submit" class="px-4 py-2 rounded-lg text-sm font-bold text-white bg-blue-600 hover:bg-blue-700">Save name</button>
            <button type="button" @click="renaming = false" class="px-4 py-2 rounded-lg text-sm font-semibold text-slate-500 border border-slate-200">Cancel</button>
        </form>
        @error('name') <p class="text-xs text-rose-500 mt-2">{{ $message }}</p> @enderror

        <p class="text-[11px] text-slate-400 mt-3">Published rows and points cannot change, so signed forms stay the same. To change them, edit the form and publish a new version.</p>
    </div>

    @include('supervisor.field-study-forms.template.preview', ['version' => $version])
</main>
</body>
</html>
