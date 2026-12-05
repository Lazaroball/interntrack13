{{-- resources/views/supervisor/observations/create.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ ($mode ?? 'visit') === 'final' ? 'Schedule Final Observation & Evaluation' : 'Schedule Visit' }} – InternTrack</title>
    <link rel="icon" href="{{ asset('images/CTE.jpg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

@php
    $inputClass = 'w-full px-3.5 py-2.5 rounded-xl border-2 border-slate-200 bg-white text-sm text-slate-700 outline-none transition-all duration-200 focus:ring-2 focus:ring-blue-300 focus:border-blue-400 disabled:bg-slate-50 disabled:text-slate-400';
    $labelClass = 'block text-xs font-bold uppercase tracking-widest text-slate-400 mb-1.5';

    // $mode: 'visit' (Observation page) or 'final' (Final Observation & Evaluation, Internship only)
    $isFinal           = ($mode ?? 'visit') === 'final';
    $isSurpriseRequest = ! $isFinal && isset($surpriseRequest) && $surpriseRequest;
    $lockedSchool      = $isSurpriseRequest ? (string) $surpriseRequest->partner_school_id : '';
    $formAction        = $isFinal ? route('supervisor.final-observations.store') : route('supervisor.observations.store');
    $backUrl           = $isFinal
        ? route('supervisor.evaluations.index')
        : ($isSurpriseRequest ? route('supervisor.surprise-visits.index') : route('supervisor.observations.index'));
    $initialStage      = $isFinal ? 'Internship' : (string) old('stage', '');
