<?php

return [
    'daily_automation_enabled' => (bool) env('CAMPAIGN_OPERATIONAL_DAILY_AUTOMATION_ENABLED', false),
    'daily_automation_auto_activate_enabled' => (bool) env('CAMPAIGN_OPERATIONAL_DAILY_AUTO_ACTIVATE_ENABLED', false),
    'daily_automation_allow_partial_publication_enabled' => (bool) env('CAMPAIGN_OPERATIONAL_DAILY_ALLOW_PARTIAL_PUBLICATION_ENABLED', false),
    'october_2026_enabled' => (bool) env('CAMPAIGN_OPERATIONAL_OCTOBER_2026_ENABLED', false),
    'november_2026_enabled' => (bool) env('CAMPAIGN_OPERATIONAL_NOVEMBER_2026_ENABLED', false),
    // Canonical YYYY-MM allowlist. The explicit `current` token enables only
    // the current Europe/Madrid month without adding a month-specific flag.
    // It is the only way to make the rolling current-month policy explicit.
    'enabled_months' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('CAMPAIGN_OPERATIONAL_ENABLED_MONTHS', ''))),
        static fn (string $month): bool => $month !== '',
    )),
    'legacy_month_flags' => [
        '2026-10' => 'campaign_operational.october_2026_enabled',
        '2026-11' => 'campaign_operational.november_2026_enabled',
    ],
];
