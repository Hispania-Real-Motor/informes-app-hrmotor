<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\HrEmploymentDate;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceReview;
use App\Models\SalesforceUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommercialCommissionDashboardService
{
    private const MONTHLY_PURCHASE_COMMISSION_START = '2026-06-01';

    private const SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM = '2026-11-01';

    private const STORE_MANAGER_PENALTY_RULE_EFFECTIVE_FROM = '2026-10-01';

    private const STORE_MANAGER_OWNER_SHARED_DELIVERY_EFFECTIVE_FROM = '2026-11-01';

    private const PURCHASE_DATE_CUTOFF = '2026-05-01';

    private const ALLOWED_PURCHASE_SOURCES = [
        'cambio',
        'compradirecta',
    ];

    private const COMMERCIAL_PROFILES = [
        'Compra/Venta',
        'Comerciales Partner Community',
    ];

    private const TECHNICAL_OWNER_IDS = [
        '0052X00000AP4U5QAL',
        '0057R00000AKkz0QAD',
        '0057R00000CQGZaQAP',
    ];

    private const TECHNICAL_OWNER_NAMES = [
        'admin adesso',
        'api user',
        'carlos torres',
        'platform integration user',
    ];

    private const OPPORTUNITY_COLUMNS = [
        'salesforce_id',
        'name',
        'amount',
        'opo_for_importe_total',
        'stage_name',
        'record_type_name',
        'owner_id',
        'owner_name',
        'owner_is_active',
        'owner_delegation',
        'report_owner_delegation',
        'delivery_store',
        'purchase_appraisal_id',
        'purchase_delegation_id',
        'purchase_delegation_name',
        'account_name',
        'shared_delivery_id',
        'shared_delivery_name',
        'garantia_total',
        'beneficio_financiacion_comercial',
        'importe_financiado',
        'financial_commission',
        'gestion_de_venta',
        'opo_div_descuento',
        'vehicle_interest_id',
        'appraised_vehicle_id',
        'appraised_vehicle_plate',
        'vehicle_sale_price',
        'vehicle_purchase_price',
        'vehicle_purchase_source',
        'vehicle_purchase_date',
        'vehicle_buyer_id',
        'vehicle_buyer_name',
        'vehicle_plate',
        'vehicle_entry_date',
        'vehicle_days_in_stock',
        'cv_signed',
        'cv_signed_date',
        'raw_payload',
    ];

    private const REVIEW_COLUMNS = [
        'salesforce_id',
        'created_date',
        'owner_id',
        'owner_name',
        'opportunity_salesforce_id',
        'opportunity_name',
        'opportunity_owner_id',
        'opportunity_owner_name',
        'opportunity_record_type_name',
        'opportunity_cv_signed_date',
    ];

    /** @var array<string, Collection<int, SalesforceOpportunity>> */
    private array $purchaseCandidatesCache = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $purchaseCommissionDetailsCache = [];

    /** @var array<int, string> */
    private array $storeManagerGlobalIssues = [];

    /** @var array<int, array<string, mixed>> */
    private array $storeManagerDeliveryDiagnostics = [];

    /** @var array<string, mixed>|null */
    private ?array $storeManagerEconomicReconciliation = null;

    /** @var array<string, mixed>|null */
    private ?array $storeManagerPurchaseDiagnostics = null;

    /** @var array<string, array<string, mixed>> */
    private array $economicOpportunityExclusionEvidence = [];

    /** @var array<string, array<string, mixed>> */
    private array $economicOpportunityExclusionMetrics = [];

    public function __construct(
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
        private readonly CommercialCommissionDelegationReviewsService $delegationReviews,
        private readonly CommercialFinancingPenaltyService $financingPenalties,
        private readonly CommissionMonthResolver $monthResolver,
        private readonly DelegationManagerHistoryResolver $delegationManagers,
        private readonly EligibleDeliveryOpportunityQuery $deliveryOpportunities,
        private readonly StoreManagerCommissionTargetService $storeManagerTargets,
        private readonly StoreManagerIndividualExemptionService $storeManagerExemption,
        private readonly StoreManagerTeamRosterService $storeManagerRoster,
    ) {}

    public function build(
        ?string $month,
        bool $includeSummaryRows = true,
        bool $includeDelegationRows = true,
        bool $includeDetails = true,
        bool $materializeStoreManagerTargets = true,
    ): array {
        $this->storeManagerGlobalIssues = [];
        $this->storeManagerDeliveryDiagnostics = [];
        $this->storeManagerEconomicReconciliation = null;
        $this->storeManagerPurchaseDiagnostics = null;
        $this->economicOpportunityExclusionEvidence = [];
        $this->economicOpportunityExclusionMetrics = [];
        $monthContext = $this->monthResolver->resolveWithContext($month);
        $selectedMonth = $monthContext['month'];
        $periodStart = $selectedMonth->startOfMonth();
        $periodEnd = $periodStart->addMonth();
        $formulaSettings = $this->formulaConfig->forMonth($selectedMonth);
        $storeManagerPlanActive = $selectedMonth->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM));
        $storeManagerTargets = $storeManagerPlanActive
            ? ($materializeStoreManagerTargets
                ? $this->storeManagerTargets->materializeForMonth($selectedMonth)
                : $this->storeManagerTargets->forMonth($selectedMonth))
            : [];
        $blockingIssues = $this->blockingIssues($selectedMonth);
        $diagnostics = $this->diagnostics($selectedMonth, $periodStart, $periodEnd, $blockingIssues, $formulaSettings);
        $financingPenaltyLedger = $this->financingPenalties->forMonth($selectedMonth);
        $warnings = $this->warnings($diagnostics);
        if ($monthContext['warning'] !== null) {
            array_unshift($warnings, $monthContext['warning']);
        }

        if (($financingPenaltyLedger['unmatched_rows'] ?? []) !== []) {
            $warnings[] = 'Hay '.count($financingPenaltyLedger['unmatched_rows']).' penalizaciones de cancelacion sin match por email con Salesforce. No se han aplicado.';
        }

        $summaryRows = $blockingIssues === [] && $includeSummaryRows
            ? $this->buildSummaryRows($periodStart, $periodEnd, $formulaSettings, $financingPenaltyLedger, $includeDetails)
            : [];
        $storeManagerRowsCanBeBuilt = $blockingIssues === [] || ($storeManagerPlanActive && ! collect($blockingIssues)->contains(
            fn (string $issue): bool => Str::startsWith($issue, ['La tabla', 'Falta la columna', 'La réplica local de usuarios'])
        ));
        $delegationRows = $storeManagerRowsCanBeBuilt && $includeDelegationRows
            ? ($selectedMonth->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
                ? $this->buildStoreManagerProvisionalRows($selectedMonth, $storeManagerTargets)
                : $this->buildDelegationRows($periodStart, $periodEnd, $formulaSettings))
            : [];
        $delegationGlobalIssues = $this->storeManagerGlobalIssues;
        $blockingIssues = array_values(array_unique([
            ...$blockingIssues,
            ...$delegationGlobalIssues,
        ]));
        foreach ($delegationRows as $delegationRow) {
            if (filled($delegationRow['store_manager_alert'] ?? null)) {
                $warnings[] = $delegationRow['store_manager_alert'];
            }
        }
        $diagnostics['economic_exclusions'] = $this->economicOpportunityExclusionDiagnostics($selectedMonth);
        if ($storeManagerPlanActive) {
            $diagnostics['store_manager_pending_economic_exception_candidates'] = $this->formulaConfig->pendingCommercialEconomicExceptionCandidates();
            $diagnostics['store_manager_delivery_reconciliation'] = $this->summarizeStoreManagerDeliveryDiagnostics(
                $selectedMonth,
                $this->storeManagerDeliveryDiagnostics,
                count($storeManagerTargets),
            );
            if ($this->storeManagerEconomicReconciliation !== null) {
                $diagnostics['store_manager_economic_reconciliation'] = $this->storeManagerEconomicReconciliation;
            }
            if ($this->storeManagerPurchaseDiagnostics !== null) {
                $diagnostics['store_manager_purchase_reconciliation'] = $this->storeManagerPurchaseDiagnostics;
            }
        }

        return [
            'ready' => $blockingIssues === [],
            'month' => $selectedMonth->format('Y-m'),
            'month_label' => $selectedMonth->translatedFormat('F Y'),
            'appraiser_speed_rule_version' => CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION,
            'month_is_current' => $monthContext['is_current'],
            'economic_status' => $monthContext['status'],
            'last_updated_label' => $this->lastUpdatedLabel(),
            'issues' => $blockingIssues,
            'delegation_global_issues' => $delegationGlobalIssues,
            'warnings' => $warnings,
            'diagnostics' => $diagnostics,
            'summary_rows' => $summaryRows,
            'delegation_rows' => $delegationRows,
            'store_manager_plan' => $storeManagerPlanActive
                ? 'october_2026'
                : null,
            'store_manager_targets' => $storeManagerTargets,
            'store_manager_target_keys' => collect($storeManagerTargets)->pluck('store_key')->filter()->values()->all(),
        ];
    }

    /**
     * Reconcile physical purchases from the local replica without changing
     * any records. The command layer can use this result to compare business
     * counts with the same source contract used by the dashboard.
     *
     * @return array<string, mixed>
     */
    public function reconcileStoreManagerPurchases(
        ?string $month,
        string $delegationName = 'Palma',
        ?int $expectedCount = null,
    ): array {
        $monthContext = $this->monthResolver->resolveWithContext($month);
        $selectedMonth = $monthContext['month'];
        $targets = $this->storeManagerTargets->forMonth($selectedMonth);
        $requestedResolution = $this->storeManagerTargets->resolvePhysicalStore(null, $delegationName);
        $requestedKey = $requestedResolution['store_key']
            ?? $this->storeManagerTargets->normalizeKey($delegationName);
        $target = collect($targets)->first(fn (array $candidate): bool => $requestedKey === $this->storeManagerTargets->normalizeKey((string) $candidate['store_key']));
        $rawSourceRows = $this->monthlyStoreManagerPurchaseOpportunities(
            $selectedMonth->startOfMonth(),
            $selectedMonth->addMonth()->startOfMonth(),
        )->get()->values();
        $rawPartition = $this->partitionEconomicOpportunityRows(
            $rawSourceRows,
            $selectedMonth,
            'delegations',
            'physical_purchases_reconciliation',
        );
        $rawRows = $rawPartition['included'];
        $incomplete = $rawRows->filter(fn (SalesforceOpportunity $row): bool => blank($row->purchase_appraisal_id)
            || blank($row->purchase_delegation_id)
            || blank($row->purchase_delegation_name))->values();
        $completeRows = $rawRows->filter(fn (SalesforceOpportunity $row): bool => filled($row->purchase_appraisal_id)
            && filled($row->purchase_delegation_id)
            && filled($row->purchase_delegation_name))->values();
        $rowsForResolution = $rawRows
            ->filter(fn (SalesforceOpportunity $row): bool => filled($row->purchase_appraisal_id))
            ->values();
        $configuredTargetKeys = collect($targets)
            ->flatMap(fn (array $candidate): array => $this->storeManagerTargetKeys($candidate))
            ->unique()
            ->values();
        $authorizedStoreKeys = $configuredTargetKeys->all();
        $resolvedPurchases = $this->resolvePurchaseAttributions($rowsForResolution, $authorizedStoreKeys);
        $purchaseConflicts = $resolvedPurchases['conflicts'];
        $purchaseConflictEvidence = $resolvedPurchases['conflict_evidence'];
        $purchaseUnresolvedAppraisals = $resolvedPurchases['unresolved_appraisals'];
        $purchaseUnresolvedEvidence = $resolvedPurchases['unresolved_evidence'];
        $targetKey = $target === null ? null : $this->storeManagerTargets->normalizeKey((string) $target['store_key']);
        $unknownDelegationRows = $completeRows->filter(function (SalesforceOpportunity $row) use ($configuredTargetKeys, $authorizedStoreKeys): bool {
            $attribution = $this->purchasePhysicalAttribution($row, $authorizedStoreKeys);

            return $attribution === null || ! $configuredTargetKeys->contains($attribution['store_key']);
        })->values();
        $otherDelegationRows = $completeRows->filter(function (SalesforceOpportunity $row) use ($configuredTargetKeys, $targetKey, $authorizedStoreKeys): bool {
            $attribution = $this->purchasePhysicalAttribution($row, $authorizedStoreKeys);

            return $attribution !== null
                && $configuredTargetKeys->contains($attribution['store_key'])
                && $attribution['store_key'] !== $targetKey;
        })->values();
        $targetAppraisalIds = collect($resolvedPurchases['attributions'])
            ->filter(fn (array $attribution): bool => $targetKey !== null && $attribution['store_key'] === $targetKey)
            ->keys()
            ->merge(collect($purchaseConflicts)
                ->filter(fn (array $stores): bool => $targetKey !== null && in_array($targetKey, $stores, true))
                ->keys())
            ->map(fn (mixed $appraisal): string => (string) $appraisal)
            ->unique()
            ->values();
        $targetRows = $completeRows
            ->filter(fn (SalesforceOpportunity $row): bool => $targetAppraisalIds->contains(trim((string) $row->purchase_appraisal_id)))
            ->values();
        $groups = $targetRows->groupBy(fn (SalesforceOpportunity $row): string => trim((string) $row->purchase_appraisal_id));
        $crossMonthAppraisals = $this->purchaseAppraisalsFoundInMultipleMonths($groups->keys()->all());
        $uniqueRows = [];
        $duplicateRows = [];
        $conflictAppraisals = [];
        $conflictEvidence = [];
        $crossMonthRows = [];
        foreach ($groups as $appraisal => $rows) {
            if (isset($purchaseConflicts[(string) $appraisal])) {
                $conflictAppraisals[] = (string) $appraisal;
                $conflictEvidence[(string) $appraisal] = $purchaseConflictEvidence[(string) $appraisal] ?? [];

                continue;
            }
            if (in_array((string) $appraisal, $crossMonthAppraisals, true)) {
                $crossMonthRows[] = (string) $appraisal;

                continue;
            }
            $first = $rows->first();
            if ($rows->count() > 1) {
                $duplicateRows[] = [
                    'purchase_appraisal_id' => (string) $appraisal,
                    'source_count' => $rows->count(),
                ];
            }
            $uniqueRows[] = [
                'salesforce_id' => (string) ($first->salesforce_id ?: ''),
                'name' => (string) ($first->name ?: ''),
                'purchase_appraisal_id' => (string) $appraisal,
                'purchase_delegation_id' => (string) $first->purchase_delegation_id,
                'purchase_delegation_name' => (string) $first->purchase_delegation_name,
                'normalized_delegation' => $resolvedPurchases['attributions'][(string) $appraisal]['store_key'] ?? null,
                'cv_signed_date' => $first->cv_signed_date?->toDateString(),
                'classification' => 'eligible_unique',
            ];
        }

        return [
            'month' => $selectedMonth->format('Y-m'),
            'delegation_requested' => $delegationName,
            'delegation_target' => $target,
            'target_found' => $target !== null,
            'expected_count' => $expectedCount,
            'source_candidates_count' => $rawRows->count(),
            'source_candidates_count_before_exclusion' => $rawSourceRows->count(),
            'economic_excluded_count' => $rawPartition['excluded']->count(),
            'economic_exclusions' => $rawPartition['evidence'],
            'incomplete_count' => $incomplete->count(),
            'unknown_delegation_count' => $unknownDelegationRows->count(),
            'other_delegation_count' => $otherDelegationRows->count(),
            'duplicate_appraisal_count' => count($duplicateRows),
            'conflicting_appraisal_count' => count($conflictAppraisals),
            'unresolved_appraisal_count' => count($purchaseUnresolvedAppraisals),
            'cross_month_appraisal_count' => count($crossMonthRows),
            'eligible_unique_count' => count($uniqueRows),
            'difference_to_expected' => $expectedCount === null ? null : count($uniqueRows) - $expectedCount,
            'incomplete' => $incomplete->map(fn (SalesforceOpportunity $row): array => [
                'salesforce_id' => (string) ($row->salesforce_id ?: ''),
                'name' => (string) ($row->name ?: ''),
                'purchase_appraisal_id' => $row->purchase_appraisal_id,
                'purchase_delegation_id' => $row->purchase_delegation_id,
                'purchase_delegation_name' => $row->purchase_delegation_name,
                'classification' => 'incomplete_physical_evidence',
            ])->values()->all(),
            'unknown_delegation' => $unknownDelegationRows->map(fn (SalesforceOpportunity $row): array => [
                'salesforce_id' => (string) ($row->salesforce_id ?: ''),
                'name' => (string) ($row->name ?: ''),
                'purchase_appraisal_id' => (string) $row->purchase_appraisal_id,
                'purchase_delegation_id' => (string) $row->purchase_delegation_id,
                'purchase_delegation_name' => (string) $row->purchase_delegation_name,
                'classification' => 'unknown_delegation',
            ])->values()->all(),
            'other_delegation' => $otherDelegationRows->map(fn (SalesforceOpportunity $row): array => [
                'salesforce_id' => (string) ($row->salesforce_id ?: ''),
                'name' => (string) ($row->name ?: ''),
                'purchase_appraisal_id' => (string) $row->purchase_appraisal_id,
                'purchase_delegation_id' => (string) $row->purchase_delegation_id,
                'purchase_delegation_name' => (string) $row->purchase_delegation_name,
                'classification' => 'other_configured_delegation',
            ])->values()->all(),
            'duplicates' => $duplicateRows,
            'conflicting_appraisals' => $conflictAppraisals,
            'conflict_evidence' => $conflictEvidence,
            'unresolved_appraisals' => $purchaseUnresolvedAppraisals,
            'unresolved_evidence' => $purchaseUnresolvedEvidence,
            'cross_month_appraisals' => $crossMonthRows,
            'eligible_unique' => $uniqueRows,
        ];
    }

    /**
     * Read-only reconciliation of delivery-store evidence. Owner and report
     * owner delegations are returned as evidence only; neither is used as a
     * fallback for the physical store used by the Store Manager plan.
     *
     * @return array<string, mixed>
     */
    public function reconcileStoreManagerDeliveries(?string $month): array
    {
        $monthContext = $this->monthResolver->resolveWithContext($month);
        $selectedMonth = $monthContext['month'];
        if (! Schema::hasTable('salesforce_opportunities')) {
            return [
                'ready' => false,
                'month' => $selectedMonth->format('Y-m'),
                'issues' => ['La tabla local salesforce_opportunities no existe todavía.'],
                'rows' => [],
                'pending_rows' => [],
            ];
        }

        $requiredColumns = ['salesforce_id', 'name', 'record_type_name', 'cv_signed', 'cv_signed_date', 'delivery_store', 'owner_delegation', 'report_owner_delegation'];
        $missingColumns = collect($requiredColumns)
            ->reject(fn (string $column): bool => Schema::hasColumn('salesforce_opportunities', $column))
            ->values()
            ->all();
        if ($missingColumns !== []) {
            return [
                'ready' => false,
                'month' => $selectedMonth->format('Y-m'),
                'issues' => ['Faltan columnas de evidencia de entregas en salesforce_opportunities: '.implode(', ', $missingColumns).'.'],
                'rows' => [],
                'pending_rows' => [],
            ];
        }

        $targets = $this->storeManagerTargets->forMonth($selectedMonth);
        $sourceRows = $this->monthlyDelegationDeliveryOpportunities(
            $selectedMonth->startOfMonth(),
            $selectedMonth->addMonth()->startOfMonth(),
        )
            ->get()
            ->filter(fn (SalesforceOpportunity $row): bool => $this->countsAsDelegationDelivery($row));
        $partition = $this->partitionEconomicOpportunityRows(
            $sourceRows,
            $selectedMonth,
            'delegations',
            'physical_deliveries_reconciliation',
        );
        $rows = $partition['included']
            ->map(fn (SalesforceOpportunity $row): array => $this->deliveryDiagnosticPayload(
                $row,
                $this->storeManagerDeliveryResolution($row, $targets),
            ))
            ->values()
            ->all();
        $summary = $this->summarizeStoreManagerDeliveryDiagnostics($selectedMonth, $rows, count($targets));

        return [
            ...$summary,
            'source_candidates_count_before_exclusion' => $sourceRows->count(),
            'economic_excluded_count' => $partition['excluded']->count(),
            'economic_exclusions' => $partition['evidence'],
        ];
    }

    /**
     * Compare the owner/economic delivery universe with the physical delivery
     * universe for one owner and month. This method is deliberately read-only
     * and returns technical Opportunity identifiers only; it never exposes
     * customer, vehicle or contact data.
     *
     * @return array<string, mixed>
     */
    public function reconcileStoreManagerOwnerDeliveries(?string $month, string $ownerId): array
    {
        $selectedMonth = $this->monthResolver->resolve($month);
        $periodStart = $selectedMonth->startOfMonth();
        $periodEnd = $periodStart->addMonth();
        $ownerId = trim($ownerId);

        if ($ownerId === '') {
            return [
                'read_only' => true,
                'month' => $selectedMonth->format('Y-m'),
                'owner_id' => null,
                'issues' => ['Debe indicarse un propietario Salesforce para ejecutar la conciliación.'],
                'commercial_operations' => [],
                'physical_operations' => [],
                'discrepancies' => [],
            ];
        }

        $economicOwnerId = $this->economicIdentityId($ownerId, $selectedMonth);
        $economicAccountIds = $this->formulaConfig->commercialEconomicIdentityAccountIds($ownerId, $selectedMonth);
        $ownerCandidates = SalesforceUser::query()
            ->whereIn('salesforce_id', $economicAccountIds)
            ->get(['salesforce_id', 'name', 'profile_name', 'is_active', 'commission_appraiser', 'user_delegation'])
            ->keyBy(fn (SalesforceUser $user): string => (string) $user->salesforce_id);
        $owner = $ownerCandidates->get($economicOwnerId) ?? $ownerCandidates->get($ownerId);
        $ownerEligibility = $owner === null
            ? 'identity_unknown'
            : ($owner->is_active === true && $this->isEligibleCommercialUser($economicOwnerId, $owner->name, $owner, $selectedMonth)
                ? 'eligible'
                : 'not_eligible');
        $ownerDelegationKey = $this->validCurrentDelegationKey($owner?->user_delegation);
        $targets = $this->storeManagerTargets->forMonth($selectedMonth);

        $uniqueRows = static fn (Collection $rows): Collection => $rows
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->values();
        $commercialSourceRows = $uniqueRows($this->monthlyOpportunities($periodStart, $periodEnd, false)
            ->whereIn('owner_id', $economicAccountIds)
            ->get());
        $commercialPartition = $this->partitionEconomicOpportunityRows(
            $commercialSourceRows,
            $selectedMonth,
            'delegations',
            'owner_economic_operations',
        );
        $commercialRows = $commercialPartition['included'];
        $physicalSourceRows = $uniqueRows($this->monthlyDelegationDeliveryOpportunities($periodStart, $periodEnd)
            ->whereIn('owner_id', $economicAccountIds)
            ->get()
            ->filter(fn (SalesforceOpportunity $row): bool => $this->countsAsDelegationDelivery($row)));
        $physicalPartition = $this->partitionEconomicOpportunityRows(
            $physicalSourceRows,
            $selectedMonth,
            'delegations',
            'owner_physical_deliveries',
        );
        $physicalRows = $physicalPartition['included'];
        $physicalById = $physicalRows
            ->filter(fn (SalesforceOpportunity $row): bool => filled($row->salesforce_id))
            ->keyBy(fn (SalesforceOpportunity $row): string => (string) $row->salesforce_id);
        $commercialById = $commercialRows
            ->filter(fn (SalesforceOpportunity $row): bool => filled($row->salesforce_id))
            ->keyBy(fn (SalesforceOpportunity $row): string => (string) $row->salesforce_id);

        $commercialOperations = $commercialRows->map(function (SalesforceOpportunity $row) use ($physicalById, $targets, $economicOwnerId, $ownerDelegationKey, $ownerEligibility): array {
            $opportunityId = (string) ($row->salesforce_id ?: '');
            $isDelivery = $this->isDelivery($row);
            $isShared = filled($row->shared_delivery_id);
            $physicalRow = $physicalById->get($opportunityId);
            $resolution = $physicalRow === null
                ? null
                : $this->storeManagerDeliveryResolution($physicalRow, $targets);
            $physicalStoreKey = $resolution['store_key'] ?? null;
            $ownerPhysicalMatch = $ownerDelegationKey !== null
                && $physicalStoreKey !== null
                && $ownerDelegationKey === $physicalStoreKey;

            return [
                'opportunity_id' => $opportunityId,
                'record_type_name' => (string) ($row->record_type_name ?: ''),
                'signed_date' => $row->cv_signed_date?->toDateString(),
                'owner_id' => (string) $row->owner_id,
                'source_owner_id' => (string) $row->owner_id,
                'economic_identity_representative_id' => $economicOwnerId,
                'owner_eligibility' => $ownerEligibility,
                'owner_delegation_key' => $ownerDelegationKey,
                'shared' => $isShared,
                'shared_participant_id' => filled($row->shared_delivery_id) ? (string) $row->shared_delivery_id : null,
                'commercial_classification' => ! $isDelivery
                    ? 'not_delivery_operation'
                    : ($isShared ? 'shared_delivery_excluded_from_individual_counter' : 'commercial_individual_delivery'),
                'commercial_included' => true,
                'physical_included' => $physicalRow !== null,
                'delivery_store' => filled($row->delivery_store) ? (string) $row->delivery_store : null,
                'physical_resolution_status' => $resolution['status'] ?? 'not_in_physical_universe',
                'physical_store_key' => $physicalStoreKey,
                'owner_physical_store_match' => $ownerPhysicalMatch,
            ];
        })->values();

        $physicalOperations = $physicalRows->map(function (SalesforceOpportunity $row) use ($commercialById, $targets, $economicOwnerId, $ownerDelegationKey, $ownerEligibility): array {
            $opportunityId = (string) ($row->salesforce_id ?: '');
            $isDelivery = $this->isDelivery($row);
            $isShared = filled($row->shared_delivery_id);
            $resolution = $this->storeManagerDeliveryResolution($row, $targets);
            $physicalStoreKey = $resolution['store_key'] ?? null;

            return [
                'opportunity_id' => $opportunityId,
                'record_type_name' => (string) ($row->record_type_name ?: ''),
                'signed_date' => $row->cv_signed_date?->toDateString(),
                'owner_id' => (string) $row->owner_id,
                'source_owner_id' => (string) $row->owner_id,
                'economic_identity_representative_id' => $economicOwnerId,
                'owner_eligibility' => $ownerEligibility,
                'owner_delegation_key' => $ownerDelegationKey,
                'shared' => $isShared,
                'shared_participant_id' => filled($row->shared_delivery_id) ? (string) $row->shared_delivery_id : null,
                'physical_classification' => $commercialById->has($opportunityId)
                    ? 'physical_delivery_candidate'
                    : ($this->isFaciliteaOpportunity($row) && ! $isDelivery
                        ? 'physical_facilitea_only'
                        : 'physical_delivery_excluded_from_commercial_universe'),
                'commercial_included' => $commercialById->has($opportunityId),
                'physical_included' => true,
                'delivery_store' => filled($row->delivery_store) ? (string) $row->delivery_store : null,
                'physical_resolution_status' => $resolution['status'],
                'physical_resolution_reason' => $resolution['reason'],
                'physical_store_key' => $physicalStoreKey,
                'owner_physical_store_match' => $ownerDelegationKey !== null
                    && $physicalStoreKey !== null
                    && $ownerDelegationKey === $physicalStoreKey,
            ];
        })->values();

        $commercialIndividualIds = $commercialRows
            ->filter(fn (SalesforceOpportunity $row): bool => $this->isDelivery($row) && blank($row->shared_delivery_id))
            ->pluck('salesforce_id')
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();
        $physicalDeliveryIds = $physicalRows
            ->pluck('salesforce_id')
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();
        $physicalIndividualIds = $physicalRows
            ->filter(fn (SalesforceOpportunity $row): bool => $this->isDelivery($row) && blank($row->shared_delivery_id))
            ->pluck('salesforce_id')
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();

        $discrepancies = [];
        foreach ($commercialOperations as $operation) {
            if ($operation['commercial_classification'] === 'commercial_individual_delivery'
                && $operation['physical_included'] === false) {
                $discrepancies[] = [
                    'opportunity_id' => $operation['opportunity_id'],
                    'type' => 'commercial_only_individual_delivery',
                    'reason' => 'La entrega individual pertenece al universo económico del propietario, pero no aparece en el universo físico de entregas de la réplica.',
                ];
            }
            if ($operation['commercial_classification'] === 'commercial_individual_delivery'
                && $operation['physical_included'] === true
                && $operation['physical_resolution_status'] !== 'matched') {
                $discrepancies[] = [
                    'opportunity_id' => $operation['opportunity_id'],
                    'type' => 'physical_attribution_pending',
                    'reason' => 'La operación sigue computando para el propietario elegible, pero su tienda física requiere conciliación.',
                ];
            }
            if ($operation['commercial_classification'] === 'commercial_individual_delivery'
                && $operation['owner_physical_store_match'] === false
                && $operation['physical_resolution_status'] === 'matched'
                && $operation['owner_delegation_key'] !== null) {
                $discrepancies[] = [
                    'opportunity_id' => $operation['opportunity_id'],
                    'type' => 'economic_owner_delivery_attributed_to_another_physical_store',
                    'reason' => 'La operación permanece en el equipo económico del propietario y cuenta físicamente en la tienda de entrega.',
                    'owner_delegation_key' => $operation['owner_delegation_key'],
                    'physical_store_key' => $operation['physical_store_key'],
                ];
            }
        }
        foreach ($physicalOperations as $operation) {
            if ($operation['commercial_included'] === false) {
                $discrepancies[] = [
                    'opportunity_id' => $operation['opportunity_id'],
                    'type' => 'physical_only_delivery',
                    'reason' => $operation['physical_classification'] === 'physical_facilitea_only'
                        ? 'La operación se conserva en el universo físico por la regla Facilitea y no es una entrega individual del universo económico.'
                        : 'La operación física no está presente en el universo económico del propietario; revisar actividad, gestión de venta y filtros de elegibilidad.',
                ];
            }
        }

        return [
            'read_only' => true,
            'month' => $selectedMonth->format('Y-m'),
            'owner_id' => $ownerId,
            'economic_owner_id' => $economicOwnerId,
            'economic_identity_account_ids' => $economicAccountIds,
            'owner_eligibility' => $ownerEligibility,
            'owner_delegation_key' => $ownerDelegationKey,
            'filters' => [
                'commercial_universe' => 'monthlyOpportunities + isDelivery + owner_id',
                'physical_universe' => 'monthlyDelegationDeliveryOpportunities + countsAsDelegationDelivery + owner_id',
                'shared_individual_counter' => 'excluded',
            ],
            'counts' => [
                'commercial_operations' => $commercialRows->count(),
                'commercial_individual_deliveries' => $commercialIndividualIds->count(),
                'physical_deliveries' => $physicalDeliveryIds->count(),
                'physical_individual_deliveries' => $physicalIndividualIds->count(),
                'commercial_only_individual_deliveries' => $commercialIndividualIds->diff($physicalDeliveryIds)->count(),
                'physical_only_deliveries' => $physicalDeliveryIds->diff($commercialRows->pluck('salesforce_id'))->filter()->unique()->count(),
            ],
            'commercial_individual_delivery_ids' => $commercialIndividualIds->all(),
            'physical_delivery_ids' => $physicalDeliveryIds->all(),
            'physical_individual_delivery_ids' => $physicalIndividualIds->all(),
            'economic_exclusions' => [
                ...$commercialPartition['evidence'],
                ...$physicalPartition['evidence'],
            ],
            'commercial_operations' => $commercialOperations->all(),
            'physical_operations' => $physicalOperations->all(),
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $targets
     * @return array<string, mixed>
     */
    private function storeManagerDeliveryResolution(SalesforceOpportunity $row, array $targets): array
    {
        $originalStore = trim((string) $row->delivery_store);
        $sourceResolution = $this->storeManagerTargets->resolvePhysicalStore(null, $originalStore);
        if ($sourceResolution['status'] === 'missing') {
            return [
                'status' => 'missing',
                'issue_category' => 'identity_error',
                'store_key' => null,
                'target' => null,
                'target_names' => [],
                'reason' => 'El campo delivery_store está vacío; no se puede acreditar la tienda física.',
            ];
        }
        if ($sourceResolution['status'] === 'ambiguous') {
            return [
                'status' => 'ambiguous',
                'issue_category' => 'identity_error',
                'store_key' => null,
                'target' => null,
                'target_names' => [],
                'reason' => $sourceResolution['reason'],
            ];
        }
        if (($sourceResolution['status'] ?? null) !== 'matched') {
            return [
                'status' => (string) ($sourceResolution['status'] ?? 'unknown'),
                'issue_category' => 'identity_error',
                'store_key' => $sourceResolution['store_key'] ?? null,
                'target' => null,
                'target_names' => [],
                'reason' => $sourceResolution['reason'] ?? 'La identidad física no se puede verificar.',
            ];
        }

        $storeKey = $sourceResolution['store_key'];
        $matches = collect($targets)
            ->filter(fn (array $target): bool => $storeKey !== null
                && in_array($storeKey, $this->storeManagerTargetKeys($target), true))
            ->values();
        if ($matches->count() > 1) {
            return [
                'status' => 'ambiguous',
                'issue_category' => 'identity_error',
                'store_key' => $storeKey,
                'target' => null,
                'target_names' => $matches->pluck('store_name')->values()->all(),
                'reason' => 'La tienda física coincide con más de un objetivo autorizado: '.$matches->pluck('store_name')->implode(', ').'.',
            ];
        }
        if ($matches->isEmpty()) {
            return [
                'status' => 'unknown',
                'issue_category' => 'target_missing',
                'store_key' => $storeKey,
                'target' => null,
                'target_names' => [],
                'reason' => $storeKey === 'malaga-santa-barbara'
                    ? 'La fuente identifica Málaga Santa Bárbara, pero el mes no tiene un objetivo autorizado para esa tienda.'
                    : 'La tienda física no corresponde a ningún objetivo autorizado del mes.',
            ];
        }

        return [
            'status' => 'matched',
            'issue_category' => null,
            'store_key' => $storeKey,
            'target' => $matches->first(),
            'target_names' => $matches->pluck('store_name')->values()->all(),
            'reason' => null,
        ];
    }

    /** @return array<int, string> */
    private function storeManagerTargetKeys(array $target): array
    {
        $keys = [
            $this->storeManagerTargets->normalizeKey((string) ($target['store_key'] ?? '')),
        ];
        $nameResolution = $this->storeManagerTargets->resolvePhysicalStore(null, (string) ($target['store_name'] ?? ''));
        if ($nameResolution['store_key'] !== null) {
            $keys[] = $nameResolution['store_key'];
        } else {
            $keys[] = $this->storeManagerTargets->normalizeKey((string) ($target['store_name'] ?? ''));
        }

        return array_values(array_filter(array_unique($keys)));
    }

    /** @return array<string, mixed> */
    private function deliveryDiagnosticPayload(SalesforceOpportunity $row, array $resolution): array
    {
        $originalStore = trim((string) $row->delivery_store);
        $ownerDelegation = trim((string) $row->owner_delegation);
        $reportOwnerDelegation = trim((string) $row->report_owner_delegation);
        $inconsistencies = [];
        if ($originalStore === '' && ($ownerDelegation !== '' || $reportOwnerDelegation !== '')) {
            $inconsistencies[] = 'delivery_store está vacío aunque existen campos de delegación de propietario; esos campos no sustituyen la tienda física.';
        }
        if ($ownerDelegation !== '' && $reportOwnerDelegation !== '' && $ownerDelegation !== $reportOwnerDelegation) {
            $inconsistencies[] = 'owner_delegation y report_owner_delegation no coinciden.';
        }

        return [
            'opportunity_id' => (string) ($row->salesforce_id ?: ''),
            'salesforce_id' => (string) ($row->salesforce_id ?: ''),
            'opportunity_name' => (string) ($row->name ?: ''),
            'record_type_name' => (string) ($row->record_type_name ?: ''),
            'signed_date' => $row->cv_signed_date?->toDateString(),
            'cv_signed_date' => $row->cv_signed_date?->toDateString(),
            'original_store' => $originalStore !== '' ? $originalStore : null,
            'delivery_store' => $originalStore !== '' ? $originalStore : null,
            'available_physical_delegation_evidence' => [
                'delivery_store' => $originalStore !== '' ? $originalStore : null,
                'owner_delegation' => $ownerDelegation !== '' ? $ownerDelegation : null,
                'report_owner_delegation' => $reportOwnerDelegation !== '' ? $reportOwnerDelegation : null,
            ],
            'resolution_status' => $resolution['status'],
            'issue_category' => $resolution['issue_category'] ?? null,
            'resolved_store_key' => $resolution['store_key'],
            'authorized_store_name' => data_get($resolution, 'target.store_name'),
            'reason' => $resolution['reason'],
            'possible_sync_inconsistencies' => $inconsistencies,
        ];
    }

    private function deliverySourceIssue(SalesforceOpportunity $row, array $resolution): string
    {
        $salesforceId = (string) ($row->salesforce_id ?: 'sin Salesforce ID');
        $name = (string) ($row->name ?: 'sin nombre');
        $originalStore = trim((string) $row->delivery_store);

        return match ($resolution['status']) {
            'missing' => sprintf(
                'Entrega física pendiente: %s (%s) carece de tienda de entrega verificable; no se usa owner_delegation como sustituto.',
                $salesforceId,
                $name,
            ),
            'ambiguous' => sprintf(
                'Entrega física pendiente: %s contiene una tienda ambigua "%s"; %s',
                $salesforceId,
                $originalStore,
                $resolution['reason'],
            ),
            default => $resolution['store_key'] === 'malaga-santa-barbara'
                ? sprintf('Entrega física pendiente: %s corresponde a Málaga Santa Bárbara, pero no existe un objetivo autorizado para el mes.', $salesforceId)
                : sprintf(
                    'Entrega física pendiente: %s contiene una tienda desconocida "%s"; no se ha atribuido a ningún objetivo.',
                    $salesforceId,
                    $originalStore,
                ),
        };
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function summarizeStoreManagerDeliveryDiagnostics(CarbonImmutable $month, array $rows, int $targetCount): array
    {
        $collection = collect($rows);
        $pending = $collection->reject(fn (array $row): bool => ($row['resolution_status'] ?? null) === 'matched')->values();

        return [
            'ready' => $pending->isEmpty(),
            'month' => $month->format('Y-m'),
            'target_count' => $targetCount,
            'source_candidates_count' => $collection->count(),
            'matched_count' => $collection->where('resolution_status', 'matched')->count(),
            'missing_count' => $collection->where('resolution_status', 'missing')->count(),
            'ambiguous_count' => $collection->where('resolution_status', 'ambiguous')->count(),
            'unknown_count' => $collection->where('resolution_status', 'unknown')->count(),
            'identity_error_count' => $collection->where('issue_category', 'identity_error')->count(),
            'target_missing_count' => $collection->where('issue_category', 'target_missing')->count(),
            'pending_count' => $pending->count(),
            'rows' => $collection->all(),
            'pending_rows' => $pending->all(),
            'identity_error_rows' => $collection->where('issue_category', 'identity_error')->values()->all(),
            'target_missing_rows' => $collection->where('issue_category', 'target_missing')->values()->all(),
        ];
    }

    /**
     * Reconcile every economic delivery before it is consumed by a team
     * component. This is intentionally an in-memory pass over the already
     * batched period query: an owner or membership problem must be visible in
     * diagnostics instead of silently removing an operation from all teams.
     *
     * @param  Collection<int, SalesforceOpportunity>  $economicOperations
     * @param  Collection<string, SalesforceUser>  $employmentUsers
     * @param  array<string, array<int, array<string, mixed>>>  $economicMemberships
     * @param  array<string, array<int, array<string, mixed>>>  $operationalMemberships
     * @param  array<string, array<int, string>>  $deliveryStoreKeysByOperation
     * @return array<string, mixed>
     */
    private function summarizeStoreManagerEconomicReconciliation(
        CarbonImmutable $month,
        Collection $economicOperations,
        Collection $employmentUsers,
        array $economicMemberships,
        array $operationalMemberships,
        array $deliveryStoreKeysByOperation,
    ): array {
        $operationalDelegationKeys = collect($operationalMemberships)
            ->flatMap(fn (mixed $memberships): array => collect($memberships)
                ->pluck('delegation_key')
                ->map(fn (mixed $delegationKey): string => trim((string) $delegationKey))
                ->filter()
                ->all())
            ->unique()
            ->values();
        $economicOperations = $economicOperations
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->values();
        $transferClassificationByOwner = $economicOperations
            ->groupBy(fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->owner_id, $month))
            ->mapWithKeys(fn (Collection $ownerRows, string $ownerId): array => [
                $ownerId => $this->storeManagerTransferClassification(
                    $month,
                    $economicMemberships[$ownerId] ?? [],
                    $ownerRows,
                ),
            ])
            ->all();
        $rows = $economicOperations
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->map(function (SalesforceOpportunity $row) use ($month, $employmentUsers, $economicMemberships, $operationalMemberships, $operationalDelegationKeys, $deliveryStoreKeysByOperation, $transferClassificationByOwner): array {
                $operationKey = filled($row->salesforce_id)
                    ? 'salesforce:'.(string) $row->salesforce_id
                    : 'row:'.spl_object_id($row);
                $operationId = (string) ($row->salesforce_id ?: 'sin Salesforce ID');
                $sourceOwnerId = trim((string) $row->owner_id);
                $ownerId = $this->economicIdentityId($sourceOwnerId, $month);
                $owner = $ownerId === ''
                    ? null
                    : ($employmentUsers->get($ownerId) ?? $this->employmentUserForEconomicIdentity($employmentUsers, $ownerId, $month));
                $physicalStoreKeys = collect($deliveryStoreKeysByOperation[$operationKey] ?? [])
                    ->map(fn (mixed $storeKey): string => trim((string) $storeKey))
                    ->filter()
                    ->unique()
                    ->values();
                $teamDelegationKeys = collect($economicMemberships[$ownerId] ?? [])
                    ->pluck('delegation_key')
                    ->map(fn (mixed $delegationKey): string => trim((string) $delegationKey))
                    ->filter()
                    ->unique()
                    ->values();
                $isTechnicalOwner = $owner !== null
                    && (in_array($ownerId, self::TECHNICAL_OWNER_IDS, true)
                        || in_array($sourceOwnerId, self::TECHNICAL_OWNER_IDS, true)
                        || in_array($this->normalizeUserName($owner->name), self::TECHNICAL_OWNER_NAMES, true));
                $economicException = $this->formulaConfig->commercialEconomicExceptionFor($ownerId, $month);
                $profileEligible = $owner !== null
                    && ! $isTechnicalOwner
                    && $this->isEligibleCommercialUser($ownerId, $owner->name ?: $row->owner_name, $owner, $month);
                // A verified period roster is historical evidence that can
                // keep an otherwise inactive current Salesforce user in the
                // economic universe. Do not let a live active flag erase a
                // valid closed-period operation.
                $isEligible = $owner !== null
                    && ! $isTechnicalOwner
                    && ($economicException['type'] ?? null) !== 'eligibility_exclusion'
                    && ($profileEligible || $teamDelegationKeys->isNotEmpty())
                    && ($owner?->is_active === true || $teamDelegationKeys->isNotEmpty());
                $status = 'economic_team_attributed';
                $reason = null;
                $exceptionAuthorization = null;
                $destinationExists = null;
                $ownerOperationalDelegationKeys = collect();

                if ($ownerId === '') {
                    $status = 'identity_unknown';
                    $reason = 'La operación no tiene OwnerId verificable.';
                } elseif ($owner === null) {
                    $status = 'identity_unknown';
                    $reason = 'El OwnerId no existe en la réplica local de usuarios Salesforce.';
                } elseif (($economicException['type'] ?? null) === 'eligibility_exclusion') {
                    $status = 'owner_not_eligible';
                    $reason = (string) ($economicException['reason'] ?? 'El propietario está excluido por decisión de negocio.');
                } elseif (($economicException['type'] ?? null) === 'economic_attribution') {
                    $configuredDelegationKey = $this->formulaConfig->canonicalEconomicDelegationKey($economicException['delegation_key'] ?? null) ?? '';
                    $ownerOperationalMemberships = collect($operationalMemberships[$ownerId] ?? [])
                        ->filter(fn (mixed $membership): bool => is_array($membership))
                        ->values();
                    $ownerOperationalDelegationKeys = $ownerOperationalMemberships
                        ->pluck('delegation_key')
                        ->map(fn (mixed $delegationKey): string => trim((string) $delegationKey))
                        ->filter()
                        ->unique()
                        ->values();
                    $ownerEffectivelyIncorporated = $ownerOperationalMemberships->contains(
                        function (array $membership) use ($configuredDelegationKey): bool {
                            $member = $membership['member'] ?? [];

                            return (string) ($membership['delegation_key'] ?? '') === $configuredDelegationKey
                                && ($member['is_operational_member'] ?? false) === true
                                && ($member['coverage_conflict'] ?? false) === false
                                && ! in_array($member['verification_status'] ?? null, ['conflict', 'invalid_identity'], true);
                        }
                    );
                    $destinationExists = $configuredDelegationKey !== ''
                        && $operationalDelegationKeys->contains($configuredDelegationKey);
                    $hasNoDoubleEconomicAttribution = $ownerOperationalDelegationKeys->count() === 1
                        && $ownerOperationalDelegationKeys->contains($configuredDelegationKey);

                    if ($owner !== null
                        && $destinationExists
                        && $ownerEffectivelyIncorporated
                        && $hasNoDoubleEconomicAttribution) {
                        $status = 'economic_attribution_exception';
                        $reason = (string) ($economicException['reason'] ?? 'Atribución económica mensual autorizada.');
                        $exceptionAuthorization = true;
                    } else {
                        $status = 'economic_exception_not_applied';
                        $reason = match (true) {
                            $owner === null => 'La excepción económica no se puede aplicar: la identidad del propietario no está resuelta.',
                            ! $destinationExists => 'La excepción económica no se puede aplicar: la delegación destino no existe en el roster operativo autorizado.',
                            ! $ownerEffectivelyIncorporated => 'La excepción económica no se puede aplicar: el propietario no está incorporado efectivamente al equipo destino.',
                            default => 'La excepción económica no se puede aplicar: existe riesgo de doble atribución económica.',
                        };
                    }
                } elseif (! $isEligible) {
                    $status = $isTechnicalOwner ? 'excluded_by_eligibility_rule' : 'owner_not_eligible';
                    $reason = $isTechnicalOwner
                        ? 'El propietario está excluido por una regla de elegibilidad técnica.'
                        : 'El propietario no está habilitado como comercial económico para el periodo.';
                } elseif ($teamDelegationKeys->isEmpty()) {
                    $status = 'economic_membership_unknown';
                    $reason = 'No existe una adscripción económica operativa verificable para el propietario en el periodo.';
                } elseif (($transferClassificationByOwner[$ownerId] ?? 'none') !== 'none'
                    || $teamDelegationKeys->count() > 1) {
                    $status = ($transferClassificationByOwner[$ownerId] ?? 'double_attribution_risk') === 'transfer_manual_review'
                        ? 'transfer_manual_review'
                        : 'double_attribution_risk';
                    $reason = $status === 'transfer_manual_review'
                        ? 'La transferencia temporal verificada puede afectar a la atribución económica mensual y requiere revisión manual.'
                        : 'El propietario tiene adscripciones múltiples sin un traslado temporal verificable; se mantiene el riesgo de doble atribución.';
                }

                return [
                    'operation_id' => $operationId,
                    'owner_id' => $ownerId !== '' ? $ownerId : null,
                    'source_owner_id' => $sourceOwnerId !== '' ? $sourceOwnerId : null,
                    'economic_identity_representative_id' => $ownerId !== '' ? $ownerId : null,
                    'economic_identity_account_ids' => $ownerId === ''
                        ? []
                        : $this->formulaConfig->commercialEconomicIdentityAccountIds($sourceOwnerId, $month),
                    'status' => $status,
                    'reason' => $reason,
                    'economic_exception' => $economicException,
                    'economic_exception_authorized' => $exceptionAuthorization === true,
                    'economic_exception_destination_exists' => $economicException === null
                        ? null
                        : $destinationExists,
                    'economic_operational_delegation_keys' => $economicException === null
                        ? []
                        : $ownerOperationalDelegationKeys->all(),
                    'physical_store_keys' => $physicalStoreKeys->all(),
                    'economic_team_delegation_keys' => $teamDelegationKeys->all(),
                    'financial_commission_available' => $row->financial_commission !== null,
                    'guarantee_total_available' => $row->garantia_total !== null,
                    'material_pending' => in_array($status, [
                        'identity_unknown',
                        'economic_membership_unknown',
                        'transfer_manual_review',
                        'double_attribution_risk',
                        'economic_exception_not_applied',
                    ], true),
                ];
            })
            ->values();
        $blockingStatuses = [
            'identity_unknown',
            'economic_membership_unknown',
            'transfer_manual_review',
            'double_attribution_risk',
            'economic_exception_not_applied',
        ];
        $issuesByStore = [];
        foreach ($rows->filter(fn (array $row): bool => in_array($row['status'], $blockingStatuses, true)) as $row) {
            foreach ($row['physical_store_keys'] as $storeKey) {
                $issuesByStore[$storeKey] = array_values(array_unique([
                    ...($issuesByStore[$storeKey] ?? []),
                    sprintf(
                        'Operación económica %s pendiente de conciliación (%s): %s',
                        $row['operation_id'],
                        $row['status'],
                        $row['reason'] ?? 'sin motivo técnico disponible',
                    ),
                ]));
            }
        }
        $pendingRows = $rows->filter(fn (array $row): bool => ($row['material_pending'] ?? false) === true)->values();
        $statusCounts = $rows
            ->countBy('status')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
        $ownerStatuses = $rows
            ->groupBy(fn (array $row): string => (string) ($row['owner_id'] ?? ''))
            ->map(function (Collection $ownerRows, string $ownerId): array {
                return [
                    'owner_id' => $ownerId !== '' ? $ownerId : null,
                    'operation_count' => $ownerRows->count(),
                    'statuses' => $ownerRows->pluck('status')->unique()->values()->all(),
                    'material_pending' => $ownerRows->contains(fn (array $row): bool => ($row['material_pending'] ?? false) === true),
                ];
            })
            ->values()
            ->all();

        return [
            'ready' => $pendingRows->isEmpty(),
            'month' => $month->format('Y-m'),
            'source_economic_operations_count' => $rows->count(),
            'material_pending_count' => $pendingRows->count(),
            'status_counts' => $statusCounts,
            'owner_statuses' => $ownerStatuses,
            'rows' => $rows->all(),
            'pending_rows' => $pendingRows->all(),
            'unassigned_pending_rows' => $pendingRows
                ->filter(fn (array $row): bool => ($row['physical_store_keys'] ?? []) === [])
                ->values()
                ->all(),
            'issues_by_store' => $issuesByStore,
            'authorized_exception_owner_ids' => $rows
                ->filter(fn (array $row): bool => ($row['economic_exception_authorized'] ?? false) === true)
                ->pluck('owner_id')
                ->filter()
                ->map(fn (mixed $ownerId): string => (string) $ownerId)
                ->unique()
                ->values()
                ->all(),
        ];
    }

    /**
     * Expose the exact purchase resolution used to build the dashboard rows.
     * This keeps the read-only diagnostic auditable without querying or
     * resolving the period a second time.
     *
     * @param  array<string, mixed>  $resolvedPurchases
     * @param  array<string, string>  $purchaseOwners
     * @param  array<int, string>  $crossMonthAppraisals
     * @param  array<int, string>  $targetKeys
     * @param  array<int, string>  $purchaseSourceIssues
     * @return array<string, mixed>
     */
    private function summarizeStoreManagerPurchaseDiagnostics(
        CarbonImmutable $month,
        Collection $purchases,
        Collection $purchasesForResolution,
        array $resolvedPurchases,
        array $purchaseOwners,
        array $crossMonthAppraisals,
        int $targetCount,
        array $targetKeys,
        array $purchaseSourceIssues,
    ): array {
        $purchasesByStore = collect($targetKeys)
            ->mapWithKeys(fn (string $storeKey): array => [$storeKey => 0])
            ->merge(
                collect($purchaseOwners)
                    ->countBy()
                    ->map(fn (mixed $count): int => (int) $count)
                    ->all(),
            )
            ->all();
        $incompleteCount = $purchases
            ->filter(fn (SalesforceOpportunity $row): bool => blank($row->purchase_appraisal_id)
                || blank($row->purchase_delegation_id)
                || blank($row->purchase_delegation_name))
            ->count();

        return [
            'ready' => $purchaseSourceIssues === [],
            'month' => $month->format('Y-m'),
            'target_count' => $targetCount,
            'source_candidates_count' => $purchases->count(),
            'resolution_candidates_count' => $purchasesForResolution->count(),
            'incomplete_count' => $incompleteCount,
            'matched_count' => count($resolvedPurchases['attributions'] ?? []),
            'conflicting_appraisal_count' => count($resolvedPurchases['conflicts'] ?? []),
            'unresolved_appraisal_count' => count($resolvedPurchases['unresolved_appraisals'] ?? []),
            'cross_month_appraisal_count' => count($crossMonthAppraisals),
            'eligible_unique_count' => count($purchaseOwners),
            'eligible_unique_by_store' => $purchasesByStore,
            'purchases_count_by_store' => $purchasesByStore,
            'conflicts' => $resolvedPurchases['conflicts'] ?? [],
            'conflict_evidence' => $resolvedPurchases['conflict_evidence'] ?? [],
            'unresolved_appraisals' => $resolvedPurchases['unresolved_appraisals'] ?? [],
            'unresolved_evidence' => $resolvedPurchases['unresolved_evidence'] ?? [],
            'cross_month_appraisals' => $crossMonthAppraisals,
            'issues' => array_values(array_unique($purchaseSourceIssues)),
        ];
    }

    /** @return array{delegation_id: string, delegation_name: string, store_key: string}|null */
    private function purchasePhysicalAttribution(SalesforceOpportunity $row, array $authorizedStoreKeys = []): ?array
    {
        $delegationId = trim((string) $row->purchase_delegation_id);
        $delegationName = trim((string) $row->purchase_delegation_name);
        if ($delegationId === '' || $delegationName === '') {
            return null;
        }

        $resolution = $this->storeManagerTargets->resolvePhysicalStore($delegationId, $delegationName, $authorizedStoreKeys);
        if ($resolution['store_key'] === null) {
            return null;
        }

        return [
            'delegation_id' => $delegationId,
            'delegation_name' => $delegationName,
            'store_key' => $resolution['store_key'],
        ];
    }

    /**
     * Resolve one physical attribution per appraisal and retain every source
     * opportunity when the physical identities contradict each other.
     *
     * @return array{
     *     attributions: array<string, array{delegation_id: string, delegation_name: string, store_key: string}>,
     *     conflicts: array<string, array<int, string>>,
     *     conflict_evidence: array<string, array<int, array<string, mixed>>>,
     *     unresolved_appraisals: array<int, string>,
     *     unresolved_evidence: array<string, array<int, array<string, mixed>>>
     * }
     */
    private function resolvePurchaseAttributions(Collection $rows, array $authorizedStoreKeys = []): array
    {
        $groups = $rows->groupBy(fn (SalesforceOpportunity $row): string => trim((string) $row->purchase_appraisal_id));
        $attributions = [];
        $conflicts = [];
        $conflictEvidence = [];
        $unresolvedAppraisals = [];
        $unresolvedEvidence = [];

        foreach ($groups as $appraisal => $appraisalRows) {
            $entries = $appraisalRows
                ->map(function (SalesforceOpportunity $row) use ($authorizedStoreKeys): array {
                    return [
                        'row' => $row,
                        'attribution' => $this->purchasePhysicalAttribution($row, $authorizedStoreKeys),
                    ];
                })
                ->values();
            $unresolvedRows = $entries
                ->filter(fn (array $entry): bool => $entry['attribution'] === null)
                ->values();
            if ($unresolvedRows->isNotEmpty()) {
                $unresolvedAppraisals[] = (string) $appraisal;
                $unresolvedEvidence[(string) $appraisal] = $entries
                    ->map(fn (array $entry): array => $this->purchaseAuditEvidence($entry['row'], $entry['attribution'], $authorizedStoreKeys))
                    ->unique(fn (array $evidence): string => implode('|', [
                        (string) ($evidence['salesforce_id'] ?? ''),
                        (string) ($evidence['purchase_appraisal_id'] ?? ''),
                        (string) ($evidence['purchase_delegation_id'] ?? ''),
                    ]))
                    ->values()
                    ->all();

                continue;
            }
            $attributedRows = $entries;
            if ($attributedRows->isEmpty()) {
                continue;
            }

            $identities = $attributedRows
                ->map(fn (array $entry): string => implode('|', [
                    $entry['attribution']['delegation_id'],
                    $entry['attribution']['store_key'],
                ]))
                ->unique()
                ->values();
            if ($identities->count() > 1) {
                $conflicts[(string) $appraisal] = $attributedRows
                    ->map(fn (array $entry): string => $entry['attribution']['store_key'])
                    ->unique()
                    ->values()
                    ->all();
                $conflictEvidence[(string) $appraisal] = $attributedRows
                    ->map(fn (array $entry): array => $this->purchaseAuditEvidence($entry['row'], $entry['attribution'], $authorizedStoreKeys))
                    ->unique(fn (array $evidence): string => implode('|', [
                        (string) ($evidence['salesforce_id'] ?? ''),
                        (string) ($evidence['purchase_appraisal_id'] ?? ''),
                        (string) ($evidence['purchase_delegation_id'] ?? ''),
                    ]))
                    ->values()
                    ->all();

                continue;
            }

            $attributions[(string) $appraisal] = $attributedRows->first()['attribution'];
        }

        return [
            'attributions' => $attributions,
            'conflicts' => $conflicts,
            'conflict_evidence' => $conflictEvidence,
            'unresolved_appraisals' => $unresolvedAppraisals,
            'unresolved_evidence' => $unresolvedEvidence,
        ];
    }

    /**
     * @param  array{delegation_id: string, delegation_name: string, store_key: string}|null  $attribution
     * @param  array<int, string>  $authorizedStoreKeys
     * @return array<string, mixed>
     */
    private function purchaseAuditEvidence(
        SalesforceOpportunity $row,
        ?array $attribution = null,
        array $authorizedStoreKeys = [],
    ): array {
        $delegationId = trim((string) $row->purchase_delegation_id);
        $delegationName = trim((string) $row->purchase_delegation_name);
        $resolution = $this->storeManagerTargets->resolvePhysicalStore($delegationId, $delegationName, $authorizedStoreKeys);
        $attribution ??= $delegationId !== '' && $delegationName !== '' && $resolution['store_key'] !== null
            ? [
                'delegation_id' => $delegationId,
                'delegation_name' => $delegationName,
                'store_key' => $resolution['store_key'],
            ]
            : null;

        return [
            'salesforce_id' => (string) ($row->salesforce_id ?: ''),
            'name' => (string) ($row->name ?: ''),
            'purchase_appraisal_id' => trim((string) $row->purchase_appraisal_id),
            'purchase_delegation_id' => $delegationId,
            'purchase_delegation_name' => $delegationName,
            'normalized_delegation' => $attribution['store_key'] ?? null,
            'physical_resolution_status' => $resolution['status'],
            'physical_resolution_reason' => $resolution['reason'],
            'physical_id_store_key' => $resolution['id_store_key'] ?? null,
            'physical_name_store_key' => $resolution['name_store_key'] ?? null,
            'cv_signed_date' => $row->cv_signed_date?->toDateString(),
        ];
    }

    private function buildStoreManagerProvisionalRows(CarbonImmutable $month, array $targets): array
    {
        if ($targets === []) {
            return [];
        }

        $periodStart = $month->startOfMonth();
        $physicalSourceRows = $this->monthlyDelegationDeliveryOpportunities($periodStart, $periodStart->addMonth())
            ->get()
            ->filter(fn (SalesforceOpportunity $row): bool => $this->countsAsDelegationDelivery($row))
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->values();
        $physicalPartition = $this->partitionEconomicOpportunityRows(
            $physicalSourceRows,
            $month,
            'delegations',
            'physical_deliveries',
        );
        $opportunities = $physicalPartition['included'];
        $economicSourceRows = $this->monthlyOpportunities($periodStart, $periodStart->addMonth(), false)
            // Keep historical owners in the economic universe. Their current
            // active flag is evidence for reconciliation, not a reason to
            // make a period operation disappear before it can be diagnosed.
            ->get()
            ->filter(fn (SalesforceOpportunity $row): bool => $this->isDelivery($row))
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->values();
        $economicPartition = $this->partitionEconomicOpportunityRows(
            $economicSourceRows,
            $month,
            'delegations',
            'economic_operations',
        );
        $economicOperations = $economicPartition['included'];
        $deliverySourceIssues = [];
        $purchaseSourceRows = $this->monthlyStoreManagerPurchaseOpportunities($periodStart, $periodStart->addMonth())
            ->get()
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->values();
        $purchasePartition = $this->partitionEconomicOpportunityRows(
            $purchaseSourceRows,
            $month,
            'delegations',
            'physical_purchases',
        );
        $purchases = $purchasePartition['included'];
        $purchaseSourceIssues = $purchases
            ->filter(fn (SalesforceOpportunity $row): bool => blank($row->purchase_appraisal_id) || blank($row->purchase_delegation_id) || blank($row->purchase_delegation_name))
            ->map(fn (SalesforceOpportunity $row): string => sprintf(
                'Compra física pendiente: %s (%s) carece de identificador de tasación o delegación física verificable.',
                (string) ($row->salesforce_id ?: 'sin Salesforce ID'),
                (string) ($row->name ?: 'sin nombre'),
            ))
            ->values()
            ->all();
        $purchasesForResolution = $purchases
            ->filter(fn (SalesforceOpportunity $row): bool => filled($row->purchase_appraisal_id))
            ->values();
        $targetKeys = collect($targets)
            ->pluck('store_key')
            ->map(fn (mixed $key): string => $this->storeManagerTargets->normalizeKey((string) $key))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $authorizedStoreKeys = collect($targets)
            ->flatMap(fn (array $target): array => $this->storeManagerTargetKeys($target))
            ->unique()
            ->values()
            ->all();
        $deliveriesByStore = collect();
        foreach ($opportunities as $row) {
            $salesforceId = (string) ($row->salesforce_id ?: 'sin Salesforce ID');
            $resolution = $this->storeManagerDeliveryResolution($row, $targets);
            $this->storeManagerDeliveryDiagnostics[] = $this->deliveryDiagnosticPayload($row, $resolution);
            if ($resolution['status'] !== 'matched') {
                $deliverySourceIssues[] = $this->deliverySourceIssue($row, $resolution);

                continue;
            }

            $storeKey = (string) $resolution['store_key'];
            $deliveriesByStore->put(
                $storeKey,
                $deliveriesByStore->get($storeKey, collect())->push($row),
            );
        }
        $deliveryStoreKeysByOperation = [];
        $deliveryStoreKeysByOwner = [];
        foreach ($deliveriesByStore as $storeKey => $storeOperations) {
            foreach ($storeOperations as $row) {
                $operationKey = filled($row->salesforce_id)
                    ? 'salesforce:'.(string) $row->salesforce_id
                    : 'row:'.spl_object_id($row);
                $deliveryStoreKeysByOperation[$operationKey] = array_values(array_unique([
                    ...($deliveryStoreKeysByOperation[$operationKey] ?? []),
                    (string) $storeKey,
                ]));
                $ownerId = $this->economicIdentityId((string) $row->owner_id, $month);
                if ($ownerId !== '') {
                    $deliveryStoreKeysByOwner[$ownerId] = array_values(array_unique([
                        ...($deliveryStoreKeysByOwner[$ownerId] ?? []),
                        (string) $storeKey,
                    ]));
                }
            }
        }
        $deliverySourceIssues = array_values(array_unique($deliverySourceIssues));
        $this->storeManagerGlobalIssues = array_values(array_unique([
            ...$this->storeManagerGlobalIssues,
            ...$deliverySourceIssues,
            ...$purchaseSourceIssues,
        ]));
        $resolvedPurchases = $this->resolvePurchaseAttributions($purchasesForResolution, $authorizedStoreKeys);
        $purchaseAttributions = $resolvedPurchases['attributions'];
        $purchaseConflicts = $resolvedPurchases['conflicts'];
        $purchaseConflictEvidence = $resolvedPurchases['conflict_evidence'];
        foreach ($resolvedPurchases['unresolved_appraisals'] as $appraisal) {
            $reasons = collect($resolvedPurchases['unresolved_evidence'][$appraisal] ?? [])
                ->pluck('physical_resolution_reason')
                ->filter()
                ->unique()
                ->values();
            $purchaseSourceIssues[] = sprintf(
                'Compra física pendiente: la tasación %s contiene una delegación física ambigua o no verificable; no se ha atribuido a ninguna tienda.%s',
                $appraisal,
                $reasons->isEmpty() ? '' : ' '.implode(' ', $reasons->all()),
            );
        }
        foreach ($purchaseConflicts as $appraisal => $stores) {
            $purchaseSourceIssues[] = sprintf(
                'Compra física pendiente: la tasación %s presenta atribuciones físicas contradictorias (tiendas normalizadas: %s).',
                $appraisal,
                implode(', ', $stores),
            );
        }
        $purchaseOwners = collect($purchaseAttributions)
            ->mapWithKeys(fn (array $attribution, string $appraisal): array => [$appraisal => $attribution['store_key']])
            ->all();
        $crossMonthAppraisals = $this->purchaseAppraisalsFoundInMultipleMonths(array_keys($purchaseAttributions));
        foreach ($crossMonthAppraisals as $appraisal) {
            $purchaseSourceIssues[] = sprintf(
                'Compra física pendiente: la tasación %s aparece firmada en más de un mes.',
                $appraisal,
            );
            unset($purchaseOwners[$appraisal]);
        }
        $purchasesByStore = collect($purchaseOwners)->countBy();
        foreach ($purchaseOwners as $appraisal => $storeKey) {
            if (! in_array($storeKey, $targetKeys, true)) {
                $purchaseSourceIssues[] = $storeKey === 'malaga-santa-barbara'
                    ? sprintf('Compra física pendiente: la tasación %s corresponde a Málaga Santa Bárbara, pero no existe un objetivo autorizado para el mes.', $appraisal)
                    : sprintf('Compra física pendiente: la tasación %s no corresponde a una tienda objetivo verificable.', $appraisal);
            }
        }
        $purchaseSourceIssues = array_values(array_unique($purchaseSourceIssues));
        $this->storeManagerGlobalIssues = array_values(array_unique([
            ...$this->storeManagerGlobalIssues,
            ...$purchaseSourceIssues,
        ]));
        $this->storeManagerPurchaseDiagnostics = $this->summarizeStoreManagerPurchaseDiagnostics(
            $month,
            $purchases,
            $purchasesForResolution,
            $resolvedPurchases,
            $purchaseOwners,
            $crossMonthAppraisals,
            count($targets),
            $targetKeys,
            $purchaseSourceIssues,
        );
        $calculator = app(StoreManagerCommissionPlanCalculator::class);
        $reviewPayloads = $this->delegationReviews->forMonthAndDelegations(
            $month,
            collect($targets)->pluck('store_name'),
        );
        $managerHistory = $this->delegationManagers->resolveOperational($month, collect($targets)->pluck('store_name')->all());
        $verifiedManagerIds = array_fill_keys($this->delegationManagers->verifiedManagerIds($month), true);
        $strictTeamRoster = $this->storeManagerRoster->resolve($month, collect($targets)->pluck('store_name')->all());
        $employmentCandidateIds = collect($strictTeamRoster)
            ->flatMap(fn (array $result): array => [
                ...array_keys($result['members'] ?? []),
                ...array_keys($result['observed_members'] ?? []),
            ])
            ->merge(collect($managerHistory)->pluck('store_manager_salesforce_user_id'))
            ->merge($opportunities->flatMap(fn (SalesforceOpportunity $row): array => array_values(array_filter([
                $row->owner_id,
                $row->shared_delivery_id,
            ]))))
            ->merge($economicOperations->pluck('owner_id'))
            ->map(fn (mixed $id): string => (string) $id)
            ->filter()
            ->unique()
            ->values();
        $employmentUserColumns = ['salesforce_id', 'name', 'profile_name', 'user_delegation', 'is_active', 'commission_appraiser'];
        foreach (['created_date', 'employment_date', 'employment_date_field', 'employment_date_source', 'employment_date_evidence_status'] as $column) {
            if (Schema::hasTable('salesforce_users') && Schema::hasColumn('salesforce_users', $column)) {
                $employmentUserColumns[] = $column;
            }
        }
        $employmentUsers = Schema::hasTable('salesforce_users')
            ? SalesforceUser::query()
                ->where(function (Builder $query) use ($employmentCandidateIds): void {
                    $query->whereIn('profile_name', self::COMMERCIAL_PROFILES)
                        ->orWhere('commission_appraiser', true)
                        ->orWhereIn('salesforce_id', $employmentCandidateIds->all());
                })
                ->get($employmentUserColumns)
                ->keyBy(fn (SalesforceUser $user): string => (string) $user->salesforce_id)
            : collect();
        $economicOperationsByOwner = $economicOperations
            ->groupBy(fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->owner_id, $month))
            ->map(fn (Collection $rows): Collection => $rows->values());
        $teamRoster = $this->storeManagerRoster->resolveOperational(
            $month,
            collect($targets)->pluck('store_name')->all(),
            $employmentUsers,
        );
        $teamMemberIds = collect($teamRoster)
            ->flatMap(fn (array $result): array => array_keys($result['operational_members'] ?? []))
            ->merge(collect($managerHistory)->pluck('store_manager_salesforce_user_id'))
            ->merge($opportunities->flatMap(fn (SalesforceOpportunity $row): array => array_values(array_filter([
                $row->owner_id,
                $row->shared_delivery_id,
            ]))))
            ->map(fn (mixed $id): string => (string) $id)
            ->filter()
            ->unique()
            ->values();
        if ($month->greaterThanOrEqualTo(CarbonImmutable::parse(self::SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM))
            && ! collect(['employment_date', 'employment_date_field', 'employment_date_source', 'employment_date_evidence_status'])
                ->every(fn (string $column): bool => Schema::hasColumn('salesforce_users', $column))) {
            $this->storeManagerGlobalIssues[] = 'La réplica local de usuarios Salesforce no contiene toda la evidencia de fecha laboral requerida para noviembre de 2026 o posteriores; ejecuta la migración pendiente.';
        }
        $legacyEmploymentDates = $month->lt(CarbonImmutable::parse(self::SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM))
            && Schema::hasTable('hr_employment_dates')
            ? HrEmploymentDate::query()
                ->whereIn('salesforce_user_id', $teamMemberIds->all())
                ->whereDate('effective_date', '<=', $month->endOfMonth()->toDateString())
                ->orderByDesc('effective_date')
                ->get()
                ->groupBy('salesforce_user_id')
            : collect();

        $globalIssues = $this->storeManagerGlobalIssues;
        $operationalMemberships = collect($teamRoster)
            ->flatMap(function (array $result, string $delegationKey): Collection {
                return collect($result['operational_members'] ?? [])
                    ->map(fn (array $member, string $userId): array => [
                        'user_id' => (string) $userId,
                        'delegation_key' => $delegationKey,
                        'member' => $member,
                    ])
                    ->values();
            })
            ->groupBy('user_id')
            ->all();
        // Reconciliation also needs conflicting observed evidence. It is not
        // part of the operational roster, because conflicted intervals must
        // not become an economic team, but they must remain diagnosable as a
        // double-attribution risk rather than an unknown membership.
        $economicMemberships = collect($teamRoster)
            ->flatMap(function (array $result, string $delegationKey): Collection {
                $observed = collect($result['observed_members'] ?? [])
                    ->map(fn (array $member, string $userId): array => [
                        'user_id' => (string) $userId,
                        'delegation_key' => $delegationKey,
                        'member' => $member,
                    ]);
                $operational = collect($result['operational_members'] ?? [])
                    ->map(fn (array $member, string $userId): array => [
                        'user_id' => (string) $userId,
                        'delegation_key' => $delegationKey,
                        'member' => $member,
                    ]);

                return $observed->concat($operational)->values();
            })
            ->groupBy('user_id')
            ->map(fn (Collection $members): array => $members
                ->unique(fn (array $membership): string => $membership['user_id'].'|'.$membership['delegation_key'])
                ->values()
                ->all())
            ->all();
        $operationalMemberships = $this->canonicalizeEconomicMemberships($operationalMemberships, $month);
        $economicMemberships = $this->canonicalizeEconomicMemberships($economicMemberships, $month);

        $this->storeManagerEconomicReconciliation = $this->summarizeStoreManagerEconomicReconciliation(
            $month,
            $economicOperations,
            $employmentUsers,
            $economicMemberships,
            $operationalMemberships,
            $deliveryStoreKeysByOperation,
        );
        foreach ($this->storeManagerEconomicReconciliation['unassigned_pending_rows'] ?? [] as $pendingRow) {
            $this->storeManagerGlobalIssues[] = sprintf(
                'Operación económica %s pendiente: no existe una tienda física objetivo verificable para aplicar su diagnóstico de atribución.',
                (string) ($pendingRow['operation_id'] ?? 'sin Salesforce ID'),
            );
        }
        $this->storeManagerGlobalIssues = array_values(array_unique($this->storeManagerGlobalIssues));
        $globalIssues = $this->storeManagerGlobalIssues;
        $economicIssuesByStore = $this->storeManagerEconomicReconciliation['issues_by_store'] ?? [];

        $authorizedEconomicExceptionOwnerIds = array_fill_keys(
            $this->storeManagerEconomicReconciliation['authorized_exception_owner_ids'] ?? [],
            true,
        );

        return array_map(function (array $target) use ($deliveriesByStore, $economicOperationsByOwner, $deliveryStoreKeysByOwner, $economicIssuesByStore, $purchasesByStore, $purchaseConflicts, $purchaseConflictEvidence, $calculator, $reviewPayloads, $managerHistory, $verifiedManagerIds, $teamRoster, $employmentUsers, $legacyEmploymentDates, $month, $globalIssues, $operationalMemberships, $economicMemberships, $authorizedEconomicExceptionOwnerIds): array {
            $storeKey = $this->storeManagerTargets->normalizeKey((string) $target['store_key']);
            $storeOperations = $deliveriesByStore->get($storeKey, collect())->values();
            $deliveries = $storeOperations->count();
            $individualDeliveries = $storeOperations
                ->filter(fn (SalesforceOpportunity $row): bool => blank($row->shared_delivery_id))
                ->count();
            $sharedDeliveries = $deliveries - $individualDeliveries;
            $purchases = (int) $purchasesByStore->get($storeKey, 0);
            $deliveryKpi = $calculator->storeKpiIncentive($deliveries, (int) $target['target_deliveries']);
            $purchaseKpi = $calculator->storeKpiIncentive($purchases, (int) $target['target_purchases']);
            $deliveryKpiResolved = $this->storeKpiStatusAllowsCompletion($deliveryKpi['status'] ?? null);
            $purchaseKpiResolved = $this->storeKpiStatusAllowsCompletion($purchaseKpi['status'] ?? null);
            $targetIsNotApplicable = ($target['target_source']['type'] ?? null) === StoreManagerCommissionTargetService::SOURCE_TYPE_TRANSIENT_NOT_APPLICABLE;
            $objectiveStatus = $targetIsNotApplicable
                ? 'not_applicable'
                : (! $deliveryKpiResolved || ! $purchaseKpiResolved
                    ? 'pending'
                    : ($deliveries >= (int) $target['target_deliveries'] && $purchases >= (int) $target['target_purchases']
                        ? 'reached'
                        : 'not_reached'));
            $objectiveStatusLabel = match ($objectiveStatus) {
                'reached' => 'Objetivo alcanzado',
                'not_reached' => 'Objetivo no alcanzado',
                'not_applicable' => 'Objetivo no aplicable',
                default => 'Objetivo pendiente',
            };
            $issues = [];
            foreach ($purchaseConflicts as $appraisal => $stores) {
                if (in_array($storeKey, $stores, true)) {
                    $issues[] = 'Conflicto de atribución para la tasación '.$appraisal.'.';
                }
            }
            $issues = array_values(array_unique($issues));
            $managerKey = $this->storeManagerDelegationKey((string) $target['store_name']);
            $manager = $managerHistory[$managerKey] ?? [];
            $team = $this->storeManagerTeamComponents(
                $storeOperations,
                $economicOperationsByOwner,
                $target,
                $month,
                $calculator,
                $verifiedManagerIds,
                $manager,
                $teamRoster[$managerKey] ?? null,
                $employmentUsers,
                $legacyEmploymentDates,
                $operationalMemberships,
                $economicMemberships,
                $deliveryStoreKeysByOwner,
                $authorizedEconomicExceptionOwnerIds,
            );
            $review = $reviewPayloads[$target['store_name']] ?? null;
            $reviewAmount = null;
            $reviewStatus = is_array($review) ? ($review['technical_status'] ?? null) : null;
            $reviewCount = is_array($review) ? $review['reviews_count'] ?? null : null;
            $reviewAverage = is_array($review) ? $review['average_rating'] ?? null : null;
            $reviewException = $this->formulaConfig->storeManagerReviewExceptionFor(
                (string) $target['store_name'],
                $month,
                is_string($reviewStatus) ? $reviewStatus : null,
            );
            $reviewExceptionApplied = $reviewException !== null;
            $reviewEffectiveStatus = $reviewExceptionApplied ? 'not_applicable' : $reviewStatus;
            $reviewCountIsInteger = is_int($reviewCount)
                || (is_string($reviewCount) && preg_match('/^\d+$/', $reviewCount) === 1);
            $reviewCount = $reviewCountIsInteger ? (int) $reviewCount : null;
            $reviewAmount = $reviewStatus === 'available'
                ? $calculator->storeReviewAdjustment($reviewCount, $reviewAverage)
                : ($reviewExceptionApplied ? (float) $reviewException['adjustment'] : null);
            if (($manager['store_manager_history_status'] ?? 'unverified') !== 'verified'
                && ($manager['store_manager_operational_status'] ?? 'unresolved') === 'unresolved') {
                $team['certification_issues'][] = 'Historial del responsable de tienda no verificable.';
            }
            if (($manager['store_manager_operational_issues'] ?? []) !== []) {
                $team['certification_issues'] = array_merge(
                    $team['certification_issues'] ?? [],
                    $manager['store_manager_operational_issues'],
                );
            }
            if ($reviewStatus === 'available' && $reviewAmount === null) {
                $issues[] = 'Payload de reseñas incoherente: recuento y media no son compatibles.';
            }
            $certificationIssues = array_values(array_unique($team['certification_issues'] ?? []));
            $economicIssues = array_values(array_unique([
                ...($team['economic_issues'] ?? []),
                ...($economicIssuesByStore[$storeKey] ?? []),
                ...(! $reviewExceptionApplied && ($reviewStatus !== 'available' || $reviewAmount === null) ? ['Reseñas de tienda pendientes de verificación.'] : []),
                ...($reviewStatus === 'available' && $reviewAmount === null ? ['Payload de reseñas incoherente: recuento y media no son compatibles.'] : []),
            ]));
            $issues = array_values(array_unique([
                ...$issues,
                ...$certificationIssues,
                ...$economicIssues,
            ]));
            $localComplete = $economicIssues === []
                && $certificationIssues === []
                && $deliveryKpiResolved
                && $purchaseKpiResolved
                && $reviewAmount !== null
                && ($team['certifiable_complete'] ?? $team['complete']);
            $operationalComplete = ($team['operational_complete'] ?? false)
                && $deliveryKpiResolved
                && $purchaseKpiResolved
                && $reviewAmount !== null;
            $knownComponents = [];
            if ($deliveryKpiResolved && is_numeric($deliveryKpi['incentive'])) {
                $knownComponents[] = (float) $deliveryKpi['incentive'];
            }
            if ($purchaseKpiResolved && is_numeric($purchaseKpi['incentive'])) {
                $knownComponents[] = (float) $purchaseKpi['incentive'];
            }
            if ($reviewAmount !== null) {
                $knownComponents[] = (float) $reviewAmount;
            }
            foreach ($team['subtotals'] as $subtotal) {
                if (is_numeric($subtotal)) {
                    $knownComponents[] = (float) $subtotal;
                }
            }
            $partialTotal = $knownComponents === [] ? null : round(array_sum($knownComponents), 2);
            $partialEstimateTotal = $partialTotal === null || $operationalComplete
                ? null
                : max(0.0, $partialTotal);
            $totalLocalProvisional = $operationalComplete && $partialTotal !== null
                ? max(0.0, $partialTotal)
                : null;
            $complete = $globalIssues === [] && $localComplete;
            $total = $complete ? $totalLocalProvisional : null;
            $status = $complete && $total !== null ? 'calculated' : 'pending_source';
            $localStatusCode = $this->storeManagerStatusCode(
                $localComplete ? 'calculated' : 'pending_source',
                $issues,
                $purchaseConflicts,
                $storeKey,
                $team['roster_status'],
                $reviewEffectiveStatus,
                $deliveryKpi['status'],
                $purchaseKpi['status'],
            );
            $statusCode = $globalIssues !== []
                ? 'pending_reconciliation'
                : $localStatusCode;
            $operationalStatusCode = $totalLocalProvisional !== null
                ? 'estimated_provisional'
                : ($partialTotal !== null ? 'partial' : 'pending_economic');

            return [
                'delegation_name' => $target['store_name'],
                'store_manager_target_key' => (string) $target['store_key'],
                'target_deliveries' => $target['target_deliveries'],
                'target_purchases' => $target['target_purchases'],
                'deliveries_count' => $deliveries,
                'individual_deliveries_count' => $individualDeliveries,
                'shared_deliveries_count' => $sharedDeliveries,
                'purchases_count' => $purchases,
                'objective_reached' => $objectiveStatus === 'reached',
                'objective_status' => $objectiveStatus,
                'objective_status_label' => $objectiveStatusLabel,
                'objective_percentage' => $deliveryKpi['ratio'] === null ? null : round((float) $deliveryKpi['ratio'] * 100, 2),
                'objective_commission_percent' => null,
                'rentability_total' => null,
                'average_rentability' => null,
                'prima_final' => null,
                'reviews_count' => null,
                'reviews_average_rating' => null,
                'reviews_commission_amount' => null,
                'financing_profitability_percentage' => null,
                'profitability_bonus_amount' => null,
                'profitability_bonus_percent' => null,
                'financed_amount_percentage' => null,
                'financed_amount_bonus_amount' => null,
                'financed_amount_bonus_percent' => null,
                'store_manager_plan' => 'october_2026',
                'store_manager_status' => $status,
                'store_manager_status_code' => $statusCode,
                'store_manager_status_label' => $this->storeManagerStatusLabel($statusCode),
                'store_manager_local_status' => $localComplete ? 'calculated_provisional' : 'pending_source',
                'store_manager_local_status_code' => $localStatusCode,
                'store_manager_local_status_label' => $localComplete
                    ? 'Calculable provisionalmente'
                    : $this->storeManagerStatusLabel($localStatusCode),
                'store_manager_operational_status' => $operationalStatusCode,
                'store_manager_operational_status_label' => match ($operationalStatusCode) {
                    'estimated_provisional' => 'Estimación operativa provisional',
                    'partial' => 'Resultado parcial',
                    default => 'Pendiente de datos económicos',
                },
                'store_manager_display_status_code' => $complete && $total !== null
                    ? 'calculated'
                    : $operationalStatusCode,
                'store_manager_display_status_label' => $complete && $total !== null
                    ? 'Calculada'
                    : match ($operationalStatusCode) {
                        'estimated_provisional' => 'Operativa provisional',
                        'partial' => 'Parcial',
                        default => 'Pendiente económico',
                    },
                'store_manager_global_status' => $globalIssues === [] ? 'clear' : 'with_issues',
                'store_manager_global_status_label' => $globalIssues === [] ? 'Sin incidencias globales' : 'Incidencias globales pendientes',
                'store_manager_global_issues' => $globalIssues,
                'store_manager_issues' => $issues,
                'store_manager_certification_issues' => $certificationIssues,
                'store_manager_economic_issues' => $economicIssues,
                'store_manager_membership_issues' => $team['membership_issues'] ?? [],
                'store_manager_blocking_membership_issues' => $team['blocking_membership_issues'] ?? [],
                'store_manager_uncertainty_issues' => $team['uncertainty_issues'] ?? [],
                'store_manager_blocking_uncertainty_issues' => $team['blocking_uncertainty_issues'] ?? [],
                'store_manager_created_date_exclusions' => $team['created_date_exclusions'] ?? [],
                'store_manager_economic_data_diagnostics' => $team['economic_data_diagnostics'] ?? [],
                'store_manager_economic_exceptions' => collect($team['components'] ?? [])
                    ->filter(fn (mixed $component): bool => is_array($component) && is_array($component['economic_exception'] ?? null))
                    ->map(fn (array $component): array => $component['economic_exception'])
                    ->values()
                    ->all(),
                'store_manager_subtotal_pending_causes' => $team['subtotal_pending_causes'] ?? [],
                'purchase_conflict_evidence' => collect($purchaseConflicts)
                    ->filter(fn (array $stores): bool => in_array($storeKey, $stores, true))
                    ->mapWithKeys(fn (array $stores, string $appraisal): array => [
                        $appraisal => $purchaseConflictEvidence[$appraisal] ?? [],
                    ])
                    ->all(),
                // Each store KPI has its own source contract. Do not hide a
                // verified delivery/purchase incentive merely because another
                // component (reviews, roster or the other KPI) is pending.
                'store_deliveries_incentive' => $deliveryKpiResolved ? $deliveryKpi['incentive'] : null,
                'store_deliveries_incentive_status' => $deliveryKpi['status'],
                'store_purchases_incentive' => $purchaseKpiResolved ? $purchaseKpi['incentive'] : null,
                'store_purchases_incentive_status' => $purchaseKpi['status'],
                'store_manager_target_status' => $targetIsNotApplicable
                    ? 'not_applicable'
                    : 'configured',
                'store_reviews_adjustment' => $reviewAmount,
                'reviews_count' => is_array($review) ? ($review['reviews_count'] ?? null) : null,
                'reviews_average_rating' => is_array($review) ? ($review['average_rating'] ?? null) : null,
                'reviews_technical_status' => is_array($review) ? ($review['technical_status'] ?? 'not_available') : 'not_available',
                'reviews_technical_reason' => is_array($review) ? ($review['technical_reason'] ?? null) : null,
                'reviews_mapping_location' => is_array($review) ? ($review['mapping_location'] ?? null) : null,
                'reviews_remote_status' => is_array($review) ? ($review['remote_status'] ?? null) : null,
                'reviews_fetched_at' => is_array($review) ? ($review['fetched_at'] ?? null) : null,
                'reviews_economic_status' => $reviewEffectiveStatus,
                'reviews_exception_applied' => $reviewExceptionApplied,
                'reviews_exception_code' => $reviewException['code'] ?? null,
                'reviews_exception_label' => $reviewException['display_label'] ?? null,
                'team_components' => $team['components'],
                'team_subtotals' => $team['subtotals'],
                'team_roster_status' => $team['roster_status'],
                'team_roster_evidence_count' => $team['roster_evidence_count'],
                'team_member_count' => $team['member_count'],
                'team_observed_member_count' => $team['observed_member_count'],
                'team_provisional_member_count' => $team['provisional_member_count'],
                'team_operational_member_count' => $team['operational_member_count'],
                'team_operational_verified_member_count' => $team['operational_verified_member_count'],
                'team_external_participant_count' => $team['external_participant_count'],
                'team_unresolved_participant_count' => $team['unresolved_participant_count'],
                'team_external_participants' => $team['external_participants'],
                'team_unresolved_participants' => $team['unresolved_participants'],
                'store_manager_economic_team_status' => $team['economic_team_status'],
                'store_manager_economic_team_status_label' => $team['economic_team_status_label'],
                'store_manager_economic_team_subtotal' => $team['economic_team_subtotal'],
                'store_manager_economic_team_empty_reason' => $team['economic_team_empty_reason'],
                'store_manager_salesforce_user_id' => $manager['store_manager_salesforce_user_id'] ?? null,
                'store_manager_name' => $manager['store_manager_name'] ?? null,
                'store_manager_identity_status' => $manager['store_manager_identity_status'] ?? 'unresolved',
                'store_manager_identity_issues' => $manager['store_manager_identity_issues'] ?? [],
                'store_manager_history_status' => $manager['store_manager_history_status'] ?? 'unverified',
                'store_manager_closing_status' => $manager['store_manager_closing_status'] ?? 'unverified',
                'store_manager_closing_evidence_type' => $manager['store_manager_closing_evidence_type'] ?? null,
                'store_manager_rotation_history_status' => $manager['store_manager_rotation_history_status'] ?? 'unverified',
                'store_manager_distinct_count' => $manager['store_manager_distinct_count'] ?? null,
                'store_manager_alert' => $manager['store_manager_alert'] ?? null,
                'store_manager_evidence_count' => $manager['store_manager_evidence_count'] ?? 0,
                'store_manager_operational_source' => $manager['store_manager_operational_source'] ?? null,
                'store_manager_manager_operational_status' => $manager['store_manager_operational_status'] ?? 'unresolved',
                'store_manager_manager_operational_status_label' => match ($manager['store_manager_operational_status'] ?? 'unresolved') {
                    'verified_closing' => 'Cierre histórico verificado',
                    'confirmed_closing' => 'Confirmación de cierre',
                    'provisional_closing' => 'Asignación provisional de cierre',
                    'provisional_candidate' => 'Candidato histórico provisional',
                    'provisional_current' => 'Observación actual provisional',
                    'ambiguous' => 'Responsable ambiguo',
                    default => 'Responsable no resuelto',
                },
                'store_manager_operational_provisional' => $manager['store_manager_operational_provisional'] ?? true,
                'store_manager_operational_issues' => $manager['store_manager_operational_issues'] ?? [],
                'store_manager_operational_complete' => $operationalComplete,
                'store_manager_partial_total' => $partialTotal,
                'store_manager_partial_estimate_total' => $partialEstimateTotal,
                'store_manager_operational_total' => $totalLocalProvisional,
                'total_commission' => $total,
                'total_commission_local_provisional' => $totalLocalProvisional,
                'total_bruto' => $total,
                'total_final' => $total,
                'target_source' => $target['target_source'],
            ];
        }, $targets);
    }

    /** @param array<int, string> $appraisalIds
     * @return array<int, string>
     */
    private function purchaseAppraisalsFoundInMultipleMonths(array $appraisalIds): array
    {
        if ($appraisalIds === []) {
            return [];
        }

        return SalesforceOpportunity::query()
            ->select(['purchase_appraisal_id', 'cv_signed_date'])
            ->whereIn('purchase_appraisal_id', $appraisalIds)
            ->whereNotNull('cv_signed_date')
            ->where(function (Builder $query): void {
                $this->applyRecordTypeFilter($query, ['tasacion', 'cambio']);
            })
            ->get()
            ->groupBy(fn (SalesforceOpportunity $row): string => (string) $row->purchase_appraisal_id)
            ->filter(fn (Collection $rows): bool => $rows
                ->map(fn (SalesforceOpportunity $row): string => $row->cv_signed_date?->format('Y-m') ?? '')
                ->filter()
                ->unique()
                ->count() > 1)
            ->keys()
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function storeManagerTeamComponents(
        Collection $operations,
        Collection $economicOperationsByOwner,
        array $target,
        CarbonImmutable $month,
        StoreManagerCommissionPlanCalculator $calculator,
        array $verifiedManagerIds,
        array $manager,
        ?array $roster,
        Collection $employmentUsers,
        Collection $legacyEmploymentDates,
        array $operationalMemberships,
        array $economicMemberships,
        array $deliveryStoreKeysByOwner,
        array $authorizedEconomicExceptionOwnerIds,
    ): array {
        $roster ??= [];
        $certificationIssues = [
            ...($roster['issues'] ?? ['Adscripción histórica del equipo no verificada para el periodo.']),
            ...collect($roster['operational_issues'] ?? [])
                ->reject(fn (string $issue): bool => str_contains(Str::lower($issue), 'composición operativa incluye adscripciones provisionales'))
                ->all(),
        ];
        $economicIssues = [];
        $membershipIssues = [];
        $blockingMembershipIssues = [];
        $uncertaintyIssues = [];
        $blockingUncertaintyIssues = [];
        $subtotals = [];
        $components = [];
        $externalParticipants = [];
        $unresolvedParticipants = [];
        $economicDataDiagnostics = [];
        $subtotalPendingCauses = [];
        $createdDateExclusions = $roster['excluded_current_members'] ?? [];
        $individualOperations = $economicOperationsByOwner
            ->map(fn (Collection $rows): Collection => $rows
                ->filter(fn (SalesforceOpportunity $row): bool => blank($row->shared_delivery_id))
                ->values());
        $sharedOperations = collect();
        foreach ($operations->filter(fn (SalesforceOpportunity $row): bool => filled($row->shared_delivery_id)) as $row) {
            foreach (collect([(string) $row->owner_id, (string) $row->shared_delivery_id])
                ->filter()
                ->map(fn (string $userId): string => $this->economicIdentityId($userId, $month))
                ->unique() as $userId) {
                $sharedOperations->put(
                    $userId,
                    $sharedOperations->get($userId, collect())
                        ->push($row)
                        ->unique(fn (SalesforceOpportunity $sharedRow): string => filled($sharedRow->salesforce_id)
                            ? 'salesforce:'.(string) $sharedRow->salesforce_id
                            : 'row:'.spl_object_id($sharedRow))
                        ->values(),
                );
            }
        }
        $operationalMembers = collect($roster['operational_members'] ?? []);
        $verifiedMembers = collect($roster['members'] ?? []);
        $observedRosterMembers = collect($roster['observed_members'] ?? []);
        $memberIds = $operationalMembers->keys()->map(fn (mixed $id): string => (string) $id)->filter()->values();
        $physicalDelegationKey = $this->storeManagerDelegationKey((string) $target['store_name']);
        $selectedManagerId = (string) ($manager['store_manager_salesforce_user_id'] ?? '');
        $selectedManagerIsProvisional = ($manager['store_manager_operational_provisional'] ?? true) === true;
        $zone = Str::of((string) ($target['zone'] ?? ''))->ascii()->lower()->value();
        $minimums = match (true) {
            str_contains($zone, 'sur') || str_contains($zone, 'madrid') || str_contains($zone, 'palma') => [11500.0, 4900.0],
            str_contains($zone, 'norte') => [9000.0, 3500.0],
            str_contains($zone, 'levante') || str_contains($zone, 'mediterr') => [10300.0, 3700.0],
            str_contains($zone, 'catal') => [11500.0, 3700.0],
            default => null,
        };
        $usesConfirmedOrdinaryPenaltyRule = $month->greaterThanOrEqualTo(
            CarbonImmutable::parse(self::STORE_MANAGER_PENALTY_RULE_EFFECTIVE_FROM)
        );

        foreach ($operations->filter(fn (SalesforceOpportunity $row): bool => blank($row->owner_id)) as $operation) {
            $economicIssues[] = 'La operación '.(string) ($operation->salesforce_id ?: 'sin Salesforce ID').' carece de propietario Salesforce verificable.';
        }

        foreach ($sharedOperations as $userId => $rows) {
            $userId = (string) $userId;
            if ($operationalMembers->has($userId)) {
                continue;
            }
            if (($this->formulaConfig->commercialEconomicExceptionFor($userId, $month)['type'] ?? null) === 'eligibility_exclusion') {
                continue;
            }

            [$classification, $provenance] = $this->classifySharedParticipantMembership(
                $userId,
                $physicalDelegationKey,
                $employmentUsers,
                $operationalMemberships,
                $month,
            );
            $participant = [
                'salesforce_user_id' => $userId,
                'member_name' => $rows->first()?->shared_delivery_id === $userId
                    ? $rows->first()?->shared_delivery_name
                    : $rows->first()?->owner_name,
                'operation_ids' => $rows->map(fn (SalesforceOpportunity $row): string => (string) ($row->salesforce_id ?: 'sin Salesforce ID'))->values()->all(),
                'physical_shared_deliveries' => $rows->count(),
                'owner_shared_deliveries' => $rows
                    ->filter(fn (SalesforceOpportunity $row): bool => $this->economicIdentityId((string) $row->owner_id, $month) === $userId)
                    ->count(),
                'economic_role' => $rows->every(fn (SalesforceOpportunity $row): bool => $this->economicIdentityId((string) $row->owner_id, $month) === $userId)
                    ? 'owner'
                    : ($rows->every(fn (SalesforceOpportunity $row): bool => $this->economicIdentityId((string) $row->shared_delivery_id, $month) === $userId)
                        ? 'secondary'
                        : 'owner_and_secondary'),
                'classification' => $classification,
                'provenance' => $provenance,
                'economic_member' => false,
                'penalty_applied' => 0.0,
                'pending_decision' => $classification === 'membership_unknown' ? 'membership_unknown' : null,
            ];
            if ($classification === 'external_participant') {
                $externalParticipants[$userId] = $participant;
            } else {
                $unresolvedParticipants[$userId] = $participant;
                $uncertaintyIssue = 'No se puede determinar si el participante compartido '.$userId.' pertenece al equipo o es externo; no se le ha aplicado penalización.';
                $uncertaintyIssues[] = $uncertaintyIssue;
                $membershipIssues[] = $uncertaintyIssue;
            }
        }

        foreach ($memberIds as $ownerId) {
            $ownerId = (string) $ownerId;
            $economicException = $this->formulaConfig->commercialEconomicExceptionFor($ownerId, $month);
            $isAuthorizedEconomicAttribution = ($economicException['type'] ?? null) === 'economic_attribution'
                && $this->formulaConfig->canonicalEconomicDelegationKey($economicException['delegation_key'] ?? null) === $physicalDelegationKey
                && isset($authorizedEconomicExceptionOwnerIds[$ownerId]);
            $rawIndividualRows = $individualOperations->get($ownerId, collect());
            $sharedRows = $sharedOperations->get($ownerId, collect());
            $economicOwnerSharedRows = $economicOperationsByOwner->get($ownerId, collect())
                ->filter(fn (SalesforceOpportunity $row): bool => $this->economicIdentityId((string) $row->owner_id, $month) === $ownerId)
                ->filter(fn (SalesforceOpportunity $row): bool => filled($row->shared_delivery_id))
                ->values();
            $member = $operationalMembers->get($ownerId, []);
            $ownerPhysicalStoreKeys = collect($deliveryStoreKeysByOwner[$ownerId] ?? [])
                ->map(fn (mixed $storeKey): string => trim((string) $storeKey))
                ->filter()
                ->unique()
                ->values();
            $ownerEconomicCandidates = $rawIndividualRows
                ->concat($economicOwnerSharedRows)
                ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                    ? 'salesforce:'.(string) $row->salesforce_id
                    : 'row:'.spl_object_id($row))
                ->values();
            $transferClassification = $isAuthorizedEconomicAttribution
                ? 'none'
                : $this->storeManagerTransferClassification(
                    $month,
                    $economicMemberships[$ownerId] ?? [],
                    $ownerEconomicCandidates,
                );
            $transferManualReview = $transferClassification === 'transfer_manual_review';
            $ownerCoverageMembers = collect($operationalMemberships[$ownerId] ?? [])
                ->pluck('member')
                ->filter(fn (mixed $candidate): bool => is_array($candidate))
                ->values()
                ->all();
            $memberIssues = [];
            if ($transferClassification === 'double_attribution_risk') {
                $memberIssues[] = 'La atribución económica mensual de '.$ownerId.' queda pendiente: las adscripciones múltiples no forman un traslado temporal verificable.';
            }
            $economicRows = $ownerEconomicCandidates
                ->filter(function (SalesforceOpportunity $row) use ($isAuthorizedEconomicAttribution, $member, $ownerCoverageMembers, $transferManualReview, &$memberIssues): bool {
                    if ($isAuthorizedEconomicAttribution) {
                        return true;
                    }
                    $coverageMembers = $transferManualReview ? $ownerCoverageMembers : [$member];
                    foreach ($coverageMembers as $coverageMember) {
                        if ($this->operationCoveredByOperationalRoster($row, $coverageMember)) {
                            return true;
                        }
                    }

                    $memberIssues[] = 'La operación '.(string) ($row->salesforce_id ?: 'sin Salesforce ID').' queda fuera de la vigencia operativa de la adscripción.';

                    return false;
                })->values();
            $primaryRows = $economicRows
                ->filter(fn (SalesforceOpportunity $row): bool => $this->isDelivery($row)
                    && blank($row->shared_delivery_id))
                ->values();
            $ownerSharedRows = $economicRows
                ->filter(fn (SalesforceOpportunity $row): bool => filled($row->shared_delivery_id)
                    && $this->economicIdentityId((string) $row->owner_id, $month) === $ownerId)
                ->values();
            $ownerDeliveryRows = $primaryRows
                ->concat($ownerSharedRows)
                ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                    ? 'salesforce:'.(string) $row->salesforce_id
                    : 'row:'.spl_object_id($row))
                ->values();
            $ownerSharedDeliveryCreditEnabled = $month->greaterThanOrEqualTo(
                CarbonImmutable::parse(self::STORE_MANAGER_OWNER_SHARED_DELIVERY_EFFECTIVE_FROM)
            );
            $computableDeliveryRows = $ownerSharedDeliveryCreditEnabled
                ? $ownerDeliveryRows
                : $primaryRows;
            $computableDeliveryCount = $computableDeliveryRows->count();
            $economicIssues = [...$economicIssues, ...$memberIssues];
            $hasMissingFinancial = $economicRows->isNotEmpty()
                && $economicRows->contains(fn (SalesforceOpportunity $row): bool => $row->financial_commission === null);
            $financialDataDiagnostic = $this->opportunityFieldDiagnostic(
                $economicRows,
                'financial_commission',
                'Comisi_n_Financiera__c',
            );
            $guaranteeDataDiagnostic = $this->opportunityFieldDiagnostic(
                $economicRows,
                'garantia_total',
                'Garant_a_Total__c',
            );
            $economicDataDiagnostics[$ownerId] = [
                'financial_commission' => $financialDataDiagnostic,
                'guarantee_total' => $guaranteeDataDiagnostic,
            ];
            $hasMissingGuarantee = in_array($guaranteeDataDiagnostic['status'], ['field_not_retrieved', 'sync_mapping_error'], true);
            $financing = $economicRows->isEmpty()
                ? 0.0
                : ($hasMissingFinancial ? null : round((float) $economicRows->sum(fn (SalesforceOpportunity $row): float => (float) $row->financial_commission), 2));
            $guarantee = $economicRows->isEmpty()
                ? 0.0
                : ($hasMissingGuarantee ? null : round((float) $economicRows->sum(fn (SalesforceOpportunity $row): float => (float) ($row->garantia_total ?? 0)), 2));
            $employmentUser = $employmentUsers->get($ownerId)
                ?? $this->employmentUserForEconomicIdentity($employmentUsers, $ownerId, $month);
            $isAppraiser = $employmentUser?->commission_appraiser === true;
            $isVerifiedManager = isset($verifiedManagerIds[$ownerId])
                || ($ownerId === $selectedManagerId && ($manager['store_manager_history_status'] ?? null) === 'verified');
            $isSelectedManager = $ownerId !== '' && $ownerId === $selectedManagerId;
            $employment = $month->lt(CarbonImmutable::parse(self::SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM))
                ? $legacyEmploymentDates->get($ownerId, collect())->first()
                : null;
            $legacyEmploymentDate = $month->lt(CarbonImmutable::parse(self::SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM))
                ? $employment?->effective_date
                : null;
            $isPostCutover = $month->greaterThanOrEqualTo(CarbonImmutable::parse(self::SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM));
            $employmentEvidenceStatus = $isPostCutover
                ? (string) ($employmentUser?->employment_date_evidence_status ?? 'employment_pending')
                : ($legacyEmploymentDate === null ? 'legacy_missing' : 'legacy_verified');
            $employmentEvidenceApproved = ! $isPostCutover || $this->hasApprovedEmploymentEvidence($employmentUser);
            $employmentDate = $employmentEvidenceApproved
                ? ($isPostCutover ? $employmentUser?->employment_date : $legacyEmploymentDate)
                : null;
            $employmentSource = $employmentDate === null
                ? null
                : ($isPostCutover ? $employmentUser?->employment_date_source : 'legacy_hr_employment_dates');
            $employmentField = $employmentDate === null || ! $isPostCutover ? null : $employmentUser?->employment_date_field;
            $transferReviewReason = match ($transferClassification) {
                'transfer_manual_review' => 'La atribución económica mensual de '.$ownerId.' queda pendiente de revisión manual: existe una transferencia temporal verificada entre delegaciones.',
                'double_attribution_risk' => 'La atribución económica mensual de '.$ownerId.' queda pendiente: las adscripciones múltiples no forman un traslado temporal verificable.',
                default => null,
            };
            if ($transferReviewReason !== null) {
                $economicIssues[] = $transferReviewReason;
            }
            $penaltyKpiStatus = [
                'individual_deliveries' => $computableDeliveryCount >= 10 ? 'fulfilled' : 'failed',
                'financing' => $minimums === null || $financing === null
                    ? 'unknown'
                    : ($financing >= $minimums[0] ? 'fulfilled' : 'failed'),
                'guarantee' => $minimums === null || $guarantee === null
                    ? 'unknown'
                    : ($guarantee >= $minimums[1] ? 'fulfilled' : 'failed'),
            ];
            $minimumsIssue = $minimums === null
                ? 'Zona de tienda ausente o no reconocida; no se pueden validar los mínimos económicos de '.$ownerId.'.'
                : null;
            if ($minimumsIssue !== null) {
                $economicIssues[] = $minimumsIssue;
            }
            $penalty = null;
            $employmentPending = false;
            $employmentFuture = false;
            $penaltyPendingReason = null;
            if ($isSelectedManager || $isVerifiedManager || $isAppraiser) {
                $penalty = 0.0;
            } elseif ($employmentDate !== null
                && CarbonImmutable::parse($employmentDate)->startOfDay()->greaterThan($month->endOfMonth()->startOfDay())) {
                $employmentPending = true;
                $employmentFuture = true;
                $economicIssues[] = 'La fecha de antigüedad de '.$ownerId.' es posterior al cierre del mes; la penalización queda pendiente.';
            } elseif ($usesConfirmedOrdinaryPenaltyRule && in_array('fulfilled', $penaltyKpiStatus, true)) {
                // A fulfilled KPI establishes a neutral ordinary penalty even
                // when seniority evidence is still unknown. A future
                // CreatedDate is handled above as a protected contradiction.
                $penalty = 0.0;
            } elseif ($employmentDate === null) {
                $employmentPending = true;
                $economicIssues[] = 'Antigüedad laboral pendiente para '.$ownerId.' (evidencia: '.$employmentEvidenceStatus.').';
            } elseif (! $this->employmentExceedsThreeNaturalMonths($employmentDate, $month)) {
                // A valid seniority date within the first three natural months
                // is enough to establish a zero ordinary penalty.
                $penalty = 0.0;
            } elseif ($usesConfirmedOrdinaryPenaltyRule) {
                if (in_array('unknown', $penaltyKpiStatus, true)) {
                    $employmentPending = true;
                    $penaltyPendingReason = 'La penalización ordinaria de '.$ownerId.' queda pendiente: no hay un KPI cumplido y falta evidencia de '.implode(', ', array_keys(array_filter($penaltyKpiStatus, fn (string $status): bool => $status === 'unknown'))).'.';
                    $economicIssues[] = $penaltyPendingReason;
                } elseif ($transferManualReview) {
                    $employmentPending = true;
                    $penaltyPendingReason = 'La penalización mensual de '.$ownerId.' queda pendiente: existe una transferencia temporal entre delegaciones y falta la decisión de distribución económica.';
                    $economicIssues[] = $penaltyPendingReason;
                } else {
                    $penalty = 100.0;
                }
            } elseif ($computableDeliveryCount < 10) {
                if ($transferManualReview) {
                    $employmentPending = true;
                    $penaltyPendingReason = 'La penalización mensual de '.$ownerId.' queda pendiente: existe una transferencia temporal entre delegaciones y falta la decisión de distribución económica.';
                    $economicIssues[] = $penaltyPendingReason;
                } else {
                    $penalty = 100.0;
                }
            } elseif ($minimums === null) {
                $employmentPending = true;
                $penaltyPendingReason = 'Zona de tienda ausente o no reconocida; no se puede validar la penalización individual de '.$ownerId.'.';
                $economicIssues[] = 'Zona de tienda ausente o no reconocida; no se puede validar la penalización individual de '.$ownerId.'.';
            } else {
                $knownFinancialFailure = $financing !== null && $financing < $minimums[0];
                $knownGuaranteeFailure = $guarantee !== null && $guarantee < $minimums[1];
                if ($knownFinancialFailure || $knownGuaranteeFailure) {
                    if ($transferManualReview) {
                        $employmentPending = true;
                        $penaltyPendingReason = 'La penalización mensual de '.$ownerId.' queda pendiente: existe una transferencia temporal entre delegaciones y falta la decisión de distribución económica.';
                        $economicIssues[] = $penaltyPendingReason;
                    } else {
                        $penalty = 100.0;
                    }
                } elseif ($hasMissingFinancial || $hasMissingGuarantee) {
                    $employmentPending = true;
                    $penaltyPendingReason = 'No se puede determinar todavía la penalización individual de '.$ownerId.'; faltan mínimos económicos.';
                    $economicIssues[] = $penaltyPendingReason;
                } else {
                    $penalty = 0.0;
                }
            }
            $delivery = $calculator->individualDeliveryIncentive($computableDeliveryCount);
            $financingIncentive = $calculator->thresholdIncentive($financing, $minimums[0] ?? null, 100.0);
            $guaranteeIncentive = $calculator->thresholdIncentive($guarantee, $minimums[1] ?? null, 60.0);
            if ($hasMissingFinancial) {
                $economicIssues[] = 'Comisión financiera pendiente para '.$ownerId.'.';
            }
            if ($hasMissingGuarantee) {
                $economicIssues[] = 'Garantías pendientes para '.$ownerId.'.';
            }
            $memberSubtotalPendingCauses = [
                ...$memberIssues,
                ...($minimumsIssue !== null ? [$minimumsIssue] : []),
                ...($hasMissingFinancial ? ['Comisión financiera pendiente para '.$ownerId.'.'] : []),
                ...($hasMissingGuarantee ? ['Garantías pendientes para '.$ownerId.'.'] : []),
                ...($employmentPending ? ['Antigüedad laboral pendiente para '.$ownerId.'.'] : []),
                ...($penaltyPendingReason !== null ? [$penaltyPendingReason] : []),
                ...($transferReviewReason !== null ? [$transferReviewReason] : []),
            ];
            $subtotal = $memberIssues === [] && $transferClassification === 'none'
                ? $calculator->individualSubtotal($delivery, $financingIncentive, $guaranteeIncentive, $penalty)
                : null;
            if ($subtotal === null) {
                $economicIssues[] = 'Subtotal individual pendiente para '.$ownerId.'.';
                $subtotalPendingCauses[$ownerId] = array_values(array_unique([
                    ...$memberSubtotalPendingCauses,
                    'Subtotal individual pendiente para '.$ownerId.'.',
                ]));
            }
            $subtotals[$ownerId] = $subtotal;
            $isProvisional = ($member['operational_provisional'] ?? true) === true || $selectedManagerIsProvisional && $isSelectedManager;
            $components[$ownerId] = [
                'economic_identity_representative_id' => $ownerId,
                'economic_identity_account_ids' => $this->formulaConfig->commercialEconomicIdentityAccountIds($ownerId, $month),
                'member_name' => $member['member_name'] ?? $employmentUser?->name,
                'assignment_status' => $member['verification_status'] ?? 'unverified',
                'operational_status' => $member['operational_status'] ?? 'unverified',
                'operational_source' => $member['operational_source'] ?? null,
                'operational_coverage_fallback' => (bool) ($member['operational_coverage_fallback'] ?? false),
                'operational_fallback_reason' => $member['operational_fallback_reason'] ?? null,
                'operational_provisional' => $isProvisional,
                'is_economic_member' => true,
                'is_roster_verified' => ! $isProvisional && ! $isAuthorizedEconomicAttribution,
                'observed_individual_deliveries' => $isProvisional ? $rawIndividualRows->count() : 0,
                'observed_shared_deliveries' => $isProvisional ? $sharedRows->count() : 0,
                'deliveries' => $computableDeliveryCount,
                'individual_deliveries' => $primaryRows->count(),
                'owner_total_deliveries' => $ownerDeliveryRows->count(),
                'own_non_shared_deliveries' => $primaryRows->count(),
                'computable_individual_deliveries' => $computableDeliveryCount,
                'own_shared_deliveries' => $ownerSharedRows->count(),
                'monthly_individual_deliveries' => $rawIndividualRows->count(),
                'monthly_computable_deliveries' => $computableDeliveryCount,
                'theoretical_monthly_delivery_incentive' => $calculator->individualDeliveryIncentive($computableDeliveryCount),
                'primary_deliveries' => $primaryRows->count(),
                'shared_deliveries' => $sharedRows->count(),
                'owner_shared_deliveries' => $ownerSharedRows->count(),
                'owner_shared_delivery_credit_enabled' => $ownerSharedDeliveryCreditEnabled,
                'computable_delivery_semantics' => $ownerSharedDeliveryCreditEnabled
                    ? 'owner_deliveries_including_shared'
                    : 'owner_non_shared_deliveries',
                'shared_deliveries_excluded_from_individual_counter' => ! $ownerSharedDeliveryCreditEnabled,
                'economic_operations' => $economicRows->count(),
                'economic_operation_ids' => $economicRows
                    ->map(fn (SalesforceOpportunity $row): string => (string) ($row->salesforce_id ?: 'sin Salesforce ID'))
                    ->values()
                    ->all(),
                'financial_commission_base' => $financing,
                'guarantee_total_base' => $guarantee,
                'economic_attribution_status' => $isAuthorizedEconomicAttribution
                    ? 'economic_attribution_exception'
                    : ($transferClassification === 'none' ? 'economic_team_attributed' : $transferClassification),
                'economic_attribution_pending' => ! $isAuthorizedEconomicAttribution && $transferClassification !== 'none',
                'economic_attribution_issue' => $isAuthorizedEconomicAttribution ? null : $transferReviewReason,
                'economic_exception_authorized' => $isAuthorizedEconomicAttribution,
                'economic_exception' => $economicException,
                'physical_delivery_store_keys' => $ownerPhysicalStoreKeys->all(),
                'delivery_incentive' => $delivery,
                'financing' => $financingIncentive,
                'guarantee' => $guaranteeIncentive,
                'penalty' => $penalty,
                'penalty_status' => $penalty === null ? 'pending' : 'calculated',
                'penalty_kpi_status' => $penaltyKpiStatus,
                'penalty_rule' => $usesConfirmedOrdinaryPenaltyRule ? 'all_three_kpis' : 'legacy_any_failed',
                'penalty_pending_reason' => $penaltyPendingReason,
                'subtotal' => $subtotal,
                'is_appraiser' => $isAppraiser,
                'is_verified_manager' => $isVerifiedManager || $isSelectedManager,
                'employment_date' => $employmentDate?->toDateString(),
                'employment_date_field' => $employmentField,
                'employment_date_source' => $employmentSource,
                'employment_age_months' => $this->employmentAgeMonthsAtClose($employmentDate, $month),
                'employment_evidence_status' => $employmentEvidenceStatus,
                'financial_data_status' => $financialDataDiagnostic['status'],
                'guarantee_data_status' => $guaranteeDataDiagnostic['status'],
                'employment_status' => $isSelectedManager || $isVerifiedManager || $isAppraiser
                    ? 'exempt'
                    : ($employmentPending
                        ? ($employmentFuture ? 'pending_future' : 'pending')
                        : ($employmentDate === null && $penalty === 0.0 && $usesConfirmedOrdinaryPenaltyRule
                            ? 'pending_kpi_fulfilled'
                            : 'verified')),
                'exemption_reason' => $this->teamExemptionReason($isSelectedManager || $isVerifiedManager, $isAppraiser),
                'assignment_issues' => array_values(array_unique($memberIssues)),
            ];
        }

        $economicTeamEmptyJustified = false;
        $economicTeamEmptyReason = null;
        $economicTeamStatus = 'populated';
        if ($memberIds->isEmpty()) {
            $economicTeamEmptyJustified = $operations->isNotEmpty()
                && $operations->every(function (SalesforceOpportunity $operation) use ($month, $physicalDelegationKey, $authorizedEconomicExceptionOwnerIds): bool {
                    $ownerId = $this->economicIdentityId((string) $operation->owner_id, $month);
                    $exception = $this->formulaConfig->commercialEconomicExceptionFor($ownerId, $month);
                    $destinationKey = $this->formulaConfig->canonicalEconomicDelegationKey($exception['delegation_key'] ?? null);

                    return $ownerId !== ''
                        && isset($authorizedEconomicExceptionOwnerIds[$ownerId])
                        && ($exception['type'] ?? null) === 'economic_attribution'
                        && $destinationKey !== null
                        && $destinationKey !== $physicalDelegationKey;
                });
            $economicTeamStatus = $economicTeamEmptyJustified ? 'empty_justified' : 'empty_pending';
            $economicTeamEmptyReason = $economicTeamEmptyJustified
                ? 'Equipo económico vacío justificado: todas las operaciones físicas del periodo pertenecen a propietarios con atribución económica autorizada a otra delegación.'
                : 'Equipo económico vacío pendiente: no existe evidencia suficiente para justificar la ausencia de miembros económicos en el periodo.';
            if (! $economicTeamEmptyJustified) {
                $economicIssues[] = $economicTeamEmptyReason;
            }
        }

        $economicTeamSubtotal = $economicTeamEmptyJustified
            ? 0.0
            : ($subtotals !== [] && collect($subtotals)->every(fn (mixed $subtotal): bool => is_numeric($subtotal))
                ? round((float) collect($subtotals)->sum(), 2)
                : null);
        $economicIssues = array_values(array_unique($economicIssues));
        $uncertaintyIssues = array_values(array_unique($uncertaintyIssues));
        $allIssues = array_values(array_unique([
            ...$certificationIssues,
            ...$economicIssues,
            ...$membershipIssues,
            ...$uncertaintyIssues,
        ]));
        $allSubtotalsKnown = $economicTeamEmptyJustified
            || ($memberIds->isNotEmpty()
                && count($subtotals) === $memberIds->count()
                && collect($subtotals)->every(fn (mixed $subtotal): bool => is_numeric($subtotal)));
        $economicTeamResolved = $memberIds->isNotEmpty()
            || $economicTeamEmptyJustified
            || ($operations->isEmpty() && (int) ($roster['operational_member_count'] ?? 0) > 0);
        $operationalComplete = ($economicIssues === [] && $blockingUncertaintyIssues === [] && $allSubtotalsKnown)
            && $economicTeamResolved;
        $certifiableComplete = $operationalComplete
            && ! $economicTeamEmptyJustified
            && ($roster['status'] ?? 'pending') === 'verified'
            && $uncertaintyIssues === []
            && $operationalMembers->every(fn (array $member): bool => ($member['operational_provisional'] ?? true) === false);

        return [
            'complete' => $certifiableComplete,
            'certifiable_complete' => $certifiableComplete,
            'operational_complete' => $operationalComplete,
            'issues' => $allIssues,
            'certification_issues' => $certificationIssues,
            'economic_issues' => $economicIssues,
            'membership_issues' => array_values(array_unique($membershipIssues)),
            'blocking_membership_issues' => array_values(array_unique($blockingMembershipIssues)),
            'uncertainty_issues' => $uncertaintyIssues,
            'blocking_uncertainty_issues' => array_values(array_unique($blockingUncertaintyIssues)),
            'created_date_exclusions' => array_values($createdDateExclusions),
            'economic_data_diagnostics' => $economicDataDiagnostics,
            'subtotal_pending_causes' => $subtotalPendingCauses,
            'subtotals' => $subtotals,
            'economic_team_status' => $economicTeamStatus,
            'economic_team_status_label' => match ($economicTeamStatus) {
                'empty_justified' => 'Equipo económico vacío justificado',
                'empty_pending' => 'Equipo económico vacío pendiente',
                default => 'Equipo económico con miembros',
            },
            'economic_team_subtotal' => $economicTeamSubtotal,
            'economic_team_empty_reason' => $economicTeamEmptyReason,
            'components' => $components,
            'external_participants' => $externalParticipants,
            'unresolved_participants' => $unresolvedParticipants,
            'roster_status' => $roster['status'] ?? 'pending',
            'roster_evidence_count' => (int) ($roster['evidence_count'] ?? 0),
            'member_count' => $verifiedMembers->count(),
            'observed_member_count' => $observedRosterMembers->count(),
            'provisional_member_count' => $operationalMembers->filter(
                fn (array $member): bool => ($member['operational_provisional'] ?? true) === true
            )->count(),
            'operational_member_count' => $operationalMembers->count(),
            'operational_verified_member_count' => $operationalMembers->filter(
                fn (array $member): bool => ($member['operational_provisional'] ?? true) === false
            )->count(),
            'external_participant_count' => count($externalParticipants),
            'unresolved_participant_count' => count($unresolvedParticipants),
        ];
    }

    /**
     * A shared participant is external only when one valid delegation other
     * than the physical store can be established. Missing, sentinel or
     * contradictory assignment values remain unresolved and never create an
     * invented economic membership.
     *
     * @return array{0: string, 1: string}
     */
    private function classifySharedParticipantMembership(
        string $userId,
        string $physicalDelegationKey,
        Collection $employmentUsers,
        array $operationalMemberships,
        CarbonImmutable $month,
    ): array {
        $rosterDelegations = collect($operationalMemberships[$userId] ?? [])
            ->pluck('delegation_key')
            ->map(fn (mixed $key): string => trim((string) $key))
            ->filter()
            ->unique()
            ->values();
        // A valid historical observation for the selected period has
        // precedence over the live assignment. This prevents a later
        // transfer from reclassifying the participant in the physical store.
        if ($rosterDelegations->isNotEmpty()) {
            $otherDelegations = $rosterDelegations
                ->filter(fn (string $key): bool => $key !== $physicalDelegationKey)
                ->values();

            if ($rosterDelegations->count() === 1 && $otherDelegations->count() === 1) {
                return ['external_participant', 'operational_roster_other_delegation'];
            }

            return [
                'membership_unknown',
                $rosterDelegations->count() > 1 ? 'membership_ambiguous_historical_evidence' : 'membership_not_resolved',
            ];
        }

        $currentUser = $employmentUsers->get($userId);
        if ($this->isKnownNonEconomicSharedParticipant($currentUser)) {
            return ['external_participant', 'known_non_economic_function'];
        }
        $currentDelegation = $this->currentAssignmentEligibleForPeriod($currentUser, $month)
            ? $this->validCurrentDelegationKey($currentUser?->user_delegation)
            : null;
        $candidateDelegations = collect($currentDelegation !== null ? [$currentDelegation] : []);
        $otherDelegations = $candidateDelegations
            ->filter(fn (string $key): bool => $key !== $physicalDelegationKey)
            ->values();

        if ($candidateDelegations->count() === 1 && $otherDelegations->count() === 1) {
            return [
                'external_participant',
                $rosterDelegations->isNotEmpty()
                    ? 'operational_roster_other_delegation'
                    : 'current_salesforce_assignment',
            ];
        }

        return [
            'membership_unknown',
            $candidateDelegations->count() > 1
                ? 'membership_ambiguous'
                : 'membership_not_resolved',
        ];
    }

    private function validCurrentDelegationKey(mixed $value): ?string
    {
        $label = trim((string) $value);
        if ($label === '') {
            return null;
        }

        $normalized = Str::of($label)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->trim()
            ->value();
        foreach (['unknown', 'desconoc', 'ambig', 'sin deleg', 'sin asign', 'no informado', 'no disponible', 'n a', 'null'] as $marker) {
            if (str_contains($normalized, $marker)) {
                return null;
            }
        }

        $key = $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $label);

        return $key !== null
            && $key !== ''
            && $this->formulaConfig->shouldIncludeDelegationLabel($label)
            ? $key
            : null;
    }

    private function storeManagerDelegationKey(string $label): string
    {
        return $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $label)
            ?? $this->formulaConfig->delegationKey($label);
    }

    private function economicIdentityId(?string $userId, CarbonImmutable $month): string
    {
        $userId = trim((string) $userId);

        return $userId === '' ? '' : $this->formulaConfig->commercialEconomicIdentityId($userId, $month);
    }

    private function employmentUserForEconomicIdentity(
        Collection $employmentUsers,
        string $representativeId,
        CarbonImmutable $month,
    ): ?SalesforceUser {
        foreach ($this->formulaConfig->commercialEconomicIdentityAccountIds($representativeId, $month) as $accountId) {
            $candidate = $employmentUsers->get($accountId);
            if ($candidate instanceof SalesforceUser) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param Collection<int, SalesforceOpportunity> $rows */
    private function uniqueEconomicOperations(Collection $rows): Collection
    {
        return $rows
            ->unique(fn (SalesforceOpportunity $row): string => filled($row->salesforce_id)
                ? 'salesforce:'.(string) $row->salesforce_id
                : 'row:'.spl_object_id($row))
            ->values();
    }

    /**
     * @param  array<string, numeric>  $amounts
     * @return array<string, float>
     */
    private function canonicalizeEconomicPenaltyAmounts(array $amounts, CarbonImmutable $month): array
    {
        $canonical = [];

        foreach ($amounts as $userId => $amount) {
            $representativeId = $this->economicIdentityId((string) $userId, $month);
            if ($representativeId === '') {
                continue;
            }

            $canonical[$representativeId] = round(
                (float) ($canonical[$representativeId] ?? 0) + (float) $amount,
                2,
            );
        }

        return $canonical;
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $details
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function canonicalizeEconomicPenaltyDetails(array $details, CarbonImmutable $month): array
    {
        $canonical = [];

        foreach ($details as $userId => $rows) {
            $representativeId = $this->economicIdentityId((string) $userId, $month);
            if ($representativeId === '') {
                continue;
            }

            $canonical[$representativeId] = [
                ...($canonical[$representativeId] ?? []),
                ...array_values(array_filter($rows, 'is_array')),
            ];
        }

        return $canonical;
    }

    private function economicUserName(
        string $userId,
        ?string $fallback,
        Collection $salesforceUsersById,
        CarbonImmutable $month,
    ): string {
        $representativeId = $this->economicIdentityId($userId, $month);

        return (string) ($salesforceUsersById->get($representativeId)?->name
            ?? $salesforceUsersById->get($userId)?->name
            ?? $fallback
            ?? $representativeId
            ?? $userId);
    }

    /**
     * Re-key roster memberships by the explicitly authorised economic
     * representative. Raw evidence remains in the roster service; this
     * in-memory view only prevents an equivalent Salesforce account from
     * becoming a second economic team member.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $memberships
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function canonicalizeEconomicMemberships(array $memberships, CarbonImmutable $month): array
    {
        $canonical = [];

        foreach ($memberships as $sourceUserId => $rows) {
            $representativeId = $this->economicIdentityId((string) $sourceUserId, $month);
            if ($representativeId === '') {
                continue;
            }

            foreach ($rows as $membership) {
                if (! is_array($membership)) {
                    continue;
                }

                $member = is_array($membership['member'] ?? null) ? $membership['member'] : [];
                $member['salesforce_user_id'] = $representativeId;
                $member['economic_identity_representative_id'] = $representativeId;
                $member['economic_identity_account_ids'] = $this->formulaConfig->commercialEconomicIdentityAccountIds(
                    (string) $sourceUserId,
                    $month,
                );
                $canonical[$representativeId][] = [
                    ...$membership,
                    'user_id' => $representativeId,
                    'member' => $member,
                ];
            }
        }

        return collect($canonical)
            ->map(fn (array $rows): array => collect($rows)
                ->unique(fn (array $membership): string => implode('|', [
                    (string) ($membership['delegation_key'] ?? ''),
                    (string) ($membership['user_id'] ?? ''),
                    (string) (($membership['member']['verification_status'] ?? '')),
                    (string) (($membership['member']['operational_source'] ?? '')),
                ]))
                ->values()
                ->all())
            ->all();
    }

    private function isKnownNonEconomicSharedParticipant(?SalesforceUser $user): bool
    {
        if ($user === null) {
            return false;
        }

        $profile = $this->normalizeUserName($user->profile_name);
        $delegation = $this->normalizeUserName($user->user_delegation);

        return str_contains($profile, 'call center')
            || str_contains($profile, 'contact center')
            || in_array($delegation, ['general', 'call center', 'contact center'], true);
    }

    private function currentAssignmentEligibleForPeriod(?SalesforceUser $user, CarbonImmutable $month): bool
    {
        if ($user === null || ! $month->greaterThanOrEqualTo(CarbonImmutable::parse('2026-11-01'))) {
            return true;
        }

        $createdDate = $this->approvedCreatedDateForTemporalEligibility($user);

        return $createdDate === null
            || ! $createdDate->startOfDay()->greaterThan($month->endOfMonth()->startOfDay());
    }

    private function approvedCreatedDateForTemporalEligibility(?SalesforceUser $user): ?CarbonImmutable
    {
        if ($user === null
            || $user->created_date === null
            || $user->employment_date_evidence_status !== 'approved'
            || $user->employment_date_field !== 'CreatedDate'
            || $user->employment_date_source !== 'salesforce.User.CreatedDate') {
            return null;
        }

        try {
            return CarbonImmutable::instance($user->created_date);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param Collection<int, SalesforceOpportunity> $rows */
    private function opportunityFieldDiagnostic(Collection $rows, string $modelField, string $salesforceField): array
    {
        if ($rows->isEmpty()) {
            return [
                'status' => 'not_applicable_no_individual_operations',
                'source' => 'salesforce_opportunity_replica',
                'salesforce_field' => $salesforceField,
                'rows' => 0,
            ];
        }

        $nullRows = $rows->filter(fn (SalesforceOpportunity $row): bool => $row->{$modelField} === null);
        if ($nullRows->isEmpty()) {
            $numericTotal = (float) $rows->sum(fn (SalesforceOpportunity $row): float => (float) $row->{$modelField});

            return [
                'status' => abs($numericTotal) < 0.00001 ? 'available_zero' : 'available',
                'source' => 'salesforce_opportunity_replica',
                'salesforce_field' => $salesforceField,
                'rows' => $rows->count(),
                'null_rows' => 0,
            ];
        }

        $rawFieldStates = $nullRows->map(function (SalesforceOpportunity $row) use ($salesforceField): string {
            $payload = is_array($row->raw_payload) ? $row->raw_payload : [];
            if (! array_key_exists($salesforceField, $payload)) {
                return 'field_not_retrieved';
            }

            return $payload[$salesforceField] === null
                ? 'salesforce_null'
                : 'mapping_error';
        });
        $status = $rawFieldStates->contains('mapping_error')
            ? 'sync_mapping_error'
            : ($rawFieldStates->contains('field_not_retrieved') ? 'field_not_retrieved' : 'salesforce_null');

        return [
            'status' => $status,
            'source' => 'salesforce_opportunity_replica',
            'salesforce_field' => $salesforceField,
            'rows' => $rows->count(),
            'null_rows' => $nullRows->count(),
            'raw_field_present_rows' => $rawFieldStates->reject(fn (string $state): bool => $state === 'field_not_retrieved')->count(),
        ];
    }

    private function employmentExceedsThreeNaturalMonths(mixed $employmentDate, CarbonImmutable $month): bool
    {
        try {
            $start = CarbonImmutable::parse($employmentDate)->startOfDay();
        } catch (\Throwable) {
            return false;
        }

        return $start->addMonthsNoOverflow(3)->lt($month->endOfMonth()->startOfDay());
    }

    private function hasApprovedEmploymentEvidence(?SalesforceUser $user): bool
    {
        $configuredField = config('commercial_commissions.salesforce_employment_date_field');
        if (! is_string($configuredField)
            || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', trim($configuredField)) !== 1) {
            return false;
        }

        $configuredField = trim($configuredField);

        return $user !== null
            && $user->employment_date !== null
            && $user->employment_date_evidence_status === 'approved'
            && $user->employment_date_field === $configuredField
            && $user->employment_date_source === 'salesforce.User.'.$configuredField;
    }

    private function employmentAgeMonthsAtClose(mixed $employmentDate, CarbonImmutable $month): ?int
    {
        if ($employmentDate === null) {
            return null;
        }

        try {
            $start = CarbonImmutable::parse($employmentDate)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        $close = $month->endOfMonth()->startOfDay();
        if ($start->greaterThan($close)) {
            return null;
        }

        return $start->diffInMonths($close);
    }

    private function teamExemptionReason(bool $isVerifiedManager, bool $isAppraiser): ?string
    {
        $reasons = array_values(array_filter([
            $isVerifiedManager ? 'Jefe de tienda verificado' : null,
            $isAppraiser ? 'Tasador acreditado' : null,
        ]));

        return $reasons === [] ? null : implode(' + ', $reasons);
    }

    /** @param array<int, string> $issues
     * @param  array<string, array<int, string>>  $purchaseConflicts
     */
    private function storeManagerStatusCode(
        string $status,
        array $issues,
        array $purchaseConflicts,
        string $storeKey,
        string $rosterStatus,
        ?string $reviewStatus,
        string $deliveryStatus,
        string $purchaseStatus,
    ): string {
        if ($status === 'calculated') {
            return 'calculated';
        }

        if (collect($purchaseConflicts)->contains(fn (array $stores): bool => in_array($storeKey, $stores, true))) {
            return 'pending_reconciliation';
        }

        if ($rosterStatus !== 'verified') {
            return 'pending_roster';
        }

        if (collect($issues)->contains(fn (string $issue): bool => str_contains(Str::lower($issue), 'responsable de tienda'))) {
            return 'pending_manager';
        }

        if (collect($issues)->contains(fn (string $issue): bool => str_contains(Str::lower($issue), 'antigüedad')
            || str_contains(Str::lower($issue), 'fecha laboral'))) {
            return 'pending_employment';
        }

        if ($reviewStatus !== 'available'
            || ! $this->storeKpiStatusAllowsCompletion($deliveryStatus)
            || ! $this->storeKpiStatusAllowsCompletion($purchaseStatus)) {
            return 'pending_salesforce';
        }

        return 'pending_economic';
    }

    private function storeKpiStatusAllowsCompletion(?string $status): bool
    {
        return in_array($status, ['calculated', 'not_applicable'], true);
    }

    private function storeManagerStatusLabel(string $statusCode): string
    {
        return match ($statusCode) {
            'calculated' => 'Calculada',
            'pending_salesforce' => 'Pendiente de Salesforce',
            'pending_roster' => 'Pendiente de roster',
            'pending_employment' => 'Pendiente de antigüedad',
            'pending_manager' => 'Pendiente de responsable',
            'pending_reconciliation' => 'Pendiente de conciliación',
            default => 'Pendiente de datos económicos',
        };
    }

    /**
     * Classify a multi-delegation economic owner from the roster intervals,
     * independently of the physical stores where the deliveries occurred.
     *
     * @param  array<int, array<string, mixed>>  $memberships
     * @return 'none'|'transfer_manual_review'|'double_attribution_risk'
     */
    private function storeManagerTransferClassification(
        CarbonImmutable $month,
        array $memberships,
        Collection $economicOperations,
    ): string {
        if ($economicOperations->isEmpty()) {
            return 'none';
        }

        $memberships = collect($memberships)
            ->filter(fn (mixed $membership): bool => is_array($membership))
            ->values();
        $delegationKeys = $memberships
            ->pluck('delegation_key')
            ->map(fn (mixed $delegationKey): string => trim((string) $delegationKey))
            ->filter()
            ->unique()
            ->values();
        if ($memberships->contains(function (array $membership): bool {
            $member = $membership['member'] ?? [];

            return ($member['coverage_conflict'] ?? false) === true
                || in_array($member['verification_status'] ?? null, ['conflict', 'invalid_identity'], true);
        })) {
            return 'double_attribution_risk';
        }

        if ($delegationKeys->count() < 2) {
            return 'none';
        }

        $hasVerifiedTemporalEvidence = $memberships->every(function (array $membership): bool {
            $member = $membership['member'] ?? null;

            return is_array($member)
                && ($member['temporal_transfer'] ?? false) === true
                && ($member['verification_status'] ?? null) === 'verified'
                && ($member['coverage_verified'] ?? false) === true
                && ($member['coverage_conflict'] ?? false) === false
                && collect($member['coverage_intervals'] ?? [])->isNotEmpty();
        });

        if (! $hasVerifiedTemporalEvidence) {
            return 'double_attribution_risk';
        }

        $periodStart = $month->startOfMonth();
        $periodEnd = $periodStart->addMonth();
        $intervals = [];
        foreach ($memberships as $membership) {
            $delegationKey = trim((string) ($membership['delegation_key'] ?? ''));
            foreach (($membership['member']['coverage_intervals'] ?? []) as $interval) {
                if (! is_array($interval) || ($interval['history_verified'] ?? false) !== true) {
                    return 'double_attribution_risk';
                }

                $fromValue = trim((string) ($interval['from'] ?? ''));
                if ($fromValue === '') {
                    return 'double_attribution_risk';
                }

                try {
                    $from = CarbonImmutable::parse($fromValue);
                    $to = blank($interval['to'] ?? null)
                        ? $periodEnd
                        : CarbonImmutable::parse((string) $interval['to']);
                } catch (\Throwable) {
                    return 'double_attribution_risk';
                }

                $from = $from->lessThan($periodStart) ? $periodStart : $from;
                $to = $to->greaterThan($periodEnd) ? $periodEnd : $to;
                if ($delegationKey === '' || ! $from->lessThan($to)) {
                    return 'double_attribution_risk';
                }

                $intervals[] = [
                    'from' => $from,
                    'to' => $to,
                    'delegation_key' => $delegationKey,
                ];
            }
        }

        if ($intervals === []) {
            return 'double_attribution_risk';
        }

        usort($intervals, fn (array $left, array $right): int => $left['from']->getTimestamp() <=> $right['from']->getTimestamp());
        foreach ($intervals as $index => $current) {
            foreach (array_slice($intervals, 0, $index) as $previous) {
                $overlaps = $previous['from']->lessThan($current['to'])
                    && $current['from']->lessThan($previous['to']);
                if ($overlaps && $previous['delegation_key'] !== $current['delegation_key']) {
                    return 'double_attribution_risk';
                }
            }
        }

        $cursor = $periodStart;
        foreach ($intervals as $interval) {
            if ($interval['from']->greaterThan($cursor)) {
                return 'double_attribution_risk';
            }
            if ($interval['to']->greaterThan($cursor)) {
                $cursor = $interval['to'];
            }
        }

        return $cursor->greaterThanOrEqualTo($periodEnd)
            ? 'transfer_manual_review'
            : 'double_attribution_risk';
    }

    /** @param array<string, mixed> $member */
    private function operationCoveredByRoster(SalesforceOpportunity $operation, array $member): bool
    {
        if ($operation->cv_signed_date === null) {
            return false;
        }

        $operationStart = CarbonImmutable::parse($operation->cv_signed_date->toDateString())->startOfDay();
        $operationEnd = $operationStart->addDay();

        foreach ($member['coverage_intervals'] ?? [] as $interval) {
            if (($interval['history_verified'] ?? false) !== true) {
                continue;
            }

            try {
                $coverageFrom = CarbonImmutable::parse((string) ($interval['from'] ?? ''));
                $coverageTo = blank($interval['to'] ?? null)
                    ? null
                    : CarbonImmutable::parse((string) $interval['to']);
            } catch (\Throwable) {
                continue;
            }

            if ($coverageFrom->lessThanOrEqualTo($operationStart)
                && ($coverageTo === null || $operationEnd->lessThanOrEqualTo($coverageTo))) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $member */
    private function operationCoveredByOperationalRoster(SalesforceOpportunity $operation, array $member): bool
    {
        if ($operation->cv_signed_date === null) {
            return false;
        }

        if (in_array($member['operational_source'] ?? null, [
            'current_salesforce_assignment',
            'current_salesforce_assignment_compatible_historical_gap',
        ], true)
            || ($member['operational_coverage_fallback'] ?? false) === true) {
            return true;
        }

        if (($member['operational_provisional'] ?? true) === false) {
            return $this->operationCoveredByRoster($operation, $member);
        }

        $operationStart = CarbonImmutable::parse($operation->cv_signed_date->toDateString())->startOfDay();
        $operationEnd = $operationStart->addDay();

        foreach ($member['coverage_intervals'] ?? [] as $interval) {
            try {
                $coverageFrom = CarbonImmutable::parse((string) ($interval['from'] ?? ''));
                $coverageTo = blank($interval['to'] ?? null)
                    ? null
                    : CarbonImmutable::parse((string) $interval['to']);
            } catch (\Throwable) {
                continue;
            }

            if ($coverageFrom->lessThanOrEqualTo($operationStart)
                && ($coverageTo === null || $operationEnd->lessThanOrEqualTo($coverageTo))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the exact opportunity set used as delivery volume for the
     * Delegaciones tab, so it can be reconciled with Salesforce reports.
     */
    public function delegationDeliveriesAudit(?string $month): array
    {
        $selectedMonth = $this->monthResolver->resolve($month);
        $periodStart = $selectedMonth->startOfMonth();
        $periodEnd = $periodStart->addMonth();
        $issues = $this->blockingIssues($selectedMonth);

        if ($issues !== []) {
            return [
                'ready' => false,
                'month' => $selectedMonth->format('Y-m'),
                'issues' => $issues,
                'rows' => [],
            ];
        }

        $sourceRows = $this->monthlyDelegationDeliveryOpportunities($periodStart, $periodEnd)
            ->get()
            ->filter(fn (SalesforceOpportunity $row) => $this->countsAsDelegationDelivery($row));
        $partition = $this->partitionEconomicOpportunityRows(
            $sourceRows,
            $selectedMonth,
            'delegations',
            'delegation_delivery_audit',
        );
        $rows = $partition['included']
            ->filter(fn (SalesforceOpportunity $row) => $this->formulaConfig->shouldIncludeDelegationLabel(
                $this->deliveryDelegation($row)
            ))
            ->map(function (SalesforceOpportunity $row): array {
                $isFacilitea = $this->isFaciliteaOpportunity($row);
                $inclusionReason = $this->isSale($row)
                    ? 'Venta'
                    : ($this->isChange($row) ? 'Cambio' : 'Facilitea por nombre');

                if ($isFacilitea && $this->isDelivery($row)) {
                    $inclusionReason .= ' + Facilitea (cuenta una vez)';
                }

                return [
                    'opportunity_id' => (string) $row->salesforce_id,
                    'opportunity_name' => (string) $row->name,
                    'contract_signed_date' => $row->cv_signed_date?->toDateString() ?? '',
                    'record_type_name' => (string) $row->record_type_name,
                    'stage_name' => (string) $row->stage_name,
                    'cv_signed' => (bool) $row->cv_signed,
                    'inclusion_reason' => $inclusionReason,
                    'is_facilitea' => $isFacilitea,
                    'owner_id' => (string) $row->owner_id,
                    'owner_name' => (string) $row->owner_name,
                    'owner_is_active' => (bool) $row->owner_is_active,
                    'owner_delegation' => (string) $row->owner_delegation,
                    'report_owner_delegation' => (string) $row->report_owner_delegation,
                    'delivery_store' => (string) $row->delivery_store,
                    'delegation_calculated' => $this->delegationLabel($this->deliveryDelegation($row)),
                    'sale_management' => $row->gestion_de_venta,
                    'account_name' => (string) $row->account_name,
                    'vehicle_plate' => (string) $row->vehicle_plate,
                    'vehicle_interest_id' => (string) $row->vehicle_interest_id,
                ];
            })
            ->sortBy([
                ['delegation_calculated', 'asc'],
                ['contract_signed_date', 'asc'],
                ['opportunity_id', 'asc'],
            ])
            ->values()
            ->all();

        return [
            'ready' => true,
            'month' => $selectedMonth->format('Y-m'),
            'issues' => [],
            'source_candidates_count_before_exclusion' => $sourceRows->count(),
            'economic_excluded_count' => $partition['excluded']->count(),
            'economic_exclusions' => $partition['evidence'],
            'rows' => $rows,
        ];
    }

    /** @return array{month: string, rule: string, rows: array<int, array<string, mixed>>} */
    public function reviewAudit(?string $month): array
    {
        $selectedMonth = $this->monthResolver->resolve($month);
        $periodStart = $selectedMonth->startOfMonth();
        $periodEnd = $periodStart->addMonth();

        return [
            'month' => $selectedMonth->format('Y-m'),
            'rule' => 'Reseñas cuyo CreatedDate está dentro del mes, atribuidas por OwnerId. El porcentaje divide esas reseñas entre las operaciones elegibles del comercial en el mismo mes; puede superar el 100 % si existen varias reseñas por operación o reseñas sin correspondencia uno-a-uno con ese universo.',
            'rows' => $this->monthlyReviews($periodStart, $periodEnd)
                ->get()
                ->sortBy([['created_date', 'asc'], ['salesforce_id', 'asc']])
                ->map(fn (SalesforceReview $review): array => [
                    'review_id' => $review->salesforce_id,
                    'created_date' => $review->created_date?->toIso8601String(),
                    'owner_id' => $review->owner_id,
                    'owner_name' => $review->owner_name,
                    'opportunity_id' => $review->opportunity_salesforce_id,
                    'opportunity_name' => $review->opportunity_name,
                    'opportunity_owner_id' => $review->opportunity_owner_id,
                    'opportunity_owner_name' => $review->opportunity_owner_name,
                    'opportunity_record_type' => $review->opportunity_record_type_name,
                    'opportunity_signed_date' => $review->opportunity_cv_signed_date?->toDateString(),
                    'inclusion_reason' => 'review_created_in_selected_month',
                    'source' => 'Salesforce Resena__c',
                ])
                ->values()
                ->all(),
        ];
    }

    public function finalCommissionForCommercial(string $commercialId, CarbonImmutable|string $month): ?array
    {
        $selectedMonth = $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
        $requestedCommercialId = trim($commercialId);
        $economicRepresentativeId = $this->economicIdentityId($requestedCommercialId, $selectedMonth);
        $periodStart = $selectedMonth->startOfMonth();
        $periodEnd = $periodStart->addMonth();
        $blockingIssues = $this->blockingIssues($selectedMonth);

        if ($blockingIssues !== []) {
            return null;
        }

        $formulaSettings = $this->formulaConfig->forMonth($selectedMonth);
        $row = collect($this->buildSummaryRows(
            $periodStart,
            $periodEnd,
            $formulaSettings,
            $this->financingPenalties->forMonth($selectedMonth),
        ))
            ->first(fn (mixed $candidate): bool => is_array($candidate)
                && (($candidate['commercial_id'] ?? null) === $economicRepresentativeId
                    || ($candidate['commercial_id'] ?? null) === $requestedCommercialId));

        if (! is_array($row)) {
            return null;
        }

        return [
            'commercial_id' => $requestedCommercialId,
            'commercial_name' => (string) ($row['commercial_name'] ?? $requestedCommercialId),
            'month' => $selectedMonth->format('Y-m'),
            'month_label' => $selectedMonth->translatedFormat('F Y'),
            'final_commission' => round((float) ($row['final_commission'] ?? 0), 2),
        ];
    }

    public function hasEligibleCommercial(string $commercialId, ?CarbonImmutable $month = null): bool
    {
        $selectedMonth = $month?->startOfMonth();
        $economicId = $selectedMonth === null
            ? trim($commercialId)
            : $this->economicIdentityId($commercialId, $selectedMonth);
        $accountIds = $selectedMonth === null
            ? [trim($commercialId)]
            : $this->formulaConfig->commercialEconomicIdentityAccountIds($commercialId, $selectedMonth);
        $salesforceUser = SalesforceUser::query()
            ->whereIn('salesforce_id', $accountIds)
            ->get(['salesforce_id', 'name', 'profile_name', 'is_active', 'commission_appraiser'])
            ->keyBy(fn (SalesforceUser $user): string => (string) $user->salesforce_id)
            ->get($economicId);

        if (
            $salesforceUser === null
            || $salesforceUser->is_active !== true
        ) {
            return false;
        }

        return $this->isEligibleCommercialUser(
            $economicId,
            $salesforceUser->name,
            $salesforceUser,
            $selectedMonth,
        );
    }

    private function buildSummaryRows(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array $formulaSettings,
        array $financingPenaltyLedger,
        bool $includeDetails = true,
    ): array {
        if ($this->usesMonthlyPurchaseCommission($periodStart)) {
            return $this->buildMonthlyOperationSummaryRows($periodStart, $periodEnd, $formulaSettings, $financingPenaltyLedger, $includeDetails);
        }

        return $this->buildLegacySummaryRows($periodStart, $periodEnd, $formulaSettings, $financingPenaltyLedger, $includeDetails);
    }

    private function buildLegacySummaryRows(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array $formulaSettings,
        array $financingPenaltyLedger,
        bool $includeDetails = true,
    ): array {
        $monthlyOperations = $this->uniqueEconomicOperations($this->monthlyCommercialOperations($periodStart, $periodEnd)->get());
        $deliveries = $monthlyOperations->filter(fn (SalesforceOpportunity $row) => $this->isDelivery($row));
        $operationsByOwner = $monthlyOperations->groupBy(
            fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->owner_id, $periodStart)
        );
        $reviewsByOwner = $this->monthlyReviews($periodStart, $periodEnd)
            ->get()
            ->groupBy(fn (SalesforceReview $review): string => $this->economicIdentityId((string) $review->opportunity_owner_id, $periodStart));
        $purchaseDetails = $this->resolvePurchaseCommissionDetails($deliveries, $formulaSettings);
        $purchaseDetailsByOwner = collect($purchaseDetails)
            ->groupBy(fn (array $detail): string => $this->economicIdentityId((string) ($detail['purchase_owner_id'] ?? ''), $periodStart));
        $financingPenaltyAmounts = $this->canonicalizeEconomicPenaltyAmounts(
            $financingPenaltyLedger['amounts_by_user_id'] ?? [],
            $periodStart,
        );
        $financingPenaltyDetails = $this->canonicalizeEconomicPenaltyDetails(
            $financingPenaltyLedger['details_by_user_id'] ?? [],
            $periodStart,
        );
        $sharedDeliveriesByCoowner = $deliveries
            ->filter(fn (SalesforceOpportunity $row) => filled($row->shared_delivery_id))
            ->groupBy(fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->shared_delivery_id, $periodStart));
        $salesforceUsersById = $this->salesforceUsersById();
        $storeManagerIds = $periodStart->greaterThanOrEqualTo(
            CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM)
        ) ? $this->delegationManagers->verifiedManagerIds($periodStart) : [];

        $userNames = [];

        foreach ($monthlyOperations as $row) {
            if (filled($row->owner_id)) {
                $ownerId = $this->economicIdentityId((string) $row->owner_id, $periodStart);
                $userNames[$ownerId] = $this->economicUserName(
                    (string) $row->owner_id,
                    $row->owner_name ?: $row->owner_id,
                    $salesforceUsersById,
                    $periodStart,
                );
            }

            if (filled($row->shared_delivery_id)) {
                $coownerId = $this->economicIdentityId((string) $row->shared_delivery_id, $periodStart);
                $userNames[$coownerId] = $this->economicUserName(
                    (string) $row->shared_delivery_id,
                    $row->shared_delivery_name ?: $row->shared_delivery_id,
                    $salesforceUsersById,
                    $periodStart,
                );
            }
        }

        foreach ($purchaseDetails as $detail) {
            if (filled($detail['purchase_owner_id'] ?? null)) {
                $purchaseOwnerId = $this->economicIdentityId((string) $detail['purchase_owner_id'], $periodStart);
                $userNames[$purchaseOwnerId] = $this->economicUserName(
                    (string) $detail['purchase_owner_id'],
                    $detail['purchase_owner_name'] ?: $detail['purchase_owner_id'],
                    $salesforceUsersById,
                    $periodStart,
                );
            }
        }

        foreach (array_keys($financingPenaltyAmounts) as $userId) {
            $userNames[$userId] = $this->economicUserName((string) $userId, $userId, $salesforceUsersById, $periodStart);
        }

        $userIds = collect()
            ->merge($operationsByOwner->keys())
            ->merge($purchaseDetailsByOwner->keys())
            ->merge(array_keys($financingPenaltyAmounts))
            ->filter()
            ->unique()
            ->filter(function (string $userId) use ($userNames, $salesforceUsersById, $periodStart): bool {
                return $this->isEligibleCommercialUser(
                    $userId,
                    $userNames[$userId] ?? null,
                    $salesforceUsersById->get($userId),
                    $periodStart,
                );
            })
            ->values();

        $rows = $userIds->map(function (string $userId) use (
            $operationsByOwner,
            $reviewsByOwner,
            $purchaseDetailsByOwner,
            $sharedDeliveriesByCoowner,
            $formulaSettings,
            $userNames,
            $salesforceUsersById,
            $financingPenaltyAmounts,
            $financingPenaltyDetails,
            $includeDetails,
            $storeManagerIds,
            $periodStart,
        ): array {
            /** @var Collection<int, SalesforceOpportunity> $ownerOperations */
            $ownerOperations = $operationsByOwner->get($userId, collect());
            $ownerDeliveries = $ownerOperations->filter(fn (SalesforceOpportunity $row) => $this->isDelivery($row))->values();
            $ownerSoloDeliveries = $ownerDeliveries->filter(fn (SalesforceOpportunity $row) => ! filled($row->shared_delivery_id))->values();
            $ownerPrimarySharedDeliveries = $ownerDeliveries->filter(fn (SalesforceOpportunity $row) => filled($row->shared_delivery_id))->values();
            $salesforceUser = $salesforceUsersById->get($userId);
            $ownerReviews = $reviewsByOwner->get($userId, collect())->values();
            $ownerPurchaseDetails = collect($purchaseDetailsByOwner->get($userId, collect()))->values();
            $ownerSharedDeliveries = $sharedDeliveriesByCoowner->get($userId, collect())->values();
            $ownerStockDeliveries = $ownerDeliveries
                ->filter(fn (SalesforceOpportunity $row) => $this->isStock150Delivery($row, $formulaSettings))
                ->values();
            $financingCancellationPenaltyAmount = (float) ($financingPenaltyAmounts[$userId] ?? 0);

            $deliveriesCount = $ownerDeliveries->count();
            $operationsCount = $ownerOperations->count();
            $salesAmount = round(
                ($ownerSoloDeliveries->count() * (float) $formulaSettings['sales']['solo_delivery_amount'])
                + ($ownerPrimarySharedDeliveries->count() * (float) $formulaSettings['sales']['shared_owner_delivery_amount']),
                2
            );
            $purchasesAmount = round((float) $ownerPurchaseDetails->sum('commission_amount'), 2);
            $sharedCount = $ownerSharedDeliveries->count();
            $sharedAmount = round($sharedCount * (float) $formulaSettings['sales']['shared_secondary_delivery_amount'], 2);
            $discountTotal = round((float) $ownerOperations->sum(
                fn (SalesforceOpportunity $row) => max(0, (float) ($row->opo_div_descuento ?? 0))
            ), 2);
            $discountPenaltyAmount = round($discountTotal * 0.05, 2);
            $stock150Count = $ownerStockDeliveries->count();
            $stock150Amount = round($stock150Count * (float) $formulaSettings['stock']['amount'], 2);
            $bonus15Amount = round(
                max($deliveriesCount - (int) $formulaSettings['bonus']['start_after_delivery'], 0)
                * (float) $formulaSettings['bonus']['amount_per_delivery'],
                2
            );

            $primaTotal = round(
                $salesAmount
                + $purchasesAmount
                + $sharedAmount
                - $discountPenaltyAmount
                + $stock150Amount
                + $bonus15Amount,
                2
            );

            [$deliveryBracketLabel, $deliveryBracketPercent] = $this->deliveryBracket(
                $deliveriesCount,
                $salesforceUser?->profile_name,
                $formulaSettings
            );
            $primaAdjusted = round($primaTotal * $deliveryBracketPercent, 2);

            $guaranteeTotal = round((float) $ownerOperations->sum(
                fn (SalesforceOpportunity $row) => max(0, (float) ($row->garantia_total ?? 0))
            ), 2);
            $guaranteePenalty = $guaranteeTotal < (float) $formulaSettings['penalties']['guarantee_total_threshold'] && $primaAdjusted > 0
                ? round($primaAdjusted * (float) $formulaSettings['penalties']['guarantee_percent'], 2)
                : 0.0;

            $reviewsCount = $ownerReviews->count();
            $reviewsPercentage = $operationsCount > 0
                ? round(($reviewsCount / $operationsCount) * 100, 2)
                : 0.0;
            $reviewsPenalty = $this->reviewsPenalty($primaAdjusted, $reviewsPercentage, $formulaSettings);

            $financedAmount = round((float) $ownerOperations->sum(
                fn (SalesforceOpportunity $row) => max(0, (float) ($row->importe_financiado ?? 0))
            ), 2);
            $totalVehicleAmount = round((float) $ownerOperations->sum(function (SalesforceOpportunity $row): float {
                $amount = (float) ($row->opo_for_importe_total ?? 0);

                if ($amount <= 0) {
                    $amount = (float) ($row->amount ?? 0);
                }

                return max(0, $amount);
            }), 2);
            $financingPercentage = $totalVehicleAmount > 0
                ? round(($financedAmount / $totalVehicleAmount) * 100, 2)
                : 0.0;
            $financingPenalty = $primaAdjusted > 0
                && $totalVehicleAmount > 0
                && $financingPercentage < (float) $formulaSettings['penalties']['financing_percentage_threshold']
                ? round($primaAdjusted * (float) $formulaSettings['penalties']['financing_percent'], 2)
                : 0.0;

            $totalPenalties = round($guaranteePenalty + $reviewsPenalty + $financingPenalty, 2);
            $primaAfterPenalties = round(max($primaAdjusted - $totalPenalties, 0), 2);

            $financingBenefitTotal = round((float) $ownerOperations->sum(
                fn (SalesforceOpportunity $row) => max(0, (float) ($row->beneficio_financiacion_comercial ?? 0))
            ), 2);
            $financingProductPercent = $this->financingProductPercent($financingBenefitTotal, $formulaSettings);
            $financingProductAmount = round($financingBenefitTotal * $financingProductPercent, 2);

            $guaranteeProductPercent = $this->guaranteeProductPercent($guaranteeTotal, $formulaSettings);
            $guaranteeProductAmount = round($guaranteeTotal * $guaranteeProductPercent, 2);

            $finalCommission = round($primaAfterPenalties + $financingProductAmount + $guaranteeProductAmount + $financingCancellationPenaltyAmount, 2);

            $row = [
                'commercial_id' => $userId,
                'commercial_name' => $userNames[$userId] ?? $userId,
                'economic_identity_representative_id' => $userId,
                'economic_identity_account_ids' => $this->formulaConfig->commercialEconomicIdentityAccountIds($userId, $periodStart),
                'deliveries_count' => $deliveriesCount,
                'operations_count' => $operationsCount,
                'sales_amount' => $salesAmount,
                'purchases_amount' => $purchasesAmount,
                'shared_count' => $sharedCount,
                'shared_amount' => $sharedAmount,
                'discount_total' => $discountTotal,
                'discount_penalty_amount' => $discountPenaltyAmount,
                'stock_150_count' => $stock150Count,
                'stock_150_amount' => $stock150Amount,
                'bonus_15_amount' => $bonus15Amount,
                'prima_total' => $primaTotal,
                'delivery_bracket_label' => $deliveryBracketLabel,
                'delivery_bracket_percent' => round($deliveryBracketPercent * 100, 2),
                'prima_adjusted' => $primaAdjusted,
                'guarantee_total' => $guaranteeTotal,
                'guarantee_penalty' => $guaranteePenalty,
                'reviews_count' => $reviewsCount,
                'reviews_percentage' => $reviewsPercentage,
                'reviews_penalty' => $reviewsPenalty,
                'financed_amount' => $financedAmount,
                'total_vehicle_amount' => $totalVehicleAmount,
                'financing_percentage' => $financingPercentage,
                'financing_penalty' => $financingPenalty,
                'financing_cancellation_penalty_amount' => $financingCancellationPenaltyAmount,
                'total_penalties' => $totalPenalties,
                'prima_after_penalties' => $primaAfterPenalties,
                'financing_benefit_total' => $financingBenefitTotal,
                'financing_product_percent' => round($financingProductPercent * 100, 2),
                'financing_product_amount' => $financingProductAmount,
                'guarantee_product_percent' => round($guaranteeProductPercent * 100, 2),
                'guarantee_product_amount' => $guaranteeProductAmount,
                'final_commission' => $finalCommission,
                'details' => [
                    'deliveries' => [],
                    'purchases' => [],
                    'shared' => [],
                    'stock_150' => [],
                    'reviews' => [],
                    'financing_cancellations' => [],
                ],
            ];

            if ($includeDetails) {
                $row['details'] = [
                    'deliveries' => $ownerDeliveries
                        ->map(fn (SalesforceOpportunity $row) => [
                            'opportunity_id' => $row->salesforce_id,
                            'opportunity_name' => $row->name,
                            'record_type_name' => $row->record_type_name,
                            'cv_signed_date' => optional($row->cv_signed_date)->toDateString(),
                            'vehicle_plate' => $row->vehicle_plate,
                            'amount' => filled($row->shared_delivery_id)
                                ? (float) $formulaSettings['sales']['shared_owner_delivery_amount']
                                : (float) $formulaSettings['sales']['solo_delivery_amount'],
                        ])->values()->all(),
                    'purchases' => $ownerPurchaseDetails->all(),
                    'shared' => $ownerSharedDeliveries
                        ->map(fn (SalesforceOpportunity $row) => [
                            'opportunity_id' => $row->salesforce_id,
                            'opportunity_name' => $row->name,
                            'owner_name' => $row->owner_name,
                            'shared_delivery_name' => $row->shared_delivery_name,
                            'cv_signed_date' => optional($row->cv_signed_date)->toDateString(),
                            'amount' => (float) $formulaSettings['sales']['shared_secondary_delivery_amount'],
                        ])->values()->all(),
                    'stock_150' => $ownerStockDeliveries
                        ->map(fn (SalesforceOpportunity $row) => [
                            'opportunity_id' => $row->salesforce_id,
                            'opportunity_name' => $row->name,
                            'vehicle_plate' => $row->vehicle_plate,
                            'vehicle_entry_date' => optional($row->vehicle_entry_date)->toDateString(),
                            'cv_signed_date' => optional($row->cv_signed_date)->toDateString(),
                            'vehicle_days_in_stock' => $this->stockDaysForOpportunity($row) ?? 0,
                            'amount' => (float) $formulaSettings['stock']['amount'],
                        ])->values()->all(),
                    'reviews' => $ownerReviews
                        ->map(fn (SalesforceReview $row) => [
                            'review_id' => $row->salesforce_id,
                            'created_date' => optional($row->created_date)->toDateTimeString(),
                            'opportunity_id' => $row->opportunity_salesforce_id,
                            'opportunity_name' => $row->opportunity_name,
                            'opportunity_owner_name' => $row->opportunity_owner_name,
                            'review_owner_name' => $row->owner_name,
                        ])->values()->all(),
                    'financing_cancellations' => $financingPenaltyDetails[$userId] ?? [],
                ];
            }

            $row = $this->storeManagerExemption->apply($row, in_array($userId, $storeManagerIds, true));

            return $row;
        })->sortByDesc('final_commission')->values()->all();

        return $rows;
    }

    /**
     * Since June 2026 purchases are paid in the month they are signed. The
     * legacy vehicle-sale rentability flow remains available for prior months.
     */
    private function buildMonthlyOperationSummaryRows(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        array $formulaSettings,
        array $financingPenaltyLedger,
        bool $includeDetails,
    ): array {
        $monthlyOperations = $this->uniqueEconomicOperations($this->monthlyCommercialOperations($periodStart, $periodEnd)->get());
        $operationsByOwner = $monthlyOperations->groupBy(
            fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->owner_id, $periodStart)
        );
        $reviewsByOwner = $this->monthlyReviews($periodStart, $periodEnd)
            ->get()
            ->groupBy(fn (SalesforceReview $review): string => $this->economicIdentityId((string) $review->opportunity_owner_id, $periodStart));
        $salesforceUsersById = $this->salesforceUsersById();
        $financingPenaltyAmounts = $this->canonicalizeEconomicPenaltyAmounts(
            $financingPenaltyLedger['amounts_by_user_id'] ?? [],
            $periodStart,
        );
        $financingPenaltyDetails = $this->canonicalizeEconomicPenaltyDetails(
            $financingPenaltyLedger['details_by_user_id'] ?? [],
            $periodStart,
        );
        $userNames = [];

        foreach ($monthlyOperations as $operation) {
            if (filled($operation->owner_id)) {
                $ownerId = $this->economicIdentityId((string) $operation->owner_id, $periodStart);
                $userNames[$ownerId] = $this->economicUserName(
                    (string) $operation->owner_id,
                    $operation->owner_name ?: $operation->owner_id,
                    $salesforceUsersById,
                    $periodStart,
                );
            }

            if ($this->isSharedDeliveryForCoowner($operation)) {
                $coownerId = $this->economicIdentityId((string) $operation->shared_delivery_id, $periodStart);
                $userNames[$coownerId] = $this->economicUserName(
                    (string) $operation->shared_delivery_id,
                    $operation->shared_delivery_name ?: $operation->shared_delivery_id,
                    $salesforceUsersById,
                    $periodStart,
                );
            }
        }

        foreach (array_keys($financingPenaltyAmounts) as $userId) {
            $userNames[$userId] = $salesforceUsersById->get($userId)?->name ?? $userId;
        }

        $sharedDeliveriesByCoowner = $monthlyOperations
            ->filter(fn (SalesforceOpportunity $row) => $this->isSharedDeliveryForCoowner($row))
            ->groupBy(fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->shared_delivery_id, $periodStart));
        $appraiserPurchases = $monthlyOperations
            ->filter(function (SalesforceOpportunity $row) use ($salesforceUsersById, $periodStart): bool {
                $ownerId = $this->economicIdentityId((string) $row->owner_id, $periodStart);
                $owner = $salesforceUsersById->get($ownerId) ?? $salesforceUsersById->get((string) $row->owner_id);

                return $owner?->commission_appraiser === true && $this->isPurchaseOperation($row);
            })
            ->values();
        $appraiserSpeedByOwner = collect($this->resolveAppraiserSpeedDetails($appraiserPurchases))
            ->groupBy(fn (array $detail): string => $this->economicIdentityId((string) ($detail['owner_id'] ?? ''), $periodStart));

        $userIds = collect()
            ->merge($operationsByOwner->keys())
            ->merge($sharedDeliveriesByCoowner->keys())
            ->merge(array_keys($financingPenaltyAmounts))
            ->filter()
            ->unique()
            ->filter(function (string $userId) use ($userNames, $salesforceUsersById, $periodStart): bool {
                return $this->isEligibleCommercialUser(
                    $userId,
                    $userNames[$userId] ?? null,
                    $salesforceUsersById->get($userId),
                    $periodStart,
                );
            })
            ->values();

        $storeManagerIds = $periodStart->greaterThanOrEqualTo(
            CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM)
        ) ? $this->delegationManagers->verifiedManagerIds($periodStart) : [];

        return $userIds->map(function (string $userId) use (
            $operationsByOwner,
            $reviewsByOwner,
            $sharedDeliveriesByCoowner,
            $appraiserSpeedByOwner,
            $formulaSettings,
            $userNames,
            $salesforceUsersById,
            $financingPenaltyAmounts,
            $financingPenaltyDetails,
            $includeDetails,
            $storeManagerIds,
            $periodStart,
        ): array {
            /** @var Collection<int, SalesforceOpportunity> $ownerOperations */
            $ownerOperations = $operationsByOwner->get($userId, collect())->values();
            $salesforceUser = $salesforceUsersById->get($userId);

            if ($salesforceUser?->commission_appraiser === true) {
                $row = $this->buildAppraiserMonthlySummaryRow(
                    $userId,
                    $userNames[$userId] ?? $userId,
                    $ownerOperations,
                    collect($appraiserSpeedByOwner->get($userId, collect()))->values(),
                    (float) ($financingPenaltyAmounts[$userId] ?? 0),
                    $financingPenaltyDetails[$userId] ?? [],
                    $includeDetails,
                    $periodStart,
                );

                return $this->storeManagerExemption->apply($row, in_array($userId, $storeManagerIds, true));
            }

            $row = $this->buildCommercialMonthlySummaryRow(
                $userId,
                $userNames[$userId] ?? $userId,
                $salesforceUser,
                $ownerOperations,
                $reviewsByOwner->get($userId, collect())->values(),
                $sharedDeliveriesByCoowner->get($userId, collect())->values(),
                $formulaSettings,
                (float) ($financingPenaltyAmounts[$userId] ?? 0),
                $financingPenaltyDetails[$userId] ?? [],
                $includeDetails,
                $periodStart,
            );

            return $this->storeManagerExemption->apply($row, in_array($userId, $storeManagerIds, true));
        })->sortByDesc('final_commission')->values()->all();
    }

    private function buildCommercialMonthlySummaryRow(
        string $userId,
        string $userName,
        ?SalesforceUser $salesforceUser,
        Collection $ownerOperations,
        Collection $ownerReviews,
        Collection $sharedDeliveries,
        array $formulaSettings,
        float $financingCancellationPenaltyAmount,
        array $financingCancellationDetails,
        bool $includeDetails,
        CarbonImmutable $periodStart,
    ): array {
        $operationDetails = $ownerOperations
            ->map(fn (SalesforceOpportunity $operation) => $this->commercialOperationDetail($operation, $formulaSettings))
            ->filter()
            ->values();
        $salesDetails = $operationDetails->where('type', 'sale')->values();
        $appraisalDetails = $operationDetails->where('type', 'appraisal')->values();
        $changeDetails = $operationDetails->where('type', 'change')->values();
        $ownerDeliveries = $ownerOperations->filter(fn (SalesforceOpportunity $row) => $this->isDelivery($row))->values();
        $ownerStockDeliveries = $ownerDeliveries
            ->filter(fn (SalesforceOpportunity $row) => $this->isStock150Delivery($row, $formulaSettings))
            ->values();

        $salesAmount = round((float) $salesDetails->sum('commission_amount'), 2);
        $appraisalsAmount = round((float) $appraisalDetails->sum('commission_amount'), 2);
        $changesAmount = round((float) $changeDetails->sum('commission_amount'), 2);
        $purchasesAmount = round($appraisalsAmount + $changesAmount, 2);
        $sharedAmount = round($sharedDeliveries->count() * (float) $formulaSettings['sales']['shared_secondary_delivery_amount'], 2);
        $discountTotal = round((float) $ownerOperations->sum(
            fn (SalesforceOpportunity $row) => max(0, (float) ($row->opo_div_descuento ?? 0))
        ), 2);
        $discountPenaltyAmount = round($discountTotal * 0.05, 2);
        $stock150Amount = round($ownerStockDeliveries->count() * (float) $formulaSettings['stock']['amount'], 2);
        $bonus15Amount = round(
            max($ownerDeliveries->count() - (int) $formulaSettings['bonus']['start_after_delivery'], 0)
            * (float) $formulaSettings['bonus']['amount_per_delivery'],
            2
        );
        $salesBaseBeforeBracket = round(
            $salesAmount + $sharedAmount - $discountPenaltyAmount + $stock150Amount + $bonus15Amount,
            2
        );
        $primaTotal = round($salesBaseBeforeBracket + $purchasesAmount, 2);
        [$deliveryBracketLabel, $deliveryBracketPercent] = $this->deliveryBracket(
            $ownerDeliveries->count(),
            $salesforceUser?->profile_name,
            $formulaSettings,
        );

        // Tasaciones and cambios are paid even when the delivery bracket is not reached.
        $primaAdjusted = round(($salesBaseBeforeBracket * $deliveryBracketPercent) + $purchasesAmount, 2);
        $guaranteeTotal = round((float) $ownerOperations->sum(
            fn (SalesforceOpportunity $row) => max(0, (float) ($row->garantia_total ?? 0))
        ), 2);
        $guaranteePenalty = $guaranteeTotal < (float) $formulaSettings['penalties']['guarantee_total_threshold'] && $primaAdjusted > 0
            ? round($primaAdjusted * (float) $formulaSettings['penalties']['guarantee_percent'], 2)
            : 0.0;
        $reviewsPercentage = $ownerOperations->isNotEmpty()
            ? round(($ownerReviews->count() / $ownerOperations->count()) * 100, 2)
            : 0.0;
        $reviewsPenalty = $this->reviewsPenalty($primaAdjusted, $reviewsPercentage, $formulaSettings);
        $financedAmount = round((float) $ownerOperations->sum(fn (SalesforceOpportunity $row) => max(0, (float) ($row->importe_financiado ?? 0))), 2);
        $totalVehicleAmount = round((float) $ownerOperations->sum(fn (SalesforceOpportunity $row) => max(0, (float) ($row->opo_for_importe_total ?: $row->amount ?: 0))), 2);
        $financingPercentage = $totalVehicleAmount > 0 ? round(($financedAmount / $totalVehicleAmount) * 100, 2) : 0.0;
        $financingPenalty = $primaAdjusted > 0
            && $totalVehicleAmount > 0
            && $financingPercentage < (float) $formulaSettings['penalties']['financing_percentage_threshold']
            ? round($primaAdjusted * (float) $formulaSettings['penalties']['financing_percent'], 2)
            : 0.0;
        $totalPenalties = round($guaranteePenalty + $reviewsPenalty + $financingPenalty, 2);
        $primaAfterPenalties = round(max($primaAdjusted - $totalPenalties, 0), 2);
        $financingBenefitTotal = round((float) $ownerOperations->sum(fn (SalesforceOpportunity $row) => max(0, (float) ($row->beneficio_financiacion_comercial ?? 0))), 2);
        $financingProductPercent = $this->financingProductPercent($financingBenefitTotal, $formulaSettings);
        $financingProductAmount = round($financingBenefitTotal * $financingProductPercent, 2);
        $guaranteeProductPercent = $this->guaranteeProductPercent($guaranteeTotal, $formulaSettings);
        $guaranteeProductAmount = round($guaranteeTotal * $guaranteeProductPercent, 2);

        return [
            ...$this->emptyCommissionRow($userId, $userName, false, $periodStart),
            'deliveries_count' => $ownerDeliveries->count(),
            'operations_count' => $ownerOperations->count(),
            'sales_count' => $salesDetails->count(),
            'sales_amount' => $salesAmount,
            'appraisals_count' => $appraisalDetails->count(),
            'appraisals_amount' => $appraisalsAmount,
            'changes_count' => $changeDetails->count(),
            'changes_amount' => $changesAmount,
            'operations_commission_amount' => round((float) $operationDetails->sum('commission_amount'), 2),
            'purchases_amount' => $purchasesAmount,
            'shared_count' => $sharedDeliveries->count(),
            'shared_amount' => $sharedAmount,
            'discount_total' => $discountTotal,
            'discount_penalty_amount' => $discountPenaltyAmount,
            'stock_150_count' => $ownerStockDeliveries->count(),
            'stock_150_amount' => $stock150Amount,
            'bonus_15_amount' => $bonus15Amount,
            'prima_total' => $primaTotal,
            'delivery_bracket_label' => $deliveryBracketLabel,
            'delivery_bracket_percent' => round($deliveryBracketPercent * 100, 2),
            'prima_adjusted' => $primaAdjusted,
            'guarantee_total' => $guaranteeTotal,
            'guarantee_penalty' => $guaranteePenalty,
            'reviews_count' => $ownerReviews->count(),
            'reviews_percentage' => $reviewsPercentage,
            'reviews_penalty' => $reviewsPenalty,
            'financed_amount' => $financedAmount,
            'total_vehicle_amount' => $totalVehicleAmount,
            'financing_percentage' => $financingPercentage,
            'financing_penalty' => $financingPenalty,
            'financing_cancellation_penalty_amount' => $financingCancellationPenaltyAmount,
            'total_penalties' => $totalPenalties,
            'prima_after_penalties' => $primaAfterPenalties,
            'financing_benefit_total' => $financingBenefitTotal,
            'financing_product_percent' => round($financingProductPercent * 100, 2),
            'financing_product_amount' => $financingProductAmount,
            'guarantee_product_percent' => round($guaranteeProductPercent * 100, 2),
            'guarantee_product_amount' => $guaranteeProductAmount,
            'final_commission' => round($primaAfterPenalties + $financingProductAmount + $guaranteeProductAmount + $financingCancellationPenaltyAmount, 2),
            'details' => $includeDetails ? [
                'operations' => $operationDetails->all(),
                'purchases' => $appraisalDetails->merge($changeDetails)->values()->all(),
                'shared' => $sharedDeliveries->map(fn (SalesforceOpportunity $row) => $this->sharedCommissionDetail($row, $formulaSettings))->values()->all(),
                'stock_150' => $ownerStockDeliveries->map(fn (SalesforceOpportunity $row) => $this->stockCommissionDetail($row, $formulaSettings))->values()->all(),
                'reviews' => $this->reviewCommissionDetails($ownerReviews),
                'financing_cancellations' => $financingCancellationDetails,
                'appraiser_sales' => [],
                'appraiser_financing' => [],
                'appraiser_speed' => [],
            ] : $this->emptyCommissionDetails(),
        ];
    }

    private function buildAppraiserMonthlySummaryRow(
        string $userId,
        string $userName,
        Collection $ownerOperations,
        Collection $speedDetails,
        float $financingCancellationPenaltyAmount,
        array $financingCancellationDetails,
        bool $includeDetails,
        CarbonImmutable $periodStart,
    ): array {
        $purchases = $ownerOperations->filter(fn (SalesforceOpportunity $row) => $this->isPurchaseOperation($row))->values();
        $appraisals = $purchases->filter(fn (SalesforceOpportunity $row) => $this->isAppraisal($row))->values();
        $changes = $purchases->filter(fn (SalesforceOpportunity $row) => $this->isChange($row))->values();
        $sales = $ownerOperations->filter(fn (SalesforceOpportunity $row) => $this->isSale($row))->values();
        $purchaseRate = $this->appraiserPurchaseRate($purchases->count());
        $appraisalsAmount = round($appraisals->count() * $purchaseRate, 2);
        $changesAmount = round($changes->count() * $purchaseRate, 2);
        $purchasesAmount = round($appraisalsAmount + $changesAmount, 2);
        $salesAmount = round($sales->count() * 60, 2);
        $financingBenefitTotal = round((float) $ownerOperations->sum(fn (SalesforceOpportunity $row) => (float) ($row->beneficio_financiacion_comercial ?? 0)), 2);
        $financingCommissionAmount = round($financingBenefitTotal * 0.03, 2);
        $speedUnder30Amount = round((float) $speedDetails->where('incentive_band', '<30')->sum('commission_amount'), 2);
        $speed30To60Amount = round((float) $speedDetails->where('incentive_band', '30-60')->sum('commission_amount'), 2);
        $speedAmount = round($speedUnder30Amount + $speed30To60Amount, 2);
        $tierLabel = $this->appraiserPurchaseTierLabel($purchases->count());

        return [
            ...$this->emptyCommissionRow($userId, $userName, true, $periodStart),
            'deliveries_count' => $sales->count(),
            'operations_count' => $ownerOperations->count(),
            'sales_count' => $sales->count(),
            'sales_amount' => $salesAmount,
            'appraisals_count' => $appraisals->count(),
            'appraisals_amount' => $appraisalsAmount,
            'changes_count' => $changes->count(),
            'changes_amount' => $changesAmount,
            'purchases_amount' => $purchasesAmount,
            'operations_commission_amount' => round($purchasesAmount + $salesAmount, 2),
            'appraiser_purchase_count' => $purchases->count(),
            'appraiser_purchase_rate' => $purchaseRate,
            'appraiser_purchase_tier' => $tierLabel,
            'appraiser_financing_commission' => $financingCommissionAmount,
            'appraiser_speed_under_30_amount' => $speedUnder30Amount,
            'appraiser_speed_30_to_60_amount' => $speed30To60Amount,
            'appraiser_speed_amount' => $speedAmount,
            'prima_total' => round($purchasesAmount + $salesAmount, 2),
            'prima_adjusted' => round($purchasesAmount + $salesAmount, 2),
            'prima_after_penalties' => round($purchasesAmount + $salesAmount, 2),
            'financing_cancellation_penalty_amount' => $financingCancellationPenaltyAmount,
            'financing_benefit_total' => $financingBenefitTotal,
            'final_commission' => round($purchasesAmount + $salesAmount + $financingCommissionAmount + $speedAmount + $financingCancellationPenaltyAmount, 2),
            'details' => $includeDetails ? [
                'operations' => [],
                'purchases' => $purchases->map(fn (SalesforceOpportunity $row) => $this->appraiserPurchaseDetail($row, $tierLabel, $purchaseRate))->values()->all(),
                'shared' => [],
                'stock_150' => [],
                'reviews' => [],
                'financing_cancellations' => $financingCancellationDetails,
                'appraiser_sales' => $sales->map(fn (SalesforceOpportunity $row) => $this->appraiserSaleDetail($row))->values()->all(),
                'appraiser_financing' => $ownerOperations->map(fn (SalesforceOpportunity $row) => $this->appraiserFinancingDetail($row))->values()->all(),
                'appraiser_speed' => $speedDetails->all(),
            ] : $this->emptyCommissionDetails(),
        ];
    }

    private function emptyCommissionRow(
        string $userId,
        string $userName,
        bool $isAppraiser,
        CarbonImmutable $month,
    ): array {
        return [
            'commercial_id' => $userId,
            'commercial_name' => $userName,
            'economic_identity_representative_id' => $this->economicIdentityId($userId, $month),
            'economic_identity_account_ids' => $this->formulaConfig->commercialEconomicIdentityAccountIds($userId, $month),
            'is_appraiser' => $isAppraiser,
            'commission_mode' => $isAppraiser ? 'Tasador' : 'Comercial',
            'deliveries_count' => 0,
            'operations_count' => 0,
            'sales_count' => 0,
            'sales_amount' => 0.0,
            'appraisals_count' => 0,
            'appraisals_amount' => 0.0,
            'changes_count' => 0,
            'changes_amount' => 0.0,
            'operations_commission_amount' => 0.0,
            'purchases_amount' => 0.0,
            'shared_count' => 0,
            'shared_amount' => 0.0,
            'discount_total' => 0.0,
            'discount_penalty_amount' => 0.0,
            'stock_150_count' => 0,
            'stock_150_amount' => 0.0,
            'bonus_15_amount' => 0.0,
            'prima_total' => 0.0,
            'delivery_bracket_label' => $isAppraiser ? 'No aplica' : '0-0',
            'delivery_bracket_percent' => $isAppraiser ? 100.0 : 0.0,
            'prima_adjusted' => 0.0,
            'guarantee_total' => 0.0,
            'guarantee_penalty' => 0.0,
            'reviews_count' => 0,
            'reviews_percentage' => 0.0,
            'reviews_penalty' => 0.0,
            'financed_amount' => 0.0,
            'total_vehicle_amount' => 0.0,
            'financing_percentage' => 0.0,
            'financing_penalty' => 0.0,
            'financing_cancellation_penalty_amount' => 0.0,
            'total_penalties' => 0.0,
            'prima_after_penalties' => 0.0,
            'financing_benefit_total' => 0.0,
            'financing_product_percent' => 0.0,
            'financing_product_amount' => 0.0,
            'guarantee_product_percent' => 0.0,
            'guarantee_product_amount' => 0.0,
            'appraiser_purchase_count' => 0,
            'appraiser_purchase_rate' => 0.0,
            'appraiser_purchase_tier' => $isAppraiser ? '0-7 compras' : null,
            'appraiser_financing_commission' => 0.0,
            'appraiser_speed_under_30_amount' => 0.0,
            'appraiser_speed_30_to_60_amount' => 0.0,
            'appraiser_speed_amount' => 0.0,
            'final_commission' => 0.0,
        ];
    }

    private function emptyCommissionDetails(): array
    {
        return [
            'operations' => [],
            'purchases' => [],
            'shared' => [],
            'stock_150' => [],
            'reviews' => [],
            'financing_cancellations' => [],
            'appraiser_sales' => [],
            'appraiser_financing' => [],
            'appraiser_speed' => [],
        ];
    }

    private function commercialOperationDetail(SalesforceOpportunity $operation, array $formulaSettings): ?array
    {
        if ($this->isSale($operation)) {
            $shared = filled($operation->shared_delivery_id);
            $amount = $shared
                ? (float) $formulaSettings['sales']['shared_owner_delivery_amount']
                : 60.0;

            return $this->operationCommissionDetail($operation, 'sale', $amount, $shared ? 'Venta compartida' : 'Venta 60 EUR');
        }

        if ($this->isAppraisal($operation)) {
            return $this->operationCommissionDetail($operation, 'appraisal', 60.0, 'Tasación 60 EUR');
        }

        if ($this->isChange($operation)) {
            return $this->operationCommissionDetail($operation, 'change', 85.0, 'Cambio 85 EUR');
        }

        return null;
    }

    private function operationCommissionDetail(SalesforceOpportunity $operation, string $type, float $amount, string $reason): array
    {
        return [
            'opportunity_id' => $operation->salesforce_id,
            'opportunity_name' => $operation->name,
            'record_type_name' => $operation->record_type_name,
            'cv_signed_date' => optional($operation->cv_signed_date)->toDateString(),
            'vehicle_plate' => $operation->vehicle_plate,
            'type' => $type,
            'reason' => $reason,
            'commission_amount' => round($amount, 2),
        ];
    }

    private function sharedCommissionDetail(SalesforceOpportunity $operation, array $formulaSettings): array
    {
        return [
            'opportunity_id' => $operation->salesforce_id,
            'opportunity_name' => $operation->name,
            'owner_name' => $operation->owner_name,
            'shared_delivery_name' => $operation->shared_delivery_name,
            'cv_signed_date' => optional($operation->cv_signed_date)->toDateString(),
            'amount' => (float) $formulaSettings['sales']['shared_secondary_delivery_amount'],
        ];
    }

    private function stockCommissionDetail(SalesforceOpportunity $operation, array $formulaSettings): array
    {
        return [
            'opportunity_id' => $operation->salesforce_id,
            'opportunity_name' => $operation->name,
            'vehicle_plate' => $operation->vehicle_plate,
            'vehicle_entry_date' => optional($operation->vehicle_entry_date)->toDateString(),
            'cv_signed_date' => optional($operation->cv_signed_date)->toDateString(),
            'vehicle_days_in_stock' => $this->stockDaysForOpportunity($operation) ?? 0,
            'amount' => (float) $formulaSettings['stock']['amount'],
        ];
    }

    private function reviewCommissionDetails(Collection $reviews): array
    {
        return $reviews->map(fn (SalesforceReview $review) => [
            'review_id' => $review->salesforce_id,
            'created_date' => optional($review->created_date)->toDateTimeString(),
            'opportunity_id' => $review->opportunity_salesforce_id,
            'opportunity_name' => $review->opportunity_name,
            'opportunity_owner_name' => $review->opportunity_owner_name,
            'review_owner_name' => $review->owner_name,
        ])->values()->all();
    }

    private function appraiserPurchaseRate(int $purchases): float
    {
        return match (true) {
            $purchases <= 7 => 0.0,
            $purchases <= 10 => 30.0,
            $purchases <= 15 => 60.0,
            $purchases <= 20 => 65.0,
            $purchases <= 25 => 70.0,
            $purchases <= 30 => 75.0,
            $purchases <= 35 => 80.0,
            default => 85.0,
        };
    }

    private function appraiserPurchaseTierLabel(int $purchases): string
    {
        return match (true) {
            $purchases <= 7 => '0-7 compras',
            $purchases <= 10 => '8-10 compras',
            $purchases <= 15 => '11-15 compras',
            $purchases <= 20 => '16-20 compras',
            $purchases <= 25 => '21-25 compras',
            $purchases <= 30 => '26-30 compras',
            $purchases <= 35 => '31-35 compras',
            default => '>35 compras',
        };
    }

    private function appraiserPurchaseDetail(SalesforceOpportunity $operation, string $tierLabel, float $rate): array
    {
        return [
            ...$this->operationCommissionDetail($operation, $this->isChange($operation) ? 'change' : 'appraisal', $rate, 'Compra tasador'),
            'tier_label' => $tierLabel,
            'rate_per_operation' => $rate,
        ];
    }

    private function appraiserSaleDetail(SalesforceOpportunity $operation): array
    {
        return $this->operationCommissionDetail($operation, 'sale', 60.0, 'Venta tasador 60 EUR');
    }

    private function appraiserFinancingDetail(SalesforceOpportunity $operation): array
    {
        $benefit = (float) ($operation->beneficio_financiacion_comercial ?? 0);

        return [
            'opportunity_id' => $operation->salesforce_id,
            'opportunity_name' => $operation->name,
            'cv_signed_date' => optional($operation->cv_signed_date)->toDateString(),
            'financing_benefit' => round($benefit, 2),
            'commission_amount' => round($benefit * 0.03, 2),
        ];
    }

    /**
     * Reconcile the minimum immutable Salesforce evidence required before an
     * appraiser-speed adjustment can be registered. This method is read-only.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function appraiserSpeedAdjustmentEvidence(array $data): array
    {
        $beneficiaryId = trim((string) ($data['beneficiary_salesforce_id'] ?? ''));
        $operationId = trim((string) ($data['operation_id'] ?? ''));
        $purchaseId = trim((string) ($data['purchase_opportunity_id'] ?? ''));
        $exitId = trim((string) ($data['exit_opportunity_id'] ?? ''));
        $requestedPlate = $this->normalizePlate($data['vehicle_plate'] ?? '');

        $beneficiary = $this->findSalesforceUserById($beneficiaryId);
        $purchase = $this->findSalesforceOpportunityById($purchaseId);
        $exit = $this->findSalesforceOpportunityById($exitId);
        if ($beneficiary === null || ! $beneficiary->is_active || ! $beneficiary->commission_appraiser) {
            throw ValidationException::withMessages([
                'beneficiary_salesforce_id' => 'El beneficiario no existe, está inactivo o no tiene perfil de tasador acreditado.',
            ]);
        }
        if ($purchase === null || $exit === null) {
            throw ValidationException::withMessages([
                'evidence' => 'No se han encontrado en Salesforce las oportunidades de compra y salida indicadas.',
            ]);
        }
        if (! $this->salesforceIdsMatch((string) $purchase->owner_id, $beneficiaryId)
            || ! $this->salesforceIdsMatch((string) $purchase->salesforce_id, $operationId)
            || ! $this->isPurchaseOperation($purchase)
            || ! $purchase->cv_signed
            || ! $purchase->cv_signed_date
            || $this->isClosedLost($purchase)) {
            throw ValidationException::withMessages([
                'purchase_opportunity_id' => 'La oportunidad de compra no acredita una tasación/cambio firmado del beneficiario.',
            ]);
        }
        if (! $this->isDelivery($exit)
            || ! $exit->cv_signed
            || ! $exit->cv_signed_date
            || $this->isClosedLost($exit)
            || (string) $exit->salesforce_id === (string) $purchase->salesforce_id) {
            throw ValidationException::withMessages([
                'exit_opportunity_id' => 'La oportunidad de salida no acredita una Venta/Cambio firmado válido.',
            ]);
        }

        $purchaseDate = CarbonImmutable::parse($purchase->cv_signed_date)->startOfDay();
        $exitDate = CarbonImmutable::parse($exit->cv_signed_date)->startOfDay();
        if (! $exitDate->greaterThan($purchaseDate) || ! $this->sameVehicle($purchase, $exit)) {
            throw ValidationException::withMessages([
                'evidence' => 'La salida no mantiene una identidad de vehículo y una secuencia temporal coherentes con la compra.',
            ]);
        }

        $incomingPlate = $this->normalizePlate($this->speedVehiclePlate($purchase));
        if ($requestedPlate === '' || ($incomingPlate !== '' && $requestedPlate !== $incomingPlate)) {
            throw ValidationException::withMessages([
                'vehicle_plate' => 'La matrícula indicada no coincide con la identidad entrante acreditada.',
            ]);
        }
        if ($this->speedPhysicalCycleKey($purchase) === '') {
            throw ValidationException::withMessages([
                'evidence' => 'La compra no contiene una identidad entrante suficiente para calcular rapidez.',
            ]);
        }

        $firstEligibleExit = $this->salesForPurchasedVehicles(collect([$purchase]))
            ->filter(function (SalesforceOpportunity $candidate) use ($purchase, $purchaseDate): bool {
                return (string) $candidate->salesforce_id !== (string) $purchase->salesforce_id
                    && $candidate->cv_signed_date !== null
                    && $this->sameVehicle($purchase, $candidate)
                    && CarbonImmutable::parse($candidate->cv_signed_date)->startOfDay()->greaterThan($purchaseDate);
            })
            ->sortBy(fn (SalesforceOpportunity $candidate): string => implode('|', [
                CarbonImmutable::parse($candidate->cv_signed_date)->startOfDay()->toDateString(),
                (string) $candidate->salesforce_id,
            ]))
            ->first();
        if ($firstEligibleExit === null || (string) $firstEligibleExit->salesforce_id !== (string) $exit->salesforce_id) {
            throw ValidationException::withMessages([
                'exit_opportunity_id' => 'La salida indicada no es la primera salida válida del ciclo físico acreditado.',
            ]);
        }

        $days = $purchaseDate->diffInDays($exitDate);
        $band = $days < 30 ? '<30' : ($days <= 60 ? '30-60' : '>60');
        $expectedAmount = $band === '<30' ? 20.0 : ($band === '30-60' ? 10.0 : 0.0);

        return [
            'source' => 'local_salesforce_opportunities',
            'beneficiary' => [
                'salesforce_id' => $beneficiaryId,
                'name' => trim((string) $beneficiary->name),
                'active' => true,
                'commission_appraiser' => true,
            ],
            'purchase' => [
                'salesforce_id' => (string) $purchase->salesforce_id,
                'record_type' => (string) $purchase->record_type_name,
                'signed_date' => $purchaseDate->toDateString(),
                'incoming_vehicle_id' => $this->speedVehicleId($purchase),
                'incoming_vehicle_plate' => $incomingPlate,
            ],
            'exit' => [
                'salesforce_id' => (string) $exit->salesforce_id,
                'record_type' => (string) $exit->record_type_name,
                'signed_date' => $exitDate->toDateString(),
                'vehicle_id' => trim((string) $exit->vehicle_interest_id),
                'vehicle_plate' => $this->normalizePlate($exit->vehicle_plate),
            ],
            'vehicle_id' => $this->speedVehicleId($purchase),
            'vehicle_plate' => $incomingPlate !== '' ? $incomingPlate : $requestedPlate,
            'days_to_sale' => $days,
            'incentive_band' => $band,
            'expected_amount' => $expectedAmount,
            'rule_version' => CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION,
            'verified_at' => CarbonImmutable::now(config('app.timezone'))->toIso8601String(),
        ];
    }

    private function resolveAppraiserSpeedDetails(Collection $purchases): array
    {
        if ($purchases->isEmpty()) {
            return [];
        }

        $sales = $this->salesForPurchasedVehicles($purchases);
        $details = [];
        $usedExitOperations = [];
        $lastMatchedExitByPhysicalCycle = [];
        $seenPhysicalPurchases = [];

        /**
         * The same physical exit must not pay two incentives when duplicated
         * purchase rows are present. The earliest signed purchase receives the
         * first eligible exit, independently of database row order.
         */
        $orderedPurchases = $purchases
            ->filter(fn (SalesforceOpportunity $purchase): bool => $purchase->cv_signed_date !== null)
            ->sortBy(fn (SalesforceOpportunity $purchase): string => implode('|', [
                CarbonImmutable::parse($purchase->cv_signed_date)->startOfDay()->toDateString(),
                (string) $purchase->salesforce_id,
            ]))
            ->filter(function (SalesforceOpportunity $purchase) use (&$seenPhysicalPurchases): bool {
                $physicalCycle = $this->speedPhysicalCycleKey($purchase);
                if ($physicalCycle === '') {
                    return true;
                }

                $key = $physicalCycle.'|'.CarbonImmutable::parse($purchase->cv_signed_date)->startOfDay()->toDateString();
                if (isset($seenPhysicalPurchases[$key])) {
                    return false;
                }

                $seenPhysicalPurchases[$key] = true;

                return true;
            })
            ->values();

        foreach ($orderedPurchases as $purchase) {
            $purchaseDate = $purchase->cv_signed_date ? CarbonImmutable::parse($purchase->cv_signed_date)->startOfDay() : null;

            if ($purchaseDate === null) {
                continue;
            }

            $physicalCycle = $this->speedPhysicalCycleKey($purchase);
            $previousExitDate = $physicalCycle !== ''
                ? ($lastMatchedExitByPhysicalCycle[$physicalCycle] ?? null)
                : null;

            // A second purchase row for the same incoming vehicle cannot start
            // another incentive cycle unless it was acquired after the prior
            // physical exit. This is intentionally independent of opportunity
            // IDs: Salesforce may duplicate an appraisal/change opportunity.
            $canStartNewPhysicalCycle = $previousExitDate === null
                || $purchaseDate->greaterThan($previousExitDate);

            /** @var SalesforceOpportunity|null $sale */
            $sale = $canStartNewPhysicalCycle
                ? $sales
                    ->filter(function (SalesforceOpportunity $candidate) use ($purchase, $purchaseDate): bool {
                        if ($candidate->salesforce_id === $purchase->salesforce_id
                            || ! $candidate->cv_signed_date
                            || ! $this->sameVehicle($purchase, $candidate)) {
                            return false;
                        }

                        return CarbonImmutable::parse($candidate->cv_signed_date)->startOfDay()->greaterThan($purchaseDate);
                    })
                    ->reject(function (SalesforceOpportunity $candidate) use ($usedExitOperations): bool {
                        $key = $this->exitOperationKey($candidate);

                        return $key !== '' && isset($usedExitOperations[$key]);
                    })
                    ->sortBy(fn (SalesforceOpportunity $candidate): string => implode('|', [
                        optional($candidate->cv_signed_date)?->toDateString() ?? '',
                        (string) $candidate->salesforce_id,
                    ]))
                    ->first()
                : null;
            if ($sale !== null) {
                $exitKey = $this->exitOperationKey($sale);
                if ($exitKey !== '') {
                    $usedExitOperations[$exitKey] = true;
                }
                if ($physicalCycle !== '') {
                    $lastMatchedExitByPhysicalCycle[$physicalCycle] = CarbonImmutable::parse($sale->cv_signed_date)->startOfDay();
                }
            }
            $saleDate = $sale?->cv_signed_date ? CarbonImmutable::parse($sale->cv_signed_date)->startOfDay() : null;
            $days = $saleDate ? $purchaseDate->diffInDays($saleDate) : null;
            $band = $days === null ? 'No vendida' : ($days < 30 ? '<30' : ($days <= 60 ? '30-60' : '>60'));
            $amount = $band === '<30' ? 20.0 : ($band === '30-60' ? 10.0 : 0.0);

            $details[] = [
                'owner_id' => (string) $purchase->owner_id,
                'vehicle_id' => $this->speedVehicleId($purchase),
                'vehicle_plate' => $this->speedVehiclePlate($purchase),
                'vehicle_identity_available' => $physicalCycle !== '',
                'vehicle_identity_status' => $physicalCycle !== '' ? 'resolved' : 'missing_incoming_identity',
                'purchase_opportunity_id' => $purchase->salesforce_id,
                'purchase_opportunity_name' => $purchase->name,
                'purchase_operation_type' => $purchase->record_type_name,
                'purchase_date' => $purchaseDate->toDateString(),
                'sale_opportunity_id' => $sale?->salesforce_id,
                'sale_opportunity_name' => $sale?->name,
                'sale_date' => $saleDate?->toDateString(),
                'exit_operation_type' => $sale?->record_type_name,
                'days_to_sale' => $days,
                'incentive_band' => $band,
                'commission_amount' => $amount,
            ];
        }

        return $details;
    }

    private function salesForPurchasedVehicles(Collection $purchases): Collection
    {
        $vehicleIds = $purchases->map(fn (SalesforceOpportunity $row) => $this->speedVehicleId($row))->filter()->unique()->values();
        $plates = $purchases->map(fn (SalesforceOpportunity $row) => $this->speedVehiclePlate($row))->filter()->unique()->values();
        $normalizedPlates = $plates->map(fn ($plate) => $this->normalizePlate($plate))->filter()->unique()->values();

        if ($vehicleIds->isEmpty() && $plates->isEmpty() && $normalizedPlates->isEmpty()) {
            return collect();
        }

        $query = SalesforceOpportunity::query()
            ->select(self::OPPORTUNITY_COLUMNS)
            ->where('cv_signed', true)
            ->whereRaw('LOWER(COALESCE(stage_name, \'\')) <> ?', ['cerrada perdida']);
        $this->applyRecordTypeFilter($query, ['venta', 'cambio']);
        $query->where(function (Builder $builder) use ($vehicleIds, $plates, $normalizedPlates): void {
            $hasCondition = false;

            if ($vehicleIds->isNotEmpty()) {
                $builder->whereIn('vehicle_interest_id', $vehicleIds->all());
                $hasCondition = true;
            }

            if ($plates->isNotEmpty()) {
                $builder->{$hasCondition ? 'orWhereIn' : 'whereIn'}('vehicle_plate', $plates->all());
                $hasCondition = true;
            }

            if ($normalizedPlates->isNotEmpty()) {
                $builder->{$hasCondition ? 'orWhereRaw' : 'whereRaw'}(
                    $this->normalizedVehiclePlateSql().' IN ('.$this->sqlPlaceholders($normalizedPlates->count()).')',
                    $normalizedPlates->all(),
                );
            }
        });

        return $query->get();
    }

    private function sameVehicle(SalesforceOpportunity $purchase, SalesforceOpportunity $sale): bool
    {
        $purchaseVehicleId = $this->speedVehicleId($purchase);
        $saleVehicleId = trim((string) $sale->vehicle_interest_id);
        $purchasePlate = $this->normalizePlate($this->speedVehiclePlate($purchase));
        $salePlate = $this->normalizePlate($sale->vehicle_plate);

        if ($purchaseVehicleId !== '' && $saleVehicleId !== '' && $purchaseVehicleId !== $saleVehicleId) {
            return false;
        }

        if ($purchasePlate !== '' && $salePlate !== '' && $purchasePlate !== $salePlate) {
            return false;
        }

        return ($purchaseVehicleId !== '' && $saleVehicleId !== '' && $purchaseVehicleId === $saleVehicleId)
            || ($purchasePlate !== '' && $salePlate !== '' && $purchasePlate === $salePlate);
    }

    private function purchaseVehicleId(SalesforceOpportunity $purchase): string
    {
        return (string) ($purchase->appraised_vehicle_id ?: $purchase->vehicle_interest_id ?: '');
    }

    private function purchaseVehiclePlate(SalesforceOpportunity $purchase): string
    {
        return (string) ($purchase->appraised_vehicle_plate ?: $purchase->vehicle_plate ?: '');
    }

    /**
     * A Cambio has two vehicle identities: appraised_* is the vehicle entering
     * the trade, while vehicle_interest_id/vehicle_plate identify the vehicle
     * that exits. Speed incentives are earned by the incoming vehicle, so a
     * missing appraised identity must remain missing rather than falling back
     * to the outgoing vehicle.
     */
    private function speedVehicleId(SalesforceOpportunity $purchase): string
    {
        return $this->isChange($purchase)
            ? (string) ($purchase->appraised_vehicle_id ?: '')
            : $this->purchaseVehicleId($purchase);
    }

    private function speedVehiclePlate(SalesforceOpportunity $purchase): string
    {
        return $this->isChange($purchase)
            ? (string) ($purchase->appraised_vehicle_plate ?: '')
            : $this->purchaseVehiclePlate($purchase);
    }

    private function speedPhysicalCycleKey(SalesforceOpportunity $purchase): string
    {
        $vehicleId = trim($this->speedVehicleId($purchase));
        if ($vehicleId !== '') {
            return 'id:'.$vehicleId;
        }

        $plate = $this->normalizePlate($this->speedVehiclePlate($purchase));

        return $plate === '' ? '' : 'plate:'.$plate;
    }

    private function exitOperationKey(SalesforceOpportunity $operation): string
    {
        return trim((string) ($operation->salesforce_id ?: ''));
    }

    private function findSalesforceOpportunityById(string $salesforceId): ?SalesforceOpportunity
    {
        if ($salesforceId === '') {
            return null;
        }

        $query = SalesforceOpportunity::query();
        if (strlen($salesforceId) === 18) {
            $query->whereRaw('LOWER(salesforce_id) = ?', [strtolower($salesforceId)]);
        } elseif (strlen($salesforceId) === 15 && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $query->whereRaw('BINARY salesforce_id = ?', [$salesforceId]);
        } else {
            $query->where('salesforce_id', $salesforceId);
        }

        return $query->first();
    }

    private function salesforceIdsMatch(string $left, string $right): bool
    {
        $left = trim($left);
        $right = trim($right);
        if ($left === '' || $right === '') {
            return false;
        }

        return strlen($left) === 18 || strlen($right) === 18
            ? strtolower($left) === strtolower($right)
            : $left === $right;
    }

    private function findSalesforceUserById(string $salesforceId): ?SalesforceUser
    {
        if ($salesforceId === '') {
            return null;
        }

        $query = SalesforceUser::query();
        if (strlen($salesforceId) === 18) {
            $query->whereRaw('LOWER(salesforce_id) = ?', [strtolower($salesforceId)]);
        } elseif (strlen($salesforceId) === 15 && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $query->whereRaw('BINARY salesforce_id = ?', [$salesforceId]);
        } else {
            $query->where('salesforce_id', $salesforceId);
        }

        return $query->first();
    }

    private function isClosedLost(SalesforceOpportunity $operation): bool
    {
        return Str::of((string) $operation->stage_name)->lower()->ascii()->trim()->toString() === 'cerrada perdida';
    }

    private function buildDelegationRows(CarbonImmutable $periodStart, CarbonImmutable $periodEnd, array $formulaSettings): array
    {
        $deliverySourceRows = $this->monthlyDelegationDeliveryOpportunities(
            $periodStart,
            $periodEnd
        )
            ->get()
            ->filter(fn (SalesforceOpportunity $row) => $this->countsAsDelegationDelivery($row));
        $deliveryPartition = $this->partitionEconomicOpportunityRows(
            $deliverySourceRows,
            $periodStart,
            'delegations',
            'delegation_deliveries',
        );
        $deliveries = $deliveryPartition['included']
            ->filter(fn (SalesforceOpportunity $row) => $this->formulaConfig->shouldIncludeDelegationLabel(
                $this->deliveryDelegation($row)
            ));

        $deliveriesByDelegation = $deliveries->groupBy(
            fn (SalesforceOpportunity $row) => $this->delegationLabel($this->deliveryDelegation($row))
        );
        $rentabilitySourceRows = $this->monthlyDelegationRentabilityOpportunities(
            $periodStart,
            $periodEnd
        )
            ->get();
        $rentabilityPartition = $this->partitionEconomicOpportunityRows(
            $rentabilitySourceRows,
            $periodStart,
            'delegations',
            'delegation_rentability',
        );
        $rentabilityOperationsByDelegation = $rentabilityPartition['included']
            ->filter(fn (SalesforceOpportunity $row) => $this->formulaConfig->shouldIncludeDelegationLabel(
                $this->deliveryDelegation($row)
            ))
            ->groupBy(fn (SalesforceOpportunity $row) => $this->delegationLabel($this->deliveryDelegation($row)));
        // Financial ratios are reconciled against Salesforce "Analisis por zonas",
        // which attributes the operation to the reporting owner delegation.
        $financialOperationsByDelegation = $deliveries->groupBy(
            fn (SalesforceOpportunity $row) => $this->delegationLabel($this->financialDelegation($row))
        );
        $configuredGoals = collect($formulaSettings['delegations']['goals'] ?? []);
        $delegationLabels = collect($deliveriesByDelegation->keys())
            ->merge($rentabilityOperationsByDelegation->keys())
            ->merge($configuredGoals->map(fn (array $goal, string $key) => (string) ($goal['label'] ?? $key)))
            ->filter(fn (string $label) => $this->formulaConfig->shouldIncludeDelegationLabel($label))
            ->filter(fn (string $label) => trim($label) !== '')
            ->unique()
            ->sortBy(fn (string $label) => Str::of($label)->ascii()->lower()->toString())
            ->values();
        $reviewsByDelegation = $this->delegationReviews->forMonthAndDelegations($periodStart, $delegationLabels);

        $managersByDelegation = $this->delegationManagers->resolve($periodStart, $delegationLabels->all());

        return $delegationLabels->map(function (string $delegationLabel) use ($deliveriesByDelegation, $rentabilityOperationsByDelegation, $financialOperationsByDelegation, $configuredGoals, $formulaSettings, $reviewsByDelegation, $managersByDelegation): array {
            /** @var Collection<int, SalesforceOpportunity> $delegationOperations */
            $delegationOperations = $deliveriesByDelegation->get($delegationLabel, collect())->values();
            /** @var Collection<int, SalesforceOpportunity> $delegationRentabilityOperations */
            $delegationRentabilityOperations = $rentabilityOperationsByDelegation->get($delegationLabel, collect())->values();
            /** @var Collection<int, SalesforceOpportunity> $delegationFinancialOperations */
            $delegationFinancialOperations = $financialOperationsByDelegation->get($delegationLabel, collect())->values();
            $deliveriesCount = $delegationOperations->count();
            $goal = $this->delegationGoal($configuredGoals, $delegationLabel);
            $targetDeliveries = (int) ($goal['target_deliveries'] ?? 0);
            $objectivePercentage = $targetDeliveries > 0
                ? round(($deliveriesCount / $targetDeliveries) * 100, 2)
                : null;
            $objectiveCommissionPercent = $this->delegationObjectiveCommissionPercent($objectivePercentage, $formulaSettings);
            $rentabilityTotal = round((float) $delegationRentabilityOperations->sum(
                fn (SalesforceOpportunity $row) => $this->operationRentability($row)
            ), 2);
            $averageRentability = $delegationRentabilityOperations->isNotEmpty()
                ? round($rentabilityTotal / $delegationRentabilityOperations->count(), 2)
                : 0.0;
            $objectiveReached = $objectiveCommissionPercent > 0;
            $primaFinalBeforeReviews = $objectiveReached
                ? round($rentabilityTotal * $objectiveCommissionPercent, 2)
                : 0.0;
            $reviewsPayload = $reviewsByDelegation[$delegationLabel] ?? ['reviews_count' => 0, 'average_rating' => null];
            $reviewsCount = max(0, (int) ($reviewsPayload['reviews_count'] ?? 0));
            $reviewsAverageRating = is_numeric($reviewsPayload['average_rating'] ?? null)
                ? round((float) $reviewsPayload['average_rating'], 2)
                : null;
            $reviewsCoveragePercentage = $deliveriesCount > 0
                ? round(($reviewsCount / $deliveriesCount) * 100, 2)
                : 0.0;
            $reviewsCommissionAmount = $this->delegationReviewsCommissionAmount(
                $objectiveReached,
                $deliveriesCount,
                $reviewsCount,
                $reviewsAverageRating
            );
            $primaFinal = round($primaFinalBeforeReviews + $reviewsCommissionAmount, 2);
            $financingBenefitTotal = round((float) $delegationFinancialOperations->sum(
                fn (SalesforceOpportunity $row) => (float) ($row->beneficio_financiacion_comercial ?? 0)
            ), 2);
            $financedAmount = round((float) $delegationFinancialOperations->sum(
                fn (SalesforceOpportunity $row) => (float) ($row->importe_financiado ?? 0)
            ), 2);
            $totalVehicleAmount = round((float) $delegationFinancialOperations->sum(function (SalesforceOpportunity $row): float {
                $amount = (float) ($row->opo_for_importe_total ?? 0);

                if ($amount <= 0) {
                    $amount = (float) ($row->amount ?? 0);
                }

                return max(0, $amount);
            }), 2);
            $profitabilityRatio = $financedAmount > 0
                ? round(($financingBenefitTotal / $financedAmount) * 100, 2)
                : 0.0;
            $financedAmountRatio = $totalVehicleAmount > 0
                ? round(($financedAmount / $totalVehicleAmount) * 100, 2)
                : 0.0;
            $financedAmountBonusPercent = $financedAmountRatio > (float) ($formulaSettings['delegation_bonus']['financed_amount_ratio_threshold'] ?? 40.0)
                ? (float) ($formulaSettings['delegation_bonus']['financed_amount_bonus_percent'] ?? 0.10)
                : 0.0;
            $financedAmountBonusAmount = round($primaFinal * $financedAmountBonusPercent, 2);
            $baseAfterFinancedAmountBonus = $primaFinal + $financedAmountBonusAmount;
            $profitabilityBonusPercent = $profitabilityRatio > (float) ($formulaSettings['delegation_bonus']['profitability_ratio_threshold'] ?? 14.0)
                ? (float) ($formulaSettings['delegation_bonus']['profitability_bonus_percent'] ?? 0.10)
                : 0.0;
            $profitabilityBonusAmount = round($baseAfterFinancedAmountBonus * $profitabilityBonusPercent, 2);
            $totalCommission = round($baseAfterFinancedAmountBonus + $profitabilityBonusAmount, 2);

            return [
                'delegation_name' => $delegationLabel,
                'target_deliveries' => $targetDeliveries,
                'deliveries_count' => $deliveriesCount,
                'objective_percentage' => $objectivePercentage,
                'objective_reached' => $objectiveReached,
                'objective_commission_percent' => round($objectiveCommissionPercent * 100, 2),
                'rentability_total' => $rentabilityTotal,
                'average_rentability' => $averageRentability,
                'prima_final_before_reviews' => $primaFinalBeforeReviews,
                'prima_final' => $primaFinal,
                'reviews_count' => $reviewsCount,
                'reviews_average_rating' => $reviewsAverageRating,
                'reviews_coverage_percentage' => $reviewsCoveragePercentage,
                'reviews_commission_amount' => $reviewsCommissionAmount,
                'reviews_technical_status' => $reviewsPayload['technical_status'] ?? 'not_available',
                'reviews_fetched_at' => $reviewsPayload['fetched_at'] ?? null,
                'financing_profitability_percentage' => $profitabilityRatio,
                'profitability_bonus_percent' => round($profitabilityBonusPercent * 100, 2),
                'profitability_bonus_amount' => $profitabilityBonusAmount,
                'financed_amount_percentage' => $financedAmountRatio,
                'financed_amount_bonus_percent' => round($financedAmountBonusPercent * 100, 2),
                'financed_amount_bonus_amount' => $financedAmountBonusAmount,
                'total_commission' => $totalCommission,
            ] + ($managersByDelegation[$this->storeManagerDelegationKey($delegationLabel)] ?? [
                'store_manager_salesforce_user_id' => null,
                'store_manager_name' => null,
                'store_manager_history_status' => 'unverified',
                'store_manager_distinct_count' => null,
                'store_manager_alert' => null,
                'store_manager_evidence_count' => 0,
            ]);
        })->sortByDesc('total_commission')->values()->all();
    }

    private function resolvePurchaseCommissionDetails(Collection $monthlyDeliveries, array $formulaSettings): array
    {
        if ($monthlyDeliveries->isEmpty()) {
            return [];
        }

        $cacheKey = $this->purchaseDetailsCacheKey($monthlyDeliveries, $formulaSettings);

        if (array_key_exists($cacheKey, $this->purchaseCommissionDetailsCache)) {
            return $this->purchaseCommissionDetailsCache[$cacheKey];
        }

        $plates = $monthlyDeliveries->pluck('vehicle_plate')->filter()->unique()->values();
        $vehicleInterestIds = $monthlyDeliveries->pluck('vehicle_interest_id')->filter()->unique()->values();
        $normalizedPlates = $monthlyDeliveries
            ->pluck('vehicle_plate')
            ->map(fn ($plate) => $this->normalizePlate($plate))
            ->filter()
            ->unique()
            ->values();

        $purchaseCandidates = ($plates->isNotEmpty() || $vehicleInterestIds->isNotEmpty() || $normalizedPlates->isNotEmpty())
            ? $this->purchaseCandidates($plates, $vehicleInterestIds, $normalizedPlates)
            : collect();
        $purchaseCandidatesByPlate = $purchaseCandidates
            ->filter(fn (SalesforceOpportunity $row) => filled($row->vehicle_plate))
            ->groupBy(fn (SalesforceOpportunity $row) => $this->normalizePlate($row->vehicle_plate));
        $purchaseCandidatesByVehicle = $purchaseCandidates
            ->filter(fn (SalesforceOpportunity $row) => filled($row->vehicle_interest_id))
            ->groupBy(fn (SalesforceOpportunity $row) => (string) $row->vehicle_interest_id);

        $details = [];

        foreach ($monthlyDeliveries as $sale) {
            $saleDate = $sale->cv_signed_date ? CarbonImmutable::parse($sale->cv_signed_date) : null;
            $plate = (string) $sale->vehicle_plate;
            $normalizedPlate = $this->normalizePlate($sale->vehicle_plate);
            $vehicleInterestId = (string) $sale->vehicle_interest_id;

            if ($saleDate === null) {
                continue;
            }

            $candidatePool = collect()
                ->merge($vehicleInterestId !== '' ? $purchaseCandidatesByVehicle->get($vehicleInterestId, collect()) : collect())
                ->merge($normalizedPlate !== '' ? $purchaseCandidatesByPlate->get($normalizedPlate, collect()) : collect())
                ->unique(fn (SalesforceOpportunity $candidate) => (string) $candidate->salesforce_id)
                ->values();

            /** @var SalesforceOpportunity|null $purchase */
            $purchase = $candidatePool
                ->filter(function (SalesforceOpportunity $candidate) use ($sale, $saleDate): bool {
                    if ((string) $candidate->salesforce_id === (string) $sale->salesforce_id) {
                        return false;
                    }

                    if (! $candidate->cv_signed_date) {
                        return false;
                    }

                    return CarbonImmutable::parse($candidate->cv_signed_date)->lessThanOrEqualTo($saleDate);
                })
                ->sortByDesc(fn (SalesforceOpportunity $candidate) => optional($candidate->cv_signed_date)?->toDateString() ?? '')
                ->first();

            if (! $purchase) {
                $purchase = null;
            }

            if (
                $saleDate->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
                && filled($purchase?->purchase_appraisal_id)
            ) {
                $appraisalId = (string) $purchase->purchase_appraisal_id;
                if (isset($usedPurchaseAppraisals[$appraisalId])) {
                    continue;
                }

                $usedPurchaseAppraisals[$appraisalId] = true;
            }

            $purchaseOwnerId = (string) ($sale->vehicle_buyer_id ?: $purchase?->vehicle_buyer_id ?: $purchase?->owner_id ?: '');
            $purchaseOwnerName = (string) ($sale->vehicle_buyer_name ?: $purchase?->vehicle_buyer_name ?: $purchase?->owner_name ?: $purchaseOwnerId);
            $purchaseSource = (string) ($sale->vehicle_purchase_source ?: $purchase?->vehicle_purchase_source ?: '');
            $purchaseDate = $this->resolvedPurchaseDate($sale, $purchase);

            if ($purchaseOwnerId === '' && $purchaseOwnerName === '') {
                continue;
            }

            if (! $this->purchaseSourceAllowed($purchaseSource)) {
                continue;
            }

            if (! $this->purchaseDateAllowed($purchaseDate)) {
                continue;
            }

            $rentability = $this->purchaseCommissionRentability($sale, $purchase);
            $commissionAmount = round($rentability > 0 ? $rentability * (float) $formulaSettings['purchases']['commission_percent'] : 0, 2);

            $details[] = [
                'purchase_owner_id' => $purchaseOwnerId,
                'purchase_owner_name' => $purchaseOwnerName,
                'vehicle_plate' => $plate !== '' ? $plate : (string) ($purchase?->vehicle_plate ?? ''),
                'purchase_opportunity_id' => $purchase?->salesforce_id,
                'purchase_opportunity_name' => $purchase?->name ?: 'Sin oportunidad historica local',
                'purchase_record_type_name' => $purchase?->record_type_name ?: 'Product2',
                'purchase_date' => optional($purchaseDate)->toDateString(),
                'purchase_source' => $purchaseSource !== '' ? $purchaseSource : null,
                'sale_opportunity_id' => $sale->salesforce_id,
                'sale_opportunity_name' => $sale->name,
                'sale_date' => optional($sale->cv_signed_date)->toDateString(),
                'rentability_amount' => round($rentability, 2),
                'commission_amount' => $commissionAmount,
                'source' => $purchase ? 'historical_opportunity' : 'product2_sale_vehicle',
            ];
        }

        return $this->purchaseCommissionDetailsCache[$cacheKey] = $details;
    }

    /**
     * Remove only explicitly authorised Opportunity IDs from an economic
     * universe while retaining a safe, read-only audit trail of the source
     * row and the configuration that caused the exclusion.
     *
     * @param  Collection<int, SalesforceOpportunity>  $rows
     * @return array{included: Collection<int, SalesforceOpportunity>, excluded: Collection<int, SalesforceOpportunity>, evidence: array<int, array<string, mixed>>}
     */
    private function partitionEconomicOpportunityRows(
        Collection $rows,
        CarbonImmutable $month,
        string $scope,
        string $universe,
    ): array {
        $configured = $this->formulaConfig->commercialOpportunityExclusionsForMonth($month, $scope);
        if ($configured === []) {
            return [
                'included' => $rows->values(),
                'excluded' => collect(),
                'evidence' => [],
            ];
        }

        $excluded = $rows
            ->filter(fn (SalesforceOpportunity $row): bool => isset($configured[(string) $row->salesforce_id]))
            ->values();
        $included = $rows
            ->reject(fn (SalesforceOpportunity $row): bool => isset($configured[(string) $row->salesforce_id]))
            ->values();
        $evidence = $this->registerEconomicOpportunityExclusionMetric(
            $month,
            $scope,
            $universe,
            $configured,
            $rows,
            $rows->count(),
            $included->count(),
        );

        return [
            'included' => $included,
            'excluded' => $excluded,
            'evidence' => $evidence,
        ];
    }

    /** @return array<string, mixed> */
    private function economicOpportunityExclusionDiagnostics(CarbonImmutable $month): array
    {
        $configured = collect(['commercials', 'delegations', 'area_manager'])
            ->mapWithKeys(fn (string $scope): array => [
                $scope => array_values($this->formulaConfig->commercialOpportunityExclusionsForMonth($month, $scope)),
            ])
            ->all();

        return [
            'month' => $month->format('Y-m'),
            'configured' => $configured,
            'configured_count' => collect($configured)->flatten(1)->count(),
            'configured_unique_opportunity_count' => collect($configured)
                ->flatten(1)
                ->pluck('salesforce_id')
                ->filter()
                ->unique()
                ->count(),
            'applied' => array_values($this->economicOpportunityExclusionEvidence),
            'applied_count' => collect($this->economicOpportunityExclusionEvidence)
                ->pluck('salesforce_id')
                ->filter()
                ->unique()
                ->count(),
            'economic_affectation_count' => (int) collect($this->economicOpportunityExclusionMetrics)->sum('economic_affectation_count'),
            'not_present' => collect($this->economicOpportunityExclusionMetrics)
                ->flatMap(fn (array $metric): array => $metric['not_present'] ?? [])
                ->values()
                ->all(),
            'not_present_count' => (int) collect($this->economicOpportunityExclusionMetrics)
                ->flatMap(fn (array $metric): array => $metric['not_present'] ?? [])
                ->pluck('salesforce_id')
                ->filter()
                ->unique()
                ->count(),
            'not_present_universe_count' => (int) collect($this->economicOpportunityExclusionMetrics)
                ->sum('configured_not_present_count'),
            'universes' => array_values($this->economicOpportunityExclusionMetrics),
            'read_only' => true,
        ];
    }

    /**
     * Record the configured IDs found in one economic universe. The source
     * collection is intentionally limited to the configured IDs for callers
     * that audit a query, so this never requires loading the full universe.
     *
     * @param  array<string, array<string, mixed>>  $configured
     * @param  Collection<int, SalesforceOpportunity>  $presentRows
     * @return array<int, array<string, mixed>>
     */
    private function registerEconomicOpportunityExclusionMetric(
        CarbonImmutable $month,
        string $scope,
        string $universe,
        array $configured,
        Collection $presentRows,
        int $sourceCountBeforeExclusion,
        int $sourceCountAfterExclusion,
        ?int $sourceUniqueCountBeforeExclusion = null,
        ?int $sourceUniqueCountAfterExclusion = null,
    ): array {
        $excludedRows = $presentRows
            ->filter(fn (SalesforceOpportunity $row): bool => isset($configured[(string) $row->salesforce_id]))
            ->values();
        $presentIds = $excludedRows
            ->pluck('salesforce_id')
            ->filter(fn (mixed $id): bool => trim((string) $id) !== '')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values();
        $evidence = $excludedRows
            ->map(function (SalesforceOpportunity $row) use ($configured, $scope, $universe): array {
                $salesforceId = (string) $row->salesforce_id;

                return [
                    ...$configured[$salesforceId],
                    'salesforce_id' => $salesforceId,
                    'source_name' => (string) ($row->name ?: ''),
                    'scope' => $scope,
                    'universe' => $universe,
                    'classification' => 'authorized_economic_exclusion',
                ];
            })
            ->all();

        foreach ($evidence as $item) {
            $key = implode('|', [
                (string) ($item['scope'] ?? ''),
                (string) ($item['universe'] ?? ''),
                (string) ($item['salesforce_id'] ?? ''),
            ]);
            $this->economicOpportunityExclusionEvidence[$key] = $item;
        }

        $notPresent = collect($configured)
            ->reject(fn (array $entry): bool => $presentIds->contains((string) ($entry['salesforce_id'] ?? '')))
            ->map(fn (array $entry): array => [
                ...$entry,
                'scope' => $scope,
                'universe' => $universe,
                'classification' => 'configured_not_present_in_universe',
            ])
            ->values()
            ->all();
        $sourceUniqueCount = $sourceUniqueCountBeforeExclusion ?? $presentRows
            ->pluck('salesforce_id')
            ->filter(fn (mixed $id): bool => trim((string) $id) !== '')
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->count();

        $this->economicOpportunityExclusionMetrics[$scope.'|'.$universe] = [
            'month' => $month->format('Y-m'),
            'scope' => $scope,
            'universe' => $universe,
            'source_count_before_exclusion' => $sourceCountBeforeExclusion,
            'source_count_after_exclusion' => $sourceCountAfterExclusion,
            'source_unique_count_before_exclusion' => $sourceUniqueCount,
            'source_unique_count_after_exclusion' => $sourceUniqueCountAfterExclusion
                ?? max(0, $sourceUniqueCount - $presentIds->count()),
            'configured_count' => count($configured),
            'configured_present_count' => $presentIds->count(),
            'configured_not_present_count' => count($notPresent),
            'unique_excluded_count' => $presentIds->count(),
            'economic_affectation_count' => $excludedRows->count(),
            'not_present' => $notPresent,
        ];

        return $evidence;
    }

    private function auditCommercialOpportunityExclusions(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): void {
        $configured = $this->formulaConfig->commercialOpportunityExclusionsForMonth($periodStart, 'commercials');
        if ($configured === []) {
            return;
        }

        $sourceQuery = $this->monthlyCommercialOperationsSource($periodStart, $periodEnd);
        $filteredQuery = clone $sourceQuery;
        $this->applyExactOpportunityExclusion($filteredQuery, array_keys($configured));
        $candidateQuery = clone $sourceQuery;
        $usesCaseSensitiveSalesforceIdComparison = $this->usesCaseSensitiveSalesforceIdComparison($sourceQuery);
        $candidateQuery->where(function (Builder $builder) use ($configured, $usesCaseSensitiveSalesforceIdComparison): void {
            $ids = array_keys($configured);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            if ($usesCaseSensitiveSalesforceIdComparison) {
                $builder->whereRaw("BINARY salesforce_id IN ({$placeholders})", $ids);

                return;
            }

            $builder->whereIn('salesforce_id', $ids);
        });
        $candidateRows = $candidateQuery->get();
        $this->registerEconomicOpportunityExclusionMetric(
            $periodStart,
            'commercials',
            'commercial_operations',
            $configured,
            $candidateRows,
            (clone $sourceQuery)->count(),
            (clone $filteredQuery)->count(),
            (clone $sourceQuery)->distinct()->count('salesforce_id'),
            (clone $filteredQuery)->distinct()->count('salesforce_id'),
        );
    }

    private function monthlyOpportunities(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        bool $requireActiveOwner = true,
        bool $applySaleManagementFilter = true
    ): Builder {
        $query = SalesforceOpportunity::query()
            ->select(self::OPPORTUNITY_COLUMNS)
            ->where('cv_signed', true)
            ->whereDate('cv_signed_date', '>=', $periodStart->toDateString())
            ->whereDate('cv_signed_date', '<', $periodEnd->toDateString())
            ->whereRaw('LOWER(COALESCE(stage_name, \'\')) <> ?', ['cerrada perdida']);

        if ($requireActiveOwner) {
            $query->where('owner_is_active', true);
        }

        $this->applyRecordTypeFilter($query, ['venta', 'cambio', 'tasacion']);

        if ($applySaleManagementFilter) {
            $this->applySaleManagementFilter($query);
        }

        return $query;
    }

    private function monthlyCommercialOperations(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): Builder {
        $query = $this->monthlyCommercialOperationsSource($periodStart, $periodEnd);
        $this->applyExactOpportunityExclusion(
            $query,
            $this->formulaConfig->commercialOpportunityExclusionIdsForMonth($periodStart, 'commercials'),
        );

        return $query;
    }

    private function monthlyCommercialOperationsSource(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
    ): Builder {
        $authorizedEconomicAccountIds = $this->formulaConfig->commercialEconomicIdentityAccountIdsForMonth($periodStart);

        $query = $this->monthlyOpportunities($periodStart, $periodEnd, false)
            ->where(function (Builder $query) use ($authorizedEconomicAccountIds): void {
                $query->where('owner_is_active', true);

                if ($authorizedEconomicAccountIds !== []) {
                    $query->orWhereIn('owner_id', $authorizedEconomicAccountIds);
                }
            });

        return $query;
    }

    /** @param array<int, string> $excludedOpportunityIds */
    private function applyExactOpportunityExclusion(Builder $query, array $excludedOpportunityIds): void
    {
        $excludedOpportunityIds = array_values(array_filter(
            array_map(static fn (mixed $id): string => trim((string) $id), $excludedOpportunityIds),
            static fn (string $id): bool => $id !== '',
        ));

        if ($excludedOpportunityIds === []) {
            return;
        }

        $usesCaseSensitiveSalesforceIdComparison = $this->usesCaseSensitiveSalesforceIdComparison($query);
        $query->where(function (Builder $builder) use ($excludedOpportunityIds, $usesCaseSensitiveSalesforceIdComparison): void {
            $builder->whereNull('salesforce_id');

            $placeholders = implode(',', array_fill(0, count($excludedOpportunityIds), '?'));
            $bindings = $excludedOpportunityIds;
            if ($usesCaseSensitiveSalesforceIdComparison) {
                $builder->orWhereRaw("BINARY salesforce_id NOT IN ({$placeholders})", $bindings);

                return;
            }

            $builder->orWhereNotIn('salesforce_id', $excludedOpportunityIds);
        });
    }

    private function usesCaseSensitiveSalesforceIdComparison(Builder $query): bool
    {
        return in_array(
            $query->getModel()->getConnection()->getDriverName(),
            ['mysql', 'mariadb'],
            true,
        );
    }

    private function monthlyDelegationDeliveryOpportunities(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd
    ): Builder {
        return $this->deliveryOpportunities->forPeriod($periodStart, $periodEnd, self::OPPORTUNITY_COLUMNS);
    }

    private function monthlyStoreManagerPurchaseOpportunities(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd
    ): Builder {
        $query = SalesforceOpportunity::query()
            ->select(self::OPPORTUNITY_COLUMNS)
            ->where('cv_signed', true)
            ->whereDate('cv_signed_date', '>=', $periodStart->toDateString())
            ->whereDate('cv_signed_date', '<', $periodEnd->toDateString())
            ->whereRaw("LOWER(COALESCE(stage_name, '')) <> ?", ['cerrada perdida']);

        $this->applyRecordTypeFilter($query, ['tasacion', 'cambio']);

        return $query;
    }

    /**
     * Mirrors the Salesforce product report used for "Rentabilidad Total".
     * It intentionally has a different scope than delivery KPIs.
     */
    private function monthlyDelegationRentabilityOpportunities(
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd
    ): Builder {
        return SalesforceOpportunity::query()
            ->select(self::OPPORTUNITY_COLUMNS)
            ->whereDate('cv_signed_date', '>=', $periodStart->toDateString())
            ->whereDate('cv_signed_date', '<', $periodEnd->toDateString())
            ->whereNotIn(DB::raw("LOWER(COALESCE(stage_name, ''))"), [
                'cerrada ganada',
                'cerrada perdida',
            ]);
    }

    private function monthlyReviews(CarbonImmutable $periodStart, CarbonImmutable $periodEnd): Builder
    {
        return SalesforceReview::query()
            ->select(self::REVIEW_COLUMNS)
            ->where('created_date', '>=', $periodStart->utc()->toDateTimeString())
            ->where('created_date', '<', $periodEnd->utc()->toDateTimeString());
    }

    private function blockingIssues(?CarbonImmutable $selectedMonth = null): array
    {
        $issues = [];

        if (! Schema::hasTable('salesforce_opportunities')) {
            $issues[] = 'La tabla local salesforce_opportunities no existe todavia.';
        } else {
            foreach ([
                'cv_signed',
                'owner_is_active',
                'cv_signed_date',
                'stage_name',
                'record_type_name',
                'owner_id',
                'owner_name',
                'owner_delegation',
                'delivery_store',
                'shared_delivery_id',
                'shared_delivery_name',
                'vehicle_interest_id',
                'vehicle_sale_price',
                'vehicle_purchase_price',
                'vehicle_purchase_source',
                'vehicle_purchase_date',
                'vehicle_buyer_id',
                'vehicle_buyer_name',
                'vehicle_days_in_stock',
                'vehicle_plate',
                'vehicle_entry_date',
                'garantia_total',
                'beneficio_financiacion_comercial',
                'importe_financiado',
                'gestion_de_venta',
                'opo_div_descuento',
                'financial_commission',
            ] as $column) {
                if (! Schema::hasColumn('salesforce_opportunities', $column)) {
                    $issues[] = "Falta la columna local salesforce_opportunities.{$column}. Ejecuta las migraciones pendientes.";
                }
            }
        }

        if (! Schema::hasTable('salesforce_reviews')) {
            $issues[] = 'La tabla local salesforce_reviews no existe todavia. Ejecuta las migraciones pendientes.';
        }

        if (! Schema::hasTable('salesforce_users')) {
            $issues[] = 'La tabla local salesforce_users no existe todavia. Ejecuta las migraciones pendientes.';
        } else {
            $userColumns = ['salesforce_id', 'name', 'is_active'];

            if ($selectedMonth !== null && $this->usesMonthlyPurchaseCommission($selectedMonth)) {
                $userColumns[] = 'commission_appraiser';
            }

            if ($selectedMonth !== null
                && $selectedMonth->greaterThanOrEqualTo(CarbonImmutable::parse(self::SALESFORCE_EMPLOYMENT_DATE_EFFECTIVE_FROM))) {
                $userColumns = [
                    ...$userColumns,
                    'employment_date',
                    'employment_date_field',
                    'employment_date_source',
                    'employment_date_evidence_status',
                ];
            }

            foreach ($userColumns as $column) {
                if (! Schema::hasColumn('salesforce_users', $column)) {
                    $issues[] = "Falta la columna local salesforce_users.{$column}. Ejecuta las migraciones pendientes.";
                }
            }
        }

        $saleManagementField = $this->saleManagementField();

        if ($saleManagementField !== '' && Schema::hasTable('salesforce_opportunities') && ! Schema::hasColumn('salesforce_opportunities', $saleManagementField)) {
            $issues[] = 'El filtro configurado para Gestion de venta no existe aun en la tabla local salesforce_opportunities.';
        }

        return $issues;
    }

    private function warnings(array $diagnostics): array
    {
        $warnings = [];

        if ($this->saleManagementField() === '') {
            $warnings[] = 'No se esta aplicando todavia el filtro de Gestion de venta porque falta confirmar su API name exacto.';
        }

        if (
            ! ($diagnostics['monthly_operation_purchase_logic'] ?? false)
            &&
            ($diagnostics['sales_count'] ?? 0) > 0
            && ($diagnostics['sales_with_product_buyer_count'] ?? 0) === 0
            && ($diagnostics['historical_purchase_candidates_count'] ?? 0) === 0
        ) {
            $warnings[] = 'No hay comprador de Product2 ni compras historicas locales para los vehiculos vendidos del mes. Si esperas compras liquidadas, revisa el sync de opportunities y los datos del vehiculo en Salesforce.';
        }

        return $warnings;
    }

    private function diagnostics(CarbonImmutable $selectedMonth, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, array $issues, array $formulaSettings): array
    {
        $base = [
            'selected_month' => $selectedMonth->format('Y-m'),
            'selected_month_label' => $selectedMonth->translatedFormat('F Y'),
            'period_start' => $periodStart->toDateString(),
            'period_end_exclusive' => $periodEnd->toDateString(),
            'opportunities_total' => 0,
            'sales_count' => 0,
            'purchases_count' => 0,
            'operations_count' => 0,
            'shared_sales_count' => 0,
            'stock_150_count' => 0,
            'reviews_count' => 0,
            'commercials_count' => 0,
            'synced_users_count' => 0,
            'sale_management_filter_applied' => $this->hasSaleManagementFilter(),
            'sold_vehicle_links_count' => 0,
            'sales_with_product_buyer_count' => 0,
            'historical_purchase_candidates_count' => 0,
            'matched_purchase_commissions_count' => 0,
            'monthly_operation_purchase_logic' => $this->usesMonthlyPurchaseCommission($periodStart),
            'appraiser_speed_rule_version' => CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION,
        ];

        if ($issues !== []) {
            return $base;
        }

        // Commercial operations retain the original active-owner universe.
        // Only explicitly configured economic-equivalence accounts can enter
        // through an inactive source account for their authorised period.
        $baseQuery = $this->monthlyCommercialOperations($periodStart, $periodEnd);
        $this->auditCommercialOpportunityExclusions($periodStart, $periodEnd);

        if ($this->usesMonthlyPurchaseCommission($periodStart)) {
            $monthlyOperations = (clone $baseQuery)->get();
            $salesforceUsersById = $this->salesforceUsersById();
            $eligibleCommercialIds = $monthlyOperations
                ->filter(fn (SalesforceOpportunity $row) => filled($row->owner_id))
                ->map(fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->owner_id, $periodStart))
                ->unique();
            $eligibleCommercialIds = $eligibleCommercialIds
                ->filter(fn (string $userId): bool => $this->isEligibleCommercialUser(
                    $userId,
                    $salesforceUsersById->get($userId)?->name,
                    $salesforceUsersById->get($userId),
                    $periodStart,
                ));

            return [
                ...$base,
                'opportunities_total' => $monthlyOperations->count(),
                'sales_count' => $monthlyOperations->filter(fn (SalesforceOpportunity $row) => $this->isDelivery($row))->count(),
                'purchases_count' => $monthlyOperations->filter(fn (SalesforceOpportunity $row) => $this->isPurchaseOperation($row))->count(),
                'operations_count' => $monthlyOperations->count(),
                'shared_sales_count' => $monthlyOperations
                    ->filter(fn (SalesforceOpportunity $row) => $this->isSharedDeliveryForCoowner($row))
                    ->count(),
                'stock_150_count' => $monthlyOperations
                    ->filter(fn (SalesforceOpportunity $row) => $this->isStock150Delivery($row, $formulaSettings))
                    ->count(),
                'reviews_count' => $this->monthlyReviews($periodStart, $periodEnd)->count(),
                'commercials_count' => $eligibleCommercialIds->count(),
                'synced_users_count' => SalesforceUser::query()->where('is_active', true)->count(),
            ];
        }

        $salesQuery = $this->queryWithRecordTypes(clone $baseQuery, ['venta', 'cambio']);
        $purchasesQuery = $this->queryWithRecordTypes(clone $baseQuery, ['tasacion', 'cambio']);
        $monthlyDeliveries = (clone $salesQuery)->get();
        $soldVehicleLinksCount = $monthlyDeliveries
            ->filter(fn (SalesforceOpportunity $row) => filled($row->vehicle_interest_id) || filled($row->vehicle_plate))
            ->count();
        $historicalCandidates = $this->purchaseCandidates(
            $monthlyDeliveries->pluck('vehicle_plate')->filter()->unique()->values(),
            $monthlyDeliveries->pluck('vehicle_interest_id')->filter()->unique()->values(),
            $monthlyDeliveries
                ->pluck('vehicle_plate')
                ->map(fn ($plate) => $this->normalizePlate($plate))
                ->filter()
                ->unique()
                ->values(),
        );
        $matchedPurchaseDetails = $this->resolvePurchaseCommissionDetails($monthlyDeliveries, $formulaSettings);
        $salesforceUsersById = $this->salesforceUsersById();
        $ownerNames = [];

        foreach ($monthlyDeliveries as $row) {
            if (filled($row->owner_id)) {
                $ownerNames[(string) $row->owner_id] = $row->owner_name ?: $row->owner_id;
            }
        }

        foreach ($matchedPurchaseDetails as $detail) {
            if (filled($detail['purchase_owner_id'] ?? null)) {
                $ownerNames[(string) $detail['purchase_owner_id']] = $detail['purchase_owner_name'] ?: $detail['purchase_owner_id'];
            }
        }

        $eligibleCommercialIds = collect()
            ->merge($monthlyDeliveries->map(fn (SalesforceOpportunity $row): string => $this->economicIdentityId((string) $row->owner_id, $periodStart)))
            ->merge(collect($matchedPurchaseDetails)->map(fn (array $detail): string => $this->economicIdentityId((string) ($detail['purchase_owner_id'] ?? ''), $periodStart)))
            ->filter()
            ->unique()
            ->filter(function (string $userId) use ($ownerNames, $salesforceUsersById, $periodStart): bool {
                return $this->isEligibleCommercialUser(
                    $userId,
                    $salesforceUsersById->get($userId)?->name ?? $ownerNames[$userId] ?? null,
                    $salesforceUsersById->get($userId),
                    $periodStart,
                );
            });

        return [
            ...$base,
            'opportunities_total' => (clone $baseQuery)->count(),
            'sales_count' => (clone $salesQuery)->count(),
            'purchases_count' => (clone $purchasesQuery)->count(),
            'operations_count' => (clone $baseQuery)->count(),
            'shared_sales_count' => (clone $salesQuery)->whereNotNull('shared_delivery_id')->count(),
            'stock_150_count' => $monthlyDeliveries
                ->filter(fn (SalesforceOpportunity $row) => $this->isStock150Delivery($row, $formulaSettings))
                ->count(),
            'reviews_count' => $this->monthlyReviews($periodStart, $periodEnd)->count(),
            'commercials_count' => $eligibleCommercialIds->count(),
            'synced_users_count' => SalesforceUser::query()->where('is_active', true)->count(),
            'sold_vehicle_links_count' => $soldVehicleLinksCount,
            'sales_with_product_buyer_count' => (clone $salesQuery)->whereNotNull('vehicle_buyer_id')->count(),
            'historical_purchase_candidates_count' => $historicalCandidates->count(),
            'matched_purchase_commissions_count' => count($matchedPurchaseDetails),
        ];
    }

    private function applySaleManagementFilter(Builder $query): void
    {
        $field = $this->saleManagementField();

        if ($field === '' || ! Schema::hasColumn('salesforce_opportunities', $field)) {
            return;
        }

        $query->where(function (Builder $builder) use ($field): void {
            $builder
                ->whereNull($field)
                ->orWhere($field, false)
                ->orWhere($field, 0);
        });
    }

    private function isStock150Delivery(SalesforceOpportunity $row, array $formulaSettings): bool
    {
        $days = $this->stockDaysForOpportunity($row);

        return $days !== null && $days >= (int) $formulaSettings['stock']['days_threshold'];
    }

    private function stockDaysForOpportunity(SalesforceOpportunity $row): ?int
    {
        if (! $row->cv_signed_date || ! $row->vehicle_entry_date) {
            return null;
        }

        $signedDate = CarbonImmutable::parse($row->cv_signed_date)->startOfDay();
        $entryDate = CarbonImmutable::parse($row->vehicle_entry_date)->startOfDay();
        $days = $entryDate->diffInDays($signedDate, false);

        return $days < 0 ? null : $days;
    }

    private function isDelivery(SalesforceOpportunity $row): bool
    {
        return $this->isSale($row) || $this->isChange($row);
    }

    private function isSharedDeliveryForCoowner(SalesforceOpportunity $row): bool
    {
        return $this->isDelivery($row)
            && filled($row->shared_delivery_id)
            && (string) $row->owner_id !== (string) $row->shared_delivery_id;
    }

    private function isSale(SalesforceOpportunity $row): bool
    {
        return $this->normalizeRecordType($row->record_type_name) === 'venta';
    }

    private function isChange(SalesforceOpportunity $row): bool
    {
        return $this->normalizeRecordType($row->record_type_name) === 'cambio';
    }

    private function isAppraisal(SalesforceOpportunity $row): bool
    {
        return str_starts_with($this->normalizeRecordType($row->record_type_name), 'tas');
    }

    private function isPurchaseOperation(SalesforceOpportunity $row): bool
    {
        return $this->isAppraisal($row) || $this->isChange($row);
    }

    private function isFaciliteaOpportunity(SalesforceOpportunity $row): bool
    {
        return str_contains(
            Str::of((string) $row->name)->lower()->toString(),
            'facilitea'
        );
    }

    private function countsAsDelegationDelivery(SalesforceOpportunity $row): bool
    {
        return $this->isDelivery($row) || $this->isFaciliteaOpportunity($row);
    }

    private function purchaseCandidates(Collection $plates, Collection $vehicleInterestIds, Collection $normalizedPlates): Collection
    {
        if ($plates->isEmpty() && $vehicleInterestIds->isEmpty() && $normalizedPlates->isEmpty()) {
            return collect();
        }

        $cacheKey = $this->purchaseCandidatesCacheKey($plates, $vehicleInterestIds, $normalizedPlates);

        if (array_key_exists($cacheKey, $this->purchaseCandidatesCache)) {
            return $this->purchaseCandidatesCache[$cacheKey];
        }

        $query = SalesforceOpportunity::query()
            ->select(self::OPPORTUNITY_COLUMNS)
            ->where('cv_signed', true)
            ->whereRaw('LOWER(COALESCE(stage_name, \'\')) <> ?', ['cerrada perdida'])
            ->whereDate('vehicle_purchase_date', '>', self::PURCHASE_DATE_CUTOFF)
            ->where(function (Builder $builder) use ($plates, $vehicleInterestIds, $normalizedPlates): void {
                $hasPreviousCondition = false;

                if ($vehicleInterestIds->isNotEmpty()) {
                    $builder->whereIn('vehicle_interest_id', $vehicleInterestIds->all());
                    $hasPreviousCondition = true;
                }

                if ($plates->isNotEmpty()) {
                    $method = $hasPreviousCondition ? 'orWhereIn' : 'whereIn';
                    $builder->{$method}('vehicle_plate', $plates->all());
                    $hasPreviousCondition = true;
                }

                if ($normalizedPlates->isNotEmpty()) {
                    $method = $hasPreviousCondition ? 'orWhereRaw' : 'whereRaw';
                    $builder->{$method}($this->normalizedVehiclePlateSql().' IN ('.$this->sqlPlaceholders($normalizedPlates->count()).')', $normalizedPlates->all());
                }
            });

        $this->applyRecordTypeFilter($query, ['tasacion', 'cambio']);

        return $this->purchaseCandidatesCache[$cacheKey] = $query->get();
    }

    private function purchaseDetailsCacheKey(Collection $monthlyDeliveries, array $formulaSettings): string
    {
        return hash('sha256', implode('|', [
            $monthlyDeliveries
                ->pluck('salesforce_id')
                ->filter()
                ->map(fn (mixed $id): string => (string) $id)
                ->sort()
                ->implode(','),
            (string) data_get($formulaSettings, 'purchases.commission_percent', 0),
        ]));
    }

    private function purchaseCandidatesCacheKey(Collection $plates, Collection $vehicleInterestIds, Collection $normalizedPlates): string
    {
        return hash('sha256', implode('|', [
            $plates->map(fn (mixed $plate): string => (string) $plate)->sort()->implode(','),
            $vehicleInterestIds->map(fn (mixed $id): string => (string) $id)->sort()->implode(','),
            $normalizedPlates->map(fn (mixed $plate): string => (string) $plate)->sort()->implode(','),
        ]));
    }

    private function normalizeRecordType(?string $value): string
    {
        return Str::of((string) $value)
            ->lower()
            ->ascii()
            ->trim()
            ->toString();
    }

    private function deliveryBracket(int $deliveries, ?string $profileName = null, array $formulaSettings = []): array
    {
        if ($this->alwaysFullDeliveryBracketProfile($profileName)) {
            return ['100%', 1.0];
        }

        $brackets = $formulaSettings['delivery_brackets'] ?? [];
        $minDeliveries = 0;

        foreach ($brackets as $bracket) {
            $maxDeliveries = $bracket['max_deliveries'] ?? null;
            $percent = (float) ($bracket['percent'] ?? 0);

            if ($maxDeliveries === null || $deliveries <= (int) $maxDeliveries) {
                $label = $maxDeliveries === null
                    ? $minDeliveries.'+'
                    : $minDeliveries.'-'.$maxDeliveries;

                return [$label, $percent];
            }

            $minDeliveries = ((int) $maxDeliveries) + 1;
        }

        return ['100%', 1.0];
    }

    private function alwaysFullDeliveryBracketProfile(?string $profileName): bool
    {
        return (string) $profileName === 'Compra/Venta';
    }

    private function financingProductPercent(float $amount, array $formulaSettings): float
    {
        foreach ($formulaSettings['financing_product_brackets'] ?? [] as $bracket) {
            if ($amount >= (float) ($bracket['min_amount'] ?? 0)) {
                return (float) ($bracket['percent'] ?? 0);
            }
        }

        return 0.0;
    }

    private function guaranteeProductPercent(float $amount, array $formulaSettings): float
    {
        foreach ($formulaSettings['guarantee_product_brackets'] ?? [] as $bracket) {
            if ($amount >= (float) ($bracket['min_amount'] ?? 0)) {
                return (float) ($bracket['percent'] ?? 0);
            }
        }

        return 0.0;
    }

    private function reviewsPenalty(float $primaAdjusted, float $reviewsPercentage, array $formulaSettings): float
    {
        if ($primaAdjusted <= 0) {
            return 0.0;
        }

        if ($reviewsPercentage < (float) $formulaSettings['penalties']['reviews_low_threshold']) {
            return round($primaAdjusted * (float) $formulaSettings['penalties']['reviews_low_percent'], 2);
        }

        if ($reviewsPercentage < (float) $formulaSettings['penalties']['reviews_mid_threshold']) {
            return round($primaAdjusted * (float) $formulaSettings['penalties']['reviews_mid_percent'], 2);
        }

        return 0.0;
    }

    private function saleManagementField(): string
    {
        return trim((string) config('commercial_commissions.sale_management_field', ''));
    }

    private function hasSaleManagementFilter(): bool
    {
        $field = $this->saleManagementField();

        return $field !== '' && Schema::hasTable('salesforce_opportunities') && Schema::hasColumn('salesforce_opportunities', $field);
    }

    private function applyRecordTypeFilter(Builder $query, array $values): void
    {
        $query->where(function (Builder $builder) use ($values): void {
            foreach (array_values($values) as $index => $value) {
                $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';

                if ($value === 'tasacion') {
                    $builder->{$method}("LOWER(COALESCE(record_type_name, '')) LIKE ?", ['tas%']);

                    continue;
                }

                $builder->{$method}("LOWER(COALESCE(record_type_name, '')) = ?", [$value]);
            }
        });
    }

    private function queryWithRecordTypes(Builder $query, array $values): Builder
    {
        $this->applyRecordTypeFilter($query, $values);

        return $query;
    }

    private function salesforceUsersById(): Collection
    {
        return SalesforceUser::query()
            ->get(['salesforce_id', 'name', 'profile_name', 'is_active', 'commission_appraiser'])
            ->filter(fn (SalesforceUser $user) => filled($user->salesforce_id))
            ->keyBy(fn (SalesforceUser $user) => (string) $user->salesforce_id);
    }

    private function isEligibleCommercialUser(
        string $userId,
        ?string $userName,
        ?SalesforceUser $salesforceUser,
        ?CarbonImmutable $month = null,
    ): bool {
        if (in_array((string) $userId, self::TECHNICAL_OWNER_IDS, true)) {
            return false;
        }

        $normalizedName = $this->normalizeUserName($userName);

        if ($normalizedName !== '' && in_array($normalizedName, self::TECHNICAL_OWNER_NAMES, true)) {
            return false;
        }

        if ($month !== null
            && ($this->formulaConfig->commercialEconomicExceptionFor($userId, $month)['type'] ?? null) === 'eligibility_exclusion') {
            return false;
        }

        if ($salesforceUser === null) {
            return false;
        }

        if (in_array($this->normalizeUserName($salesforceUser->name), self::TECHNICAL_OWNER_NAMES, true)) {
            return false;
        }

        return $salesforceUser->commission_appraiser === true
            || in_array((string) $salesforceUser->profile_name, self::COMMERCIAL_PROFILES, true);
    }

    private function usesMonthlyPurchaseCommission(CarbonImmutable $periodStart): bool
    {
        return $periodStart->greaterThanOrEqualTo(CarbonImmutable::parse(self::MONTHLY_PURCHASE_COMMISSION_START)->startOfDay());
    }

    private function normalizeUserName(?string $value): string
    {
        return Str::of((string) $value)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->replaceMatches('/\s+/', ' ')
            ->trim()
            ->toString();
    }

    private function operationRentability(SalesforceOpportunity $row): float
    {
        $salePrice = (float) ($row->vehicle_sale_price ?? 0);
        $purchasePrice = (float) ($row->vehicle_purchase_price ?? 0);
        $discount = (float) ($row->opo_div_descuento ?? 0);
        $financingBenefit = (float) ($row->beneficio_financiacion_comercial ?? 0);
        $guaranteeTotal = (float) ($row->garantia_total ?? 0);

        return round($salePrice - $purchasePrice - $discount + $financingBenefit + $guaranteeTotal, 2);
    }

    private function purchaseCommissionRentability(SalesforceOpportunity $sale, ?SalesforceOpportunity $purchase = null): float
    {
        $rentability = $this->operationRentability(new SalesforceOpportunity([
            'vehicle_sale_price' => $sale->vehicle_sale_price ?? $purchase?->vehicle_sale_price ?? 0,
            'vehicle_purchase_price' => $sale->vehicle_purchase_price ?? $purchase?->vehicle_purchase_price ?? 0,
            'opo_div_descuento' => $sale->opo_div_descuento ?? 0,
            'beneficio_financiacion_comercial' => $sale->beneficio_financiacion_comercial ?? 0,
            'garantia_total' => $sale->garantia_total ?? 0,
        ]));

        return round(max($rentability, 0), 2);
    }

    private function purchaseSourceAllowed(?string $value): bool
    {
        return in_array($this->normalizePurchaseSource($value), self::ALLOWED_PURCHASE_SOURCES, true);
    }

    private function purchaseDateAllowed(?CarbonImmutable $value): bool
    {
        if ($value === null) {
            return false;
        }

        return $value->greaterThan(CarbonImmutable::parse(self::PURCHASE_DATE_CUTOFF)->startOfDay());
    }

    private function resolvedPurchaseDate(SalesforceOpportunity $sale, ?SalesforceOpportunity $purchase = null): ?CarbonImmutable
    {
        $value = $sale->vehicle_purchase_date ?? $purchase?->vehicle_purchase_date;

        if (! $value) {
            return null;
        }

        return CarbonImmutable::parse($value)->startOfDay();
    }

    private function normalizePurchaseSource(?string $value): string
    {
        return Str::of((string) $value)
            ->lower()
            ->ascii()
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->trim()
            ->toString();
    }

    private function normalizePlate(mixed $value): string
    {
        return Str::upper(preg_replace('/[^A-Za-z0-9]+/', '', (string) $value) ?? '');
    }

    private function normalizedVehiclePlateSql(): string
    {
        return "REPLACE(REPLACE(UPPER(COALESCE(vehicle_plate, '')), ' ', ''), '-', '')";
    }

    private function sqlPlaceholders(int $count): string
    {
        return implode(', ', array_fill(0, $count, '?'));
    }

    private function lastUpdatedLabel(): ?string
    {
        $updatedAt = SalesforceOpportunity::query()->max('updated_at');

        return $updatedAt
            ? CarbonImmutable::parse($updatedAt)->format('d/m/Y H:i')
            : null;
    }

    private function delegationLabel(?string $value): string
    {
        $label = trim((string) $value);

        return $label !== '' ? $label : 'Sin delegacion';
    }

    private function deliveryDelegation(SalesforceOpportunity $row): string
    {
        // No fallback to the owner in this tab. A delivery without a delivery
        // store remains outside Delegaciones until Salesforce completes the field.
        return $this->formulaConfig->normalizeDelegationLabel($row->delivery_store);
    }

    private function financialDelegation(SalesforceOpportunity $row): string
    {
        // Match Salesforce "Analisis por zonas": this historical reporting field
        // can differ from the current owner and from the delivery store.
        $reportDelegation = $row->report_owner_delegation
            ?: data_get($row->raw_payload, 'Delegacion_del_propietario__c');

        return $this->formulaConfig->normalizeDelegationLabel(
            $reportDelegation ?: $row->owner_delegation
        );
    }

    private function delegationGoal(Collection $configuredGoals, string $delegationLabel): array
    {
        $goalKey = $this->formulaConfig->delegationKey($delegationLabel);

        return $configuredGoals->get($goalKey, [
            'label' => $delegationLabel,
            'target_deliveries' => 0,
        ]);
    }

    private function delegationObjectiveCommissionPercent(?float $objectivePercentage, array $formulaSettings): float
    {
        if ($objectivePercentage === null) {
            return 0.0;
        }

        foreach ($formulaSettings['delegation_bonus']['objective_brackets'] ?? [] as $bracket) {
            if ($objectivePercentage >= (float) ($bracket['min_percent'] ?? 0)) {
                return (float) ($bracket['percent'] ?? 0);
            }
        }

        return 0.0;
    }

    private function delegationReviewsCommissionAmount(
        bool $objectiveReached,
        int $deliveriesCount,
        int $reviewsCount,
        ?float $averageRating
    ): float {
        if (! $objectiveReached || $deliveriesCount <= 0 || $averageRating === null) {
            return 0.0;
        }

        $coverage = ($reviewsCount / $deliveriesCount) * 100;

        if ($coverage <= 50.0) {
            return 0.0;
        }

        if ($averageRating < 3.7) {
            return -300.0;
        }

        if ($averageRating < 4.0) {
            return -200.0;
        }

        if ($averageRating > 4.5) {
            return 200.0;
        }

        return 0.0;
    }
}
