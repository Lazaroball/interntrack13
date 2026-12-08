<?php

/*
| One place for every student notification text: [title, message].
| Placeholders in {braces} are filled in automatically. Change the words, keep the {names}.
*/

return [
    // Requirements
    'requirement.approved' => ['Requirement approved', 'Your requirement "{name}" was approved. It is now locked.'],
    'requirement.rejected' => ['Requirement needs correction', 'Your requirement "{name}" needs correction. Reason: {reason}'],

    // Stage acceptance
    'stage.accepted'   => ['Accepted for {stage}', 'You have been accepted for {stage}. You may now select a partner school.'],
    'stage.incomplete' => ['{stage} requirements incomplete', 'Some of your {stage} requirements are still pending.'],
    'stage.rejected'   => ['{stage} needs correction', 'Some {stage} documents need correction.'],

    // Deployment
    'deployment.approved'  => ['Deployment approved', 'You have been deployed at {school}. Your supervisor is {supervisor}.'],
    'deployment.cancelled' => ['Deployment cancelled', 'Your {program} deployment was cancelled. You can choose a school again.'],

    // Completion and grades
    'completed.fs1'        => ['Field Study 1 completed', 'Congratulations! You have completed Field Study 1.'],
    'completed.fs'         => ['Field Study completed', 'Congratulations! You have completed Field Study.'],
    'completed.internship' => ['Internship passed', 'Your coordinator and supervisor have both passed you.'],
    'grades.released'      => ['Grades released', 'Your Internship evaluation is now available.'],

    // Attendance (Teaching Hours)
    'attendance.timein_accepted'  => ['Time In accepted', 'Your Time In on {date} was accepted.'],
    'attendance.timein_cancelled' => ['Time In cancelled', 'Your Time In on {date} was cancelled. Reason: {reason}'],
    'attendance.timeout_accepted' => ['Hours counted', 'Your Time Out on {date} was accepted. {hours} hours counted.'],
    'attendance.timeout_rejected' => ['Time Out rejected', 'Your Time Out on {date} was rejected. Reason: {reason}'],
    'attendance.timeout_returned' => ['Attendance returned', 'Your attendance on {date} was returned for review. Reason: {reason}'],
    'attendance.paused'           => ['Session paused', 'Your session on {date} was paused. {hours} hours counted. Time In again to continue.'],
    'attendance.expired'          => ['Attendance expired', 'Your attendance on {date} was not reviewed in time and is now with the coordinator.'],
    'attendance.expired_accepted' => ['Attendance accepted', 'The coordinator accepted your attendance on {date}. {hours} hours counted.'],
    'attendance.expired_rejected' => ['Attendance rejected', 'The coordinator rejected your attendance on {date}. Reason: {reason}'],
    'attendance.recorded'         => ['Attendance recorded', 'Your attendance on {date} was recorded for you. {hours} hours counted.'],
    'attendance.recorded_pending' => ['Attendance recorded', 'Your attendance on {date} was recorded for you and is waiting for the Cooperating Teacher to confirm.'],

    // Student Head
    'head.assigned' => ['Student Head assignment', 'You were assigned as Student Head.'],
    'head.ended'    => ['Student Head role ended', 'Your Student Head assignment has ended.'],

        // Activities
    'activity.graded'   => ['Activity graded', 'Your activity "{name}" was checked: {points}/{max} points.'],
    'activity.returned' => ['Activity sent back', 'Your activity "{name}" was sent back. Reason: {reason}'],

    // Supervisor visits and observations
    'schedule.set' => ['Visit scheduled', 'A supervisor visit is scheduled on {date}{time} at {venue}.'],

    // Field Study forms and requests
    'fsform.confirmed'   => ['Field Study grade confirmed', 'The school grade from your Cooperating Teacher was confirmed by the coordinator.'],
    'fsrequest.rejected' => ['Field Study request rejected', 'Your Field Study completion request was rejected.'],
];