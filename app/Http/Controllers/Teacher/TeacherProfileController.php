<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class TeacherProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('teacher.profile.edit', [
            'teacher' => $request->attributes->get('teacher'),
            'user'    => $request->user(),
        ]);
    }

    public function update(Request $request)
    {
        $user    = $request->user();
        $teacher = $request->attributes->get('teacher');

        $data = $request->validate([
            'first_name'    => ['required', 'string', 'max:100'],
            'middle_name'   => ['nullable', 'string', 'max:100'],
            'last_name'     => ['required', 'string', 'max:100'],
            'email'         => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'mobile_number' => ['nullable', 'string', 'max:20'],
            'position'      => ['nullable', 'string', 'max:100'],
        ]);

        $user->update([
            'first_name'    => $data['first_name'],
            'middle_name'   => $data['middle_name'] ?? null,
            'last_name'     => $data['last_name'],
            'name'          => trim($data['first_name'] . ' ' . $data['last_name']),
            'email'         => $data['email'],
            'mobile_number' => $data['mobile_number'] ?? null,
        ]);

        $teacher->update([
            'first_name'     => $data['first_name'],
            'middle_name'    => $data['middle_name'] ?? null,
            'last_name'      => $data['last_name'],
            'position'       => $data['position'] ?? null,
            'contact_number' => $data['mobile_number'] ?? null,
        ]);

        return back()->with('success', 'Profile updated.');
    }

    public function password(Request $request)
    {
        $data = $request->validateWithBag('passwordUpdate', [
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->update([
            'password'             => Hash::make($data['password']),
            'must_change_password' => false,
        ]);

        return back()->with('success', 'Password changed.');
    }
}