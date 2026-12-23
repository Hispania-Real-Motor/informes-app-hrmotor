<?php

namespace App\Services\Reports\FinancialCommissions;

use App\Models\SalesforceOpportunity;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Read-only reconciliation of the local evidence used by VN/VO commissions.
 *
 * The service never calls Salesforce and never changes opportunities,
 * snapshots, closures or attribution periods. Product2.Family is read from the
 * raw payload already persisted by the opportunity synchronizer.
 */
class FinancialVehicleClassificationDiagnosticService
{
    private const ZONE_PORTFOLIOS = [
        'zona carlos' => ['key' => 'zona_carlos', 'label' => 'Carlos'],
        'zona cristina' => ['key' => 'zona_cristina', 'label' => 'Cristina'],
        'zona irene' => ['key' => 'zona_irene', 'label' => 'Irene'],
        'zona nuria' => ['key' => 'zona_nuria', 'label' => 'Nuria'],
    ];

    public function __construct(
        private readonly FinancialCommissionAttributionService $attributions,
    ) {}

    /**
     * @return array{from: string, to: string, operations_count: int, family_values: array<int, array<string, mixed>>, financing_statuses: array<int, array<string, mixed>>, totals: array<string, float>, operations: array<int, array<string, mixed>>, attribution_diagnostics: array<string, mixed>}
     */
    public function diagnose(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = CarbonImmutable::parse($from)->startOfDay();
        $to = CarbonImmutable::parse($to)->startOfDay();
        if (! $to->greaterThan($from)) {
            throw ValidationException::withMessages(['period' => 'El final exclusivo debe ser posterior al inicio.']);
        }

        $operations = SalesforceOpportunity::query()
            ->select([
                'salesforce_id', 'cv_signed_date', 'financial_zone', 'owner_delegation',
                'financial_vehicle_segment', 'financial_financing_status', 'importe_financiado',
                'financial_commission', 'financial_discount', 'garantia_total', 'raw_payload',
            ])
            ->where('cv_signed_date', '>=', $from->toDateString())
            ->where('cv_signed_date', '<', $to->toDateString())
            ->orderBy('cv_signed_date')
            ->orderBy('salesforce_id')
            ->get();

        $attributionIndex = $this->attributions->periodIndex($from, $to);
        $rows = $operations->map(fn (SalesforceOpportunity $operation): array => $this->operationRow($operation, $attributionIndex))
            ->values();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'operations_count' => $rows->count(),
            'family_values' => $this->familyValues($rows),
            'financing_statuses' => $this->financingStatuses($rows),
            'totals' => [
                'importe_financiado' => $this->sumNumeric($rows, 'importe_financiado'),
                'financial_commission' => $this->sumNumeric($rows, 'financial_commission'),
                'financial_discount' => $this->sumNumeric($rows, 'financial_discount'),
                'garantia_total' => $this->sumNumeric($rows, 'garantia_total'),
            ],
            'operations' => $rows->all(),
            'attribution_diagnostics' => [
                'overlaps' => $attributionIndex['overlaps'] ?? [],
                'invalid' => $attributionIndex['invalid'] ?? [],
                'source' => 'commercial_commission_financial_attributions',
            ],
        ];
    }

    /** @param array{periods: Collection, overlaps: array<int, string>, invalid: array<int, string>} $attributionIndex */
    private function operationRow(SalesforceOpportunity $operation, array $attributionIndex): array
    {
        $family = data_get($operation->raw_payload, 'OPP_BUS_Vehiculo_de_interes__r.Family');
        $family = is_string($family) && trim($family) !== '' ? trim($family) : null;
        $segment = in_array($operation->financial_vehicle_segment, ['vn', 'vo'], true)
            ? $operation->financial_vehicle_segment
            : null;
        $status = in_array($operation->financial_financing_status, ['financed', 'not_financed'], true)
            ? $operation->financial_financing_status
            : null;
        $zone = trim((string) ($operation->financial_zone ?? ''));
        $zoneKey = Str::of($zone)->lower()->trim()->toString();
        $portfolio = self::ZONE_PORTFOLIOS[$zoneKey] ?? null;
        $beneficiary = $this->effectiveBeneficiary($operation, $segment, $status, $portfolio, $attributionIndex);

        return [
            'opportunity_id' => (string) $operation->salesforce_id,
            'cv_signed_date' => $operation->cv_signed_date?->toDateString(),
            'product_family' => $family,
            'financial_vehicle_segment' => $segment,
            'financial_financing_status' => $status,
            'importe_financiado' => $this->numericOrNull($operation->importe_financiado),
            'financial_commission' => $this->numericOrNull($operation->financial_commission),
            'financial_discount' => $this->numericOrNull($operation->financial_discount),
            'garantia_total' => $this->numericOrNull($operation->garantia_total),
            'original_portfolio' => $zone !== '' ? $zone : (string) ($operation->owner_delegation ?? 'Sin zona'),
            'effective_beneficiary' => $beneficiary['label'],
            'effective_beneficiary_status' => $beneficiary['status'],
        ];
    }

    /** @param array<string, mixed>|null $portfolio @param array{periods: Collection, overlaps: array<int, string>, invalid: array<int, string>} $attributionIndex */
    private function effectiveBeneficiary(
        SalesforceOpportunity $operation,
        ?string $segment,
        ?string $status,
        ?array $portfolio,
        array $attributionIndex,
    ): array {
        if ($segment === 'vn' && $status === 'not_financed') {
            return ['label' => 'Excluida · VN no financiada', 'status' => 'excluded'];
        }

        if ($segment === 'vo' && $portfolio !== null && $portfolio['key'] !== 'zona_cristina') {
            return ['label' => $portfolio['label'], 'status' => 'original_zone'];
        }

        $portfolioKey = $segment === 'vn' && $status === 'financed'
            ? 'vn_financiado'
            : (($segment === 'vo' && $portfolio !== null) ? $portfolio['key'] : null);
        if ($portfolioKey === null || $segment === null || $operation->cv_signed_date === null) {
            return ['label' => null, 'status' => 'pendiente'];
        }

        $date = CarbonImmutable::parse($operation->cv_signed_date)->startOfDay();
        $attribution = $this->attributions->resolve($attributionIndex, $portfolioKey, $segment, $date);
        if ($attribution === null) {
            return ['label' => null, 'status' => 'pendiente'];
        }

        return [
            'label' => (string) $attribution->effective_responsible_label,
            'status' => 'resolved',
        ];
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function familyValues(Collection $rows): array
    {
        return $rows->groupBy(fn (array $row): string => (string) ($row['product_family'] ?? '[null/ausente]'))
            ->map(fn (Collection $group, string $family): array => [
                'family' => $family,
                'operations_count' => $group->count(),
                'mapped_vn' => $group->where('financial_vehicle_segment', 'vn')->count(),
                'mapped_vo' => $group->where('financial_vehicle_segment', 'vo')->count(),
                'pending_classification' => $group->whereNull('financial_vehicle_segment')->count(),
                'opportunity_ids' => $group->pluck('opportunity_id')->values()->all(),
            ])
            ->sortBy('family')
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function financingStatuses(Collection $rows): array
    {
        return $rows->groupBy(fn (array $row): string => (string) ($row['financial_financing_status'] ?? '[pendiente]'))
            ->map(fn (Collection $group, string $status): array => [
                'status' => $status,
                'operations_count' => $group->count(),
                'importe_financiado' => $this->sumNumeric($group, 'importe_financiado'),
                'opportunity_ids' => $group->pluck('opportunity_id')->values()->all(),
            ])
            ->sortBy('status')
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function sumNumeric(Collection $rows, string $key): float
    {
        return round((float) $rows->sum(fn (array $row): float => is_numeric($row[$key] ?? null) ? (float) $row[$key] : 0.0), 2);
    }

    private function numericOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }
}
