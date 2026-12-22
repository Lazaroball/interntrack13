<?php

namespace App\Services;

use App\Models\CooperatingTeacher;
use App\Models\DailyLog;
use App\Models\Deployment;
use App\Models\DtrSubmission;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

/**
 * The Daily Time Record (DTR) of one student for one stage (Field Study or Internship).
 * It lists the days that were confirmed and counted, with the hours of each day and the total,
 * and it is signed by the student and by the Cooperating Teacher at the end of the stage.
 */
class DtrReport
{
    public const STAGES = ['Field Study', 'Internship'];

    /** The stage asked for, or the stage of the student's latest deployment. */
    public static function stageFor(Student $student, ?string $stage): string
    {
        if (in_array($stage, self::STAGES, true)) {
            return $stage;
        }

        $latest = $student->deployments()->whereIn('program', self::STAGES)->latest('id')->value('program');

        return $latest ?: 'Field Study';
    }

    private static function date(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param  int|null $schoolId  limit to one partner school (the Cooperating Teacher's own school)
     */
    public static function build(Student $student, ?string $stage = null, ?string $from = null, ?string $to = null, ?int $schoolId = null): array
    {
        $stage = self::stageFor($student, $stage);
        $from  = self::date($from);
        $to    = self::date($to);

        $deployments = Deployment::with('partnerSchool')
            ->where('student_id', $student->id)
            ->where('program', $stage)
            ->where('status', '!=', 'cancelled')
            ->when($schoolId, fn ($q) => $q->where('partner_school_id', $schoolId))
            ->get();

        $logs = DailyLog::with(['timeInReviewer', 'timeOutReviewer', 'timeInTeacher', 'timeOutTeacher'])
            ->where('student_id', $student->id)
            ->where('status', DailyLog::STATUS_COMPLETED)
            ->whereIn('deployment_id', $deployments->pluck('id'))
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to))
            ->orderBy('date')->orderBy('id')
            ->get();

        $deployment = $deployments->sortByDesc('id')->first();
        $school     = $deployment?->partnerSchool;

        $teacher = $school
            ? CooperatingTeacher::where('partner_school_id', $school->id)->where('status', true)->orderBy('id')->first()
            : null;

        $required = (int) config('ojt.required_hours.' . ($stage === 'Internship' ? 'internship' : 'field_study'));
        $total    = round((float) $logs->sum('hours_rendered'), 2);

        $submission = DtrSubmission::forStudent($student, $stage);

        return [
            'submission' => $submission,
            'signature'  => $submission?->signatureDataUrl(),
            'student'  => $student,
            'stage'    => $stage,
            'school'   => $school?->school_name,
            'teacher'  => $teacher?->full_name,
            'from'     => $from,
            'to'       => $to,
            'logs'     => $logs,
            'total'    => $total,
            'required' => $required,
            'hei'      => config('ojt.hei_name') ?: 'Urdaneta City University',
        ];
    }

    /** The counted hours of one student and stage (all schools, whole stage). */
    public static function countedHours(Student $student, string $stage): float
    {
        $ids = Deployment::where('student_id', $student->id)->where('program', $stage)
            ->where('status', '!=', 'cancelled')->pluck('id');

        return round((float) DailyLog::where('student_id', $student->id)
            ->where('status', DailyLog::STATUS_COMPLETED)->whereIn('deployment_id', $ids)->sum('hours_rendered'), 2);
    }

    /** Number of counted days of one student and stage. */
    public static function countedDays(Student $student, string $stage): int
    {
        $ids = Deployment::where('student_id', $student->id)->where('program', $stage)
            ->where('status', '!=', 'cancelled')->pluck('id');

        return DailyLog::where('student_id', $student->id)
            ->where('status', DailyLog::STATUS_COMPLETED)->whereIn('deployment_id', $ids)->count();
    }

    public static function pdf(Student $student, ?string $stage = null, ?string $from = null, ?string $to = null, ?int $schoolId = null)
    {
        $data = self::build($student, $stage, $from, $to, $schoolId);

        return Pdf::loadView('dtr.pdf', $data)
            ->setPaper('a4', 'portrait')
            ->stream('DTR-' . $student->student_number . '-' . str_replace(' ', '', $data['stage']) . '.pdf');
    }
}
