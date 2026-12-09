<?php

return [
    'openrouter_key' => env('OPENROUTER_API_KEY'),
    'openrouter_models' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('OPENROUTER_TRANSLATION_MODELS', '')),
    ))),
];
