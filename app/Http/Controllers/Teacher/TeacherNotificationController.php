<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class TeacherNotificationController extends Controller
{
    public function index(Request $request)
    {
        $user    = $request->user();
        $teacher = $request->attributes->get('teacher');

        $unreadIds     = $user->unreadNotifications()->pluck('id')->all();
        $notifications = $user->notifications()->paginate(15);

        if ($unreadIds) {
            $user->unreadNotifications()->whereIn('id', $unreadIds)->update(['read_at' => now()]);
        }

        return view('teacher.notifications.index', compact('teacher', 'notifications', 'unreadIds'));
    }
}