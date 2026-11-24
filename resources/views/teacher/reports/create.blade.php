@extends('teacher.layout')

@section('title', 'New report')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm shadow-blue-50 px-6 py-6">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Cooperating Teacher</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">New report</h1>
        <p class="text-sm text-slate-400 mt-1">Goes to the coordinator. You can change or delete it until the coordinator reviews it.</p>
    </div>

    @include('teacher.reports._form', ['action' => route('teacher.reports.store'), 'report' => null])
</div>
@endsection