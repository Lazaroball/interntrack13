<x-admin-layout title="Student">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Student Profile</h1>
        <p class="text-sm text-slate-400 mt-0.5">Read-only view.</p>
    </x-slot>

    <div class="py-6 max-w-screen-xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        @include('students._profile')
    </div>
</x-admin-layout>
