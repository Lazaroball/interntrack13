<?php

/*
| Notification texts for supervisors: [title, message].
| Placeholders in {braces} are filled in automatically. Change the words, keep the {names}.
| To switch a notice off, delete its line.
*/

return [
    // Placement (many students assigned in one go are sent as ONE notice)
    'deployment.assigned_one'  => ['New student assigned', '{student} was assigned to you at {school} ({program}).'],
    'deployment.assigned_many' => ['New students assigned', '{count} students were assigned to you.'],

    // Surprise visits (from the coordinator)
    'visit.requested' => ['Surprise visit request', 'The coordinator asked you to visit {school}. Note: {note}'],
    'visit.cancelled' => ['Surprise visit cancelled', 'The coordinator cancelled the surprise visit request for {school}.'],

    // Internship
    'internship.pass_requested' => ['Internship pass needed', 'The coordinator passed {student}. Your final pass is needed.'],
    'evaluation.reopened'       => ['Evaluation reopened', 'The coordinator reopened the evaluation of {student}. Reason: {reason} Please review and confirm it again.'],
    'evaluator.submitted'       => ['Evaluator grade submitted', '{evaluator} submitted a grade for {student}.'],
    'evaluator.edited'          => ['Evaluator grade updated', '{evaluator} updated the grade for {student}.'],

    // Reports
    'report.teacher' => ['New Cooperating Teacher report', '{reporter} sent a report about {school}: {subject}'],
];