<?php

return [
    'required_hours' => [
        'field_study' => (int) env('FIELD_STUDY_HOURS', 480),
        'internship'  => (int) env('INTERNSHIP_HOURS', 480),
    ],
];