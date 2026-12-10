<?php

return [
    // Printed at the top of the InternTrack Reports (HEI_NAME in .env). Left empty = no line.
    'hei_name' => env('HEI_NAME'),

    'required_hours' => [
        'field_study' => (int) env('FIELD_STUDY_HOURS', 480),
        'internship'  => (int) env('INTERNSHIP_HOURS', 480),
    ],
];