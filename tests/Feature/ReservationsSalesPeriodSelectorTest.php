<?php

namespace Tests\Feature;

use App\Services\Reports\ReservationsSales\ReservationsSalesPeriodService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesOpportunityDashboardRows;
use Tests\TestCase;

class ReservationsSalesPeriodSelectorTest extends TestCase
{
    use CreatesOpportunityDashboardRows;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_selector_generates_descending_madrid_months_without_future_months_or_duplicate_october(): void
    {
        $now = $this->setMadridNow('2026-12-04 12:00:00');
        $html = $this->get('/informes/reservas-ventas?period=october_2026')
            ->assertOk()
            ->getContent();

        $selectStart = strpos($html, '<select class="report-ui-select" id="period">');
        $selectEnd = strpos($html, '</select>', $selectStart);
        $this->assertNotFalse($selectStart);
        $this->assertNotFalse($selectEnd);

        preg_match_all(
            '/<option value="([^"]+)"[^>]*>([^<]+)<\/option>/u',
            substr($html, $selectStart, $selectEnd - $selectStart),
            $options,
        );

        $this->assertSame([
            'last_30_days',
            'current_month',
            'previous_month',
            '2026-12',
            '2026-11',
            'october_2026',
            '2026-09',
            '2026-08',
            '2026-07',
            '2026-06',
            '2026-05',
            '2026-04',
            '2026-03',
            '2026-02',
            '2026-01',
            'custom',
        ], $options[1]);
        $this->assertSame(1, substr_count($html, 'Octubre 2026'));
        $this->assertStringContainsString('Últimos 30 días', $html);
        $this->assertStringContainsString('Diciembre 2026', $html);
        $this->assertStringContainsString('Abril 2026', $html);
        $this->assertStringContainsString('Marzo 2026', $html);
        $this->assertStringContainsString('Febrero 2026', $html);
        $this->assertStringContainsString('Enero 2026', $html);
        $this->assertStringContainsString('value="october_2026" selected', $html);
        $this->assertSame('2026-12', app(ReservationsSalesPeriodService::class)->currentMonthKey($now));
    }

    public function test_selector_rolls_over_to_january_2027_without_rendering_february_in_advance(): void
    {
        $this->setMadridNow('2027-01-02 12:00:00');
        $html = $this->get('/informes/reservas-ventas')->assertOk()->getContent();

        $this->assertStringContainsString('value="2027-01"', $html);
        $this->assertStringNotContainsString('value="2027-02"', $html);
        $this->assertSame(1, substr_count($html, 'Enero 2027'));
        $this->assertSame(1, substr_count($html, 'Octubre 2026'));
    }

    #[DataProvider('monthlyIdentifiers')]
    public function test_monthly_identifiers_have_madrid_calendar_boundaries(
        string $identifier,
        string $monthKey,
        string $start,
        string $end,
    ): void {
        $this->setMadridNow('2026-12-04 12:00:00');
        $period = app(ReservationsSalesPeriodService::class)->forIdentifier($identifier);

        $this->assertNotNull($period);
        $this->assertSame($monthKey, $period['month_key']);
        $this->assertSame(ReservationsSalesPeriodService::TIMEZONE, $period['timezone']);
        $this->assertSame($start, $period['start']->toIso8601String());
        $this->assertSame($end, $period['end']->toIso8601String());
        $this->assertSame($period['start']->utc()->toIso8601String(), $period['datetime_start']->toIso8601String());
        $this->assertSame($period['end']->utc()->toIso8601String(), $period['datetime_end']->toIso8601String());
    }

    /** @return array<string, array{string,string,string,string}> */
    public static function monthlyIdentifiers(): array
    {
        return [
            'january' => ['2026-01', '2026-01', '2026-01-01T00:00:00+01:00', '2026-02-01T00:00:00+01:00'],
            'february' => ['2026-02', '2026-02', '2026-02-01T00:00:00+01:00', '2026-03-01T00:00:00+01:00'],
            'march' => ['2026-03', '2026-03', '2026-03-01T00:00:00+01:00', '2026-04-01T00:00:00+02:00'],
            'april' => ['2026-04', '2026-04', '2026-04-01T00:00:00+02:00', '2026-05-01T00:00:00+02:00'],
            'october alias' => ['october_2026', '2026-10', '2026-10-01T00:00:00+02:00', '2026-11-01T00:00:00+01:00'],
            'november' => ['2026-11', '2026-11', '2026-11-01T00:00:00+01:00', '2026-12-01T00:00:00+01:00'],
            'december' => ['2026-12', '2026-12', '2026-12-01T00:00:00+01:00', '2027-01-01T00:00:00+01:00'],
        ];
    }

