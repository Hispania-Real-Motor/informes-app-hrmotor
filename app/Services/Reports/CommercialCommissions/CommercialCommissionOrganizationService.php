<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionClosure;
use App\Models\ReportUser;
use App\Models\SalesforceDelegationManagerHistory;
use App\Models\SalesforceUser;
use App\Services\Reports\Leads\LeadDelegationNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Read model and transactional write boundary for the monthly Coeficientes
 * organization panel.
 *
 * This service deliberately does not calculate commissions. It only joins
 * the existing Area Manager configuration, Store Manager targets and local
 * manager evidence so that the administration screen has one auditable view.
 */
class CommercialCommissionOrganizationService
{
    /** @var array<int, string> */
    private const ORGANIZATION_CLOSURE_SCOPES = [
        CommercialCommissionClosure::SCOPE_LEGACY,
        CommercialCommissionClosure::SCOPE_DELEGATIONS,
        CommercialCommissionClosure::SCOPE_AREA_MANAGER,
    ];

    public function __construct(
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
        private readonly StoreManagerCommissionTargetService $storeManagerTargets,
        private readonly DelegationManagerHistoryResolver $historyResolver,
        private readonly DelegationManagerEvidenceService $evidence,
        private readonly LeadDelegationNormalizer $delegationNormalizer,
    ) {}

    /**
     * Build the single monthly organization panel from existing read models.
     * No values are inferred from names when a canonical identity is absent.
     *
     * @return array<string, mixed>
     */
    public function forMonth(CarbonImmutable|string $month): array
    {
        $selected = $this->month($month);
        $settings = $this->formulaConfig->forMonth($selected);
        // Reading the organization panel must not materialize inherited target
        // rows. Materialization is an explicit administrative write, not a
        // side effect of rendering or saving an unrelated field.
        $targetRows = $this->storeManagerTargets->forMonth($selected);
        $definitions = collect($this->formulaConfig->areaManagerDefinitions($settings))->keyBy('key');
        $assignments = collect($settings['area_manager']['assignments'] ?? []);
        $labels = collect($this->formulaConfig->availableAreaManagerDelegations($settings))
            ->mapWithKeys(fn (array $row): array => [$row['key'] => $row['label']]);

        foreach ($targetRows as $target) {
            $label = trim((string) ($target['store_name'] ?? $target['store_key'] ?? ''));
            $key = $this->formulaConfig->delegationKey($label);
            if ($key !== '' && $label !== '') {
                $labels[$key] = $this->formulaConfig->normalizeDelegationLabel($label);
            }
        }

        $labels = $labels
            ->filter(fn (mixed $label, mixed $key): bool => $key !== '' && is_string($label) && $label !== '')
            ->sortBy(fn (string $label): string => Str::of($label)->ascii()->lower()->toString());
        $targetByDelegation = $this->targetRowsByDelegationKey($targetRows);
        $legacyGoals = collect($settings['delegations']['goals'] ?? []);
        $usesSharedGoals = $this->formulaConfig->usesSharedDelegationDeliveryGoals($selected);
        $operationalManagers = $selected->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
            ? $this->historyResolver->resolveOperational($selected, $labels->values()->all())
            : [];

        $rows = $labels->map(function (string $label, string $key) use ($assignments, $targetByDelegation, $legacyGoals, $operationalManagers, $definitions, $usesSharedGoals): array {
            $assignment = $assignments->get($key, []);
            $target = $targetByDelegation[$key] ?? null;
            $legacyGoal = $legacyGoals->get($key);
            $managerKey = trim((string) ($assignment['manager_key'] ?? ''));
            $manager = $definitions->get($managerKey);
            $physicalKey = $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $label)
                ?? $this->storeManagerTargets->normalizeKey($label);
            $operational = $operationalManagers[$physicalKey] ?? [];
            $objectives = $assignment['objectives'] ?? [];
            $targetDelivery = $target === null || ! array_key_exists('target_deliveries', $target)
                ? null
                : ($target['target_deliveries'] === null ? null : (int) $target['target_deliveries']);
            $targetPurchase = $target === null || ! array_key_exists('target_purchases', $target)
                ? null
                : ($target['target_purchases'] === null ? null : (int) $target['target_purchases']);
            $amDelivery = $this->objectiveValue($objectives, 'deliveries');
            $amPurchase = $this->objectiveValue($objectives, 'purchases');
            $legacyDelivery = is_array($legacyGoal)
                && array_key_exists('target_deliveries', $legacyGoal)
                && $legacyGoal['target_deliveries'] !== null
                ? (int) $legacyGoal['target_deliveries']
                : null;
            $displayDelivery = $targetDelivery
                ?? ($usesSharedGoals ? $amDelivery : $legacyDelivery);
            $displayPurchase = $targetPurchase
                ?? ($usesSharedGoals ? $amPurchase : null);

            return [
                'delegation_key' => $key,
                'delegation_label' => $label,
                'zone' => $this->delegationNormalizer->normalize($label)['zone'] ?? LeadDelegationNormalizer::UNCLASSIFIED,
                'area_manager_key' => $managerKey,
                'area_manager_label' => $manager['label'] ?? ($managerKey !== '' ? 'Responsable histórico ('.$managerKey.')' : null),
                'area_manager_active' => (bool) ($assignment['active'] ?? true),
                'area_manager_source' => $manager['source'] ?? ($managerKey === '' ? 'unassigned' : 'historical_unknown'),
                'area_manager_inclusion_state' => $managerKey === ''
                    ? 'not_included'
                    : ((bool) ($assignment['active'] ?? true) ? 'included' : 'excluded'),
                'target' => $target,
                'legacy_goal_exists' => is_array($legacyGoal),
                'legacy_delivery_target' => $legacyDelivery,
                // These are the values presented by the single panel. Before
                // the Store Manager target plan, the shared source is the
                // Area Manager assignment; before shared goals existed, the
                // legacy Delegations goal remains the visible source.
                'delivery_target' => $displayDelivery,
                'purchase_target' => $displayPurchase,
                'benefit_target' => $this->objectiveValue($objectives, 'benefit'),
                'premium_guarantee_target' => $this->objectiveValue($objectives, 'guarantee'),
                'area_manager_objectives' => [
                    'deliveries' => $amDelivery,
                    'benefit' => $this->objectiveValue($objectives, 'benefit'),
                    'guarantee' => $this->objectiveValue($objectives, 'guarantee'),
                    'purchases' => $amPurchase,
                ],
                'store_manager_objectives' => [
                    'deliveries' => $targetDelivery,
                    'purchases' => $targetPurchase,
                ],
                'delivery_reconciliation' => $this->reconcileTarget(
                    $amDelivery,
                    $target !== null ? $targetDelivery : null,
                    $target,
                ),
                'purchase_reconciliation' => $this->reconcileTarget(
                    $amPurchase,
                    $target !== null ? $targetPurchase : null,
                    $target,
                ),
                'assignment_provenance' => $this->assignmentProvenance($assignment, $manager),
                'store_manager' => [
                    'salesforce_user_id' => $operational['store_manager_salesforce_user_id'] ?? null,
                    'name' => $operational['store_manager_name'] ?? null,
                    'status' => $operational['store_manager_operational_status'] ?? 'unresolved',
                    'provisional' => (bool) ($operational['store_manager_operational_provisional'] ?? true),
                    'source' => $operational['store_manager_operational_source'] ?? null,
                    'history_status' => $operational['store_manager_history_status'] ?? 'unverified',
                ],
            ];
        })->values();

