<?php

namespace Tests\Unit;

use App\Models\CommercialCommissionFinancialAttribution;
use App\Services\Reports\FinancialCommissions\FinancialCommissionAttributionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FinancialCommissionAttributionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_transition_closes_only_the_selected_portfolio_and_keeps_vn_independent(): void
    {
        $service = app(FinancialCommissionAttributionService::class);

        $new = $service->transition(
            'zona_cristina',
            'vo',
            '2027-01-01',
            'zona_cristina',
            'Cristina',
            'Retorno autorizado de la cartera VO.',
        );

        $this->assertSame('zona_cristina', $new->effective_responsible_key);
        $this->assertSame(
            '2027-01-01',
            $new->effective_from->toDateString(),
        );
        $previous = $new->newQuery()
            ->where('portfolio_key', 'zona_cristina')
            ->where('segment', 'vo')
            ->where('effective_from', '2026-12-01')
            ->firstOrFail();
        $this->assertSame('2027-01-01', $previous->effective_until->toDateString());
        $this->assertDatabaseHas('commercial_commission_financial_attributions', [
            'portfolio_key' => 'vn_financiado',
            'segment' => 'vn',
            'effective_from' => '2026-12-01',
            'effective_until' => null,
            'effective_responsible_key' => 'denisse_aguirre',
        ]);
    }

    public function test_transition_rejects_a_duplicate_effective_date(): void
    {
        $this->expectException(ValidationException::class);

        app(FinancialCommissionAttributionService::class)->transition(
            'zona_cristina',
            'vo',
            '2026-12-01',
            'zona_cristina',
            'Cristina',
            'No debe solaparse con la inicial.',
        );
    }

    public function test_period_index_resolves_the_operation_date_with_an_exclusive_end_and_keeps_vn_independent(): void
    {
        $service = app(FinancialCommissionAttributionService::class);
        $service->transition(
            'zona_cristina',
            'vo',
            '2027-06-15',
            'zona_cristina',
            'Cristina',
            'Retorno futuro sintético para validar la frontera temporal.',
        );

        $index = $service->periodIndex('2027-06-01', '2027-07-01');

        $this->assertSame(
            'denisse_aguirre',
            $service->resolve($index, 'zona_cristina', 'vo', '2027-06-14')?->effective_responsible_key,
        );
        $this->assertSame(
            'zona_cristina',
            $service->resolve($index, 'zona_cristina', 'vo', '2027-06-15')?->effective_responsible_key,
        );
        $this->assertSame(
            'denisse_aguirre',
            $service->resolve($index, 'vn_financiado', 'vn', '2027-06-15')?->effective_responsible_key,
        );
        $this->assertSame([], $index['overlaps']);
        $this->assertSame([], $index['invalid']);
    }

    public function test_invalid_interval_is_rejected_before_it_can_be_used_in_a_report(): void
    {
        $this->expectException(ValidationException::class);

        CommercialCommissionFinancialAttribution::query()->create([
            'portfolio_key' => 'zona_cristina',
            'segment' => 'vo',
            'effective_responsible_key' => 'zona_cristina',
            'effective_responsible_label' => 'Cristina',
            'effective_from' => '2027-01-02',
            'effective_until' => '2027-01-01',
            'reason' => 'Intervalo inválido de prueba.',
        ]);
    }

    public function test_empty_or_reversed_period_ranges_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(FinancialCommissionAttributionService::class)->periodIndex(
            CarbonImmutable::parse('2027-07-01'),
            CarbonImmutable::parse('2027-07-01'),
        );
    }
}
