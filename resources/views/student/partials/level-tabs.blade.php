{{-- Field Study 1 / Field Study 2 tabs. Needs $levels (label, state, open, message) and $level. --}}
<div class="flex items-center gap-2">
    @foreach ($levels as $number => $item)
        @php
            $active = (int) $level === (int) $number;
        @endphp

        @if ($item['open'])
            <a href="{{ route('student.field-study.requirements', ['level' => $number]) }}"
               class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs font-semibold transition-colors duration-150
                      {{ $active ? 'bg-blue-600 text-white' : 'border-2 border-slate-200 bg-white hover:bg-slate-100 text-slate-600' }}">
                {{ $item['label'] }}
                @if ($item['state'] === 'done')
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><polyline points="20 6 9 17 4 12"/></svg>
                @endif
            </a>
        @else
            <span title="{{ $item['message'] }}"
                  class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs font-semibold border-2 border-slate-100 text-slate-300 cursor-not-allowed">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="w-3 h-3"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                {{ $item['label'] }}
            </span>
        @endif
    @endforeach
</div>