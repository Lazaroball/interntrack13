<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** The link a student clicks to prove the email address is theirs. Sent straight away (not queued). */
class VerifyStudentEmail extends Notification
{
    public const VALID_HOURS = 24;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(object $notifiable): string
    {
        // The signature covers only the path (not http/https or the domain), so the link keeps working
        // behind a hosting proxy and when APP_URL differs from the address the student opens.
        $path = URL::temporarySignedRoute(
            'student.email.verify',
            now()->addHours(self::VALID_HOURS),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->email)],
            absolute: false
        );

        $base = rtrim((string) config('app.url'), '/');

        return ($base !== '' ? $base : url('/')) . $path;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your InternTrack email')
            ->greeting('Hello!')
            ->line('Please confirm that this email address belongs to you. You will use it to reset your password if you forget it.')
            ->action('Verify my email', $this->url($notifiable))
            ->line('This link works for ' . self::VALID_HOURS . ' hours. If you did not create an InternTrack account, you can ignore this email.');
    }
}
