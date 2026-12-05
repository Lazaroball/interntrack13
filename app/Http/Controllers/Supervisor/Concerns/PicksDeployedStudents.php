<?php

namespace App\Http\Controllers\Supervisor\Concerns;

use App\Models\ObservationSchedule;
use App\Models\Supervisor;
use Illuminate\Http\Request;

/**
 * Stage > Partner School > Program > Block > Students picker, shared by
 * the Observation (visits) page and the Final Observation & Evaluation page.
 */
trait PicksDeployedStudents
{
    /** Picker value for "All programs" / "All blocks". */
    protected string $pickAll = '__all__';

    /** Picker value for a student with no program / no block. */
    protected string $pickNone = '__none__';

    protected function supervisor(Request $request): Supervisor
    {
        return Supervisor::where('user_id', $request->user()->id)->firstOrFail();
    }

    /** Open (not completed, not cancelled) deployments of this supervisor. */
    protected function openDeployments(Supervisor $supervisor)
    {
        return $supervisor->deployments()
            ->with(['student', 'partnerSchool'])
            ->whereNull('completed_at')
            ->where('status', '!=', 'cancelled');
    }

    /** Student ids that already have an active (not cancelled) Internship final observation. */
    protected function finalObservationStudentIds(Supervisor $supervisor): array
    {
        return $supervisor->observationSchedules()
            ->internship()
            ->notCancelled()
            ->pluck('student_id')
            ->all();
    }

    /** Program / block value as used by the picker. */
    protected function pickerKey($value): string
    {
        $value = trim((string) $value);

        return $value === '' ? $this->pickNone : $value;
    }

    /**
     * Students for the picker.
     *  $stage      = only this deployment program (null = both)
     *  $markFinals = flag students that already have a final observation (they cannot be picked)
     */
    protected function studentOptions(Supervisor $supervisor, ?string $stage = null, bool $markFinals = false)
    {
        $scheduled = $markFinals ? $this->finalObservationStudentIds($supervisor) : [];

        return $this->openDeployments($supervisor)
            ->when($stage, fn ($q) => $q->where('program', $stage))
            ->get()
            ->filter(fn ($d) => $d->student)
            ->sortByDesc('id')
            ->unique(fn ($d) => $d->program . '|' . $d->student_id) // latest per stage
            ->map(fn ($d) => [
                'id'                => $d->student_id,
                'name'              => $d->student->full_name,
                'student_number'    => $d->student->student_number,
                'stage'             => $d->program,
                'school_id'         => (string) $d->partner_school_id,
                'school'            => $d->partnerSchool?->school_name ?? 'Cooperating school',
                'major'             => $this->pickerKey($d->student->program),
                'block'             => $this->pickerKey($d->student->block),
                'already_scheduled' => in_array($d->student_id, $scheduled, true),
            ])
            ->sortBy('name')
            ->values();
    }

    /**
     * The picked deployments of one stage that really belong to the chosen
     * School + Program + Block (latest deployment per student).
     */
    protected function pickedDeployments(Supervisor $supervisor, string $stage, int $schoolId, string $major, string $block, array $studentIds)
    {
        return $this->openDeployments($supervisor)
            ->where('program', $stage)
            ->whereIn('student_id', $studentIds)
            ->get()
            ->filter(fn ($d) => $d->student)
            ->sortByDesc('id')
            ->unique('student_id')
            ->filter(fn ($d) => (int) $d->partner_school_id === $schoolId
                && ($major === $this->pickAll || $this->pickerKey($d->student->program) === $major)
                && ($block === $this->pickAll || $this->pickerKey($d->student->block) === $block));
    }
}
