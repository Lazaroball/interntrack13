<?php

return [
    'passing_grade' => 75,

    // Share of the final grade. Each stage adds up to 1.0.
    'weights' => [
        'field_study_1' => ['activities' => 1.0],                      // 100% coordinator
        'field_study_2' => ['activities' => 0.5, 'school' => 0.5],     // 50% coordinator, 50% Cooperating Teacher form
        'internship'    => ['activities' => 0.4, 'evaluators' => 0.6], // 40% coordinator, 60% (supervisor + other evaluators, averaged)
    ],
];