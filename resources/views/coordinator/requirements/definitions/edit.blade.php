{{-- resources/views/coordinator/requirements/definitions/edit.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Edit Requirement – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

@include('coordinator.partials.navbar')

<main class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Coordinator</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Edit Requirement</h1>
    </div>

    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-600 text-sm font-medium px-4 py-3 rounded-xl">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 p-6">
        <form method="POST" action="{{ route('coordinator.requirements.definitions.update', $definition) }}" class="space-y-4"
              x-data="{ stage: @js(old('stage', $definition->stage)), phase: @js(old('phase', $definition->phase ?? 'initial')), level: @js((string) old('level', $definition->level ?? 1)),
                        locks: @js($phaseLocks),
                        locked(p) { return !! (this.locks[this.stage] && this.locks[this.stage][p]); } }"
              x-init="$watch('stage', () => { if (locked(phase)) phase = '' })">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Requirement Name</label>
                <input type="text" name="name" value="{{ old('name', $definition->name) }}" required
                       class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Description / Instructions (optional)</label>
                <textarea name="description" rows="3"
                          class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">{{ old('description', $definition->description) }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Stage</label>
                    <select name="stage" x-model="stage" required
                            class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none">
                        <option value="Field Study">Field Study</option>
                        <option value="Internship">Internship</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Semester</label>
                    {{-- Follows the stage: Field Study = 1st Semester, Internship = 2nd Semester --}}
                    <input type="hidden" name="semester" :value="stage === 'Internship' ? '2nd Semester' : '1st Semester'">
                    <div class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-100 bg-slate-50 text-sm font-semibold text-slate-600"
                         x-text="stage === 'Internship' ? '2nd Semester' : '1st Semester'"></div>
                    <p class="text-[11px] text-slate-400 mt-1">Set automatically from the stage.</p>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Phase</label>
                <select name="phase" x-model="phase" required
                        class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none @error('phase') border-red-300 @enderror">
                    <option value="">Select Phase</option>
                    <option value="initial" :disabled="locked('initial')"
                            x-text="locked('initial') ? 'Initial (locked)' : 'Initial'">Initial</option>
                    <option value="ongoing">Ongoing</option>
                    <option value="terminal" :disabled="locked('terminal')"
                            x-text="locked('terminal') ? 'Terminal (locked)' : 'Terminal'">Terminal</option>
                </select>
                <p x-show="locked('initial') || locked('terminal')" x-cloak class="text-xs font-semibold text-amber-600 mt-1.5">
                    <span x-text="stage"></span>
                    <span x-text="locked('initial') && locked('terminal') ? 'Initial and Terminal are' : (locked('initial') ? 'Initial is' : 'Terminal is')"></span>
                    locked because students already submitted this semester. You can add them again when the next Field Study or Internship starts.
                </p>
                <p class="text-xs text-slate-400 mt-1.5">
                    <span class="font-semibold text-slate-500">Initial</span> — required before acceptance.
                    <span class="font-semibold text-slate-500">Ongoing</span> — submitted on the weeks and days you pick below.
                    <span class="font-semibold text-slate-500">Terminal</span> — submitted once, between its own start date and deadline.
                </p>
                @error('phase')
                    <p class="text-xs text-red-600 font-semibold mt-1.5">{{ $message }}</p>
                @enderror
            </div>

            @include('coordinator.requirements.definitions.partials.schedule-fields', ['definition' => $definition])

            @include('coordinator.requirements.definitions.partials.terminal-fields', ['definition' => $definition])

            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">For</label>
                <select name="gender"
                        class="w-full px-3.5 py-2 rounded-xl border-2 border-slate-200 text-sm focus:ring-2 focus:ring-blue-300 focus:border-blue-400 outline-none @error('gender') border-red-300 @enderror">
                    <option value="" @selected((old('gender', $definition->gender)) === null || (old('gender', $definition->gender)) === '')>Everyone</option>
                    @foreach (\App\Models\RequirementDefinition::GENDERS as $g)
                        <option value="{{ $g }}" @selected((old('gender', $definition->gender)) === $g)>{{ $g }} only</option>
                    @endforeach
                </select>
                <p class="text-xs text-slate-400 mt-1.5">Male only or Female only follows the Sex of birth in the student list. Students with no sex saved only get the requirements for everyone.</p>
                @error('gender')
                    <p class="text-xs text-red-600 font-semibold mt-1.5">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center gap-6">
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    <input type="hidden" name="is_required" value="0">
                    <input type="checkbox" name="is_required" value="1" @checked(old('is_required', $definition->is_required)) class="w-4 h-4 text-blue-600 rounded">
                    Required
                </label>
                <label class="flex items-center gap-2 text-sm font-semibold text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $definition->is_active)) class="w-4 h-4 text-blue-600 rounded">
                    Active
                </label>
            </div>

            <div class="flex justify-end gap-3 pt-2">
                <a href="{{ route('coordinator.requirements.definitions.index') }}"
                   class="px-4 py-2 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold">Cancel</a>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">Update Requirement</button>
            </div>
        </form>
    </div>

</main>

</body>
</html>