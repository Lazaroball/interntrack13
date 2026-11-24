<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class FieldStudyFormReturned extends Notification
{
    public function __construct(
        public int $studentId,
        public string $studentName,
        public string $reason,
        public string $returnedBy,
    ) {}

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        return [
            'student_id'   => $this->studentId,
            'student_name' => $this->studentName,
            'reason'       => $this->reason,
            'returned_by'  => $this->returnedBy,
            'message'      => "{$this->returnedBy} returned the grading form of {$this->studentName} for changes. Please fix it and resubmit.",
            'url'          => route('teacher.field-study.form', $this->studentId),
        ];
    }
}