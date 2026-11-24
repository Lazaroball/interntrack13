{{-- resources/views/supervisor/evaluations/other-evaluator-results/index.blade.php --}}

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Other Evaluator Results – InternTrack</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>

<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">

<x-supervisor-nav />

<main class="max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6"
      x-data="{
          photo: null,
          deleting: null,
          error: '',
          async remove(url) {
              if (! confirm('Delete this evaluator result? The evaluator can submit again with the code.')) return;
              this.error = '';
              try {
                  const res = await fetch(url, {
                      method: 'DELETE',
                      headers: {
                          'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                          'Accept': 'application/json'
                      }
                  });
                  const data = await res.json();
                  if (! res.ok || ! data.success) { this.error = data.message || 'Could not delete.'; return; }
                  window.location.reload();
              } catch (e) {
                  this.error = 'Something went wrong. Please try again.';
              }
          }
      }">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <a href="{{ route('supervisor.evaluations.show', $evaluation->id) }}"
               class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-blue-600 transition-colors mb-2">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5"><polyline points="15 18 9 12 15 6"/></svg>
                Back to Evaluation
            </a>
            <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Supervisor</p>
            <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Other Evaluator Results</h1>
            <p class="text-sm text-slate-400 mt-0.5">
                {{ $evaluation->student?->full_name }} · {{ $evaluation->student?->student_number }}
            </p>
        </div>

        @unless ($isLocked)
            <a href="{{ route('supervisor.evaluations.evaluator-codes.index', $evaluation->id) }}"
               class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold transition-all duration-150 shadow-sm shadow-blue-200">
                Generate Evaluator Code
            </a>
        @endunless
    </div>

    @foreach (['success' => 'emerald', 'info' => 'blue', 'error' => 'rose'] as $key => $color)
        @if (session($key))
            <div class="px-4 py-3 rounded-xl bg-{{ $color }}-50 border border-{{ $color }}-200 text-{{ $color }}-700 text-sm font-medium">{{ session($key) }}</div>
        @endif
    @endforeach

    <div x-show="error" x-cloak x-text="error"
         class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-sm font-medium"></div>

    @if ($isLocked)
        <div class="px-4 py-3 rounded-xl bg-slate-100 border border-slate-200 text-slate-600 text-sm">
            This evaluation is confirmed. These results are view only.
        </div>
    @else
        <div class="px-4 py-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 text-sm">
            Other evaluators submit their own grade, role and photo using the code you generate. You cannot type or upload a grade for them.
        </div>
    @endif

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($otherEvaluatorResults->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm" role="table">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Evaluator</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Role</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Final Grade</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Photo</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Remarks</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400 whitespace-nowrap">Submitted</th>
                            @unless ($isLocked)
                                <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Actions</th>
                            @endunless
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($otherEvaluatorResults as $result)
                            <tr class="hover:bg-blue-50/40 transition-colors duration-100">
                                <td class="px-5 py-4 font-semibold text-slate-800">{{ $result->evaluator_name }}</td>
                                <td class="px-4 py-4 text-slate-600">{{ $result->evaluator_role ?: '—' }}</td>
                                <td class="px-4 py-4 text-slate-800 font-bold">{{ number_format((float) $result->final_grade, 2) }}</td>
                                <td class="px-4 py-4">
                                    @if ($result->grade_image_url)
                                        <button type="button" @click="photo = '{{ $result->grade_image_url }}'"
                                                class="block rounded-lg overflow-hidden border border-slate-200 hover:ring-2 hover:ring-blue-300">
                                            <img src="{{ $result->grade_image_url }}" alt="Grade photo" class="w-14 h-14 object-cover">
                                        </button>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 text-slate-500 max-w-xs truncate">{{ $result->remarks ?: '—' }}</td>
                                <td class="px-4 py-4 text-slate-500 whitespace-nowrap">{{ $result->created_at?->format('M d, Y · h:i A') }}</td>
                                @unless ($isLocked)
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        <button type="button"
                                                @click="remove('{{ route('supervisor.other-evaluator-results.destroy', $result->id) }}')"
                                                class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-bold bg-rose-50 text-rose-600 border border-rose-200/60 hover:bg-rose-600 hover:text-white hover:border-rose-600 transition-all duration-150">
                                            Delete
                                        </button>
                                    </td>
                                @endunless
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 text-xs text-slate-500">
                Average of the other evaluators:
                <span class="font-bold text-slate-700">{{ number_format((float) $otherEvaluatorResults->avg('final_grade'), 2) }}</span>
                ({{ $otherEvaluatorResults->count() }} evaluator{{ $otherEvaluatorResults->count() === 1 ? '' : 's' }})
            </div>
        @else
            <div class="text-center py-16 px-6">
                <p class="text-slate-500 text-sm font-medium">No other evaluator has submitted a result yet.</p>
            </div>
        @endif
    </div>

    {{-- Photo viewer --}}
    <div x-show="photo" x-cloak @click="photo = null" @keydown.escape.window="photo = null"
         class="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4">
        <img :src="photo" alt="Grade photo" class="max-h-[90vh] max-w-full rounded-xl shadow-2xl">
    </div>

</main>

</body>
</html>