<?php

namespace App\Notifications;

use App\Models\SurpriseVisitRequest;
use Illuminate\Notifications\Notification;

class SurpriseVisitRequested extends Notification
{
    public function __construct(
        private SurpriseVisitRequest $request,
        private string $url,
    ) {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'message' => 'The coordinator requested a surprise visit at ' . ($this->request->partnerSchool?->school_name ?? 'a partner school') . '.',
            'reason'  => $this->request->note,
            'url'     => $this->url,
        ];
    }
}