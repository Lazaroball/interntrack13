<?php

return [
    // log = write to storage/logs only (for testing), textbee = send through your Android phone.
    'driver' => env('SMS_DRIVER', 'textbee'),

    // Shown at the start of every text.
    'prefix' => env('SMS_PREFIX', 'InternTrack'),

    // true = a text is sent right after the page answers (no waiting, no cron needed). false = only sms:flush sends.
    'send_after_response' => env('SMS_SEND_AFTER_RESPONSE', true),

    'timezone' => 'Asia/Manila',

    // A single text is 160 characters. Longer messages are cut so one event costs one text.
    'max_length' => 160,

    // The events that may be sent as a text (the admin can switch each one off on the SMS page).
    // Keys match config/student_notices.php and config/role_notices.php.
    'events' => [
        'stage.accepted'        => 'Accepted for Field Study or Internship',
        'stage.rejected'        => 'Stage documents rejected',
        'deployment.approved'   => 'Deployed to a partner school',
        'deployment.cancelled'  => 'Deployment cancelled',
        'schedule.set'          => 'Visit or observation scheduled',
        'requirement.rejected'  => 'Requirement returned for correction',
        'stage.incomplete'      => 'Stage requirements incomplete',
        'student.stage_ending'  => 'Stage ends in 7 days (only students who still have missing requirements)',
        'student.stage_grace'   => 'Last day of the closing week (only students who have not finished)',
    ],

    'textbee' => [
        'api_key'   => env('TEXTBEE_API_KEY'),
        'device_id' => env('TEXTBEE_DEVICE_ID'),
    ],
];
