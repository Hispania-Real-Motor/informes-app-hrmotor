<?php

namespace App\Services\Reports\FinancialCommissions;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Read-only reconciliation of the local evidence used by VN/VO commissions.
 *
 * The service never calls Salesforce and never changes opportunities,
 * snapshots, closures or attribution periods. It uses the dashboard's
 * filtered universe and row mapper, while the resolver explains the exact
 * Product2.Family evidence persisted in each raw payload.
 */
class FinancialVehicleClassificationDiagnosticService
{
    public function __construct(
        private readonly FinancialCommissionDashboardService $dashboard,
        private readonly FinancialCommissionAttributionService $attributions,
        private readonly FinancialVehicleClassificationResolver $classification,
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

        $projections = $this->dashboard->diagnosticRows($from, $to);
        $rows = $projections->map(fn (array $projection): array => $this->operationRow(
            $projection['operation'],
            $projection['row'],
        ))
            ->values();
        $attributionIndex = $this->attributions->periodIndex($from, $to);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'operations_count' => $rows->count(),
            'family_values' => $this->familyValues($rows),
            'classification_reasons' => $this->classificationReasons($rows),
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
                'universe_source' => 'financial_commission_dashboard',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $dashboardRow
     * @return array<string, mixed>
     */
    private function operationRow(mixed $operation, array $dashboardRow): array
    {
        $evidence = $this->classification->evidence($operation->raw_payload);
        $segment = in_array($dashboardRow['segment'] ?? null, ['vn', 'vo'], true)
            ? $dashboardRow['segment']
            : null;
        $status = in_array($dashboardRow['financial_financing_status'] ?? null, ['financed', 'not_financed'], true)
            ? $dashboardRow['financial_financing_status']
            : null;

        return [
            'opportunity_id' => (string) $operation->salesforce_id,
            'cv_signed_date' => $operation->cv_signed_date?->toDateString(),
            'product_family' => $this->classification->familyLabel($evidence),
            'product_family_raw' => $evidence['family_raw'] ?? null,
            'family_normalized' => $evidence['family_normalized'] ?? null,
            'family_relation_state' => $evidence['relation_state'] ?? 'unknown',
            'classification_reason' => $evidence['reason'] ?? FinancialVehicleClassificationResolver::REASON_PENDING_FAMILY,
            'classification_segment_from_evidence' => $evidence['segment'] ?? null,
            'financial_vehicle_segment' => $segment,
            'classification_consistent' => ($evidence['segment'] ?? null) === $segment,
            'financial_financing_status' => $status,
            'importe_financiado' => $this->numericOrNull($operation->importe_financiado),
            'financial_commission' => $this->numericOrNull($operation->financial_commission),
            'financial_discount' => $this->numericOrNull($operation->financial_discount),
            'garantia_total' => $this->numericOrNull($operation->garantia_total),
            'original_portfolio' => ($dashboardRow['zone_name'] ?? 'Sin Zona') !== 'Sin Zona'
                ? $dashboardRow['zone_name']
                : ($dashboardRow['delegation_name'] ?? 'Sin zona'),
            'effective_beneficiary' => $dashboardRow['effective_beneficiary'] ?? null,
            'effective_beneficiary_status' => $dashboardRow['effective_beneficiary_status'] ?? 'pendiente',
            'financial_data_complete' => $dashboardRow['financial_data_complete'] ?? false,
            'financial_data_issues' => $dashboardRow['financial_data_issues'] ?? [],
            'excluded_reason' => $dashboardRow['excluded_reason'] ?? null,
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
                'classification_reasons' => $group
                    ->groupBy('classification_reason')
                    ->map->count()
                    ->all(),
                'opportunity_ids' => $group->pluck('opportunity_id')->values()->all(),
            ])
            ->sortBy('family')
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function classificationReasons(Collection $rows): array
    {
        return $rows->groupBy('classification_reason')
            ->map(fn (Collection $group, string $reason): array => [
                'reason' => $reason,
                'operations_count' => $group->count(),
                'opportunity_ids' => $group->pluck('opportunity_id')->values()->all(),
            ])
            ->sortBy('reason')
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
