<?php

return [
    'closure_source_max_age_hours' => (int) env('COMMISSIONS_CLOSURE_SOURCE_MAX_AGE_HOURS', 48),
    // Must be set only after business validation. Semantic employment fields
    // require metadata evidence; CreatedDate is a separate, explicit
    // commission-seniority exception and is accepted only when configured
    // literally as CreatedDate.
    'salesforce_employment_date_field' => env('SALESFORCE_COMMISSIONS_EMPLOYMENT_DATE_FIELD'),
    'purchase_rentability_field' => env('SALESFORCE_COMMISSIONS_PURCHASE_RENTABILITY_FIELD', 'informe_rentabilidad'),
    'sale_management_field' => env('SALESFORCE_COMMISSIONS_SALE_MANAGEMENT_FIELD', 'gestion_de_venta'),
    // Special financial rules use stable responsible keys and explicit zones.
    // Opportunity owners are commercial users and must not select these rules.
    'financial_special_responsible_net_commission_percentages' => [
        'zona_nuria' => [
            'label' => 'Nuria Moracho',
            'zone_name' => 'Zona Nuria',
            'effective_from' => '2026-06-01',
            'percent' => 0.005,
        ],
        'zona_irene' => [
            'label' => 'Irene Simon',
            'zone_name' => 'Zona Irene',
            'effective_from' => '2026-06-01',
            'percent' => 0.005,
        ],
    ],
    // The local fields are deliberately not populated by the Salesforce sync
    // until Finance provides a verified report/metadata contract. Keeping this
    // flag closed by default prevents a heuristic from becoming definitive.
    'financial_vehicle_classification' => [
        'effective_from' => '2026-12-01',
        'contract_verified' => (bool) env('SALESFORCE_FINANCIAL_VEHICLE_CLASSIFICATION_VERIFIED', false),
        'allowed_segments' => ['vn', 'vo'],
        'allowed_financing_statuses' => ['financed', 'not_financed'],
        // These are exact Product2.Family picklist values from the verified
        // Salesforce contract. The resolver trims and compares case
        // insensitively, but never performs approximate matching.
        'product_family_values' => [
            'vn' => ['Nuevo'],
            'vo' => ['Ocasión', 'Seminuevo'],
        ],
        // Salesforce can return a retrieved Product2 relation with Family
        // explicitly null/empty. That evidence is VO only when the relation
        // itself was returned (or its lookup id is present); absent or
        // incomplete relations remain pending.
        'empty_family_maps_to_vo' => true,
        'empty_family_requires_retrieved_relation' => true,
    ],
];
