<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class StaffNotice extends Notification
{
    public function __construct(
        public string $title,
        public string $message,
        public ?string $url = null,
    ) {}

    /** Every active coordinator account. */
    public static function toCoordinators(string $title, string $message, ?string $url = null): void
    {
        self::toUsers(
            User::where('role', 'coordinator')->where('status', true)->get(),
            $title,
            $message,
            $url
        );
    }

    /** The given supervisors (Supervisor models). Accounts that are not active are skipped. */
    public static function toSupervisors($supervisors, string $title, string $message, ?string $url = null): void
    {
        $users = collect($supervisors)
            ->filter()
            ->map(fn ($supervisor) => $supervisor->user)
            ->filter(fn ($user) => $user && $user->status)
            ->unique('id');

        self::toUsers($users, $title, $message, $url);
    }

    public static function toSupervisor($supervisor, string $title, string $message, ?string $url = null): void
    {
        self::toSupervisors([$supervisor], $title, $message, $url);
    }

    /**
     * Never throws, so a failed push can never break the action that called it.
     * Inside a transaction the notice is sent only after it commits.
     */
    public static function toUsers($users, string $title, string $message, ?string $url = null): void
    {
        $users = collect($users)->filter()->values();

        if ($users->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($users, $title, $message, $url) {
            foreach ($users as $user) {
                try {
                    $user->notify(new static($title, $message, $url));
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });
    }

    public function via($notifiable): array
    {
        // The in-app notice is saved first, so it exists even if the push fails.
        $channels = ['database'];

        if (method_exists($notifiable, 'pushSubscriptions') && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function toArray($notifiable): array
    {
        return [
            'title'   => $this->title,
            'message' => $this->message,
            'url'     => $this->url,
        ];
    }

    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            ->icon(asset('images/CTE.jpg'))
            ->body($this->message)
            ->data(['url' => $this->url ?: url('/')]);
    }
}