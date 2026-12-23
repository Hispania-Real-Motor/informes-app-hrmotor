<?php

namespace Tests\Feature;

use App\Services\Reports\MonthlyOperationalPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonthlyOperationalPeriodCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_build_command_reaches_evidence_validation_for_configured_december(): void
    {
        config()->set('campaign_operational.enabled_months', ['2026-12']);

        $this->artisan('campaigns:build-operational-attribution', ['month' => '2026-12', '--confirm' => true])
            ->expectsOutput('No se preparó una nueva atribución. Revise las fuentes y el estado administrativo de forma segura.')
            ->assertFailed();
    }

    public function test_campaign_activate_command_reaches_run_validation_for_configured_january(): void
    {
        config()->set('campaign_operational.enabled_months', ['2027-01']);

        $this->artisan('campaigns:activate-operational-attribution', [
            'month' => '2027-01', 'run' => '42', '--confirm' => true,
        ])->expectsOutput('No se activó la atribución. Revise la evidencia administrativa de forma segura.')
            ->assertFailed();
    }

    public function test_campaign_build_command_rejects_december_without_the_canonical_allowlist(): void
    {
        config()->set([
            'campaign_operational.enabled_months' => [],
            'campaign_operational.october_2026_enabled' => false,
            'campaign_operational.november_2026_enabled' => false,
        ]);

        $this->artisan('campaigns:build-operational-attribution', ['month' => '2026-12', '--confirm' => true])
            ->expectsOutput('Indique un mes operacional YYYY-MM habilitado y --confirm.')
            ->assertFailed();
    }

    public function test_campaign_activate_command_rejects_a_future_month_without_the_canonical_allowlist(): void
    {
        config()->set('campaign_operational.enabled_months', []);

        $this->artisan('campaigns:activate-operational-attribution', [
            'month' => '2027-01', 'run' => '42', '--confirm' => true,
        ])->expectsOutput('Indique un mes operacional YYYY-MM habilitado, un run positivo y --confirm.')
            ->assertFailed();
    }

    public function test_operational_interest_projection_command_rejects_a_future_month_without_the_same_contract(): void
    {
        config()->set('campaign_operational.enabled_months', []);

        $this->artisan('reports:project-operational-interest-kpis', [
            'month' => '2027-01', '--confirm' => true,
        ])->expectsOutput('An enabled YYYY-MM operational month and --confirm are required.')
            ->assertFailed();
    }

    public function test_current_token_resolves_december_and_january_without_reusing_the_previous_month(): void
    {
        config()->set('campaign_operational.enabled_months', ['current']);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-23 10:00:00', 'Europe/Madrid'));
        $this->assertSame(['2026-12'], MonthlyOperationalPeriod::enabledMonths(MonthlyOperationalPeriod::CAMPAIGNS));

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-03 10:00:00', 'Europe/Madrid'));
        $this->assertSame(['2027-01'], MonthlyOperationalPeriod::enabledMonths(MonthlyOperationalPeriod::CAMPAIGNS));
        $this->assertTrue(MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, '2027-01'));
        $this->assertFalse(MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, '2026-12'));

        CarbonImmutable::setTestNow();
    }
}
