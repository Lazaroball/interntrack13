@extends('teacher.layout')

@section('title', 'Field Study Form')

@section('content')
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Field Study Grading Form</h1>
        <p class="text-sm text-slate-400 mt-1">
            The form opens on the date the supervisor set for your school.
            You can edit or delete a submitted form until the Supervising Teacher confirms it. If the Supervising Teacher returns it, fix it and send it again.
        </p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 overflow-hidden">
        @if ($rows->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100">
                            <th class="text-left px-5 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Student</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Block</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Form</th>
                            <th class="text-left px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Total Points</th>
                            <th class="text-right px-6 py-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($rows as $row)
                            @php
                                $s = $row['student']; $form = $row['form']; $sch = $row['schedule'];
                                $submitted = (bool) $form?->submitted_at;
                                $confirmed = (bool) $form?->confirmed_at;
                                $returned  = $submitted && ! $confirmed && (bool) $form?->returned_at;
                                $open = $sch?->isOpen() ?? false;
                            @endphp
                            <tr class="hover:bg-blue-50/40">
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-800 whitespace-nowrap">{{ $s->full_name }}</p>
                                    <span class="text-xs font-mono text-slate-500">{{ $s->student_number }}</span>
                                </td>
                                <td class="px-4 py-4 whitespace-nowrap text-slate-700">{{ $s->block ? 'Block ' . $s->block : '—' }}</td>
                                <td class="px-4 py-4 whitespace-nowrap">
                                    @if ($confirmed)
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-semibold">Confirmed</span>
                                    @elseif ($returned)
                                        <span class="px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 text-[11px] font-semibold">Returned · please fix</span>
                                    @elseif ($submitted)
                                        <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold">Submitted · can edit</span>
                                    @elseif ($open)
                                        <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold">Open</span>
                                    @elseif ($sch)
                                        <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-[11px] font-semibold">Opens {{ $sch->opens_on->format('M d, Y') }}</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 text-[11px] font-semibold">No date set yet</span>
                                    @endif
                                </td>
                                <td class="px-4 py-4 font-bold text-slate-800">
                                    {{ $form?->school_grade !== null ? number_format((float) $form->school_grade, 2) : '—' }}
                                </td>
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <a href="{{ route('teacher.field-study.form', $s) }}"
                                       class="inline-flex px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors
                                              {{ $returned
                                                    ? 'bg-rose-50 text-rose-700 border-rose-200/60 hover:bg-rose-600 hover:text-white'
                                                    : ($open && ! $submitted ? 'bg-emerald-50 text-emerald-700 border-emerald-200/60 hover:bg-emerald-600 hover:text-white' : 'bg-blue-50 text-blue-700 border-blue-200/60 hover:bg-blue-600 hover:text-white') }}">
                                        {{ $confirmed ? 'View' : ($returned ? 'Fix & resubmit' : ($submitted ? 'View / Edit' : ($open ? 'Fill form' : 'Details'))) }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="p-6 text-sm text-slate-400 italic">No Field Study students are deployed at your school.</p>
        @endif
    </div>
@endsection