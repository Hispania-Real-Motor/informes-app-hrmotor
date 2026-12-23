<?php

namespace App\Services\Reports\FinancialCommissions;

use App\Models\CommercialCommissionFinancialAttribution;
use App\Models\SalesforceOpportunity;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\CommissionMonthResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinancialCommissionDashboardService
{
    private const REQUIRED_ECONOMIC_FIELDS = [
        'opo_for_importe_total' => 'Importe total',
        'importe_financiado' => 'Importe financiado',
        'financial_commission' => 'Comisión financiera',
        'financial_discount' => 'Descuento financiero',
        'garantia_total' => 'Garantía total',
    ];

    private const OPPORTUNITY_COLUMNS = [
        'salesforce_id', 'name', 'stage_name', 'record_type_name',
        'owner_delegation', 'report_owner_delegation', 'opo_for_importe_total',
        'importe_financiado', 'financial_commission', 'financial_discount',
        'garantia_total', 'interest_rate', 'financial_zone',
        'opportunity_record_type_formula', 'financial_vehicle_segment',
        'financial_financing_status', 'cv_signed_date',
    ];

    private const VEHICLE_SEGMENT_EFFECTIVE_FROM = '2026-12-01';

    private const SEGMENT_VN = 'vn';

    private const SEGMENT_VO = 'vo';

    private const FINANCING_STATUS_FINANCED = 'financed';

    private const FINANCING_STATUS_NOT_FINANCED = 'not_financed';

    private const VN_FINANCED_PORTFOLIO = 'vn_financiado';

    private const RESPONSIBLE_BY_ZONE = [
        'Zona Carlos' => ['key' => 'zona_carlos', 'label' => 'Carlos'],
        'Zona Cristina' => ['key' => 'zona_cristina', 'label' => 'Cristina'],
        'Zona Irene' => ['key' => 'zona_irene', 'label' => 'Irene'],
        'Zona Nuria' => ['key' => 'zona_nuria', 'label' => 'Nuria'],
    ];

    private const ZONE_BY_DELEGATION = [
        'bilbao' => 'Zona Cristina', 'fontellas' => 'Zona Cristina',
        'gijon' => 'Zona Cristina', 'pamplona' => 'Zona Cristina',
        'san sebastian' => 'Zona Cristina', 'zaragoza' => 'Zona Cristina',
        'a coruna' => 'Zona Cristina', 'valladolid' => 'Zona Cristina',
        'badalona' => 'Zona Cristina', 'manresa' => 'Zona Cristina',
        'girona' => 'Zona Cristina', 'lleida' => 'Zona Cristina',
        'sant boi' => 'Zona Cristina', 'llica de valls' => 'Zona Cristina',
        'barcelona' => 'Zona Cristina', 'elche' => 'Zona Cristina',
        'alcoy' => 'Zona Cristina', 'villareal' => 'Zona Cristina',
        'sedavi' => 'Zona Nuria', 'castellon' => 'Zona Nuria',
        'alcala de guadaira' => 'Zona Carlos', 'badajoz' => 'Zona Carlos',
        'malaga' => 'Zona Carlos', 'malaga centro' => 'Zona Carlos',
        'palma' => 'Zona Carlos', 'sevilla' => 'Zona Carlos',
        'torrejon de ardoz' => 'Zona Carlos', 'rivas' => 'Zona Carlos',
        'call rivas' => 'Zona Carlos', 'alcobendas' => 'Zona Carlos',
        'collado villalba' => 'Zona Carlos', 'valencia' => 'Zona Carlos',
        'murcia' => 'Zona Carlos', 'dos hermanas' => 'Zona Carlos',
        'alicante' => 'Zona Irene', 'paterna' => 'Zona Irene',
    ];

    public function __construct(
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
        private readonly CommissionMonthResolver $monthResolver,
        private readonly FinancialCommissionAttributionService $attributions,
    ) {}

    public function build(?string $month): array
    {
        $selectedMonth = $this->monthResolver->resolve($month);
        $periodStart = $selectedMonth->startOfMonth();
        $periodEnd = $periodStart->addMonth();
        $settings = $this->formulaConfig->forMonth($selectedMonth);
        $issues = $this->blockingIssues($selectedMonth);
        $classificationConfig = config('commercial_commissions.financial_vehicle_classification', []);
        $requiresVehicleClassification = $this->requiresVehicleClassification($periodStart);

        if ($issues !== []) {
            return $this->emptyPayload($selectedMonth->format('Y-m'), $selectedMonth->translatedFormat('F Y'), $issues);
        }

        $operations = $this->queryOperations($periodStart, $periodEnd);

        $financialSettings = $settings['financials'] ?? [];
        $excludedInterestRates = collect($financialSettings['excluded_interest_rates'] ?? [])
            ->map(fn (mixed $value): string => $this->normalizeInterestRate((string) $value))
            ->filter()->values()->all();
        $specialRules = $this->specialResponsibleRules($financialSettings);
        $attributionIndex = $requiresVehicleClassification
            ? $this->attributions->periodIndex($periodStart, $periodEnd)
            : ['periods' => collect(), 'overlaps' => [], 'invalid' => []];

        $mapped = $operations
            ->map(fn (SalesforceOpportunity $opportunity): array => $this->mapOperation(
                $opportunity,
                $excludedInterestRates,
                $requiresVehicleClassification,
                $attributionIndex,
            ))
            ->values();
        $incompleteEconomicRows = $mapped
            ->reject(fn (array $row): bool => ($row['financially_excluded'] ?? false) === true)
            ->filter(fn (array $row): bool => ($row['financial_data_complete'] ?? false) !== true)
            ->values();
        if ($incompleteEconomicRows->isNotEmpty()) {
            $missingFields = $incompleteEconomicRows
                ->flatMap(fn (array $row): array => $row['financial_data_issues'] ?? [])
                ->unique()
                ->values()
                ->implode(', ');

            return [
                ...$this->emptyPayload(
                    $selectedMonth->format('Y-m'),
                    $selectedMonth->translatedFormat('F Y'),
                    [sprintf(
                        'El dataset financiero contiene %d operaciones con importes económicos incompletos (%s). No se presentan como cero ni se exportan hasta completar la evidencia.',
                        $incompleteEconomicRows->count(),
                        $missingFields !== '' ? $missingFields : 'campos no informados',
                    )],
                ),
                'diagnostics' => [
                    'universe_operations_count' => $mapped->count(),
                    'incomplete_economic_operations_count' => $incompleteEconomicRows->count(),
                    'incomplete_economic_fields' => $incompleteEconomicRows
                        ->flatMap(fn (array $row): array => $row['financial_data_issues'] ?? [])
                        ->unique()
                        ->values()
                        ->all(),
                ],
            ];
        }
        $included = $mapped->whereNotNull('responsible_key')->values();
        $unknownZoneRows = $mapped->where('unknown_financial_zone', true)->values();
        $unknownZoneRowsWithEconomicImpact = $unknownZoneRows
            ->filter(fn (array $row): bool => $this->hasEconomicImpact($row))
            ->values();

        $segmentSummaryRows = $included
            ->groupBy(fn (array $row): string => $this->aggregationKey($row))
            ->map(fn (Collection $rows): array => $this->summarizeResponsible($rows, $financialSettings, $specialRules))
            ->sortBy('summary_label')->values();
        $summaryRows = $requiresVehicleClassification
            ? $this->consolidateResponsibleSegments($segmentSummaryRows)
            : $segmentSummaryRows;
        $summaryBySegment = $segmentSummaryRows->keyBy(fn (array $row): string => $this->aggregationKey($row));

        $delegationRows = $included
            ->groupBy(fn (array $row): string => $this->aggregationKey($row).'|'.$row['delegation_key'])
            ->map(function (Collection $rows) use ($summaryBySegment): array {
                $parent = $summaryBySegment->get($this->aggregationKey($rows->first()), []);

                return $this->summarizeDelegation($rows, $parent);
            })
            ->sortBy([['summary_label', 'asc'], ['delegation_name', 'asc']])->values();
        $delegationRows = $this->reconcileDelegationTotals($delegationRows, $summaryBySegment);

        $profitabilityEligible = $included->where('profitability_eligible', true)->count();
        $operationsWithoutInterest = $included->where('missing_interest_rate', true)->count();
        $warnings = [];
        if ($included->isNotEmpty() && $profitabilityEligible === 0 && $operationsWithoutInterest > 0) {
            $warnings[] = sprintf(
                '%d operaciones del periodo llegan sin Inter_s_elegido__c. El bloque 2 queda a cero hasta que Salesforce exponga o sincronice ese campo.',
                $operationsWithoutInterest
            );
        }
        if ($unknownZoneRows->isNotEmpty()) {
            $warnings[] = sprintf(
                '%d operaciones tienen una zona financiera desconocida y no se han asignado a ningun responsable. Revisa la conciliacion administrativa.',
                $unknownZoneRows->count()
            );
        }

        $integrityIssues = [];
        if ($requiresVehicleClassification && ! (bool) data_get($classificationConfig, 'contract_verified', false)) {
            $integrityIssues[] = 'El contrato de clasificación VN/VO de Salesforce y su indicador canónico de financiación aún no está validado. El cálculo de diciembre o posteriores no puede publicarse como definitivo.';
        }
        $classificationReviewRows = $mapped
            ->where('vehicle_classification_review', true)
            ->values();
        if ($classificationReviewRows->isNotEmpty()) {
            $integrityIssues[] = sprintf(
                'Hay %d operaciones con clasificación VN/VO o estado de financiación ausente/contradictorio. Permanecen en revisión y no se asignan automáticamente a VO. Opportunities: %s.',
                $classificationReviewRows->count(),
                $classificationReviewRows->pluck('opportunity_id')->take(25)->implode(', '),
            );
        }
        $attributionReviewRows = $mapped
            ->where('attribution_review', true)
            ->values();
        if ($attributionReviewRows->isNotEmpty()) {
            $integrityIssues[] = sprintf(
                'Hay %d operaciones sin una atribución financiera temporal válida para su cartera. Revisa la configuración antes de cerrar el periodo. Opportunities: %s.',
                $attributionReviewRows->count(),
                $attributionReviewRows->pluck('opportunity_id')->take(25)->implode(', '),
            );
        }
        if ($requiresVehicleClassification && ($attributionIndex['overlaps'] ?? []) !== []) {
            $integrityIssues[] = 'La configuración de atribuciones financieras contiene vigencias solapadas: '.implode(', ', $attributionIndex['overlaps']).'.';
        }
        if ($requiresVehicleClassification && ($attributionIndex['invalid'] ?? []) !== []) {
            $integrityIssues[] = 'La configuración de atribuciones financieras contiene intervalos inválidos (el fin exclusivo debe ser posterior al inicio): '.implode(', ', $attributionIndex['invalid']).'.';
        }
        if ($unknownZoneRowsWithEconomicImpact->isNotEmpty()) {
            $zones = $unknownZoneRowsWithEconomicImpact->pluck('zone_name')->unique()->sort()->implode(', ');
            $integrityIssues[] = sprintf(
                'Dataset financiero no conciliado: %d operaciones de zonas desconocidas (%s) contienen comision o descuento financiero.',
                $unknownZoneRowsWithEconomicImpact->count(),
                $zones
            );
        }

        return [
            'ready' => $integrityIssues === [],
            'month' => $selectedMonth->format('Y-m'),
            'month_label' => $selectedMonth->translatedFormat('F Y'),
            'issues' => $integrityIssues,
            'warnings' => $warnings,
            'diagnostics' => $this->diagnostics($mapped, $included, $summaryRows, $delegationRows, $requiresVehicleClassification),
            'summary_rows' => $summaryRows->all(),
            'segment_summary_rows' => $requiresVehicleClassification ? $segmentSummaryRows->all() : [],
            'delegation_rows' => $delegationRows->all(),
            'detail_rows' => $included
                ->sortBy([['summary_label', 'asc'], ['delegation_name', 'asc'], ['opportunity_id', 'asc']])
                ->values()->all(),
        ];
    }

    /**
     * Returns the same filtered opportunity universe and row mapping as the
     * dashboard without applying the publication/contract gate. It is used by
     * the read-only classification diagnostic so its counts and attribution
     * cannot drift from the report.
     *
     * @return Collection<int, array{operation: SalesforceOpportunity, row: array<string, mixed>}>
     */
    public function diagnosticRows(CarbonInterface|string $from, CarbonInterface|string $to): Collection
    {
        $periodStart = CarbonImmutable::parse($from, config('app.timezone'))->startOfDay();
        $periodEnd = CarbonImmutable::parse($to, config('app.timezone'))->startOfDay();
        if (! $periodEnd->greaterThan($periodStart)) {
            throw ValidationException::withMessages(['period' => 'El final exclusivo debe ser posterior al inicio.']);
        }

        $classificationEffectiveFrom = $this->classificationEffectiveFrom();
        $classificationAppliesToRange = $periodEnd->greaterThan($classificationEffectiveFrom);
        $attributionIndex = $classificationAppliesToRange
            ? $this->attributions->periodIndex($periodStart, $periodEnd)
            : ['periods' => collect(), 'overlaps' => [], 'invalid' => []];

        return $this->queryOperations($periodStart, $periodEnd, true)
            ->map(function (SalesforceOpportunity $opportunity) use ($attributionIndex): array {
                return [
                    'operation' => $opportunity,
                    'row' => $this->mapOperation(
                        $opportunity,
                        [],
                        $this->requiresVehicleClassification($this->operationDate($opportunity)),
                        $attributionIndex,
                    ),
                ];
            })
            ->values();
    }

    private function mapOperation(
        SalesforceOpportunity $opportunity,
        array $excludedInterestRates,
        bool $requiresVehicleClassification,
        array $attributionIndex,
    ): array {
        $explicitZone = trim((string) ($opportunity->financial_zone ?? ''));
        $delegationRaw = trim((string) ($opportunity->owner_delegation ?: $opportunity->report_owner_delegation));
        $fallbackZone = $this->fallbackZoneFromDelegation($delegationRaw);
        $zoneName = $this->normalizeZone($explicitZone !== '' ? $explicitZone : $fallbackZone);
        $responsible = self::RESPONSIBLE_BY_ZONE[$zoneName] ?? null;
        $unknownFinancialZone = $explicitZone !== ''
            && ! $this->isExcludedZone($zoneName)
            && $responsible === null;
        $delegationName = $delegationRaw !== ''
            ? $this->formulaConfig->normalizeDelegationLabel($delegationRaw)
            : 'Sin delegacion';
        $interestRate = trim((string) ($opportunity->interest_rate ?? ''));
        $normalizedInterestRate = $this->normalizeInterestRate($interestRate);
        $excludedInterestRate = $normalizedInterestRate !== ''
            && in_array($normalizedInterestRate, $excludedInterestRates, true);
        $segment = $requiresVehicleClassification
            ? $this->normalizeVehicleSegment($opportunity->financial_vehicle_segment)
            : null;
        $financingStatus = $requiresVehicleClassification
            ? $this->normalizeFinancingStatus($opportunity->financial_financing_status)
            : null;
        $explicitZeroFinancedAmount = is_numeric($opportunity->importe_financiado)
            && (float) $opportunity->importe_financiado === 0.0;
        $financiallyExcluded = $segment === self::SEGMENT_VN
            && $financingStatus === self::FINANCING_STATUS_NOT_FINANCED
            && $explicitZeroFinancedAmount;
        $financialDataIssues = $financiallyExcluded
            ? []
            : collect(self::REQUIRED_ECONOMIC_FIELDS)
                ->filter(fn (string $label, string $column): bool => ! is_numeric($opportunity->{$column}))
                ->values()
                ->all();

        $row = [
            'responsible_key' => $responsible['key'] ?? null,
            'summary_label' => $responsible['label'] ?? 'Sin responsable',
            'original_responsible_key' => $responsible['key'] ?? null,
            'original_responsible_label' => $responsible['label'] ?? null,
            'responsible_email' => null,
            'zone_name' => $zoneName,
            'zone_source' => $explicitZone !== '' ? 'Salesforce' : ($fallbackZone !== 'Sin Zona' ? 'Delegacion' : 'Sin resolver'),
            'unknown_financial_zone' => $unknownFinancialZone,
            'delegation_name' => $delegationName,
            'delegation_key' => $this->delegationKey($delegationName),
            'opportunity_id' => (string) $opportunity->salesforce_id,
            'opportunity_name' => (string) $opportunity->name,
            'operation_type' => trim((string) ($opportunity->opportunity_record_type_formula ?: $opportunity->record_type_name)) ?: 'No informado',
            'vehicle_classification' => null,
            'amount_total' => $this->nullableMoney($opportunity->opo_for_importe_total),
            'amount_financed' => $this->nullableMoney($opportunity->importe_financiado),
            'financial_commission' => $this->nullableMoney($opportunity->financial_commission),
            'financial_discount' => $this->nullableMoney($opportunity->financial_discount),
            'premium_guarantee' => $this->nullableMoney($opportunity->garantia_total),
            'financial_data_complete' => $financialDataIssues === [],
            'financial_data_issues' => $financialDataIssues,
            'financially_excluded' => $financiallyExcluded,
            'interest_rate' => $interestRate,
            'profitability_eligible' => $normalizedInterestRate !== '' && ! $excludedInterestRate,
            'missing_interest_rate' => $interestRate === '',
            'excluded_interest_rate' => $excludedInterestRate,
            'profitability_reason' => $interestRate === ''
                ? 'Tipo de interes vacio'
                : ($excludedInterestRate ? 'Tipo de interes excluido' : 'Incluida'),
            'segment' => $requiresVehicleClassification ? $segment : 'legacy',
            'segment_label' => $requiresVehicleClassification ? $this->segmentLabel($segment) : 'Histórico',
            'financial_financing_status' => $financingStatus,
            'vehicle_classification_review' => false,
            'attribution_review' => false,
            'excluded_reason' => null,
            'effective_beneficiary' => null,
            'effective_beneficiary_status' => 'pendiente',
            'portfolio_key' => null,
            'attribution_effective_from' => null,
            'attribution_effective_until' => null,
            'attribution_reason' => null,
            'portfolio_label' => null,
        ];

        if (! $requiresVehicleClassification) {
            return $row;
        }

        $amountFinanced = (float) $row['amount_financed'];
        $operationDate = $this->operationDate($opportunity);
        $row['vehicle_classification'] = $segment;

        if ($segment === null) {
            $row['vehicle_classification_review'] = true;
            $row['responsible_key'] = null;
            $row['summary_label'] = 'En revisión';

            return $row;
        }

        if ($segment === self::SEGMENT_VN) {
            $row['unknown_financial_zone'] = false;

            if ($financingStatus === self::FINANCING_STATUS_NOT_FINANCED && $explicitZeroFinancedAmount) {
                $row['excluded_reason'] = 'VN no financiada';
                $row['effective_beneficiary'] = 'Excluida · VN no financiada';
                $row['effective_beneficiary_status'] = 'excluded';
                $row['responsible_key'] = null;
                $row['summary_label'] = 'VN no financiada';

                return $row;
            }

            if ($financingStatus !== self::FINANCING_STATUS_FINANCED || $amountFinanced <= 0) {
                $row['vehicle_classification_review'] = true;
                $row['responsible_key'] = null;
                $row['summary_label'] = 'En revisión';

                return $row;
            }

            $row['portfolio_key'] = self::VN_FINANCED_PORTFOLIO;
            $row['portfolio_label'] = 'VN financiada (transversal)';

            return $this->applyAttribution(
                $row,
                $this->attributions->resolve(
                    $attributionIndex,
                    self::VN_FINANCED_PORTFOLIO,
                    self::SEGMENT_VN,
                    $operationDate,
                ),
            );
        }

        if ($responsible === null) {
            return $row;
        }

        if ($responsible['key'] !== 'zona_cristina') {
            $row['segment'] = self::SEGMENT_VO;
            $row['segment_label'] = $this->segmentLabel(self::SEGMENT_VO);
            $row['effective_beneficiary'] = $responsible['label'];
            $row['effective_beneficiary_status'] = 'original_zone';

            return $row;
        }

        $row['portfolio_key'] = 'zona_cristina';
        $row['portfolio_label'] = (string) ($row['original_responsible_label'] ?? 'Cristina');
        $row['segment'] = self::SEGMENT_VO;
        $row['segment_label'] = $this->segmentLabel(self::SEGMENT_VO);

        return $this->applyAttribution(
            $row,
            $this->attributions->resolve(
                $attributionIndex,
                'zona_cristina',
                self::SEGMENT_VO,
                $operationDate,
            ),
        );
    }

    /** @param array<string, mixed> $row */
    private function applyAttribution(array $row, mixed $attribution): array
    {
        if (! $attribution instanceof CommercialCommissionFinancialAttribution) {
            $row['attribution_review'] = true;
            $row['responsible_key'] = null;
            $row['summary_label'] = 'En revisión';

            return $row;
        }

        $row['responsible_key'] = (string) $attribution->effective_responsible_key;
        $row['summary_label'] = (string) $attribution->effective_responsible_label;
        $row['effective_beneficiary'] = (string) $attribution->effective_responsible_label;
        $row['effective_beneficiary_status'] = 'resolved';
        $row['responsible_email'] = $attribution->effective_responsible_email;
        $row['original_responsible_key'] = $attribution->original_responsible_key;
        $row['original_responsible_label'] = $attribution->original_responsible_label;
        $row['attribution_effective_from'] = $attribution->effective_from?->toDateString();
        $row['attribution_effective_until'] = $attribution->effective_until?->toDateString();
        $row['attribution_reason'] = (string) $attribution->reason;

        return $row;
    }

    private function operationDate(SalesforceOpportunity $opportunity): CarbonImmutable
    {
        $value = $opportunity->cv_signed_date;

        return CarbonImmutable::parse(
            $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (string) $value,
            config('app.timezone'),
        )->startOfDay();
    }

    private function aggregationKey(array $row): string
    {
        return (string) ($row['responsible_key'] ?? '').'|'.((string) ($row['segment'] ?? 'legacy'));
    }

    private function normalizeVehicleSegment(?string $value): ?string
    {
        return match (Str::of((string) $value)->lower()->trim()->toString()) {
            self::SEGMENT_VN => self::SEGMENT_VN,
            self::SEGMENT_VO => self::SEGMENT_VO,
            default => null,
        };
    }

    private function normalizeFinancingStatus(?string $value): ?string
    {
        return match (Str::of((string) $value)->lower()->trim()->toString()) {
            self::FINANCING_STATUS_FINANCED => self::FINANCING_STATUS_FINANCED,
            self::FINANCING_STATUS_NOT_FINANCED => self::FINANCING_STATUS_NOT_FINANCED,
            default => null,
        };
    }

    private function segmentLabel(?string $segment): ?string
    {
        return match ($segment) {
            self::SEGMENT_VN => 'Vehículo nuevo (VN)',
            self::SEGMENT_VO => 'Vehículo de ocasión (VO)',
            default => null,
        };
    }

    private function consolidateResponsibleSegments(Collection $segmentRows): Collection
    {
        return $segmentRows
            ->groupBy('responsible_key')
            ->map(function (Collection $rows): array {
                $first = $rows->first();
                $sumKeys = [
                    'operations_count',
                    'profitability_eligible_operations_count',
                    'profitability_excluded_operations_count',
                    'amount_total',
                    'amount_financed',
                    'profitability_eligible_amount_financed',
                    'financial_commission_total',
                    'financial_discount_total',
                    'net_commission',
                    'valid_financial_benefit',
                    'premium_guarantee_total',
                    'block_1_commission',
                    'block_2_commission',
                    'block_3_commission',
                    'special_responsible_commission',
                ];
                $consolidated = [];
                foreach ($sumKeys as $key) {
                    $consolidated[$key] = round((float) $rows->sum($key), 2);
                }

                $consolidated['financed_percentage'] = $consolidated['amount_total'] > 0
                    ? round(($consolidated['amount_financed'] / $consolidated['amount_total']) * 100, 2)
                    : 0.0;
                $consolidated['profitability_percentage'] = $consolidated['profitability_eligible_amount_financed'] > 0
                    ? round(($consolidated['valid_financial_benefit'] / $consolidated['profitability_eligible_amount_financed']) * 100, 2)
                    : 0.0;
                $consolidated['guarantee_percentage'] = $consolidated['amount_financed'] > 0
                    ? round(($consolidated['premium_guarantee_total'] / $consolidated['amount_financed']) * 100, 2)
                    : 0.0;

                return [
                    ...$consolidated,
                    'responsible_key' => (string) data_get($first, 'responsible_key'),
                    'summary_label' => (string) data_get($first, 'summary_label'),
                    'responsible_email' => data_get($first, 'responsible_email'),
                    ...$this->sourceSummary($rows),
                    'commission_mode' => 'segmented',
                    // These coefficients are intentionally not selected from a
                    // combined ratio. The segment rows are the source for each
                    // incentive and are exposed below for audit/export.
                    'financed_incentive' => null,
                    'profitability_incentive' => null,
                    'guarantee_incentive' => null,
                    'special_responsible_percent' => 0.0,
                    'final_commission' => round((float) $rows->sum('final_commission'), 2),
                    'segment_rows' => $rows->values()->all(),
                ];
            })
            ->sortBy('summary_label')
            ->values();
    }

    private function summarizeResponsible(Collection $rows, array $settings, array $specialRules): array
    {
        $metrics = $this->aggregateMetrics($rows);
        $responsibleKey = (string) data_get($rows->first(), 'responsible_key');
        $specialRule = $specialRules[$responsibleKey] ?? null;
        $specialPercent = (float) data_get($specialRule, 'percent', 0);
        $usesSpecialRule = $specialPercent > 0;
        $financedIncentive = $this->resolveIncentive($metrics['financed_percentage'], $settings['financed_percentage_brackets'] ?? []);
        $profitabilityIncentive = $this->resolveIncentive($metrics['profitability_percentage'], $settings['profitability_brackets'] ?? []);
        $guaranteeIncentive = $this->resolveIncentive($metrics['guarantee_percentage'], $settings['guarantee_percentage_brackets'] ?? []);
        $block1 = round($metrics['net_commission'] * $financedIncentive, 2);
        $block2 = round($metrics['valid_financial_benefit'] * $profitabilityIncentive, 2);
        $block3 = round($metrics['premium_guarantee_total'] * $guaranteeIncentive, 2);
        $specialCommission = $usesSpecialRule ? round($metrics['net_commission'] * $specialPercent, 2) : 0.0;

        return [
            ...$metrics,
            ...$this->sourceSummary($rows),
            'responsible_key' => $responsibleKey,
            'summary_label' => trim((string) data_get($specialRule, 'label')) ?: (string) data_get($rows->first(), 'summary_label'),
            'responsible_email' => data_get($rows->first(), 'responsible_email'),
            'segment' => (string) data_get($rows->first(), 'segment', 'legacy'),
            'segment_label' => data_get($rows->first(), 'segment_label'),
            'commission_mode' => $usesSpecialRule ? 'net_percentage' : 'standard_blocks',
            'financed_incentive' => $financedIncentive,
            'block_1_commission' => $usesSpecialRule ? 0.0 : $block1,
            'profitability_incentive' => $usesSpecialRule ? 0.0 : $profitabilityIncentive,
            'block_2_commission' => $usesSpecialRule ? 0.0 : $block2,
            'guarantee_incentive' => $usesSpecialRule ? 0.0 : $guaranteeIncentive,
            'block_3_commission' => $usesSpecialRule ? 0.0 : $block3,
            'special_responsible_percent' => $specialPercent,
            'special_responsible_commission' => $specialCommission,
            'final_commission' => $usesSpecialRule ? $specialCommission : round($block1 + $block2 + $block3, 2),
        ];
    }

    private function summarizeDelegation(Collection $rows, array $parent): array
    {
        $metrics = $this->aggregateMetrics($rows);
        $specialPercent = (float) ($parent['special_responsible_percent'] ?? 0);
        $usesSpecialRule = ($parent['commission_mode'] ?? '') === 'net_percentage';
        $block1 = $usesSpecialRule ? 0.0 : round($metrics['net_commission'] * (float) ($parent['financed_incentive'] ?? 0), 2);
        $block2 = $usesSpecialRule ? 0.0 : round($metrics['valid_financial_benefit'] * (float) ($parent['profitability_incentive'] ?? 0), 2);
        $block3 = $usesSpecialRule ? 0.0 : round($metrics['premium_guarantee_total'] * (float) ($parent['guarantee_incentive'] ?? 0), 2);
        $specialCommission = $usesSpecialRule ? round($metrics['net_commission'] * $specialPercent, 2) : 0.0;

        return [
            ...$metrics,
            ...$this->sourceSummary($rows),
            'responsible_key' => (string) data_get($rows->first(), 'responsible_key'),
            'summary_label' => (string) ($parent['summary_label'] ?? data_get($rows->first(), 'summary_label')),
            'responsible_email' => $parent['responsible_email'] ?? data_get($rows->first(), 'responsible_email'),
            'segment' => (string) data_get($rows->first(), 'segment', 'legacy'),
            'segment_label' => data_get($rows->first(), 'segment_label'),
            'delegation_name' => (string) data_get($rows->first(), 'delegation_name'),
            'commission_mode' => $usesSpecialRule ? 'net_percentage' : 'standard_blocks',
            'financed_incentive' => (float) ($parent['financed_incentive'] ?? 0),
            'block_1_commission' => $block1,
            'profitability_incentive' => $usesSpecialRule ? 0.0 : (float) ($parent['profitability_incentive'] ?? 0),
            'block_2_commission' => $block2,
            'guarantee_incentive' => $usesSpecialRule ? 0.0 : (float) ($parent['guarantee_incentive'] ?? 0),
            'block_3_commission' => $block3,
            'special_responsible_percent' => $specialPercent,
            'special_responsible_commission' => $specialCommission,
            'final_commission' => $usesSpecialRule ? $specialCommission : round($block1 + $block2 + $block3, 2),
            'rounding_adjustment' => 0.0,
            'opportunity_ids' => $rows->pluck('opportunity_id')->values()->all(),
        ];
    }

    private function aggregateMetrics(Collection $rows): array
    {
        $amountTotal = round((float) $rows->sum('amount_total'), 2);
        $amountFinanced = round((float) $rows->sum('amount_financed'), 2);
        $financialCommission = round((float) $rows->sum('financial_commission'), 2);
        $financialDiscount = round((float) $rows->sum('financial_discount'), 2);
        $premiumGuarantee = round((float) $rows->sum('premium_guarantee'), 2);
        $profitabilityRows = $rows->where('profitability_eligible', true);
        $validBenefit = round(
            (float) $profitabilityRows->sum('financial_commission') - (float) $profitabilityRows->sum('financial_discount'),
            2
        );
        $validFinanced = round((float) $profitabilityRows->sum('amount_financed'), 2);

        return [
            'operations_count' => $rows->count(),
            'profitability_eligible_operations_count' => $profitabilityRows->count(),
            'profitability_excluded_operations_count' => $rows->count() - $profitabilityRows->count(),
            'amount_total' => $amountTotal,
            'amount_financed' => $amountFinanced,
            'profitability_eligible_amount_financed' => $validFinanced,
            'financed_percentage' => $amountTotal > 0 ? round(($amountFinanced / $amountTotal) * 100, 2) : 0.0,
            'financial_commission_total' => $financialCommission,
            'financial_discount_total' => $financialDiscount,
            'net_commission' => round($financialCommission - $financialDiscount, 2),
            'valid_financial_benefit' => $validBenefit,
            'profitability_percentage' => $validFinanced > 0 ? round(($validBenefit / $validFinanced) * 100, 2) : 0.0,
            'premium_guarantee_total' => $premiumGuarantee,
            'guarantee_percentage' => $amountFinanced > 0 ? round(($premiumGuarantee / $amountFinanced) * 100, 2) : 0.0,
        ];
    }

    /**
     * Keeps the source portfolio and original beneficiary auditable at every
     * aggregation level. Mixed values are explicit instead of selecting the
     * first row and presenting it as representative.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function sourceSummary(Collection $rows): array
    {
        $portfolioValues = $rows
            ->map(fn (array $row): ?string => filled(trim((string) ($row['portfolio_key'] ?? '')))
                ? trim((string) $row['portfolio_key'])
                : null)
            ->unique()
            ->values();
        $portfolioKeys = $portfolioValues->filter()->values();
        $originalKeys = $rows->pluck('original_responsible_key')->filter()->map(fn (mixed $value): string => (string) $value)->unique()->values();
        $originalLabels = $rows->pluck('original_responsible_label')->filter()->map(fn (mixed $value): string => trim((string) $value))->filter()->unique()->values();
        $zoneNames = $rows->pluck('zone_name')->filter()->map(fn (mixed $value): string => trim((string) $value))->filter()->unique()->values();
        $portfolioKey = $portfolioValues->count() === 1 ? $portfolioValues->first() : null;
        $portfolioLabel = match (true) {
            $portfolioValues->count() > 1 => 'Varias carteras',
            $portfolioKey === self::VN_FINANCED_PORTFOLIO => 'VN financiada (transversal)',
            $portfolioKey !== null && $originalLabels->count() === 1 => $originalLabels->first(),
            $originalLabels->count() > 1 => 'Varias carteras',
            $originalLabels->count() === 1 => $originalLabels->first(),
            $zoneNames->count() > 1 => 'Varias zonas',
            $zoneNames->count() === 1 => $zoneNames->first(),
            default => null,
        };

        return [
            'portfolio_key' => $portfolioKey,
            'portfolio_label' => $portfolioLabel,
            'portfolio_keys' => $portfolioKeys->all(),
            'original_responsible_key' => $originalKeys->count() === 1 ? $originalKeys->first() : null,
            'original_responsible_label' => $originalLabels->count() === 1
                ? $originalLabels->first()
                : ($originalLabels->count() > 1 ? 'Varias carteras' : null),
            'original_responsible_keys' => $originalKeys->all(),
            'original_responsible_labels' => $originalLabels->all(),
            'zone_name' => $zoneNames->count() === 1
                ? $zoneNames->first()
                : ($zoneNames->count() > 1 ? 'Varias zonas' : null),
            'zone_names' => $zoneNames->all(),
        ];
    }

    private function reconcileDelegationTotals(Collection $delegationRows, Collection $summaryByResponsible): Collection
    {
        return $delegationRows
            ->groupBy(fn (array $row): string => $this->aggregationKey($row))
            ->flatMap(function (Collection $rows, string $responsibleKey) use ($summaryByResponsible): Collection {
                $rows = $rows->values();
                $expected = round((float) data_get($summaryByResponsible->get($responsibleKey), 'final_commission', 0), 2);
                $actual = round((float) $rows->sum('final_commission'), 2);
                $difference = round($expected - $actual, 2);

                if ($difference !== 0.0 && $rows->isNotEmpty()) {
                    $lastIndex = $rows->count() - 1;
                    $last = $rows->get($lastIndex);
                    $last['final_commission'] = round((float) $last['final_commission'] + $difference, 2);
                    $last['rounding_adjustment'] = $difference;
                    $rows->put($lastIndex, $last);
                }

                return $rows;
            })
            ->sortBy([['summary_label', 'asc'], ['delegation_name', 'asc']])
            ->values();
    }

    private function diagnostics(
        Collection $mapped,
        Collection $included,
        Collection $summaryRows,
        Collection $delegationRows,
        bool $requiresVehicleClassification = false,
    ): array {
        $excluded = $mapped->whereNull('responsible_key');
        $unknownZones = $mapped->where('unknown_financial_zone', true)
            ->groupBy('zone_name')
            ->map(function (Collection $rows, string $zoneName): array {
                return [
                    'zone_name' => $zoneName,
                    'operations_count' => $rows->count(),
                    'financial_commission' => round((float) $rows->sum('financial_commission'), 2),
                    'financial_discount' => round((float) $rows->sum('financial_discount'), 2),
                    'opportunity_ids' => $rows->pluck('opportunity_id')->sort()->values()->all(),
                ];
            })
            ->sortBy('zone_name')
            ->values();
        $unclassified = $mapped->where('vehicle_classification_review', true)->values();
        $attributionReview = $mapped->where('attribution_review', true)->values();
        $nonFinancedVn = $mapped->where('excluded_reason', 'VN no financiada')->values();
        $segmentRows = $mapped
            ->whereNotNull('segment')
            ->whereIn('segment', [self::SEGMENT_VN, self::SEGMENT_VO]);

        return [
            'zones_count' => $summaryRows->count(),
            'universe_operations_count' => $mapped->count(),
            'eligible_operations_count' => $included->count(),
            'excluded_operations_count' => $excluded->count(),
            'profitability_eligible_operations_count' => $included->where('profitability_eligible', true)->count(),
            'profitability_excluded_operations_count' => $included->where('profitability_eligible', false)->count(),
            'operations_without_interest_rate' => $included->where('missing_interest_rate', true)->count(),
            'operations_with_excluded_interest_rate' => $included->where('excluded_interest_rate', true)->count(),
            'general_or_without_zone_operations_count' => $excluded->filter(
                fn (array $row): bool => $this->isExcludedZone($row['zone_name'])
            )->count(),
            'operations_without_delegation_count' => $mapped->where('delegation_name', 'Sin delegacion')->count(),
            'operations_without_responsible_count' => $excluded->count(),
            'unknown_financial_zone_operations_count' => $unknownZones->sum('operations_count'),
            'unknown_financial_zones' => $unknownZones->all(),
            'rounding_adjustments_count' => $delegationRows->where('rounding_adjustment', '!=', 0.0)->count(),
            'rounding_adjustments_total' => round((float) $delegationRows->sum('rounding_adjustment'), 2),
            'financial_commission_universe' => round((float) $mapped->sum('financial_commission'), 2),
            'financial_commission_included' => round((float) $included->sum('financial_commission'), 2),
            'financial_commission_excluded' => round((float) $excluded->sum('financial_commission'), 2),
            'financial_discount_universe' => round((float) $mapped->sum('financial_discount'), 2),
            'financial_discount_included' => round((float) $included->sum('financial_discount'), 2),
            'financial_discount_excluded' => round((float) $excluded->sum('financial_discount'), 2),
            'vehicle_classification_required' => $requiresVehicleClassification,
            'vehicle_classification_contract_verified' => $requiresVehicleClassification
                ? (bool) config('commercial_commissions.financial_vehicle_classification.contract_verified', false)
                : true,
            'classified_vn_operations_count' => $segmentRows->where('segment', self::SEGMENT_VN)->count(),
            'financed_vn_operations_count' => $segmentRows
                ->where('segment', self::SEGMENT_VN)
                ->where('financial_financing_status', self::FINANCING_STATUS_FINANCED)
                ->count(),
            'classified_vo_operations_count' => $segmentRows->where('segment', self::SEGMENT_VO)->count(),
            'vn_not_financed_operations_count' => $nonFinancedVn->count(),
            'vehicle_classification_review_operations_count' => $unclassified->count(),
            'attribution_review_operations_count' => $attributionReview->count(),
            'vehicle_classification_review_opportunity_ids' => $unclassified->pluck('opportunity_id')->values()->all(),
            'attribution_review_opportunity_ids' => $attributionReview->pluck('opportunity_id')->values()->all(),
        ];
    }

    private function hasEconomicImpact(array $row): bool
    {
        return (float) ($row['financial_commission'] ?? 0) !== 0.0
            || (float) ($row['financial_discount'] ?? 0) !== 0.0;
    }

    private function nullableMoney(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private function specialResponsibleRules(array $settings): array
    {
        return collect($settings['special_responsible_net_commission_percentages'] ?? [])
            ->mapWithKeys(function (mixed $rule, mixed $responsibleKey): array {
                $key = trim((string) $responsibleKey);

                return $key === '' ? [] : [$key => [
                    'label' => trim((string) data_get($rule, 'label')),
                    'percent' => max(0, min(1, (float) data_get($rule, 'percent', 0))),
                ]];
            })
            ->filter(fn (array $rule): bool => $rule['percent'] > 0)
            ->all();
    }

    private function resolveIncentive(float $percentage, array $brackets): float
    {
        foreach ($brackets as $bracket) {
            if ($percentage >= (float) ($bracket['min_percent'] ?? 0)) {
                return (float) ($bracket['incentive'] ?? 0);
            }
        }

        return 0.0;
    }

    private function normalizeZone(?string $value): string
    {
        $zone = trim((string) $value);

        return match (Str::of($zone)->ascii()->lower()->trim()->toString()) {
            'zona cristina' => 'Zona Cristina',
            'zona nuria' => 'Zona Nuria',
            'zona carlos' => 'Zona Carlos',
            'zona irene' => 'Zona Irene',
            'general', 'sin zona', '' => 'Sin Zona',
            default => $zone,
        };
    }

    private function fallbackZoneFromDelegation(?string $delegation): string
    {
        return self::ZONE_BY_DELEGATION[$this->delegationKey((string) $delegation)] ?? 'Sin Zona';
    }

    private function delegationKey(string $delegation): string
    {
        return Str::of($this->formulaConfig->normalizeDelegationLabel($delegation))
            ->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')
            ->replaceMatches('/\s+/', ' ')->trim()->toString();
    }

    private function isExcludedZone(string $zoneName): bool
    {
        return in_array(Str::of($zoneName)->ascii()->lower()->trim()->toString(), ['sin zona', 'general'], true);
    }

    private function normalizeInterestRate(string $value): string
    {
        return Str::of($value)->replace(',', '.')->replace('%', '')->trim()->toString();
    }

    private function requiresVehicleClassification(CarbonImmutable $periodStart): bool
    {
        return $periodStart->greaterThanOrEqualTo($this->classificationEffectiveFrom());
    }

    private function classificationEffectiveFrom(): CarbonImmutable
    {
        return CarbonImmutable::parse(
            (string) config(
                'commercial_commissions.financial_vehicle_classification.effective_from',
                self::VEHICLE_SEGMENT_EFFECTIVE_FROM,
            ),
            config('app.timezone'),
        )->startOfDay();
    }

    private function queryOperations(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        bool $includeRawPayload = false,
    ): Collection {
        $columns = self::OPPORTUNITY_COLUMNS;
        if ($includeRawPayload) {
            $columns[] = 'raw_payload';
        }

        return SalesforceOpportunity::query()
            ->select($columns)
            ->where('cv_signed_date', '>=', $periodStart->toDateString())
            ->where('cv_signed_date', '<', $periodEnd->toDateString())
            ->whereRaw("LOWER(COALESCE(stage_name, '')) <> ?", ['cerrada perdida'])
            ->where(function ($builder): void {
                $builder
                    ->whereRaw("LOWER(COALESCE(opportunity_record_type_formula, '')) IN (?, ?)", ['venta', 'cambio'])
                    ->orWhere(function ($fallback): void {
                        $fallback
                            ->where(function ($emptyFormula): void {
                                $emptyFormula->whereNull('opportunity_record_type_formula')
                                    ->orWhere('opportunity_record_type_formula', '');
                            })
                            ->whereRaw("LOWER(COALESCE(record_type_name, '')) IN (?, ?)", ['venta', 'cambio']);
                    });
            })
            ->orderBy('cv_signed_date')
            ->orderBy('salesforce_id')
            ->get();
    }

    private function blockingIssues(CarbonImmutable $month): array
    {
        if ($month->greaterThanOrEqualTo(CarbonImmutable::parse('2026-12-01'))
            && config('commercial_commissions.financial_vehicle_classification.contract_verified') !== true) {
            return [
                'Contrato Salesforce VN/VO no verificado para Financieros desde diciembre de 2026. Falta el contrato de clasificación VN/VO. La exportación queda pendiente de certificación; el flag desactivado no restaura la lógica anterior ni habilita heurísticas.',
            ];
        }

        if (! Schema::hasTable('salesforce_opportunities')) {
            return ['La tabla local salesforce_opportunities no existe todavia.'];
        }

        $missing = collect(self::OPPORTUNITY_COLUMNS)
            ->reject(fn (string $column): bool => Schema::hasColumn('salesforce_opportunities', $column))
            ->values()->all();

        return $missing === [] ? [] : [
            'Faltan columnas locales para Financieros en salesforce_opportunities: '.implode(', ', $missing).'. Ejecuta migrate y resync de opportunities.',
        ];
    }

    private function emptyPayload(string $month, string $monthLabel, array $issues): array
    {
        return [
            'ready' => false,
            'month' => $month,
            'month_label' => $monthLabel,
            'issues' => $issues,
            'warnings' => [],
            'diagnostics' => [],
            'summary_rows' => [],
            'segment_summary_rows' => [],
            'delegation_rows' => [],
            'detail_rows' => [],
        ];
    }
}
