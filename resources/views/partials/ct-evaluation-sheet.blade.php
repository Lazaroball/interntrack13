{{-- The Cooperating Teacher evaluation form, laid out like the paper form. Used on screen and for printing. --}}
@php
    $version = $evaluation->version;
    $points  = $evaluation->pointsByCriterion();
    $teacherSig   = $evaluation->signatureUri('teacher');
    $principalSig = $evaluation->signatureUri('principal');
@endphp

<style>
    #ct-sheet { font-family: 'Courier New', Courier, monospace; }
    @media print {
        body * { visibility: hidden !important; }
        #ct-sheet, #ct-sheet * { visibility: visible !important; }
        #ct-sheet { position: absolute; left: 0; top: 0; width: 100%; box-sizing: border-box; padding: 14mm 14mm !important;
                    border: 0 !important; border-radius: 0 !important; box-shadow: none !important; }
        /* No margin on the page, so the browser has no room for its own header (date, title) and footer (address). */
        @page { margin: 0; size: A4; }
    }
</style>

<div class="flex justify-end print:hidden mb-3">
    <button type="button" onclick="window.print()"
            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold">Print form</button>
</div>

<div id="ct-sheet" class="bg-white border border-slate-300 rounded-lg p-6 sm:p-8 text-[13px] text-slate-900 leading-snug">
    {{-- Letterhead, like the paper form --}}
    <div class="flex items-end justify-between gap-3 pb-1.5" style="border-bottom: 4px solid #1e3a8a">
        <div class="flex items-end gap-2 min-w-0">
            <img src="{{ asset('images/form-ucu-logo.png') }}" alt="" style="height:64px;width:auto" class="shrink-0">
            <div class="leading-none">
                <p class="font-bold" style="color:#b91c1c;font-size:22px;line-height:1.05;letter-spacing:-0.02em">URDANETA CITY<br>UNIVERSITY</p>
                <p style="color:#b91c1c;font-size:9px;font-family: Georgia, 'Times New Roman', serif">Owned and operated by the City Government of Urdaneta</p>
            </div>
        </div>
        <div class="text-center leading-tight flex-1 min-w-0">
            <p class="font-bold" style="color:#b91c1c;font-size:17px;font-family: Calibri, Arial, sans-serif">COLLEGE of</p>
            <p class="mx-auto" style="width:80%;border-top:2px solid #1e3a8a;color:#1e3a8a;font-size:14px;letter-spacing:0.03em;padding-top:2px">TEACHER EDUCATION</p>
            <p class="font-bold" style="font-size:11px">Office of the Field Study &amp; Internship</p>
        </div>
        <div class="flex items-end gap-1.5 shrink-0">
            <img src="{{ asset('images/form-seal-cte.png') }}" alt="" style="height:64px;width:auto">
            <img src="{{ asset('images/form-seal-fsi.png') }}" alt="" style="height:64px;width:auto">
        </div>
    </div>

    <p class="text-center font-bold text-base mt-5">{{ $version->title }}</p>
    @if ($version->subtitle)<p class="text-center font-bold">{{ $version->subtitle }}</p>@endif

    <div class="mt-4 space-y-1">
        <p><span class="font-semibold">Date:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->evaluated_on?->format('F j, Y') }}</span></p>
        <div class="grid grid-cols-2 gap-x-8 gap-y-1">
            <p><span class="font-semibold">Grade level Observed:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->grade_level_observed }}</span></p>
            <p><span class="font-semibold">FS Student:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->student_name }}</span></p>
            <p><span class="font-semibold">Cooperating School:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->cooperating_school }}</span></p>
            <p><span class="font-semibold">Program:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->program }}</span></p>
            <p><span class="font-semibold">Cooperating Teacher:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->cooperating_teacher_name }}</span></p>
            <p><span class="font-semibold">FS Subject code:</span> <span class="border-b border-slate-500 px-1">{{ $evaluation->subject_code ?: '—' }}</span></p>
        </div>
    </div>

    @if ($version->direction)
        <p class="mt-3"><span class="font-semibold">Direction:</span> {{ $version->direction }}</p>
    @endif

    <table class="w-full mt-3 border-collapse border border-slate-700 table-fixed">
        <tbody>
            @foreach ($version->blocks() as $block)
                @if ($block['section'])
                    <tr>
                        <td colspan="3" class="border border-slate-700 px-2 py-1 font-bold italic">{{ $block['section'] }} {{ $block['points'] }}%</td>
                    </tr>
                @endif
                @foreach ($block['items'] as $i => $criterion)
                    <tr>
                        <td class="border border-slate-700 px-2 py-1 {{ $block['section'] ? 'pl-4' : '' }}" style="width:70%">
                            <span class="font-semibold">{{ $block['section'] ? ($loop->iteration . '. ') : '' }}{{ $criterion->name }}</span>
                            @if ($criterion->description)
                                <ul class="list-disc pl-5 text-xs mt-0.5">
                                    @foreach ($criterion->bullets() as $b)<li>{{ $b }}</li>@endforeach
                                </ul>
                            @endif
                        </td>
                        <td class="border border-slate-700 px-2 py-1 text-center" style="width:15%">{{ $criterion->points }}%</td>
                        <td class="border border-slate-700 px-2 py-1 text-center font-bold" style="width:15%">{{ rtrim(rtrim(number_format((float) ($points[$criterion->id] ?? 0), 2), '0'), '.') }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr>
                <td class="border border-slate-700 px-2 py-2 font-bold text-right">Total points</td>
                <td class="border border-slate-700 px-2 py-1 text-center">{{ $version->totalPoints() }}%</td>
                <td class="border border-slate-700 px-2 py-1 text-center font-extrabold">{{ rtrim(rtrim(number_format((float) $evaluation->total_points, 2), '0'), '.') }}</td>
            </tr>
        </tbody>
    </table>

    <p class="mt-3 font-semibold">Comment/Feedback:</p>
    <p class="border-b border-slate-400 min-h-[3rem] whitespace-pre-line">{{ $evaluation->comment }}</p>

    <div class="grid grid-cols-2 gap-8 mt-6">
        <div>
            <p class="font-semibold">Signed:</p>
            <div class="h-16 mt-1 flex items-end justify-center">@if ($teacherSig)<img src="{{ $teacherSig }}" alt="Signature" class="max-h-16 mix-blend-multiply">@endif</div>
            <p class="border-t border-slate-700 text-center pt-0.5 font-semibold">{{ $evaluation->cooperating_teacher_name }}</p>
            <p class="text-center text-xs">{{ $version->teacher_signature_label }}</p>
        </div>
        <div>
            <p class="font-semibold">{{ $version->principal_heading }}</p>
            <div class="h-16 mt-1 flex items-end justify-center">@if ($principalSig)<img src="{{ $principalSig }}" alt="Signature" class="max-h-16 mix-blend-multiply">@endif</div>
            <p class="border-t border-slate-700 text-center pt-0.5 font-semibold">{{ $evaluation->principal_name ?: ' ' }}</p>
            <p class="text-center text-xs">{{ $version->principal_signature_label }}</p>
        </div>
    </div>

    <p class="mt-6 text-center text-xs text-slate-500">Office of the Field Study and Internship</p>
</div>
