<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

/** A signed-in account switches to another role the Admin has allowed for it. */
class RoleSwitchController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $role = (string) $request->input('role');

        // Only the roles the Admin assigned to this account.
        if (! $user->canSwitchTo($role)) {
            abort(403, 'You are not allowed to use that role.');
        }

        if (! $user->hasProfileFor($role)) {
            return back()->with('error', User::roleLabel($role) . ' is not set up for your account yet. Ask the Admin.');
        }

        if ($role !== $user->role) {
            $from = $user->role;
            $user->forceFill(['role' => $role])->save();

            ActivityLog::record('Switched role', 'Users', "{$user->name} switched from {$from} to {$role}.", $user);
        }

        return redirect()->route('dashboard');
    }
}