        $zones = $this->zoneRows($rows, $definitions);

        return [
            'month' => $selected->format('Y-m'),
            'rows' => $rows->all(),
            'zones' => $zones,
            'area_manager_definitions' => $definitions->values()->all(),
            'store_manager_candidates' => $this->storeManagerCandidates(),
            'target_reconciliation' => [
                'rows' => $rows->map(fn (array $row): array => [
                    'delegation_key' => $row['delegation_key'],
                    'delegation_label' => $row['delegation_label'],
                    'delivery' => $row['delivery_reconciliation'],
                    'purchase' => $row['purchase_reconciliation'],
                ])->all(),
                'divergent_count' => $rows->filter(fn (array $row): bool => in_array('divergent', [
                    $row['delivery_reconciliation']['status'],
                    $row['purchase_reconciliation']['status'],
                ], true))->count(),
            ],
            'shared_targets' => $usesSharedGoals,
            'store_manager_target_plan' => $selected->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM)),
        ];
    }

    /**
     * Persist only organization changes. Formula values are not accepted by
     * this boundary. Target, configuration and manual evidence changes share
     * one transaction and are rejected when an affected economic scope is
     * pending or definitive.
     *
     * @param  array<string, mixed>  $organization
     * @return array{targets_updated: int, targets_added: int, evidence_recorded: int, area_manager_changed: bool}
     */
    public function saveForMonth(
        CarbonImmutable|string $month,
        array $organization,
        ReportUser $actor,
    ): array {
        $selected = $this->month($month);
        $monthKey = $selected->format('Y-m');

        return DB::transaction(function () use ($selected, $monthKey, $organization, $actor): array {
            $this->assertOrganizationWritable($monthKey);
            $currentSettings = $this->formulaConfig->forMonth($selected);
            $originalAssignments = $currentSettings['area_manager']['assignments'] ?? [];
            $assignments = $originalAssignments;
            $definitions = collect($this->formulaConfig->areaManagerDefinitions($currentSettings))->keyBy('key');
            $targetRows = $this->storeManagerTargets->forMonth($selected);
            $targetValues = $this->normalizeTargetValues(
                $organization['targets'] ?? [],
                $targetRows,
                $organization['target_confirmations'] ?? [],
            );
            $sharedGoalValues = $this->normalizeSharedGoalValues(
                $organization['shared_goals'] ?? [],
                $assignments,
                $targetRows,
                $organization['target_confirmations'] ?? [],
                $selected,
            );
            $zoneAssignments = $this->normalizeZoneAssignments($organization['zone_managers'] ?? [], $definitions, $assignments);
            $this->ensureAssignmentsForExplicitZones($assignments, $currentSettings, $targetRows, $zoneAssignments);
            $confirmZones = (bool) ($organization['confirm_zone_managers'] ?? false);
            $zoneChanges = $this->applyZoneAssignments($assignments, $zoneAssignments, $confirmZones);
            $areaManagerObjectiveValues = $this->normalizeAreaManagerObjectiveValues($organization, $assignments);
            $this->applyObjectiveValues(
                $assignments,
                $targetRows,
                $targetValues,
                $sharedGoalValues,
                $areaManagerObjectiveValues,
                $selected,
            );
            $legacyGoalsChanged = false;
            if (! $this->formulaConfig->usesSharedDelegationDeliveryGoals($selected)) {
                [$currentSettings['delegations']['goals'], $legacyGoalsChanged] = $this->normalizeLegacyGoals(
                    $organization['legacy_goals'] ?? [],
                    $currentSettings['delegations']['goals'] ?? [],
                    $this->formulaConfig->availableAreaManagerDelegations($currentSettings),
                );
            }
            $areaManagerChanged = $zoneChanges > 0
                || $this->hasObjectiveChanges($originalAssignments, $assignments);
            if ($areaManagerChanged || $legacyGoalsChanged) {
                $this->formulaConfig->saveOrganizationForMonth(
                    $monthKey,
                    $areaManagerChanged ? $assignments : null,
                    $legacyGoalsChanged ? ($currentSettings['delegations']['goals'] ?? []) : null,
                );
            }

            $targetsUpdated = $targetValues === []
                ? 0
                : $this->storeManagerTargets->updateForMonth($selected, $targetValues, (int) $actor->getKey());
            $targetsAdded = $this->storeManagerTargets->addForMonth(
                $selected,
                $this->nonEmptyNewTargets($organization['new_targets'] ?? []),
                (int) $actor->getKey(),
            );
            $evidenceRecorded = $this->recordManualAssignments($monthKey, $organization['store_manager'] ?? [], $targetRows, $actor);

            return [
                'targets_updated' => $targetsUpdated,
                'targets_added' => $targetsAdded,
                'evidence_recorded' => $evidenceRecorded,
                'area_manager_changed' => $areaManagerChanged || $legacyGoalsChanged,
            ];
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function storeManagerCandidates(): array
    {
        $candidates = collect();
        $accreditedSalesforceIds = collect();
        $economicSalesforceIds = collect();

        if (Schema::hasTable('salesforce_users')) {
            SalesforceUser::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['salesforce_id', 'name', 'profile_name', 'commission_appraiser'])
                ->each(function (SalesforceUser $user) use ($candidates, $accreditedSalesforceIds, $economicSalesforceIds): void {
                    if (! $this->validSalesforceUserId((string) $user->salesforce_id)) {
                        return;
                    }

                    $id = (string) $user->salesforce_id;
                    $accreditedSalesforceIds->put($id, true);
                    $isEconomicIdentity = (bool) $user->commission_appraiser
                        || in_array((string) $user->profile_name, ['Compra/Venta', 'Comerciales Partner Community'], true);
                    if (! $isEconomicIdentity) {
                        return;
                    }
                    $economicSalesforceIds->put($id, true);

                    $candidates->put($id, [
                        'id' => $id,
                        'name' => (string) ($user->name ?: $id),
                        'kind' => $user->commission_appraiser ? 'tasador' : 'comercial',
                        'economic_assignment_allowed' => true,
                    ]);
                });
        }

        if (Schema::hasTable('report_users') && Schema::hasColumn('report_users', 'salesforce_user_id')) {
            ReportUser::query()
                ->where('is_active', true)
                ->whereIn('role', [
                    ReportUser::ROLE_AREA_MANAGER,
                    ReportUser::LEGACY_ROLE_AREA_MANAGER_OWN_AREA,
                    ReportUser::ROLE_DIRECTOR,
                    ReportUser::ROLE_ADMIN,
                ])
                ->whereNotNull('salesforce_user_id')
                ->orderBy('name')
                ->get(['name', 'role', 'salesforce_user_id'])
                ->each(function (ReportUser $user) use ($candidates, $accreditedSalesforceIds, $economicSalesforceIds): void {
                    $id = (string) $user->salesforce_user_id;
                    if (! $this->validSalesforceUserId($id)
                        || ! $accreditedSalesforceIds->has($id)) {
                        return;
                    }

                    $requiresEconomicCriterion = in_array($user->role, [
                        ReportUser::ROLE_DIRECTOR,
                        ReportUser::ROLE_ADMIN,
                    ], true);
                    if ($requiresEconomicCriterion && ! $economicSalesforceIds->has($id)) {
                        return;
                    }

                    $candidates->put($id, [
                        'id' => $id,
                        'name' => (string) ($user->name ?: $id),
                        'kind' => match ($user->role) {
                            ReportUser::ROLE_AREA_MANAGER, ReportUser::LEGACY_ROLE_AREA_MANAGER_OWN_AREA => 'area_manager',
                            ReportUser::ROLE_DIRECTOR => 'direccion',
                            default => 'administracion',
                        },
                        'economic_assignment_allowed' => true,
                    ]);
                });
        }

        return $candidates->sortBy(fn (array $candidate): string => Str::of($candidate['name'])->ascii()->lower()->toString())
            ->values()
            ->all();
    }

    public function canEditObjectives(CarbonImmutable|string $month): bool
    {
        if (! Schema::hasTable('commercial_commission_closures')) {
            return true;
        }

        $monthKey = $this->month($month)->format('Y-m');

        return ! CommercialCommissionClosure::query()
            ->where('month', $monthKey)
            ->whereIn('closure_scope', [
                CommercialCommissionClosure::SCOPE_LEGACY,
                CommercialCommissionClosure::SCOPE_DELEGATIONS,
                CommercialCommissionClosure::SCOPE_AREA_MANAGER,
            ])
            ->whereIn('status', [
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                CommercialCommissionClosure::STATUS_DEFINITIVE,
            ])
            ->exists();
    }

    /** @param array<string, mixed> $target */
    private function assignmentProvenance(array $assignment, ?array $manager): string
    {
        if (($manager['source'] ?? null) === 'report_user') {
            return 'report_user';
        }

        if (($manager['source'] ?? null) === 'legacy') {
            return 'legacy_catalog';
        }

        if (($assignment['manager_key'] ?? '') === '') {
            return 'unassigned';
        }

        return 'historical_unknown';
    }

    /** @param array<string, mixed> $objectives */
    private function objectiveValue(array $objectives, string $key): ?float
    {
        if (! array_key_exists($key, $objectives)
            || $objectives[$key] === null
            || $objectives[$key] === '') {
            return null;
        }

        return (float) $objectives[$key];
    }

    /** @param array<string, mixed>|null $target */
    private function reconcileTarget(?float $areaManagerValue, ?int $storeManagerValue, ?array $target): array
    {
        if (($target['target_status'] ?? null) === 'not_applicable') {
            return ['status' => 'not_applicable', 'area_manager' => $areaManagerValue, 'store_manager' => $storeManagerValue];
        }
        if ($areaManagerValue === null && $storeManagerValue === null) {
            return ['status' => 'missing', 'area_manager' => null, 'store_manager' => null];
        }
        if ($areaManagerValue === null || $storeManagerValue === null) {
            return ['status' => 'divergent', 'area_manager' => $areaManagerValue, 'store_manager' => $storeManagerValue];
        }

        return [
            'status' => abs($areaManagerValue - $storeManagerValue) < 0.00001 ? 'coherent' : 'divergent',
            'area_manager' => $areaManagerValue,
            'store_manager' => $storeManagerValue,
        ];
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function zoneRows(Collection $rows, Collection $definitions): array
    {
        $zones = $rows->groupBy('zone');
        $ordered = collect($this->delegationNormalizer->knownZones())
            ->merge($zones->keys())
            ->unique()
            ->values();

        return $ordered->map(function (string $zone) use ($zones, $definitions): array {
            $zoneRows = $zones->get($zone, collect());
            $allManagerKeys = $zoneRows->pluck('area_manager_key');
            $managerKeys = $allManagerKeys->filter(fn (mixed $key): bool => trim((string) $key) !== '')
                ->unique()
                ->values();
            $hasUnassigned = $allManagerKeys->contains(fn (mixed $key): bool => trim((string) $key) === '');
            $managerKey = $managerKeys->count() === 1 ? (string) $managerKeys->first() : null;
            $assignmentState = $managerKeys->count() > 1
                ? 'mixed'
                : ($managerKeys->count() === 1
                    ? ($hasUnassigned ? 'partial' : 'assigned')
                    : 'unassigned');

            return [
                'key' => $this->zoneKey($zone),
                'label' => $zone,
                'delegation_count' => $zoneRows->count(),
                'delegations' => $zoneRows->values()->all(),
                'area_manager_key' => $managerKey,
                'area_manager_label' => $managerKey === null
                    ? null
                    : ($definitions->get($managerKey)['label'] ?? $managerKey),
                'assignment_state' => $assignmentState,
                'delivery_target_total' => $zoneRows->pluck('delivery_target')->filter(fn (mixed $value): bool => $value !== null)->sum(),
                'purchase_target_total' => $zoneRows->pluck('purchase_target')->filter(fn (mixed $value): bool => $value !== null)->sum(),
            ];
        })->filter(fn (array $zone): bool => $zone['delegation_count'] > 0)->values()->all();
    }

    /** @param array<int, array<string, mixed>> $targets */
    private function targetRowsByDelegationKey(array $targets): array
    {
        $result = [];
        foreach ($targets as $target) {
            foreach ([$target['store_key'] ?? null, $target['store_name'] ?? null] as $candidate) {
                $key = $candidate === null ? '' : $this->storeManagerTargets->normalizeKey((string) $candidate);
                if ($key !== '') {
                    $result[$key] = $target;
                }
            }
        }

        return $result;
    }

    /**
     * Keep the pre-July legacy delegation target source editable in the same
     * monthly panel. An empty value is a missing target, never an inferred
     * zero. The submitted label must resolve to the submitted canonical key.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $existing
     * @param  array<int, array{key: string, label: string}>  $available
     * @return array{0: array<string, mixed>, 1: bool}
     */
    private function normalizeLegacyGoals(array $values, array $existing, array $available): array
    {
        if ($values === []) {
            return [$existing, false];
        }

        $knownKeys = collect($available)->pluck('key')->map(fn (mixed $key): string => (string) $key)->flip();
        foreach (array_keys($existing) as $key) {
            $knownKeys->put((string) $key, true);
        }

        $normalized = $existing;
        foreach ($values as $submittedKey => $value) {
            if (! is_array($value)) {
                throw ValidationException::withMessages(['organization.legacy_goals' => 'Cada objetivo legacy debe incluir una etiqueta y su valor.']);
            }

            $label = $this->formulaConfig->normalizeDelegationLabel($value['label'] ?? '');
            $canonicalKey = $this->formulaConfig->delegationKey($label);
            if ($label === ''
                || $canonicalKey === ''
                || (string) $submittedKey !== $canonicalKey
                || ! $knownKeys->has($canonicalKey)) {
                throw ValidationException::withMessages(['organization.legacy_goals' => 'La delegación del objetivo no pertenece al catálogo mensual acreditado.']);
            }

            $target = $value['target_deliveries'] ?? null;
            $normalized[$canonicalKey] = [
                'label' => $label,
                'target_deliveries' => $target === null || $target === '' ? null : max(0, (int) $target),
            ];
        }

        return [$normalized, $normalized !== $existing];
    }

    /**
     * Return only effective Store Manager target changes. A complete form may
     * submit every visible input, but unchanged fields and fields left blank
     * are deliberately omitted so they cannot reconcile another source or
     * convert null/not-applicable into zero.
     *
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $targetRows
     * @param  array<string, mixed>  $confirmations
     * @return array<string, array<string, int>>
     */
    private function normalizeTargetValues(
        array $values,
        array $targetRows,
        array $confirmations,
    ): array {
        if ($values === []) {
            return [];
        }

        $known = collect($targetRows)->mapWithKeys(fn (array $target): array => [(string) $target['store_key'] => $target])->all();
        $normalized = [];
        foreach ($values as $storeKey => $value) {
            if (! isset($known[(string) $storeKey]) || ! is_array($value)) {
                throw ValidationException::withMessages(['organization.targets' => 'La solicitud contiene una tienda no materializada.']);
            }

            $target = $known[(string) $storeKey];
            $changes = [];
            foreach ([
                'delivery_target' => 'target_deliveries',
                'purchase_target' => 'target_purchases',
            ] as $field => $persistedField) {
                if (! array_key_exists($field, $value) || $value[$field] === null || $value[$field] === '') {
                    continue;
                }
                if (! $this->isNonNegativeInteger($value[$field])) {
                    throw ValidationException::withMessages(['organization.targets' => 'Los objetivos deben ser enteros no negativos.']);
                }

                $incoming = (int) $value[$field];
                $persisted = $target[$persistedField] ?? null;
                if ($persisted !== null && (int) $persisted === $incoming) {
                    continue;
                }

                if (! $this->isConfirmedObjective($confirmations, (string) $storeKey, $field)) {
                    throw ValidationException::withMessages([
                        'organization.target_confirmations' => 'Confirma expresamente el objetivo común de '.($target['store_name'] ?? $storeKey).' antes de conciliar las dos fuentes.',
                    ]);
                }

                $changes[$field] = $incoming;
            }

            if ($changes !== []) {
                if (($target['target_status'] ?? null) === 'not_applicable') {
                    throw ValidationException::withMessages([
                        'organization.targets' => 'El objetivo no aplicable de '.($target['store_name'] ?? $storeKey).' no se puede convertir en un objetivo económico.',
                    ]);
                }

                $normalized[(string) $storeKey] = $changes;
            }
        }

        return $normalized;
    }

    /**
     * July–September uses the Area Manager assignment as the shared source
     * before Store Manager target rows became materialized. Keep that source
     * explicit in the request rather than treating an absent target row as
     * zero or silently ignoring the edit.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, array<string, mixed>>  $assignments
     * @param  array<int, array<string, mixed>>  $targetRows
     * @return array<string, array<string, int>>
     */
    private function normalizeSharedGoalValues(
        array $values,
        array $assignments,
        array $targetRows,
        array $confirmations,
        CarbonImmutable $month,
    ): array {
        if ($values === []) {
            return [];
        }

        $targetKeys = collect($targetRows)
            ->map(fn (array $target): string => $this->formulaConfig->delegationKey((string) ($target['store_name'] ?? $target['store_key'] ?? '')))
            ->filter()
            ->all();
        $knownKeys = collect(array_keys($assignments))
            ->merge($targetKeys)
            ->unique()
            ->flip();
        $targetKeysByDelegation = $this->targetRowsByDelegationKey($targetRows);
        $normalized = [];

        foreach ($values as $delegationKey => $value) {
            if (! is_array($value) || ! $knownKeys->has((string) $delegationKey)) {
                throw ValidationException::withMessages(['organization.shared_goals' => 'El objetivo compartido no pertenece al catálogo mensual acreditado.']);
            }
            if ($month->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
                && ! array_key_exists((string) $delegationKey, $targetKeysByDelegation)) {
                throw ValidationException::withMessages([
                    'organization.shared_goals' => 'La tienda no tiene objetivo de Store Manager materializado para este mes; no se puede actualizar una sola fuente.',
                ]);
            }

            $currentObjectives = $assignments[(string) $delegationKey]['objectives'] ?? [];
            $changes = [];
            foreach ([
                'delivery_target' => 'deliveries',
                'purchase_target' => 'purchases',
            ] as $field => $objectiveField) {
                if (! array_key_exists($field, $value) || $value[$field] === null || $value[$field] === '') {
                    continue;
                }
                if (! $this->isNonNegativeInteger($value[$field])) {
                    throw ValidationException::withMessages(['organization.shared_goals' => 'Los objetivos compartidos deben ser enteros no negativos.']);
                }

                $incoming = (int) $value[$field];
                $current = $currentObjectives[$objectiveField] ?? null;
                if ($current !== null && abs((float) $current - $incoming) < 0.00001) {
                    continue;
                }
                if ($month->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
                    && ! $this->isConfirmedObjective($confirmations, (string) $delegationKey, $field)) {
                    throw ValidationException::withMessages([
                        'organization.target_confirmations' => 'Confirma expresamente el objetivo común de '.$delegationKey.' antes de guardarlo.',
                    ]);
                }

                $changes[$field] = $incoming;
            }

            if ($changes !== []) {
                $normalized[(string) $delegationKey] = $changes;
            }
        }

        return $normalized;
    }

    /**
     * Add only in-memory placeholders for delegations explicitly covered by a
     * zone selection. This lets the confirmation preview include a newly
     * materialized store without inventing an Area Manager assignment when the
     * operator has not selected a zone.
     *
     * @param  array<string, array<string, mixed>>  $assignments
     * @param  array<string, mixed>  $settings
     * @param  array<int, array<string, mixed>>  $targetRows
     * @param  array<string, string>  $zoneAssignments
     */
    private function ensureAssignmentsForExplicitZones(array &$assignments, array $settings, array $targetRows, array $zoneAssignments): void
    {
        if ($zoneAssignments === []) {
            return;
        }

        $labels = collect($this->formulaConfig->availableAreaManagerDelegations($settings))
            ->pluck('label')
            ->merge(collect($targetRows)->pluck('store_name'))
            ->filter()
            ->map(fn (mixed $label): string => $this->formulaConfig->normalizeDelegationLabel($label))
            ->filter()
            ->unique(fn (string $label): string => $this->formulaConfig->delegationKey($label));

        foreach ($labels as $label) {
            $key = $this->formulaConfig->delegationKey($label);
            $zone = $this->delegationNormalizer->normalize($label)['zone'] ?? LeadDelegationNormalizer::UNCLASSIFIED;
            $zoneKey = $this->zoneKey($zone);
            if ($key === '' || ! array_key_exists($zoneKey, $zoneAssignments) || array_key_exists($key, $assignments)) {
                continue;
            }

            $assignments[$key] = [
                'label' => $label,
                'manager_key' => '',
                'active' => true,
                'objectives' => [
                    'deliveries' => null,
                    'benefit' => null,
                    'guarantee' => null,
                    'purchases' => null,
                ],
            ];
        }
    }

    /** @param array<string, mixed> $values */
    /** @param array<string, array<string, mixed>> $assignments */
    private function normalizeZoneAssignments(array $values, Collection $definitions, array $assignments): array
    {
        $normalized = [];
        $currentKeysByZone = collect($assignments)
            ->groupBy(function (array $assignment): string {
                $label = $this->formulaConfig->normalizeDelegationLabel($assignment['label'] ?? '');

                return $this->zoneKey($this->delegationNormalizer->normalize($label)['zone'] ?? LeadDelegationNormalizer::UNCLASSIFIED);
            })
            ->map(fn (Collection $rows): Collection => $rows
                ->pluck('manager_key')
                ->map(fn (mixed $key): string => trim((string) $key))
                ->filter()
                ->unique()
                ->values())
            ->all();
        foreach ($values as $zoneKey => $managerKey) {
            $managerKey = trim((string) $managerKey);
            if ($managerKey === '') {
                continue;
            }
            $definition = $definitions->get($managerKey);
            $zoneKey = (string) $zoneKey;
            $isCurrentHistoricalAssignment = ($currentKeysByZone[$zoneKey] ?? collect())->contains($managerKey);
            if ($definition === null
                || (! ($definition['selectable'] ?? false) && ! $isCurrentHistoricalAssignment)) {
                throw ValidationException::withMessages(['organization.zone_managers' => 'El Area Manager seleccionado no está activo o no está acreditado.']);
            }

            $normalized[$zoneKey] = $managerKey;
        }

        return $normalized;
    }

    /** @param array<string, array<string, mixed>> $assignments */
    private function applyZoneAssignments(array &$assignments, array $zoneAssignments, bool $confirmed): int
    {
        if ($zoneAssignments === []) {
            return 0;
        }

        $changes = [];
        foreach ($assignments as $key => $assignment) {
            $label = $this->formulaConfig->normalizeDelegationLabel($assignment['label'] ?? $key);
            $zoneKey = $this->zoneKey($this->delegationNormalizer->normalize($label)['zone'] ?? LeadDelegationNormalizer::UNCLASSIFIED);
            if (! array_key_exists($zoneKey, $zoneAssignments)) {
                continue;
            }

            $newManagerKey = $zoneAssignments[$zoneKey];
            if ((string) ($assignment['manager_key'] ?? '') !== $newManagerKey) {
                $changes[$key] = ['label' => $label, 'from' => $assignment['manager_key'] ?? '', 'to' => $newManagerKey];
            }
        }

        if ($changes !== [] && ! $confirmed) {
            $preview = collect($changes)->map(fn (array $change): string => $change['label'].' ('.($change['from'] ?: 'sin asignar').' → '.$change['to'].')')->implode(', ');
            throw ValidationException::withMessages([
                'organization.zone_managers' => 'Confirma la reasignación mensual de '.count($changes).' delegaciones: '.$preview.'.',
            ]);
        }

        foreach ($changes as $key => $change) {
            $assignments[$key]['manager_key'] = $change['to'];
        }

        return count($changes);
    }

    /** @param array<string, array<string, mixed>> $assignments */
    private function applyObjectiveValues(
        array &$assignments,
        array $targetRows,
        array $targetValues,
        array $sharedGoalValues,
        array $areaManagerObjectiveValues,
        CarbonImmutable $month,
    ): void {
        $targetKeysByDelegation = $this->targetRowsByDelegationKey($targetRows);

        foreach ($assignments as $key => &$assignment) {
            foreach ($areaManagerObjectiveValues[$key] ?? [] as $objectiveField => $value) {
                $assignment['objectives'][$objectiveField] = $value;
            }

            if (! $this->formulaConfig->usesSharedDelegationDeliveryGoals($month)) {
                continue;
            }

            $target = $targetKeysByDelegation[$key] ?? null;
            if ($target !== null && array_key_exists((string) $target['store_key'], $targetValues)) {
                foreach ($targetValues[(string) $target['store_key']] as $field => $value) {
                    $objectiveField = match ($field) {
                        'delivery_target' => 'deliveries',
                        'purchase_target' => 'purchases',
                        default => null,
                    };
                    if ($objectiveField !== null) {
                        $assignment['objectives'][$objectiveField] = (float) $value;
                    }
                }
            } elseif (array_key_exists($key, $sharedGoalValues)) {
                foreach ($sharedGoalValues[$key] as $field => $value) {
                    $objectiveField = match ($field) {
                        'delivery_target' => 'deliveries',
                        'purchase_target' => 'purchases',
                        default => null,
                    };
                    if ($objectiveField !== null) {
                        $assignment['objectives'][$objectiveField] = (float) $value;
                    }
                }
            }
        }
        unset($assignment);
    }

    /**
     * Return only effective Area Manager benefit/guarantee edits.
     *
     * The browser normally submits every visible input. Comparing with the
     * persisted assignment on the server prevents a full form post, a blank
     * disabled value, or a stale display value from clearing an unrelated
     * objective while another field is being edited.
     *
     * @return array<string, array<string, float>>
     */
    private function normalizeAreaManagerObjectiveValues(array $organization, array $assignments): array
    {
        $changes = [];

        foreach ([
            'benefit_targets' => 'benefit',
            'guarantee_targets' => 'guarantee',
        ] as $inputKey => $objectiveKey) {
            $values = $organization[$inputKey] ?? null;
            if (! is_array($values)) {
                continue;
            }

            foreach ($values as $delegationKey => $value) {
                $delegationKey = (string) $delegationKey;
                if (! array_key_exists($delegationKey, $assignments)
                    || $value === null
                    || $value === '') {
                    continue;
                }

                if (! is_numeric($value) || (float) $value < 0) {
                    throw ValidationException::withMessages([
                        'organization.'.$inputKey => 'Los objetivos económicos deben ser numéricos y no negativos.',
                    ]);
                }

                $incoming = (float) $value;
                $current = $assignments[$delegationKey]['objectives'][$objectiveKey] ?? null;
                if ($current !== null && abs((float) $current - $incoming) < 0.00001) {
                    continue;
                }

                $changes[$delegationKey][$objectiveKey] = $incoming;
            }
        }

        return $changes;
    }

    /** @param array<string, array<string, mixed>> $before */
    /** @param array<string, array<string, mixed>> $after */
    private function hasObjectiveChanges(array $before, array $after): bool
    {
        return $before !== $after;
    }

    private function isConfirmedObjective(array $confirmations, string $key, string $field): bool
    {
        return filter_var(data_get($confirmations, $key.'.'.$field, false), FILTER_VALIDATE_BOOLEAN) === true;
    }

    private function isNonNegativeInteger(mixed $value): bool
    {
        if (is_int($value)) {
            return $value >= 0;
        }

        return is_string($value) && preg_match('/^\d+$/D', $value) === 1;
    }

    private function nonEmptyNewTargets(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return collect($values)
            ->filter(fn (mixed $value): bool => is_array($value)
                && collect($value)->contains(fn (mixed $item): bool => filled($item)))
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $manualAssignments */
    private function recordManualAssignments(string $month, array $manualAssignments, array $targetRows, ReportUser $actor): int
    {
        if ($manualAssignments === []) {
            return 0;
        }

        $candidateMap = collect($this->storeManagerCandidates())->keyBy('id');
        $rowsByKey = collect($targetRows)->keyBy(fn (array $row): string => (string) $row['store_key']);
        $recorded = 0;
        foreach ($manualAssignments as $storeKey => $input) {
            if (! is_array($input)) {
                continue;
            }

            $mode = ($input['mode'] ?? 'manual') === 'automatic' ? 'automatic' : 'manual';
            $managerId = trim((string) ($input['manager_id'] ?? ''));
            if ($mode === 'automatic' && $managerId !== '') {
                throw ValidationException::withMessages(['organization.store_manager' => 'La recuperación automática no admite un responsable manual en la misma operación.']);
            }
            if ($mode === 'manual' && $managerId === '') {
                continue;
            }

            $target = $rowsByKey->get((string) $storeKey);
            if ($target === null) {
                throw ValidationException::withMessages(['organization.store_manager' => 'La tienda seleccionada no está materializada en el mes.']);
            }
            $delegationId = $this->delegationSalesforceIdForTarget($target);
            if ($delegationId === null) {
                throw ValidationException::withMessages(['organization.store_manager' => 'No existe una identidad Salesforce acreditada para esta delegación física; no se puede asignar económicamente.']);
            }

            $evidenceType = ($input['evidence_type'] ?? DelegationManagerEvidenceService::TYPE_MONTH_END) === DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END
                ? DelegationManagerEvidenceService::TYPE_PROVISIONAL_MONTH_END
                : DelegationManagerEvidenceService::TYPE_MONTH_END;
            $reference = trim((string) ($input['reference'] ?? ''));
            if ($reference === '') {
                throw ValidationException::withMessages(['organization.store_manager' => 'La modificación del responsable requiere un motivo o referencia auditable.']);
            }

            if ($mode === 'automatic') {
                $this->evidence->recordAutomaticRecovery([
                    'delegation_id' => $delegationId,
                    'delegation_name' => $target['store_name'],
                    'month' => $month,
                    'reference' => $reference,
                    'recorded_by' => $actor->name ?: $actor->email,
                ]);
                $recorded++;

                continue;
            }

            $candidate = $candidateMap->get($managerId);
            if ($candidate === null) {
                throw ValidationException::withMessages(['organization.store_manager' => 'El responsable seleccionado no pertenece al catálogo elegible.']);
            }

            $validated = $this->evidence->validate([
                'delegation_id' => $delegationId,
                'delegation_name' => $target['store_name'],
                'manager_id' => $managerId,
                'manager_name' => $candidate['name'],
                'month' => $month,
                'source' => 'direction_confirmation',
                'reference' => $reference,
                'recorded_by' => $actor->name ?: $actor->email,
                'evidence_type' => $evidenceType,
            ], [$delegationId]);
            $this->evidence->record($validated);
            $recorded++;
        }

        return $recorded;
    }

    /** @param array<string, mixed> $target */
    private function delegationSalesforceIdForTarget(array $target): ?string
    {
        if (! Schema::hasTable('salesforce_delegation_manager_history')) {
            return null;
        }

        $canonicalKey = $this->formulaConfig->canonicalStoreManagerDelegationKey(null, (string) ($target['store_name'] ?? ''))
            ?? $this->storeManagerTargets->normalizeKey((string) ($target['store_key'] ?? ''));
        $lookup = $this->formulaConfig->storeManagerDelegationLookup($canonicalKey);
        $query = SalesforceDelegationManagerHistory::query();
        $query->where(function ($builder) use ($lookup, $canonicalKey): void {
            $builder->whereIn('delegation_key', array_values(array_unique([$canonicalKey, ...$lookup['keys']])))
                ->orWhereIn('delegation_salesforce_id', $lookup['salesforce_ids']);
        });
        $ids = $query->pluck('delegation_salesforce_id')->filter()->unique()->values();

        return $ids->count() === 1 ? (string) $ids->first() : null;
    }

    private function assertOrganizationWritable(string $month): void
    {
        if (! Schema::hasTable('commercial_commission_closures')) {
            return;
        }

        $protected = CommercialCommissionClosure::query()
            ->where('month', $month)
            ->whereIn('closure_scope', self::ORGANIZATION_CLOSURE_SCOPES)
            ->whereIn('status', [
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                CommercialCommissionClosure::STATUS_DEFINITIVE,
            ])
            ->lockForUpdate()
            ->get(['closure_scope', 'status']);

        if ($protected->isEmpty()) {
            return;
        }

        $scopes = $protected->pluck('closure_scope')->unique()->implode(', ');
        throw ValidationException::withMessages([
            'month' => 'El mes '.$month.' está protegido por los alcances económicos: '.$scopes.'. Debe reabrirse por el procedimiento autorizado.',
        ]);
    }

    private function zoneKey(string $zone): string
    {
        return Str::of($zone)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '-')->trim('-')->toString();
    }

    private function month(CarbonImmutable|string $month): CarbonImmutable
    {
        return $month instanceof CarbonImmutable
            ? $month->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', (string) $month)->startOfMonth();
    }

    private function validSalesforceUserId(string $value): bool
    {
        return str_starts_with($value, '005') && preg_match('/^[a-zA-Z0-9]{15}(?:[a-zA-Z0-9]{3})?$/', $value) === 1;
    }
}
