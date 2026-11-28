<?php

namespace App\Notifications;

use App\Models\Student;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class StudentNotice extends Notification
{
    public function __construct(
        public string $title,
        public string $message,
        public ?string $url = null,
    ) {}

    /**
     * The one way to notify a student. It never throws, so a failed push
     * can never break the action that called it. If the action runs inside
     * a transaction, the notice is sent only after it commits.
     */
    public static function send(?Student $student, string $title, string $message, ?string $url = null): void
    {
        $user = $student?->user;

        if (! $user) {
            return;
        }

        $url ??= route('student.notifications');

        DB::afterCommit(function () use ($user, $title, $message, $url) {
            try {
                $user->notify(new static($title, $message, $url));
            } catch (\Throwable $e) {
                report($e);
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
            ->data(['url' => $this->url ?: route('student.notifications')]);
    }
}