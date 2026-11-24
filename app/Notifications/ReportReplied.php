<?php

namespace App\Notifications;

use App\Models\HeadUnavailabilityReport;
use Illuminate\Notifications\Notification;

class ReportReplied extends Notification
{
    public function __construct(
        private HeadUnavailabilityReport $report,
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
            'message' => 'The coordinator replied to your report: ' . $this->report->subject,
            'reason'  => $this->report->coordinator_note,
            'url'     => $this->url,
        ];
    }
}