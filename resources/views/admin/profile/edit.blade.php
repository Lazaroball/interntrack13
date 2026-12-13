<x-admin-layout title="Profile">
    <x-slot name="header">
        <p class="text-[11px] font-bold tracking-[0.2em] uppercase text-blue-500 mb-0.5">Admin</p>
        <h1 class="text-2xl font-extrabold text-slate-800 leading-tight">Profile Settings</h1>
        <p class="text-sm text-slate-400 mt-0.5">Update your account details and password.</p>
    </x-slot>

    @include('profile._form', ['roleLabel' => 'Admin'])
</x-admin-layout>
