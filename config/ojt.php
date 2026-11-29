<?php

return [
    'required_hours' => [
        'field_study' => (int) env('FIELD_STUDY_HOURS', 1),
        'internship'  => (int) env('INTERNSHIP_HOURS', 1),
    ],
];