@endphp

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6"
      x-data="{
          students: {{ \Illuminate\Support\Js::from($students) }},
          isFinal: {{ $isFinal ? 'true' : 'false' }},
          lockedSchool: {{ \Illuminate\Support\Js::from($lockedSchool) }},
          stage: {{ \Illuminate\Support\Js::from($initialStage) }},
          school: {{ \Illuminate\Support\Js::from((string) old('partner_school_id', $lockedSchool)) }},
          major: {{ \Illuminate\Support\Js::from((string) old('major', '')) }},
          block: {{ \Illuminate\Support\Js::from((string) old('block', '')) }},
          selected: {{ \Illuminate\Support\Js::from(array_map('strval', (array) old('student_ids', []))) }},

          init() {
              this.$watch('stage', () => { this.school = this.lockedSchool; this.major = ''; this.block = ''; this.selected = []; });
              this.$watch('school', () => { this.major = ''; this.block = ''; this.selected = []; });
              this.$watch('major', () => { this.block = ''; this.selected = []; });
              this.$watch('block', () => { this.selected = []; });
          },

          // Only the Final Observation page limits one per student.
          get isInternship() { return this.isFinal; },

          get stageStudents() {
              return this.students.filter(s => s.stage === this.stage);
          },
          get schools() {
              const found = new Map(
                  this.stageStudents
                      .filter(s => !this.lockedSchool || s.school_id === this.lockedSchool)
                      .map(s => [s.school_id, s.school])
              );
              return [...found]
                  .map(([id, name]) => ({ id, name }))
                  .sort((a, b) => a.name.localeCompare(b.name));
          },
          get schoolStudents() {
              return this.stageStudents.filter(s => s.school_id === this.school);
          },
          get majors() {
              return [...new Set(this.schoolStudents.map(s => s.major))].sort();
          },
          get majorStudents() {
              return this.schoolStudents.filter(s => this.major === '__all__' || s.major === this.major);
          },
          get blocks() {
              return [...new Set(this.majorStudents.map(s => s.block))]
                  .sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
          },
          get list() {
              if (!this.stage || !this.school || !this.major || !this.block) return [];
              return this.majorStudents.filter(s => this.block === '__all__' || s.block === this.block);
          },
          get selectable() { return this.list.filter(s => !(this.isFinal && s.already_scheduled)); },

          selectAll() { this.selected = this.selectable.map(s => String(s.id)); },
          clearAll()  { this.selected = []; },
          majorLabel(m) { return m === '__none__' ? 'No program' : m; },
          blockLabel(b) { return b === '__none__' ? 'No block' : 'Block ' + b; }
      }">

    <div>
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">
            {{ $isFinal ? 'Schedule Final Observation & Evaluation' : 'Schedule Visit' }}
        </h1>
        <p class="text-sm text-slate-400 mt-0.5">
            @if ($isFinal)
                Internship students. Pick the partner school, program and block, then check the students. The Evaluate button opens on the scheduled date.
            @else
                Schedule a whole block at once: pick the stage, partner school, program and block, then check the students
            @endif
        </p>
    </div>

    @if ($errors->any())
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm">
            <p class="font-semibold mb-1">Please fix the following:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($isSurpriseRequest)
        <div class="max-w-3xl px-5 py-4 rounded-2xl bg-indigo-50 border border-indigo-200 text-sm text-indigo-800">
            <p class="font-bold">Visit requested by the coordinator</p>
            <p class="mt-0.5">{{ $surpriseRequest->partnerSchool?->school_name }}</p>
            <p class="mt-2 whitespace-pre-line text-indigo-700">{{ $surpriseRequest->note }}</p>
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6 max-w-3xl">

        @if ($students->isEmpty())
            <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 text-sm">
                {{ $isFinal ? 'You have no active Internship students.' : 'You have no active assigned students to schedule a visit for.' }}
            </div>
        @else
        <form method="POST" action="{{ $formAction }}" class="space-y-5">
            @csrf

            @if ($isSurpriseRequest)
                <input type="hidden" name="surprise_visit_request_id" value="{{ $surpriseRequest->id }}">
            @endif

            {{-- Stage / Partner School / Program / Block --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                @if ($isFinal)
                    <div>
                        <label class="{{ $labelClass }}">Stage</label>
                        <input type="text" value="Internship (Final Observation & Evaluation)" disabled class="{{ $inputClass }}">
                    </div>
                @else
                    <div>
                        <label for="stage" class="{{ $labelClass }}">Stage</label>
                        <select name="stage" id="stage" required x-model="stage" class="{{ $inputClass }}">
                            <option value="" disabled>Select stage…</option>
                            <option value="Field Study">Field Study (Visit)</option>
                            <option value="Internship">Internship (Visit)</option>
                        </select>
                    </div>
                @endif

                <div>
                    <label for="partner_school_id" class="{{ $labelClass }}">Partner School</label>
                    <select name="partner_school_id" id="partner_school_id" required x-model="school" :disabled="!stage" class="{{ $inputClass }}">
                        <option value="" disabled>Select partner school…</option>
                        <template x-for="p in schools" :key="p.id">
                            <option :value="p.id" x-text="p.name" :selected="p.id === school"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label for="major" class="{{ $labelClass }}">Program</label>
                    <select name="major" id="major" required x-model="major" :disabled="!school" class="{{ $inputClass }}">
                        <option value="" disabled>Select program…</option>
                        <option value="__all__" :selected="major === '__all__'">All programs</option>
                        <template x-for="m in majors" :key="m">
                            <option :value="m" x-text="majorLabel(m)" :selected="m === major"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label for="block" class="{{ $labelClass }}">Block</label>
                    <select name="block" id="block" required x-model="block" :disabled="!major" class="{{ $inputClass }}">
                        <option value="" disabled>Select block…</option>
                        <option value="__all__" :selected="block === '__all__'">All blocks</option>
                        <template x-for="b in blocks" :key="b">
                            <option :value="b" x-text="blockLabel(b)" :selected="b === block"></option>
                        </template>
                    </select>
                </div>
            </div>

            <p x-show="isInternship" x-cloak class="text-[11px] text-indigo-600 font-semibold">
                Only one Final Observation is allowed per student.
            </p>

            {{-- Students --}}
            <div x-show="stage && school && major && block" x-cloak class="rounded-xl border border-slate-100 bg-slate-50">
                <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100">
                    <p class="text-xs font-bold uppercase tracking-widest text-slate-400">
                        Students
                        <span class="normal-case font-semibold text-slate-500"
                              x-text="'(' + selected.length + ' of ' + selectable.length + ' selected)'"></span>
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="selectAll()" :disabled="selectable.length === 0"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/60 hover:bg-blue-600 hover:text-white hover:border-blue-600 transition-all duration-150 disabled:opacity-50">
                            Select all
                        </button>
                        <button type="button" @click="clearAll()" :disabled="selected.length === 0"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold bg-white text-slate-600 border border-slate-200 hover:bg-slate-100 transition-all duration-150 disabled:opacity-50">
                            Clear
                        </button>
                    </div>
                </div>

                <p x-show="isInternship" class="px-4 pt-3 text-[11px] text-slate-500">
                    Check the students who are finished. Use <strong>Select all</strong>, then uncheck the ones who are not.
                </p>

                <div class="p-4 space-y-2">
                    <template x-if="list.length === 0">
                        <p class="text-sm text-slate-400">No students found for this selection.</p>
                    </template>

                    <template x-for="s in list" :key="s.id">
                        <label class="flex items-center gap-3 px-3 py-2.5 rounded-xl border bg-white cursor-pointer transition-colors"
                               :class="s.already_scheduled ? 'border-slate-100 opacity-60 cursor-not-allowed' : 'border-slate-200 hover:bg-blue-50/40'">
                            <input type="checkbox" name="student_ids[]" :value="s.id" x-model="selected"
                                   :disabled="s.already_scheduled"
                                   class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-300" />
                            <div class="leading-tight flex-1 min-w-0">
                                <p class="text-sm font-semibold text-slate-800" x-text="s.name"></p>
                                <p class="text-xs text-slate-400 truncate">
                                    <span class="font-mono" x-text="s.student_number"></span>
                                    · <span x-text="majorLabel(s.major)"></span>
                                    · <span x-text="blockLabel(s.block)"></span>
                                </p>
                            </div>
                            <span x-show="s.already_scheduled"
                                  class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-semibold whitespace-nowrap">
                                Already scheduled
                            </span>
                        </label>
                    </template>
                </div>
            </div>

            {{-- Date / Time --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="observation_date" class="{{ $labelClass }}">{{ $isFinal ? 'Final Observation Date' : 'Visit Date' }}</label>
                    <input type="date" name="observation_date" id="observation_date"
                           value="{{ old('observation_date') }}" min="{{ now()->toDateString() }}" required
                           class="{{ $inputClass }}" />
                </div>

                <div>
                    <label for="observation_time" class="{{ $labelClass }}">
                        {{ $isFinal ? 'Time' : 'Visit Time' }}
                        <span x-show="! isInternship" class="normal-case font-medium text-slate-400">(optional)</span>
                    </label>
                    <input type="time" name="observation_time" id="observation_time"
                           value="{{ old('observation_time') }}" :required="isInternship"
                           class="{{ $inputClass }}" />
                </div>
            </div>

            <p class="text-[11px] text-slate-400">The venue is filled automatically with each student's cooperating school.</p>

            @if ($isFinal)
                {{-- Evaluator code for this session (school + date) --}}
                <div class="rounded-xl border border-indigo-100 bg-indigo-50/50 p-4 space-y-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-widest text-indigo-500">Evaluators for this session</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            An evaluator code is made for this school and date. Evaluators join with it on their phones on the observation day
                            and send their total grade with a photo of their signed form. You can change the numbers later on the Evaluation page.
                        </p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="university_evaluators" class="{{ $labelClass }}">University evaluators</label>
                            <input type="number" name="university_evaluators" id="university_evaluators" min="0" max="30" required
                                   value="{{ old('university_evaluators', 1) }}" class="{{ $inputClass }}" />
                        </div>
                        <div>
                            <label for="school_evaluators" class="{{ $labelClass }}">Cooperating school evaluators</label>
                            <input type="number" name="school_evaluators" id="school_evaluators" min="0" max="30" required
                                   value="{{ old('school_evaluators', 3) }}" class="{{ $inputClass }}" />
                        </div>
                    </div>
                </div>
            @endif

            {{-- Remarks --}}
            <div>
                <label for="remarks" class="{{ $labelClass }}">
                    Remarks <span class="normal-case font-medium text-slate-400">(optional)</span>
                </label>
                <textarea name="remarks" id="remarks" rows="3" maxlength="2000"
                          placeholder="{{ $isFinal ? 'Any notes for the final observation…' : 'Any notes for this visit…' }}"
                          class="{{ $inputClass }} placeholder-slate-400 resize-none">{{ old('remarks') }}</textarea>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button type="submit" :disabled="selected.length === 0"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200 focus:outline-none focus:ring-2 focus:ring-blue-400 focus:ring-offset-1 disabled:opacity-50 disabled:cursor-not-allowed">
                    <span x-text="selected.length > 1 ? 'Schedule ' + selected.length + ' students' : 'Schedule'"></span>
                </button>

                <a href="{{ $backUrl }}"
                   class="px-5 py-2.5 rounded-xl border-2 border-slate-200 hover:bg-slate-100 text-slate-600 text-sm font-semibold transition-all duration-150">
                    Cancel
                </a>
            </div>
        </form>
        @endif
    </div>
</main>

</body>
</html>