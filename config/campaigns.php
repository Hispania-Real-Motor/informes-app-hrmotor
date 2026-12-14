<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Campaign business scopes
    |--------------------------------------------------------------------------
    |
    | These are provider account identities, not campaign-name conventions.
    | Keep the identifiers as strings: Google and Meta identifiers can exceed
    | PHP's safe integer range and must never be coerced to numbers.
    |
    */
    'business_scopes' => [
        'hr_motor' => [
            'label' => 'HR Motor',
            'accounts' => [
                'meta' => ['404401023373564'],
                'google_ads' => ['8747183148'],
            ],
            'commercial_metrics' => true,
        ],
        'hr_new_cars' => [
            'label' => 'HR New Cars',
            'accounts' => [
                'meta' => ['3255621857981389'],
                'google_ads' => ['5150085797'],
            ],
            'commercial_metrics' => false,
        ],
        'hr_renting' => [
            'label' => 'HR Renting',
            'accounts' => [
                'meta' => ['3623386994636303'],
                'google_ads' => ['4939488700'],
            ],
            'commercial_metrics' => false,
        ],
        'consolidated' => [
            'label' => 'Consolidado',
            'accounts' => [],
            'commercial_metrics' => false,
        ],
    ],

    'google_mcc_id' => '7316178854',
];
