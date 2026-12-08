<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Bell + notifications page for staff accounts. The route-name prefix is the user's
 * role (coordinator.notifications..., supervisor.notifications...).
 */
class StaffNotificationController extends Controller
{
    /** role => route-name prefix. */
    private const PREFIXES = [
        'coordinator'         => 'coordinator',
        'supervisor'          => 'supervisor',
        'program_head'        => 'program-head',
        'supervising_teacher' => 'supervising-teacher',
        'cooperating_teacher' => 'teacher',
    ];

    /** role => page navbar for the shared notifications page (roles without their own page). */
    private const NAVBARS = [
        'program_head'        => ['program-head.partials.navbar', 'Program Head'],
        'supervising_teacher' => ['supervising-teacher.partials.navbar', 'Supervising Teacher'],
    ];

    public static function prefix($user): string
    {
        abort_unless($user && isset(self::PREFIXES[$user->role]), 403);

        return self::PREFIXES[$user->role];
    }

    /** The "View all" page of this user. The Cooperating Teacher page keeps its own route name. */
    public static function allRoute($user): string
    {
        $prefix = self::prefix($user);

        return $user->role === 'cooperating_teacher' ? 'teacher.notifications.index' : "{$prefix}.notifications";
    }

    /** Data for the bell: unread count + the latest 5. */
    public static function bellData($user): array
    {
        $prefix = self::prefix($user);

        return [
            'unread' => $user->unreadNotifications()->count(),
            'items'  => $user->notifications()->latest()->limit(5)->get()->map(fn ($n) => [
                'id'      => $n->id,
                'title'   => $n->data['title'] ?? 'Notification',
                'message' => $n->data['message'] ?? '',
                'time'    => $n->created_at->diffForHumans(),
                'unread'  => $n->read_at === null,
                'url'     => route("{$prefix}.notifications.open", $n->id),
            ])->all(),
        ];
    }

    public function index(Request $request)
    {
        $user   = $request->user();
        $prefix = self::prefix($user);

        $unreadIds     = $user->unreadNotifications()->pluck('id')->all();
        $notifications = $user->notifications()->paginate(15);

        if ($unreadIds) {
            $user->unreadNotifications()->whereIn('id', $unreadIds)->update(['read_at' => now()]);
        }

        if (isset(self::NAVBARS[$user->role])) {
            [$navbar, $roleLabel] = self::NAVBARS[$user->role];

            return view('notifications.index', compact('notifications', 'unreadIds', 'navbar', 'roleLabel'));
        }

        return view("{$prefix}.notifications.index", compact('notifications', 'unreadIds'));
    }

    /** Polled by the bell every 30 seconds. */
    public function summary(Request $request)
    {
        return response()->json(self::bellData($request->user()));
    }

    /** Marks one notice read, then goes to its page. */
    public function open(Request $request, string $id)
    {
        $prefix       = self::prefix($request->user());
        $notification = $request->user()->notifications()->findOrFail($id);

        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return redirect($url && str_starts_with($url, url('/')) ? $url : route(self::allRoute($request->user())));
    }

    public function readAll(Request $request)
    {
        self::prefix($request->user());

        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    /** Saves this browser's push subscription. */
    public function subscribe(Request $request)
    {
        self::prefix($request->user());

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