    public function test_invalid_and_future_months_are_rejected_without_falling_back_to_last_30_days(): void
    {
        $this->setMadridNow('2026-12-04 12:00:00');

        foreach (['2027-01', '2026-13', '2026-00', '2025-12', 'not-a-month'] as $invalidPeriod) {
            $this->getJson('/informes/reservas-ventas/data/summary?period='.$invalidPeriod)
                ->assertStatus(422)
                ->assertJsonValidationErrors('period');

            $this->getJson('/informes/reservas-ventas?period='.$invalidPeriod)
                ->assertStatus(422)
                ->assertJsonValidationErrors('period');
        }
    }

    public function test_october_alias_and_canonical_month_share_one_period_and_comparison(): void
    {
        $this->setMadridNow('2026-12-04 12:00:00');

        $alias = $this->getJson('/informes/reservas-ventas/data/summary?period=october_2026')
            ->assertOk()
            ->json();
        $canonical = $this->getJson('/informes/reservas-ventas/data/summary?period=2026-10')
            ->assertOk()
            ->json();

        $this->assertSame(data_get($alias, 'periodo_actual'), data_get($canonical, 'periodo_actual'));
        $this->assertSame(data_get($alias, 'periodo_comparado'), data_get($canonical, 'periodo_comparado'));
        $this->assertSame('2026-10-01T00:00:00+02:00', data_get($alias, 'periodo_actual.technical.start_inclusive'));
        $this->assertSame('2026-11-01T00:00:00+01:00', data_get($alias, 'periodo_actual.technical.end_exclusive'));
    }

    public function test_march_period_propagates_dst_aware_exclusive_created_date_boundaries(): void
    {
        $this->setMadridNow('2026-12-04 12:00:00');
        $this->opportunityRow('006-march-before', ['created_date' => '2026-02-28 22:59:59']);
        $this->opportunityRow('006-march-start', ['created_date' => '2026-02-28 23:00:00']);
        $this->opportunityRow('006-march-end-included', ['created_date' => '2026-03-31 21:59:59']);
        $this->opportunityRow('006-march-end', ['created_date' => '2026-03-31 22:00:00']);

        $payload = $this->getJson('/informes/reservas-ventas/data/summary?period=2026-03')
            ->assertOk()
            ->json();

        $this->assertSame('2026-03-01', data_get($payload, 'periodo_actual.inicio'));
        $this->assertSame('2026-03-31', data_get($payload, 'periodo_actual.fin'));
        $this->assertSame('2026-03-01T00:00:00+01:00', data_get($payload, 'periodo_actual.technical.start_inclusive'));
        $this->assertSame('2026-04-01T00:00:00+02:00', data_get($payload, 'periodo_actual.technical.end_exclusive'));
        $this->assertSame('[start,end)', data_get($payload, 'periodo_actual.technical.semantics'));
        $this->assertSame('Europe/Madrid', data_get($payload, 'periodo_actual.technical.timezone'));
        $this->assertSame('2026-02-01', data_get($payload, 'periodo_comparado.inicio'));
        $this->assertSame('2026-02-28', data_get($payload, 'periodo_comparado.fin'));
        $this->assertSame(2, data_get($payload, 'kpis.oportunidades_totales'));
    }

    public function test_custom_period_keeps_explicit_inclusive_exclusive_bounds(): void
    {
        $this->setMadridNow('2026-12-04 12:00:00');
        $this->opportunityRow('006-custom-end-included', ['created_date' => '2026-04-30 23:59:59']);
        $this->opportunityRow('006-custom-next-month', ['created_date' => '2026-05-01 00:00:00']);

        $payload = $this->getJson('/informes/reservas-ventas/data/summary?'.http_build_query([
            'period' => 'custom',
            'current_start' => '2026-04-01',
            'current_end' => '2026-04-30',
            'comparison_start' => '2026-03-01',
            'comparison_end' => '2026-03-31',
        ]))->assertOk()->json();

        $this->assertSame('2026-05-01T00:00:00+00:00', data_get($payload, 'periodo_actual.technical.end_exclusive'));
        $this->assertSame('[start,end)', data_get($payload, 'periodo_actual.technical.semantics'));
        $this->assertSame(1, data_get($payload, 'kpis.oportunidades_totales'));
    }

    private function setMadridNow(string $value): CarbonImmutable
    {
        $now = CarbonImmutable::parse($value, ReservationsSalesPeriodService::TIMEZONE);
        CarbonImmutable::setTestNow($now);

        return $now;
    }
}
