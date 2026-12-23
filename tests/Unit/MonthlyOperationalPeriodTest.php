<?php

namespace Tests\Unit;

use App\Services\Reports\MonthlyOperationalPeriod;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class MonthlyOperationalPeriodTest extends TestCase
{
    public function test_leads_allowlist_merges_future_months_with_historical_flags_without_changing_aliases(): void
    {
        config()->set([
            'salesforce.interest_provisional_enabled_months' => ['2026-12', '2027-01', 'not-a-month', '2026-09'],
            'salesforce.october_2026_provisional_enabled' => true,
            'salesforce.november_2026_provisional_enabled' => false,
        ]);

        $this->assertSame(['2026-10', '2026-12', '2027-01'], MonthlyOperationalPeriod::enabledMonths(MonthlyOperationalPeriod::LEADS));
        $this->assertSame(['october_2026', '2026-12', '2027-01'], MonthlyOperationalPeriod::enabledIdentifiers(MonthlyOperationalPeriod::LEADS));
        $this->assertSame('2026-10', MonthlyOperationalPeriod::forIdentifier('october_2026', MonthlyOperationalPeriod::LEADS)['month_key']);
        $this->assertSame('2026-12', MonthlyOperationalPeriod::forIdentifier('2026-12', MonthlyOperationalPeriod::LEADS)['month_key']);
        $this->assertNull(MonthlyOperationalPeriod::forIdentifier('december_2026', MonthlyOperationalPeriod::LEADS));
    }

    public function test_campaigns_use_the_canonical_allowlist_and_do_not_infer_months_from_new_flag_names(): void
    {
        config()->set([
            'campaign_operational.enabled_months' => ['2026-12', '2027-01', '2026-09'],
            'campaign_operational.october_2026_enabled' => false,
            'campaign_operational.november_2026_enabled' => true,
        ]);

        $this->assertSame(['2026-11', '2026-12', '2027-01'], MonthlyOperationalPeriod::enabledMonths(MonthlyOperationalPeriod::CAMPAIGNS));
        $this->assertTrue(MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, '2026-12'));
        $this->assertFalse(MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, 'december_2026'));
        $this->assertSame('2026-12', MonthlyOperationalPeriod::forMonth('2026-12', MonthlyOperationalPeriod::CAMPAIGNS)['month_key']);
    }

    public function test_explicit_current_token_tracks_the_madrid_month_without_month_specific_configuration(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-15 12:00:00', 'Europe/Madrid'));
        config()->set([
            'salesforce.interest_provisional_enabled_months' => ['current'],
            'salesforce.october_2026_provisional_enabled' => false,
            'salesforce.november_2026_provisional_enabled' => false,
            'campaign_operational.enabled_months' => ['current'],
            'campaign_operational.october_2026_enabled' => false,
            'campaign_operational.november_2026_enabled' => false,
        ]);

        try {
            $this->assertSame(['2027-01'], MonthlyOperationalPeriod::enabledMonths(MonthlyOperationalPeriod::LEADS));
            $this->assertSame(['2027-01'], MonthlyOperationalPeriod::enabledMonths(MonthlyOperationalPeriod::CAMPAIGNS));
            $this->assertTrue(MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, '2027-01'));
            $this->assertFalse(MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, '2026-12'));
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
