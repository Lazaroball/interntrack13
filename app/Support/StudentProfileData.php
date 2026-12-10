<?php

namespace App\Support;

use App\Models\Requirement;
use App\Models\RequirementDefinition;
use App\Models\Student;

/** Everything the shared student page needs, the same for every role that can open it. */
class StudentProfileData
{
    public static function for(Student $student): array
    {
        $student->loadMissing([
            'user',
            'deployments.partnerSchool',
            'deployments.supervisor',
            'deployments.coordinator',
            'internshipDeployment.partnerSchool',
            'internshipDeployment.supervisor',
            'fieldStudyGrades',
            'fieldStudySchoolGrade',
        ]);

        $isInternship = $student->is_internship_track;

        $fieldStudyTarget = (int) config('ojt.required_hours.field_study');
        $internshipTarget = (int) config('ojt.required_hours.internship');

        $fieldStudyPercent = Student::percent($student->field_study_hours, $fieldStudyTarget);
        $internshipPercent = Student::percent($student->internship_hours, $internshipTarget);

        // Requirement definitions: only for the current stage.
        $definitions = $isInternship
            ? collect()
            : RequirementDefinition::active()
                ->forStage('Field Study')
                ->appliesTo($student)
                ->orderByRaw("FIELD(phase, 'initial', 'ongoing')")
                ->orderBy('id')
                ->get();

        $internshipDefinitions = $isInternship
            ? RequirementDefinition::active()
                ->forStage('Internship')
                ->appliesTo($student)
                ->orderByRaw("FIELD(phase, 'initial', 'ongoing')")
                ->orderBy('id')
                ->get()
            : collect();

        // Initial requirements only (one file per definition). Ongoing
        // submissions are per week/day, so they must not overwrite this map.
        $submissions = Requirement::where('student_id', $student->id)
            ->whereNull('week_number')
            ->orderBy('id')
            ->get()
            ->keyBy('requirement_definition_id');

        // Ongoing files (per week/day), grouped by requirement definition
        $ongoingSubmissions = Requirement::where('student_id', $student->id)
            ->whereNotNull('week_number')
            ->get()
            ->groupBy('requirement_definition_id');

        // ── Grades and pass gates (the model is the single source of truth) ──
        $fieldStudyBlocker    = null;
        $fieldStudyBreakdown  = null;
        $internshipBlocker    = null;
        $internshipEvaluation = null;

        if ($isInternship) {
            $internshipBlocker    = $student->internshipPassBlocker();
            $internshipEvaluation = $student->confirmedInternshipEvaluation();
        } elseif (! $student->field_study_completed_at) {
            // One Pass Student button completes the whole Field Study.
            $fieldStudyBlocker   = $student->fieldStudyPassBlocker(2);
            $fieldStudyBreakdown = $student->fieldStudyBreakdown(2);
        }

        return compact(
            'student',
            'isInternship',
            'fieldStudyTarget',
            'internshipTarget',
            'fieldStudyPercent',
            'internshipPercent',
            'definitions',
            'internshipDefinitions',
            'submissions',
            'ongoingSubmissions',
            'fieldStudyBlocker',
            'fieldStudyBreakdown',
            'internshipBlocker',
            'internshipEvaluation'
        );
    }
}
