<?php

namespace App\Services;

use App\Models\Coordinator;
use App\Models\Deployment;
use App\Models\PartnerSchool;
use App\Models\ProgramHead;
use App\Models\Scopes\ArchivedStudentScope;
use App\Models\Scopes\HideArchivedStudentRows;
use App\Models\StagePeriod;
use App\Models\Student;
use App\Models\SupervisingTeacher;
use Illuminate\Support\Collection;

/**
 * Reads the data for the InternTrack Reports (HTE lists, MOA list, coordinators, Annex C and D).
 * It only READS. Students who were archived after finishing are INCLUDED, because the reports
 * are about completed and implemented internships.
 */
class InternReportBuilder
{
    public const STAGES = ['Internship', 'Field Study', 'All'];

    /** Deployment statuses that count as "participating": placed and approved, or finished. */
    private const COUNTED = ['deployed', 'completed'];

    public function schoolYears(): Collection
    {
        return StagePeriod::schoolYearOptions();
    }

    public function cleanSchoolYear(?string $value): string
    {
        return $value !== null && preg_match('/^\d{4}-\d{4}$/', $value) ? $value : StagePeriod::currentSchoolYear();
    }

    public function cleanStage(?string $value): string
    {
        return in_array($value, self::STAGES, true) ? $value : 'Internship';
    }

    /** One row per placed student. */
    public function placements(string $schoolYear, string $stage): Collection
    {
        return Deployment::query()
            ->withoutGlobalScope(HideArchivedStudentRows::class)
            ->where('school_year', $schoolYear)
            ->whereIn('status', self::COUNTED)
            ->when($stage !== 'All', fn ($q) => $q->where('program', $stage))
            ->with([
                'student'       => fn ($q) => $q->withoutGlobalScope(ArchivedStudentScope::class),
                'partnerSchool' => fn ($q) => $q->with('cooperatingTeacher'),
            ])
            ->get()
            ->filter(fn ($d) => $d->student !== null && $d->partnerSchool !== null)
            ->sortBy(fn ($d) => mb_strtolower($d->partnerSchool->school_name . '|' . $d->student->last_name . '|' . $d->student->first_name))
            ->values();
    }

    /** HTE => its interns. */
    public function byHte(string $schoolYear, string $stage): Collection
    {
        return $this->placements($schoolYear, $stage)
            ->groupBy('partner_school_id')
            ->map(fn (Collection $rows) => [
                'school'  => $rows->first()->partnerSchool,
                'teacher' => $rows->first()->partnerSchool->cooperatingTeacher,
                'interns' => $rows,
            ])
            ->sortBy(fn ($g) => mb_strtolower($g['school']->school_name))
            ->values();
    }

    /** Every HTE with its MOA data and the number of interns it hosted in the school year. */
    public function moaList(string $schoolYear, string $stage): Collection
    {
        $counts = $this->placements($schoolYear, $stage)->countBy('partner_school_id');

        return PartnerSchool::query()
            ->orderBy('school_name')
            ->get()
            ->map(function (PartnerSchool $s) use ($counts) {
                $s->interns_count = (int) ($counts[$s->id] ?? 0);

                return $s;
            });
    }

    /** Overall coordinators, plus the Program Heads and Supervising Teachers of each program. */
    public function coordinators(): array
    {
        $heads    = ProgramHead::with(['programs', 'user'])->get();
        $teachers = SupervisingTeacher::with(['programs', 'user'])->get();

        $programs = $heads->flatMap->programList()
            ->merge($teachers->flatMap->programList())
            ->unique()
            ->sort()
            ->values();

        $perProgram = $programs->map(fn ($program) => [
            'program'  => $program,
            'heads'    => $heads->filter(fn ($h) => in_array($program, $h->programList(), true))->values(),
            'teachers' => $teachers->filter(fn ($t) => in_array($program, array_map('strtoupper', $t->programList()), true))->values(),
        ]);

        return [
            'coordinators' => Coordinator::with('user')->orderBy('last_name')->get(),
            'programs'     => $perProgram,
        ];
    }

    /** Numbers for Annex C. */
    public function annexC(string $schoolYear, string $stage): array
    {
        $rows = $this->placements($schoolYear, $stage);

        $gender = fn (Student $s) => match (strtolower((string) $s->gender)) {
            'male', 'm' => 'male',
            'female', 'f' => 'female',
            default => 'other',
        };

        $perProgram = $rows->groupBy(fn ($d) => $d->student->program)
            ->map(function (Collection $group, $program) use ($gender) {
                $by = $group->groupBy(fn ($d) => $gender($d->student))->map->count();

                return [
                    'program'   => $program,
                    'total'     => $group->count(),
                    'male'      => (int) ($by['male'] ?? 0),
                    'female'    => (int) ($by['female'] ?? 0),
                    'other'     => (int) ($by['other'] ?? 0),
                    'completed' => $group->where('status', 'completed')->count(),
                    'ongoing'   => $group->where('status', '!=', 'completed')->count(),
                    'htes'      => $group->pluck('partner_school_id')->unique()->count(),
                ];
            })
            ->sortBy('program')
            ->values();

        $schools = $rows->pluck('partnerSchool')->unique('id');

        return [
            'per_program' => $perProgram,
            'totals'      => [
                'students'  => $rows->count(),
                'male'      => $perProgram->sum('male'),
                'female'    => $perProgram->sum('female'),
                'other'     => $perProgram->sum('other'),
                'completed' => $perProgram->sum('completed'),
                'ongoing'   => $perProgram->sum('ongoing'),
                'htes'      => $schools->count(),
            ],
            'by_type'     => $schools->groupBy(fn ($s) => $s->school_type ?: 'Not specified')->map->count()->sortKeys(),
            'moa'         => [
                'active'  => $schools->filter(fn ($s) => $s->moa_status_display === 'active')->count(),
                'expired' => $schools->filter(fn ($s) => $s->moa_status_display === 'expired')->count(),
                'renewal' => $schools->filter(fn ($s) => $s->moa_status_display === 'renewal_needed')->count(),
            ],
            'hours'       => [
                'internship'  => (int) config('ojt.required_hours.internship'),
                'field_study' => (int) config('ojt.required_hours.field_study'),
            ],
        ];
    }
}
