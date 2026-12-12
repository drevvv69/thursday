<?php

return [
    'category_weight' => 50,
    'category_aliases' => [
        'dumping' => ['litter'],
    ],
    'word_type_weights' => [
        'verb' => 20,
        'location' => 15,
        'modifier' => 10,
        'noun' => 5,
    ],
    'word_type_labels' => [
        'verb' => 'Action Word / Verb',
        'location' => 'Location Word',
        'modifier' => 'Time / Severity Modifier',
        'noun' => 'Core Noun',
    ],
    'word_type_breakdown_labels' => [
        'verb' => 'Action',
        'location' => 'Location',
        'modifier' => 'Modifier',
        'noun' => 'Core noun',
    ],
    'thresholds' => [
        'minimum' => 30,
        'medium' => 55,
        'high' => 80,
    ],
];
