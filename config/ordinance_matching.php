<?php

return [
    'category_weight' => 40,
    'regulatory_scope_weight' => 20,
    'category_aliases' => [
        'dumping' => ['litter'],
    ],
    'word_type_weights' => [
        'verb' => 16,
        'location' => 12,
        'modifier' => 8,
        'noun' => 4,
    ],
    'word_type_labels' => [
        'verb' => 'Action Word / Verb',
        'location' => 'Location Word',
        'modifier' => 'Time / Severity Modifier',
        'noun' => 'Core Noun',
    ],
    'thresholds' => [
        'minimum' => 60,
        'medium' => 55,
        'high' => 80,
    ],
];
