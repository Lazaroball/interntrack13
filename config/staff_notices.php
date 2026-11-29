<?php

/*
| Notification texts for staff (coordinator now, supervisor later): [title, message].
| Placeholders in {braces} are filled in automatically. Change the words, keep the {names}.
| To switch a notice off, delete its line.
*/

return [
    // Requirements: only when ALL required documents are in, or when a document is resubmitted
    'requirement.ready_initial'  => ['{stage} requirements ready to check', '{student} submitted all required {stage} requirements.'],
    'requirement.ready_terminal' => ['{stage} final requirements ready to check', '{student} submitted all required final {stage} requirements.'],
    'requirement.resubmitted'    => ['Requirement resubmitted', '{student} resubmitted "{name}" ({stage}).'],

    // Activities
    'activity.submitted'   => ['Activity submitted', '{student} submitted "{name}" ({stage}).'],
    'activity.resubmitted' => ['Activity resubmitted', '{student} resubmitted "{name}" ({stage}).'],

    // Deployment
    'deployment.requested' => ['Deployment waiting for approval', '{student} chose {school} for {program}.'],
    'deployment.changed'   => ['School preference changed', '{student} changed the preferred school to {school} ({program}).'],

    // Field Study
    'fsrequest.created'  => ['Field Study completion request', '{student} requested Field Study completion.'],
    'fsform.submitted'   => ['Grading form submitted', 'The Cooperating Teacher submitted the Field Study grade of {student}.'],
    'fsform.resubmitted' => ['Grading form resubmitted', 'The Cooperating Teacher fixed and resubmitted the Field Study grade of {student}.'],

    // Internship
    'evaluation.confirmed' => ['Evaluation ready to confirm', 'The supervisor confirmed the Internship evaluation of {student}.'],
    'internship.completed' => ['Internship completed', '{student} was passed by the supervisor and completed the Internship.'],

    // Attendance (many expiries in one go are sent as ONE notice)
    'attendance.expired_one'  => ['Attendance expired', 'An attendance entry of {student} expired and needs your decision.'],
    'attendance.expired_many' => ['Attendance expired', '{count} attendance entries expired and need your decision.'],

    // Reports and Student Heads
    'report.head_unavailable' => ['Student Head unavailable', '{reporter} reported the Student Head as unavailable ({reason}) at {school}, {program} Block {block}.'],
    'report.new'              => ['New report', '{reporter_role} {reporter}: {subject}'],
    'head.flagged'            => ['Student Head slot needs a new head', '{student} is no longer the Student Head at {school} ({program}, Block {block}). Assign a new one.'],
];