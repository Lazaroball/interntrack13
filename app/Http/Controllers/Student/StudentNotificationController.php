<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class StudentNotificationController extends Controller
{
    /** Data for the bell: unread count + the latest 5. */
    public static function bellData($user): array
    {
        return [
            'unread' => $user->unreadNotifications()->count(),
            'items'  => $user->notifications()->latest()->limit(5)->get()->map(fn ($n) => [
                'id'      => $n->id,
                'title'   => $n->data['title'] ?? 'Notification',
                'message' => $n->data['message'] ?? '',
                'time'    => $n->created_at->diffForHumans(),
                'unread'  => $n->read_at === null,
                'url'     => route('student.notifications.open', $n->id),
            ])->all(),
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $unreadIds     = $user->unreadNotifications()->pluck('id')->all();
        $notifications = $user->notifications()->paginate(15);

        if ($unreadIds) {
            $user->unreadNotifications()->whereIn('id', $unreadIds)->update(['read_at' => now()]);
        }

        return view('student.notifications.index', [
            'student'       => $user->student,
            'notifications' => $notifications,
            'unreadIds'     => $unreadIds,
        ]);
    }

    /** Polled by the bell every 30 seconds. */
    public function summary(Request $request)
    {
        return response()->json(self::bellData($request->user()));
    }

    /** Marks one notice read, then goes to its page. */
    public function open(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return redirect($url && str_starts_with($url, url('/')) ? $url : route('student.notifications'));
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /** Saves this browser's push subscription. */
    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'endpoint'        => ['required', 'url', 'max:500'],
            'keys.auth'       => ['required', 'string'],
            'keys.p256dh'     => ['required', 'string'],
            'contentEncoding' => ['nullable', 'string', 'max:20'],
        ]);

        $request->user()->updatePushSubscription(
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            $data['contentEncoding'] ?? null
        );

        return response()->json(['ok' => true]);
    }
}