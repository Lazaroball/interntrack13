<?php

namespace App\Http\Controllers\SupervisingTeacher;

use App\Http\Controllers\Coordinator\DtrReviewController as BaseDtrReviewController;
use App\Http\Controllers\SupervisingTeacher\Concerns\CurrentSupervisingTeacher;

/** The Daily Time Records of the Supervising Teacher's programs: checks Field Study, only views Internship. */
class DtrReviewController extends BaseDtrReviewController
{
    use CurrentSupervisingTeacher;

    protected function rp(): string
    {
        return 'supervising-teacher.dtr';
    }

    protected function role(): string
    {
        return 'supervising_teacher';
    }

    protected function roleLabel(): string
    {
        return 'Supervising Teacher';
    }

    protected function navbar(): string
    {
        return 'supervising-teacher.partials.navbar';
    }

    protected function reviewerName(): string
    {
        return $this->st()->full_name . ' (Supervising Teacher)';
    }
}
