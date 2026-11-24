<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class FieldStudyGradeCorrected extends Notification
{
    public function __construct(
        public int $studentId,
        public string $studentName,
        public ?float $oldGrade,
        public float $newGrade,
        public string $reason,
        public string $correctedBy,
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
            'old_grade'    => $this->oldGrade,
            'new_grade'    => $this->newGrade,
            'reason'       => $this->reason,
            'corrected_by' => $this->correctedBy,
            'message'      => "{$this->correctedBy} corrected the school grade of {$this->studentName} from "
                              . number_format((float) $this->oldGrade, 2) . ' to ' . number_format($this->newGrade, 2) . '.',
            'url'          => route('teacher.field-study.form', $this->studentId),
        ];
    }
}