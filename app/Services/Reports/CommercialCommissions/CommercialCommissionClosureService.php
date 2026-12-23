<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\CommercialCommissionAdjustment;
use App\Models\CommercialCommissionApprover;
use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionClosureEvent;
use App\Models\CommercialCommissionSnapshot;
use App\Models\ReportUser;
use App\Services\Reports\AreaManagerCommissions\AreaManagerCommissionDashboardService;
use App\Services\Reports\CallCenterCommissions\CallCenterCommissionDashboardService;
use App\Services\Reports\ContactCenterCommissions\ContactCenterCommissionDashboardService;
use App\Services\Reports\FinancialCommissions\FinancialCommissionDashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommercialCommissionClosureService
{
    public const EXCEPTIONAL_DELEGATIONS_MONTH = '2026-11';

    public const EXCEPTIONAL_SETTLEMENT_MODE = 'delegations_november_2026';

    public const REQUIRED_COMPONENTS = ['sales', 'purchases', 'cancellations', 'reviews', 'adjustments'];

    public const REQUIRED_COMPONENTS_BY_SCOPE = [
        CommercialCommissionClosure::SCOPE_COMMERCIALS => self::REQUIRED_COMPONENTS,
        CommercialCommissionClosure::SCOPE_DELEGATIONS => ['sales', 'reviews'],
        CommercialCommissionClosure::SCOPE_AREA_MANAGER => ['sales', 'objectives'],
        CommercialCommissionClosure::SCOPE_FINANCIALS => ['sales', 'incentives'],
        CommercialCommissionClosure::SCOPE_CALL_CENTER => ['sales', 'tasaciones'],
        CommercialCommissionClosure::SCOPE_CONTACT_CENTER => ['leads', 'sales'],
    ];

    public const COMPONENT_LABELS = [
        'sales' => 'Ventas/oportunidades',
        'purchases' => 'Compras',
        'cancellations' => 'Cancelaciones',
        'reviews' => 'Reseñas',
        'adjustments' => 'Ajustes',
        'objectives' => 'Objetivos mensuales',
        'incentives' => 'Tramos de incentivos',
        'tasaciones' => 'Tasaciones',
        'leads' => 'Leads/citas',
        'appointments' => 'Leads y citas',
    ];

    public function __construct(
        private readonly CommissionMonthResolver $monthResolver,
        private readonly CommercialCommissionDashboardService $commercials,
        private readonly AreaManagerCommissionDashboardService $areaManager,
        private readonly CallCenterCommissionDashboardService $callCenter,
        private readonly ContactCenterCommissionDashboardService $contactCenter,
        private readonly FinancialCommissionDashboardService $financials,
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
        private readonly CommercialCommissionSourceReadinessService $sourceReadiness,
        private readonly StoreManagerCommissionPlanCalculator $storeManagerCalculator,
        private readonly StoreManagerCommissionTargetService $storeManagerTargets,
    ) {}

    /** @return array<string, mixed> */
    public function status(?string $month, string $scope = CommercialCommissionClosure::SCOPE_COMMERCIALS): array
    {
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $monthKey = $selected->format('Y-m');
        $closure = CommercialCommissionClosure::query()
            ->with(['approver:id,name', 'reopener:id,name', 'events.reportUser:id,name'])
            ->where(['month' => $monthKey, 'closure_scope' => $scope])
            ->first();

        return $this->statusPayload($selected, $scope, $closure);
    }

    /** @return array<string, array<string, mixed>> */
    public function statuses(?string $month): array
    {
        $selected = $this->monthResolver->resolve($month);
        $statuses = collect($this->availableScopes($selected))
            ->mapWithKeys(fn (string $scope): array => [$scope => $this->status($month, $scope)])
            ->all();

        if ($selected->format('Y-m') === self::EXCEPTIONAL_DELEGATIONS_MONTH) {
            $exceptional = $this->exceptionalDelegationsSnapshot($selected->format('Y-m'));
            if ($exceptional !== null && isset($statuses[CommercialCommissionClosure::SCOPE_DELEGATIONS])) {
                $exceptionalStatus = $exceptional['closure']['status'] ?? null;
                $statuses[CommercialCommissionClosure::SCOPE_DELEGATIONS] = [
                    ...$statuses[CommercialCommissionClosure::SCOPE_DELEGATIONS],
                    'effective_status' => $exceptionalStatus,
                    'effective_status_label' => $exceptionalStatus === CommercialCommissionClosure::STATUS_DEFINITIVE
                        ? 'Aprobado extraordinariamente'
                        : 'Preparado excepcionalmente',
                    'effective_closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
                    'effective_data_cutoff_at' => $exceptional['closure']['data_cutoff_at'] ?? null,
                    'effective_snapshot_version' => (int) ($exceptional['closure']['snapshot_version'] ?? 0),
                ];
            }
        }

        return $statuses;
    }

    public function availableScopes(CarbonImmutable|string $month): array
    {
        $selected = $month instanceof CarbonImmutable ? $month->startOfMonth() : $this->monthResolver->resolve($month);

        return $selected->lt(CarbonImmutable::parse(CommercialCommissionClosure::EXTENDED_SCOPES_START))
            ? CommercialCommissionClosure::LEGACY_SCOPES
            : CommercialCommissionClosure::CLOSABLE_SCOPES;
    }

    /** @return array<string, string> */
    public function requiredComponents(string $scope, ?string $month = null): array
    {
        $this->assertClosableScope($scope);

        return collect($this->componentsFor($scope, $month))
            ->mapWithKeys(fn (string $component): array => [$component => self::COMPONENT_LABELS[$component] ?? $component])
            ->all();
    }

    public function prepare(
        string $month,
        string $scope,
        array|ReportUser $legacyComponentsOrUser,
        ?ReportUser $user = null,
        ?array $authorization = null,
    ): CommercialCommissionClosure {
        $user ??= $legacyComponentsOrUser instanceof ReportUser ? $legacyComponentsOrUser : null;
        if (! $user instanceof ReportUser) {
            throw ValidationException::withMessages(['user' => 'No se ha podido resolver el usuario que prepara el cierre.']);
        }
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $this->assertNaturalMonthFinished($selected);
        $this->assertOrdinaryDelegationsNotBlockedByExceptional($scope, $selected->format('Y-m'));
        $candidate = $this->buildSnapshotPayload($selected->format('Y-m'), $scope);
        $historicalAuthorization = $candidate['readiness']['ready']
            ? null
            : $this->resolveHistoricalAuthorization(
                $scope,
                $selected->format('Y-m'),
                $this->dashboardFromSnapshot($candidate['dashboard'], $scope),
                $candidate['readiness'],
                $authorization,
                $user,
            );
        if (! $candidate['readiness']['ready'] && $historicalAuthorization === null) {
            throw ValidationException::withMessages([
                'sources' => $candidate['readiness']['blocking'],
            ]);
        }
        if ($historicalAuthorization !== null) {
            // Freeze the authorization inside the scope payload so all
            // consumers use the same snapshot contract. The original row
            // fields remain untouched.
            $candidate['dashboard'][$scope]['closure_authorization'] = $historicalAuthorization;
            $candidate['issues'] = array_values(array_unique([
                ...($candidate['issues'] ?? []),
                ...collect($historicalAuthorization['incidents'] ?? [])
                    ->pluck('message')
                    ->filter()
                    ->map(fn (mixed $message): string => (string) $message)
                    ->all(),
            ]));
        }
        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && $selected->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))) {
            $candidateDashboard = $this->dashboardFromSnapshot($candidate['dashboard'], $scope);
            if ($historicalAuthorization !== null) {
                $this->assertAuthorizedStoreManagerDashboardEconomicIntegrity(
                    $candidateDashboard,
                    $selected->format('Y-m'),
                    CommercialCommissionFormulaConfigService::VERSION,
                    $historicalAuthorization,
                );
            } else {
                $this->assertStoreManagerDashboardEconomicIntegrity(
                    $candidateDashboard,
                    $selected->format('Y-m'),
                    CommercialCommissionFormulaConfigService::VERSION,
                );
            }
        }
        $components = collect($candidate['readiness']['components'])
            // Historical authorization covers only the explicitly documented
            // local incidents. It must not turn a blocked source component
            // into a verified component in the closure metadata.
            ->map(fn (array $component): bool => ! $component['blocking'])
            ->all();

        return DB::transaction(function () use ($selected, $scope, $components, $candidate, $user, $historicalAuthorization): CommercialCommissionClosure {
            $monthKey = $selected->format('Y-m');
            if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                && $monthKey === self::EXCEPTIONAL_DELEGATIONS_MONTH) {
                $this->lockDelegationsSettlementGuard();
                $this->assertOrdinaryDelegationsNotBlockedByExceptional($scope, $monthKey);
            }
            $closure = CommercialCommissionClosure::query()
                ->where(['month' => $monthKey, 'closure_scope' => $scope])
                ->lockForUpdate()
                ->first();
            if ($closure?->status === CommercialCommissionClosure::STATUS_DEFINITIVE) {
                throw ValidationException::withMessages(['month' => 'El bloque es definitivo. Debe reabrirse antes de preparar un nuevo cierre.']);
            }
            if ($closure === null) {
                $closure = new CommercialCommissionClosure(['month' => $monthKey, 'closure_scope' => $scope]);
            }
            $from = $closure->exists ? $closure->status : null;
            $closure->fill([
                'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                'component_statuses' => $components,
                'issues' => array_values(array_unique([
                    ...($candidate['readiness']['warnings'] ?? []),
                    ...collect($historicalAuthorization['incidents'] ?? [])
                        ->pluck('message')
                        ->filter()
                        ->map(fn (mixed $message): string => (string) $message)
                        ->all(),
                ])),
                'data_cutoff_at' => $candidate['data_cutoff_at'],
                'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
            ])->save();
            $version = (int) $closure->snapshot_version + 1;
            CommercialCommissionSnapshot::query()->create([
                'closure_id' => $closure->id,
                'month' => $monthKey,
                'version' => $version,
                'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
                'data_cutoff_at' => $candidate['data_cutoff_at'],
                'payload' => $candidate['dashboard'],
                'source_state' => $candidate['source_state'],
                'created_by' => $user->id,
                'created_at' => now(),
            ]);
            $closure->update(['snapshot_version' => $version]);
            $this->event($closure, 'prepared', $from, $closure->status, $user, null, [
                'closure_scope' => $scope,
                'snapshot_version' => $version,
                'source_state' => $candidate['source_state'],
                'historical_authorization' => $historicalAuthorization,
            ]);

            return $closure->fresh();
        });
    }

    /**
     * Prepare the explicitly authorised November 2026 Delegations settlement.
     *
     * This uses a dedicated closure scope and never updates the ordinary
     * Delegations closure. The live dashboard is captured once, while the
     * accepted amounts are stored separately from every original row value.
     */
    public function prepareExceptionalDelegations(
        string $month,
        string $authorizationReason,
        string $authorizationReference,
        string $datasetFingerprint,
        bool $acceptProvisionalAmounts,
        bool $acceptCastellon,
        ReportUser $user,
    ): CommercialCommissionClosure {
        $this->assertExceptionalDelegationsMonth($month);
        if ($user->role !== ReportUser::ROLE_ADMIN) {
            throw ValidationException::withMessages(['authorization' => 'Solo Administración puede preparar la liquidación extraordinaria.']);
        }

        $authorizationReason = trim($authorizationReason);
        $authorizationReference = trim($authorizationReference);
        if (mb_strlen($authorizationReason) < 10) {
            throw ValidationException::withMessages(['authorization_reason' => 'La justificación de autorización es obligatoria y debe ser suficientemente descriptiva.']);
        }
        if ($authorizationReference === '') {
            throw ValidationException::withMessages(['authorization_reference' => 'La referencia de autorización es obligatoria.']);
        }
        if (! $acceptProvisionalAmounts) {
            throw ValidationException::withMessages(['accept_provisional_amounts' => 'Debe aceptarse explícitamente el importe provisional propuesto.']);
        }
        if (! $acceptCastellon) {
            throw ValidationException::withMessages(['accept_castellon' => 'Debe confirmarse explícitamente el importe propuesto para Castellón.']);
        }

        $selected = $this->monthResolver->resolve($month);
        $this->assertNaturalMonthFinished($selected);
        $monthKey = $selected->format('Y-m');
        if (CommercialCommissionClosure::query()->where([
            'month' => $monthKey,
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
        ])->exists()) {
            throw ValidationException::withMessages(['month' => 'La preparación extraordinaria ya existe y es inmutable. Debe abrirse una revisión autorizada posterior; no se puede sobrescribir.']);
        }
        $this->assertNoOrdinaryDelegationsForExceptional($monthKey);

        $dashboard = $this->commercials->build(
            $monthKey,
            includeSummaryRows: false,
            includeDelegationRows: true,
            includeDetails: false,
            materializeStoreManagerTargets: false,
        );
        $candidate = $this->buildExceptionalDelegationsCandidate($monthKey, $dashboard);
        if (! hash_equals($candidate['dataset_fingerprint'], strtolower(trim($datasetFingerprint)))) {
            throw ValidationException::withMessages(['dataset' => 'El dataset económico mostrado ha cambiado. Revise la pantalla y vuelva a preparar la liquidación extraordinaria.']);
        }
        $this->assertExceptionalCandidateReady($candidate, $acceptProvisionalAmounts, $acceptCastellon);

        return DB::transaction(function () use (
            $monthKey,
            $candidate,
            $authorizationReason,
            $authorizationReference,
            $acceptProvisionalAmounts,
            $acceptCastellon,
            $user,
        ): CommercialCommissionClosure {
            $this->lockDelegationsSettlementGuard();
            $closure = CommercialCommissionClosure::query()
                ->where([
                    'month' => $monthKey,
                    'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
                ])
                ->lockForUpdate()
                ->first();
            if ($closure !== null) {
                throw ValidationException::withMessages(['month' => 'La preparación extraordinaria ya existe y es inmutable. Debe abrirse una revisión autorizada posterior; no se puede sobrescribir.']);
            }
            $this->assertNoOrdinaryDelegationsForExceptional($monthKey);

            $now = now();
            $payload = [
                'delegations' => $candidate['dashboard'],
                'formula_settings' => $this->formulaConfig->forMonth($monthKey),
                'exceptional' => [
                    'mode' => self::EXCEPTIONAL_SETTLEMENT_MODE,
                    'month' => $monthKey,
                    'authorization' => [
                        'reason' => $authorizationReason,
                        'reference' => $authorizationReference,
                        'prepared_by' => ['id' => $user->id, 'name' => $user->name],
                        'prepared_at' => $now->toIso8601String(),
                    ],
                    'acceptance' => [
                        'provisional_amounts' => $acceptProvisionalAmounts,
                        'castellon' => $acceptCastellon,
                        'accepted_at' => $now->toIso8601String(),
                    ],
                    'original_incidents' => $candidate['original_incidents'],
                    'accepted_amounts' => $candidate['accepted_amounts'],
                    'proposed_visible_total' => $candidate['accepted_total'],
                    'dataset_fingerprint' => $candidate['dataset_fingerprint'],
                ],
            ];
            $components = collect($candidate['readiness']['components'] ?? [])
                ->map(fn (array $component): bool => ($component['blocking'] ?? false) !== true
                    || $this->isHistoricalAccreditationIssue((string) ($component['message'] ?? '')))
                ->all();
            $closure = CommercialCommissionClosure::query()->create([
                'month' => $monthKey,
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
                'status' => CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                'component_statuses' => $components,
                'issues' => $candidate['original_incidents'],
                'data_cutoff_at' => $candidate['data_cutoff_at'],
                'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
                'snapshot_version' => 1,
            ]);
            CommercialCommissionSnapshot::query()->create([
                'closure_id' => $closure->id,
                'month' => $monthKey,
                'version' => 1,
                'formula_version' => CommercialCommissionFormulaConfigService::VERSION,
                'data_cutoff_at' => $candidate['data_cutoff_at'],
                'payload' => $payload,
                'source_state' => [
                    ...($candidate['source_state'] ?? []),
                    'exceptional' => [
                        'mode' => self::EXCEPTIONAL_SETTLEMENT_MODE,
                        'original_incident_count' => count($candidate['original_incidents']),
                        'accepted_delegation_count' => count($candidate['accepted_amounts']['rows'] ?? []),
                    ],
                ],
                'created_by' => $user->id,
                'created_at' => $now,
            ]);
            $this->event($closure, 'exceptional_prepared', null, $closure->status, $user, $authorizationReason, [
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
                'mode' => self::EXCEPTIONAL_SETTLEMENT_MODE,
                'authorization_reference' => $authorizationReference,
                'snapshot_version' => 1,
                'accepted_amounts' => $candidate['accepted_amounts'],
                'original_incident_count' => count($candidate['original_incidents']),
                'dataset_fingerprint' => $candidate['dataset_fingerprint'],
            ]);

            return $closure->fresh();
        });
    }

    /**
     * Approve the immutable extraordinary candidate without rebuilding live
     * Salesforce-derived data. Approval is performed against the stored
     * snapshot and requires a fresh explicit confirmation of both exceptions.
     */
    public function approveExceptionalDelegations(
        string $month,
        string $approvalReason,
        string $approvalReference,
        bool $acceptProvisionalAmounts,
        bool $acceptCastellon,
        ReportUser $user,
    ): CommercialCommissionClosure {
        $this->assertExceptionalDelegationsMonth($month);
        if ($user->role !== ReportUser::ROLE_DIRECTOR) {
            throw ValidationException::withMessages(['authorization' => 'Solo el Director Comercial autorizado puede aprobar extraordinariamente.']);
        }
        $approvalReason = trim($approvalReason);
        $approvalReference = trim($approvalReference);
        if (mb_strlen($approvalReason) < 10) {
            throw ValidationException::withMessages(['approval_reason' => 'El motivo de aprobación es obligatorio y debe ser suficientemente descriptivo.']);
        }
        if ($approvalReference === '') {
            throw ValidationException::withMessages(['approval_reference' => 'La referencia de aprobación es obligatoria.']);
        }
        if (! $acceptProvisionalAmounts || ! $acceptCastellon) {
            throw ValidationException::withMessages(['acceptance' => 'Debe confirmarse de forma explícita el importe provisional y Castellón.']);
        }

        $monthKey = $this->monthResolver->resolve($month)->format('Y-m');

        return DB::transaction(function () use ($monthKey, $approvalReason, $approvalReference, $acceptProvisionalAmounts, $acceptCastellon, $user): CommercialCommissionClosure {
            $assignment = $this->lockDelegationsSettlementGuard();
            if ($assignment->configured_at === null || (int) $assignment->report_user_id !== (int) $user->id) {
                throw ValidationException::withMessages(['authorization' => 'El Director Comercial debe estar asignado explícitamente al scope de Delegaciones.']);
            }
            $this->assertNoOrdinaryDelegationsForExceptional($monthKey);
            $closure = CommercialCommissionClosure::query()
                ->where(['month' => $monthKey, 'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL])
                ->lockForUpdate()
                ->first();
            if ($closure === null || $closure->status !== CommercialCommissionClosure::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages(['month' => 'No existe una preparación extraordinaria pendiente de aprobación.']);
            }
            if (collect($closure->component_statuses ?? [])->contains(fn (mixed $ready): bool => $ready !== true)) {
                throw ValidationException::withMessages(['components' => 'Faltan fuentes verificadas en la preparación extraordinaria.']);
            }
            $snapshot = $closure->snapshots()->where('version', $closure->snapshot_version)->first();
            if ($snapshot === null) {
                throw ValidationException::withMessages(['snapshot' => 'No existe el snapshot extraordinario candidato.']);
            }
            $acceptedAmounts = $this->assertExceptionalSnapshotIntegrity($snapshot, $monthKey);
            $acceptance = data_get($snapshot->payload, 'exceptional.acceptance', []);
            if (($acceptance['provisional_amounts'] ?? false) !== true || ($acceptance['castellon'] ?? false) !== true) {
                throw ValidationException::withMessages(['acceptance' => 'El snapshot no contiene las confirmaciones extraordinarias requeridas.']);
            }

            $from = $closure->status;
            $closure->update([
                'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
                'data_cutoff_at' => $snapshot->data_cutoff_at,
                'formula_version' => $snapshot->formula_version,
                'approved_by' => $user->id,
                'approved_at' => now(),
                'reopened_by' => null,
                'reopened_at' => null,
                'reopen_reason' => null,
            ]);
            $this->event($closure, 'exceptional_approved', $from, $closure->status, $user, $approvalReason, [
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
                'mode' => self::EXCEPTIONAL_SETTLEMENT_MODE,
                'approval_reference' => $approvalReference,
                'snapshot_version' => $closure->snapshot_version,
                'accepted_amounts' => $acceptedAmounts,
                'provisional_amounts_confirmed' => $acceptProvisionalAmounts,
                'castellon_confirmed' => $acceptCastellon,
            ]);

            return $closure->fresh();
        });
    }

    /** @return array{closure: array<string, mixed>, payload: array<string, mixed>, snapshot: CommercialCommissionSnapshot}|null */
    public function exceptionalDelegationsSnapshot(?string $month): ?array
    {
        if (! is_string($month) || $month !== self::EXCEPTIONAL_DELEGATIONS_MONTH) {
            return null;
        }

        $closure = CommercialCommissionClosure::query()
            ->with(['approver:id,name', 'events.reportUser:id,name'])
            ->where([
                'month' => self::EXCEPTIONAL_DELEGATIONS_MONTH,
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
            ])
            ->whereIn('status', [CommercialCommissionClosure::STATUS_PENDING_APPROVAL, CommercialCommissionClosure::STATUS_DEFINITIVE])
            ->first();
        $snapshot = $closure?->snapshots()->where('version', $closure->snapshot_version)->first();
        if ($closure === null || $snapshot === null || ! is_array($snapshot->payload)) {
            return null;
        }

        return [
            'closure' => $this->exceptionalStatusPayload($closure),
            'payload' => $snapshot->payload,
            'snapshot' => $snapshot,
        ];
    }

    /**
     * Return a stable fingerprint for the economic dataset shown to the
     * administrator. Volatile timestamps are intentionally excluded; amounts,
     * identities, targets, component values and incidents are retained.
     */
    public function exceptionalDatasetFingerprint(array $dashboard): string
    {
        $targets = collect($this->canonicalTargetDefinitions($dashboard['store_manager_targets'] ?? []))
            ->sortBy(fn (array $target): string => (string) ($target['store_key'] ?? ''))
            ->values()
            ->all();
        $rows = collect($dashboard['delegation_rows'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(function (array $row): array {
                foreach (['created_at', 'updated_at', 'generated_at', 'data_cutoff_at', 'reviews_fetched_at'] as $volatile) {
                    unset($row[$volatile]);
                }

                return $row;
            })
            ->sortBy(fn (array $row): string => (string) ($row['store_manager_target_key'] ?? $row['delegation_name'] ?? ''))
            ->values()
            ->all();
        $fingerprintPayload = [
            'month' => $dashboard['month'] ?? null,
            'targets' => $targets,
            'rows' => $rows,
            'issues' => [
                'dashboard' => $dashboard['issues'] ?? [],
                'warnings' => $dashboard['warnings'] ?? [],
                'delegation_global' => $dashboard['delegation_global_issues'] ?? [],
            ],
        ];

        return hash(
            'sha256',
            json_encode($this->canonicalizeFingerprintValue($fingerprintPayload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
        );
    }

    /**
     * Reconcile the original amount of an appraiser-speed adjustment against
     * an immutable commercial snapshot. Live dashboard calculations and form
     * values are never accepted as the source of the original amount.
     *
     * A previously registered adjustment may be reused only when its own
     * source context already records a trusted reconciliation. This preserves
     * idempotent retries without turning an old arbitrary amount into evidence.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function reconcileAppraiserSpeedOriginal(array $data, ?array $currentEvidence = null): array
    {
        $month = trim((string) ($data['original_month'] ?? ''));
        $beneficiaryId = $this->canonicalAdjustmentSalesforceId($data['beneficiary_salesforce_id'] ?? '');
        $purchaseId = $this->canonicalAdjustmentSalesforceId($data['purchase_opportunity_id'] ?? '');
        $exitId = $this->canonicalAdjustmentSalesforceId($data['exit_opportunity_id'] ?? '');
        $plate = $this->normalizeAdjustmentPlate($data['vehicle_plate'] ?? '');

        if (! preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $month)
            || $beneficiaryId === ''
            || $purchaseId === ''
            || $exitId === ''
            || $plate === '') {
            throw ValidationException::withMessages([
                'original_amount' => 'La identidad de la operación no permite reconciliar un importe original verificable.',
            ]);
        }

        $priorAdjustment = CommercialCommissionAdjustment::query()
            ->where('original_month', $month)
            ->get()
            ->first(function (CommercialCommissionAdjustment $adjustment) use ($beneficiaryId, $purchaseId, $exitId, $plate): bool {
                $context = is_array($adjustment->source_context) ? $adjustment->source_context : [];
                $reconciliation = data_get($context, 'original_amount_reconciliation');

                return strtolower(trim((string) data_get($context, 'concept'))) === 'appraiser_speed'
                    && $this->canonicalAdjustmentSalesforceId(data_get($context, 'beneficiary.salesforce_id')) === $beneficiaryId
                    && $this->canonicalAdjustmentSalesforceId(data_get($context, 'purchase_opportunity_id')) === $purchaseId
                    && $this->canonicalAdjustmentSalesforceId(data_get($context, 'exit_opportunity_id')) === $exitId
                    && $this->normalizeAdjustmentPlate(data_get($context, 'vehicle_plate')) === $plate
                    && is_numeric(data_get($context, 'original_amount'))
                    && is_array($reconciliation)
                    && in_array($reconciliation['source'] ?? null, ['commercial_snapshot', 'prior_adjustment'], true);
            });
        if ($priorAdjustment !== null) {
            $context = is_array($priorAdjustment->source_context) ? $priorAdjustment->source_context : [];
            $reconciliation = is_array(data_get($context, 'original_amount_reconciliation'))
                ? data_get($context, 'original_amount_reconciliation')
                : [];

            return [
                'source' => 'prior_adjustment',
                'adjustment_id' => $priorAdjustment->id,
                'adjustment_status' => $priorAdjustment->status,
                'original_amount' => round((float) data_get($context, 'original_amount'), 2),
                'snapshot_version' => $reconciliation['snapshot_version'] ?? null,
                'detail' => $reconciliation['detail'] ?? [],
            ];
        }

        $closure = CommercialCommissionClosure::query()
            ->where([
                'month' => $month,
                'closure_scope' => CommercialCommissionClosure::SCOPE_COMMERCIALS,
                'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
            ])
            ->first();
        $snapshot = $closure === null
            ? null
            : CommercialCommissionSnapshot::query()
                ->where('closure_id', $closure->id)
                ->where('version', (int) $closure->snapshot_version)
                ->first();
        $summaryRows = is_array($snapshot?->payload)
            ? data_get($snapshot->payload, 'commercials.summary_rows', [])
            : [];
        $details = collect(is_array($summaryRows) ? $summaryRows : [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->flatMap(fn (array $row): Collection => collect(data_get($row, 'details.appraiser_speed', []))
                ->filter(fn (mixed $detail): bool => is_array($detail)))
            ->values();
        if ($snapshot === null) {
            throw ValidationException::withMessages([
                'original_amount' => 'No existe un snapshot definitivo con un detalle único por operación para el importe original. No se acepta un importe arbitrario; aporte evidencia externa autorizada si el snapshot solo conserva agregados.',
            ]);
        }

        $operationDetails = $details
            ->filter(fn (array $detail): bool => $this->snapshotAppraiserSpeedDetailMatchesPurchase(
                $detail,
                $month,
                $beneficiaryId,
                $purchaseId,
                $plate,
            ))
            ->values();

        if ($operationDetails->count() !== 1) {
            throw ValidationException::withMessages([
                'original_amount' => 'No existe un snapshot definitivo con un detalle único por operación para el importe original. No se acepta un importe arbitrario; aporte evidencia externa autorizada si el snapshot solo conserva agregados.',
            ]);
        }

        $detail = $operationDetails->first();
        $hasRecognizedExit = $this->canonicalAdjustmentSalesforceId($detail['sale_opportunity_id'] ?? '') !== ''
            && filled($detail['sale_date'] ?? null);

        if ($hasRecognizedExit) {
            if ($this->canonicalAdjustmentSalesforceId($detail['sale_opportunity_id'] ?? '') !== $exitId) {
                throw ValidationException::withMessages([
                    'original_amount' => 'El snapshot definitivo reconoce otra salida para la operación; no se puede sustituir por el Cambio indicado.',
                ]);
            }

            return [
                'source' => 'commercial_snapshot',
                'closure_status' => $closure->status,
                'snapshot_version' => (int) $snapshot->version,
                'reconciliation_mode' => 'snapshot_operation_detail',
                'evidence_type' => 'definitive_snapshot_operation_detail',
                'limitations' => [],
                'original_amount' => round((float) $detail['commission_amount'], 2),
                'detail' => $this->snapshotAppraiserSpeedDetailEvidence($detail),
            ];
        }

        if (filled($detail['sale_opportunity_id'] ?? null) || filled($detail['sale_date'] ?? null)) {
            throw ValidationException::withMessages([
                'original_amount' => 'El detalle histórico tiene una salida incompleta o inconsistente. No se puede conciliar el Cambio sin evidencia íntegra.',
            ]);
        }

        $currentEvidence ??= $this->commercials->appraiserSpeedAdjustmentEvidence($data);
        if (! $this->historicalChangeEvidenceIsValid(
            $currentEvidence,
            $month,
            $beneficiaryId,
            $purchaseId,
            $exitId,
            $plate,
        )) {
            throw ValidationException::withMessages([
                'original_amount' => 'El snapshot omite la salida y la evidencia local actual no acredita inequívocamente el primer Cambio válido. No se acepta un importe arbitrario.',
            ]);
        }

        $sameExitDetails = $details->filter(fn (array $candidate): bool => $this->canonicalAdjustmentSalesforceId($candidate['sale_opportunity_id'] ?? '') === $exitId
        );
        if ($sameExitDetails->isNotEmpty()) {
            throw ValidationException::withMessages([
                'original_amount' => 'El Cambio ya aparece reconocido en otra operación del snapshot histórico; se bloquea para evitar una doble contabilización.',
            ]);
        }

        return [
            'source' => 'commercial_snapshot',
            'closure_status' => $closure->status,
            'snapshot_version' => (int) $snapshot->version,
            'reconciliation_mode' => 'snapshot_purchase_detail_plus_current_change_evidence',
            'evidence_type' => 'definitive_snapshot_purchase_detail_and_local_first_change',
            'limitations' => [
                'El snapshot histórico no conserva la salida Cambio porque fue generado con la regla anterior que solo reconocía Ventas.',
                'El importe original procede exclusivamente del detalle numérico del snapshot; la evidencia local actual acredita la salida y el importe correcto, pero no reescribe el snapshot.',
            ],
            'original_amount' => round((float) $detail['commission_amount'], 2),
            'detail' => $this->snapshotAppraiserSpeedDetailEvidence($detail),
            'current_exit_evidence' => [
                'source' => $currentEvidence['source'] ?? null,
                'rule_version' => $currentEvidence['rule_version'] ?? null,
                'purchase_opportunity_id' => data_get($currentEvidence, 'purchase.salesforce_id'),
                'exit_opportunity_id' => data_get($currentEvidence, 'exit.salesforce_id'),
                'exit_operation_type' => data_get($currentEvidence, 'exit.record_type'),
                'purchase_date' => data_get($currentEvidence, 'purchase.signed_date'),
                'exit_date' => data_get($currentEvidence, 'exit.signed_date'),
                'days_to_exit' => $currentEvidence['days_to_sale'] ?? null,
                'expected_amount' => $currentEvidence['expected_amount'] ?? null,
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public function exceptionalDelegationsOverview(
        ?string $month,
        ?array $knownDashboard = null,
        bool $canPrepare = false,
        bool $canApprove = false,
    ): ?array {
        if ($month !== self::EXCEPTIONAL_DELEGATIONS_MONTH) {
            return null;
        }

        $record = $this->exceptionalDelegationsSnapshot($month);
        if (! $canPrepare && ! $canApprove && $record === null) {
            return null;
        }
        $candidate = null;
        $blocking = [];
        if ($record === null && $knownDashboard !== null) {
            $candidate = $this->buildExceptionalDelegationsCandidate($month, $knownDashboard);
            $blocking = $candidate['blocking'];
        }
        $payload = $record['payload'] ?? null;
        $exceptional = is_array($payload) ? ($payload['exceptional'] ?? []) : [];
        $accepted = $exceptional['accepted_amounts'] ?? ($candidate['accepted_amounts'] ?? ['rows' => [], 'total' => null]);
        $status = $record['closure']['status'] ?? 'unprepared';
        $isPending = $status === CommercialCommissionClosure::STATUS_PENDING_APPROVAL;
        $canApproveCandidate = $canApprove && $isPending && $record !== null;
        if ($canApproveCandidate) {
            try {
                $this->assertExceptionalSnapshotIntegrity($record['snapshot'], self::EXCEPTIONAL_DELEGATIONS_MONTH);
            } catch (ValidationException $exception) {
                $canApproveCandidate = false;
                $blocking = array_values(array_unique([
                    ...$blocking,
                    ...collect($exception->errors())->flatten()->map(fn (mixed $message): string => (string) $message)->all(),
                ]));
            }
        }

        return [
            'mode' => self::EXCEPTIONAL_SETTLEMENT_MODE,
            'month' => self::EXCEPTIONAL_DELEGATIONS_MONTH,
            'label' => $status === CommercialCommissionClosure::STATUS_DEFINITIVE
                ? 'Aprobado extraordinariamente'
                : ($isPending ? 'Preparado excepcionalmente' : 'Sin preparar'),
            'status' => $status,
            'closure' => $record['closure'] ?? null,
            'snapshot_dashboard' => is_array($payload) && is_array($payload['delegations'] ?? null)
                ? $payload['delegations']
                : null,
            'snapshot_version' => $record['closure']['snapshot_version'] ?? null,
            'data_cutoff_at' => $record['closure']['data_cutoff_at'] ?? null,
            'authorization' => $exceptional['authorization'] ?? [],
            'acceptance' => $exceptional['acceptance'] ?? [
                'provisional_amounts' => false,
                'castellon' => false,
            ],
            'original_incidents' => $exceptional['original_incidents'] ?? ($candidate['original_incidents'] ?? []),
            'accepted_amounts' => $accepted,
            'proposed_visible_total' => $exceptional['proposed_visible_total'] ?? ($candidate['accepted_total'] ?? null),
            'dataset_fingerprint' => $exceptional['dataset_fingerprint'] ?? ($candidate['dataset_fingerprint'] ?? null),
            'blocking' => $blocking,
            'can_prepare' => $canPrepare && $record === null && $candidate !== null && $blocking === [],
            'can_approve' => $canApproveCandidate,
            'has_snapshot' => $record !== null,
        ];
    }

    public function approve(string $month, string $scope, ReportUser $user): CommercialCommissionClosure
    {
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $this->assertNaturalMonthFinished($selected);
        $monthKey = $selected->format('Y-m');

        return DB::transaction(function () use ($monthKey, $scope, $user): CommercialCommissionClosure {
            if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                && $monthKey === self::EXCEPTIONAL_DELEGATIONS_MONTH) {
                $this->lockDelegationsSettlementGuard();
                $this->assertOrdinaryDelegationsNotBlockedByExceptional($scope, $monthKey);
            }
            $closure = CommercialCommissionClosure::query()->where(['month' => $monthKey, 'closure_scope' => $scope])->lockForUpdate()->first();
            if (! $closure || $closure->status !== CommercialCommissionClosure::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages(['month' => 'El bloque debe estar pendiente de aprobación antes de hacerlo definitivo.']);
            }
            if (collect($this->componentsFor($scope, $monthKey))->contains(fn (string $component): bool => ! data_get($closure->component_statuses, $component, false))) {
                throw ValidationException::withMessages(['components' => 'Faltan componentes confirmados para este bloque.']);
            }
            $version = (int) $closure->snapshot_version;
            $candidate = $closure->snapshots()->where('version', $version)->first();
            if ($candidate === null) {
                throw ValidationException::withMessages(['snapshot' => 'No existe el candidato preparado. Administración debe preparar de nuevo el bloque.']);
            }
            $this->assertCandidateEconomicIntegrity($candidate, $monthKey, $scope);
            $from = $closure->status;
            $closure->update([
                'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
                'data_cutoff_at' => $candidate->data_cutoff_at, 'formula_version' => $candidate->formula_version,
                'approved_by' => $user->id, 'approved_at' => now(), 'reopened_by' => null, 'reopened_at' => null,
                'reopen_reason' => null, 'snapshot_version' => $version,
            ]);
            $this->event($closure, 'approved', $from, $closure->status, $user, null, ['closure_scope' => $scope, 'snapshot_version' => $version]);

            return $closure->fresh();
        });
    }

    public function reopen(string $month, string $scope, string $reason, ReportUser $user): CommercialCommissionClosure
    {
        $this->assertClosableScope($scope);
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw ValidationException::withMessages(['reason' => 'El motivo de reapertura es obligatorio y debe ser suficientemente descriptivo.']);
        }

        return DB::transaction(function () use ($month, $scope, $reason, $user): CommercialCommissionClosure {
            $selected = $this->monthResolver->resolve($month);
            $this->assertScopeAvailableForMonth($scope, $selected);
            $monthKey = $selected->format('Y-m');
            if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                && $monthKey === self::EXCEPTIONAL_DELEGATIONS_MONTH) {
                $this->lockDelegationsSettlementGuard();
                $this->assertOrdinaryDelegationsNotBlockedByExceptional($scope, $monthKey);
            }
            $closure = CommercialCommissionClosure::query()->where(['month' => $monthKey, 'closure_scope' => $scope])->lockForUpdate()->first();
            if (! $closure || ! in_array($closure->status, [
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                CommercialCommissionClosure::STATUS_DEFINITIVE,
            ], true)) {
                throw ValidationException::withMessages(['month' => 'Solo se puede reabrir un bloque pendiente de aprobación o definitivo.']);
            }
            $from = $closure->status;
            $closure->update(['status' => CommercialCommissionClosure::STATUS_REOPENED, 'reopened_by' => $user->id, 'reopened_at' => now(), 'reopen_reason' => $reason]);
            $this->event($closure, 'reopened', $from, $closure->status, $user, $reason, ['closure_scope' => $scope, 'snapshot_version' => $closure->snapshot_version]);

            return $closure->fresh();
        });
    }

    /** @return array<string, mixed>|null */
    public function definitiveSnapshot(?string $month, string $scope = CommercialCommissionClosure::SCOPE_COMMERCIALS): ?array
    {
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $closure = CommercialCommissionClosure::query()
            ->where(['month' => $selected->format('Y-m'), 'closure_scope' => $scope, 'status' => CommercialCommissionClosure::STATUS_DEFINITIVE])
            ->first();

        $snapshot = $closure?->snapshots()->where('version', $closure->snapshot_version)->first();

        return $snapshot === null
            ? null
            : $this->decorateSnapshotForPresentation(
                $this->decorateApprovedSnapshot($snapshot->payload, $scope),
                $scope,
            );
    }

    /** @return array<string, mixed>|null */
    public function candidateOrDefinitiveSnapshot(?string $month, string $scope): ?array
    {
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $closure = CommercialCommissionClosure::query()
            ->where('month', $selected->format('Y-m'))
            ->where('closure_scope', $scope)
            ->whereIn('status', [CommercialCommissionClosure::STATUS_PENDING_APPROVAL, CommercialCommissionClosure::STATUS_DEFINITIVE])
            ->first();

        $snapshot = $closure?->snapshots()->where('version', $closure->snapshot_version)->first();

        if ($snapshot === null) {
            return null;
        }

        return $this->decorateSnapshotForPresentation(
            $closure->status === CommercialCommissionClosure::STATUS_DEFINITIVE
                ? $this->decorateApprovedSnapshot($snapshot->payload, $scope)
                : $snapshot->payload,
            $scope,
        );
    }

    /**
     * Resolve the only financial payload allowed into an authorized export.
     * Definitive snapshots are authoritative and never trigger a live rebuild;
     * candidates are accepted only after the same server-side validation used
     * by approval. A live payload is a last resort for an unprepared/reopened
     * non-definitive month and is never used to replace a frozen closure.
     *
     * @return array{ready: bool, month: string, source: string, payload: array<string, mixed>, issues: array<int, string>, closure: array<string, mixed>|null}
     */
    public function financialExportPayload(?string $month): array
    {
        $selected = $this->monthResolver->resolve($month);
        $monthKey = $selected->format('Y-m');
        $closure = CommercialCommissionClosure::query()
            ->where(['month' => $monthKey, 'closure_scope' => CommercialCommissionClosure::SCOPE_FINANCIALS])
            ->first();
        $snapshot = $closure?->snapshots()->where('version', $closure->snapshot_version)->first();
        $closurePayload = $closure === null ? null : [
            'status' => $closure->status,
            'snapshot_version' => (int) $closure->snapshot_version,
            'data_cutoff_at' => $closure->data_cutoff_at?->toIso8601String(),
        ];

        if ($closure?->status === CommercialCommissionClosure::STATUS_DEFINITIVE) {
            if ($snapshot === null || ! is_array($snapshot->payload) || ! is_array($snapshot->payload['financials'] ?? null)) {
                return $this->unavailableFinancialExport(
                    $monthKey,
                    ['El cierre financiero definitivo no contiene un snapshot utilizable.'],
                    $closurePayload,
                );
            }
            if (data_get($snapshot->payload, 'financials.ready') !== true
                || filled(data_get($snapshot->payload, 'financials.issues', []))) {
                return $this->unavailableFinancialExport(
                    $monthKey,
                    ['El snapshot financiero definitivo no acredita un cálculo económico certificable.'],
                    $closurePayload,
                );
            }
            if (! $this->financialPayloadIsPresentable($snapshot->payload['financials'])) {
                return $this->unavailableFinancialExport(
                    $monthKey,
                    ['El snapshot financiero definitivo contiene importes incompletos y no se puede presentar como económico.'],
                    $closurePayload,
                );
            }

            return [
                'ready' => true,
                'month' => $monthKey,
                'source' => 'definitive_snapshot',
                'payload' => $snapshot->payload['financials'],
                'issues' => [],
                'closure' => $closurePayload,
            ];
        }

        if ($closure?->status === CommercialCommissionClosure::STATUS_PENDING_APPROVAL) {
            if ($snapshot === null || ! is_array($snapshot->payload) || ! is_array($snapshot->payload['financials'] ?? null)) {
                return $this->unavailableFinancialExport(
                    $monthKey,
                    ['El candidato financiero no contiene un snapshot utilizable.'],
                    $closurePayload,
                );
            }

            try {
                if (! collect($this->componentsFor(CommercialCommissionClosure::SCOPE_FINANCIALS, $monthKey))
                    ->every(fn (string $component): bool => data_get($closure->component_statuses, $component, false) === true)) {
                    throw ValidationException::withMessages([
                        'snapshot' => 'El candidato financiero mantiene fuentes pendientes de verificación.',
                    ]);
                }
                $this->assertCandidateEconomicIntegrity($snapshot, $monthKey, CommercialCommissionClosure::SCOPE_FINANCIALS);
                if (data_get($snapshot->payload, 'financials.ready') !== true
                    || filled(data_get($snapshot->payload, 'financials.issues', []))) {
                    throw ValidationException::withMessages([
                        'snapshot' => 'El candidato financiero no es certificable económicamente.',
                    ]);
                }
                if (! $this->financialPayloadIsPresentable($snapshot->payload['financials'])) {
                    throw ValidationException::withMessages([
                        'snapshot' => 'El candidato financiero contiene importes incompletos y no se puede presentar como económico.',
                    ]);
                }
            } catch (ValidationException $exception) {
                return $this->unavailableFinancialExport(
                    $monthKey,
                    collect($exception->errors())->flatten()->map(fn (mixed $issue): string => trim((string) $issue))->filter()->values()->all(),
                    $closurePayload,
                );
            }

            return [
                'ready' => true,
                'month' => $monthKey,
                'source' => 'candidate_snapshot',
                'payload' => $snapshot->payload['financials'],
                'issues' => [],
                'closure' => $closurePayload,
            ];
        }

        $live = $this->financials->build($monthKey);
        if (($live['ready'] ?? false) !== true || filled($live['issues'] ?? [])) {
            return $this->unavailableFinancialExport(
                $monthKey,
                collect($live['issues'] ?? [])->map(fn (mixed $issue): string => trim((string) $issue))->filter()->values()->all(),
                $closurePayload,
            );
        }
        if (! $this->financialPayloadIsPresentable($live)) {
            return $this->unavailableFinancialExport(
                $monthKey,
                ['El cálculo financiero live contiene importes incompletos y no se puede presentar como económico.'],
                $closurePayload,
            );
        }

        return [
            'ready' => true,
            'month' => $monthKey,
            'source' => 'live_provisional',
            'payload' => $live,
            'issues' => [],
            'closure' => $closurePayload,
        ];
    }

    /** @param array<int, string> $issues */
    private function unavailableFinancialExport(string $month, array $issues, ?array $closure): array
    {
        $issues = collect($issues)->map(fn (mixed $issue): string => trim((string) $issue))->filter()->unique()->values()->all();

        return [
            'ready' => false,
            'month' => $month,
            'source' => 'unavailable',
            'payload' => [],
            'issues' => $issues === [] ? ['Financieros no dispone de un cálculo económico certificable para el periodo seleccionado.'] : $issues,
            'closure' => $closure,
        ];
    }

    /** @param array<string, mixed> $payload */
    private function financialPayloadIsPresentable(array $payload): bool
    {
        return collect($payload['summary_rows'] ?? [])
            ->every(fn (mixed $row): bool => is_array($row)
                && is_numeric($row['final_commission'] ?? null))
            && collect($payload['detail_rows'] ?? [])
                ->every(fn (mixed $row): bool => is_array($row)
                    && (($row['financial_data_complete'] ?? true) === true)
                    && collect([
                        'amount_total',
                        'amount_financed',
                        'financial_commission',
                        'financial_discount',
                        'premium_guarantee',
                    ])->every(fn (string $field): bool => ! array_key_exists($field, $row)
                        || is_numeric($row[$field])));
    }

    /**
     * Add display-only authorized amounts to a copy of the snapshot. The
     * persisted payload remains the original technical evidence, including
     * NULL totals and source statuses.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function decorateSnapshotForPresentation(array $payload, string $scope): array
    {
        if ($scope !== CommercialCommissionClosure::SCOPE_DELEGATIONS) {
            return $payload;
        }

        $authorization = data_get($payload, 'delegations.closure_authorization');
        if (! is_array($authorization)
            || ($authorization['mode'] ?? null) !== 'historical_incidents_authorized') {
            return $payload;
        }

        $acceptedTotals = is_array($authorization['accepted_totals'] ?? null)
            ? $authorization['accepted_totals']
            : (is_array($authorization['accepted_operational_totals'] ?? null)
                ? $authorization['accepted_operational_totals']
                : []);
        $historicalStoreKeys = is_array($authorization['historical_store_keys'] ?? null)
            ? array_fill_keys(array_map('strval', $authorization['historical_store_keys']), true)
            : array_fill_keys(array_map('strval', array_keys($acceptedTotals)), true);
        $payload['delegations']['delegation_rows'] = collect($payload['delegations']['delegation_rows'] ?? [])
            ->map(function (mixed $row) use ($acceptedTotals, $historicalStoreKeys): mixed {
                if (! is_array($row)) {
                    return $row;
                }

                $storeKey = (string) ($row['store_manager_target_key'] ?? '');
                $accepted = $acceptedTotals[$storeKey] ?? null;
                if (! isset($historicalStoreKeys[$storeKey]) || ! is_numeric($accepted)) {
                    return $row;
                }

                return [
                    ...$row,
                    'store_manager_authorized_operational_total' => round((float) $accepted, 2),
                    'store_manager_display_total' => round((float) $accepted, 2),
                    'store_manager_display_status_code' => 'authorized_historical',
                    'store_manager_display_status_label' => 'Autorizada históricamente',
                ];
            })
            ->values()
            ->all();
        $payload['delegations']['authorized_operational_total'] = is_numeric($authorization['accepted_operational_total'] ?? null)
            ? round((float) $authorization['accepted_operational_total'], 2)
            : null;
        $payload['delegations']['economic_status'] = 'authorized_historical_pending_approval';

        return $payload;
    }

    /**
     * Returns publication blockers for a financial candidate created from
     * December 2026 onwards. Historical snapshots deliberately remain
     * readable/exportable with their legacy payload shape.
     *
     * @param  array<string, mixed>  $dashboard
     * @return array<int, string>
     */
    public function financialDashboardIntegrityIssues(array $dashboard, string $month): array
    {
        $classificationConfig = config('commercial_commissions.financial_vehicle_classification', []);
        $classificationEffectiveFrom = CarbonImmutable::parse(
            (string) data_get($classificationConfig, 'effective_from', '2026-12-01'),
            config('app.timezone'),
        )->startOfMonth();
        $monthStart = CarbonImmutable::parse($month.'-01', config('app.timezone'))->startOfMonth();

        if ($monthStart->lt($classificationEffectiveFrom)) {
            return [];
        }

        $issues = [];
        $diagnostics = $dashboard['diagnostics'] ?? null;
        if (($dashboard['ready'] ?? false) !== true) {
            $issues[] = 'El candidato financiero no está listo para publicarse.';
        }
        if (! is_array($dashboard['issues'] ?? null) || $dashboard['issues'] !== []) {
            $issues[] = 'El candidato financiero conserva incidencias de integridad pendientes.';
        }
        if (! is_array($dashboard['summary_rows'] ?? null)) {
            $issues[] = 'El candidato financiero no contiene un resumen económico íntegro.';
        }
        if (! is_array($dashboard['segment_summary_rows'] ?? null)) {
            $issues[] = 'El candidato financiero no contiene el desglose VN/VO exigido desde diciembre de 2026.';
        }
        if (! is_array($diagnostics)
            || ($diagnostics['vehicle_classification_required'] ?? false) !== true
            || ($diagnostics['vehicle_classification_contract_verified'] ?? false) !== true) {
            $issues[] = 'El candidato financiero no acredita el contrato verificado de clasificación VN/VO.';
        }
        if (! (bool) data_get($classificationConfig, 'contract_verified', false)) {
            $issues[] = 'La configuración vigente mantiene desactivada la verificación del contrato de clasificación VN/VO.';
        }
        $classificationReviewCount = is_array($diagnostics)
            ? $diagnostics['vehicle_classification_review_operations_count'] ?? null
            : null;
        $attributionReviewCount = is_array($diagnostics)
            ? $diagnostics['attribution_review_operations_count'] ?? null
            : null;
        if (! is_numeric($classificationReviewCount)
            || ! is_numeric($attributionReviewCount)
            || (int) $classificationReviewCount < 0
            || (int) $attributionReviewCount < 0) {
            $issues[] = 'El candidato financiero no contiene los contadores de revisión VN/VO y atribución temporal.';
        } elseif ((int) $classificationReviewCount > 0 || (int) $attributionReviewCount > 0) {
            $issues[] = 'El candidato financiero contiene operaciones aún pendientes de revisión VN/VO o atribución.';
        }

        return $issues === []
            ? []
            : array_values(array_unique([
                'El candidato financiero debe prepararse de nuevo antes de aprobarse o publicarse.',
                ...$issues,
            ]));
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function decorateApprovedSnapshot(array $payload, string $scope): array
    {
        if ($scope !== CommercialCommissionClosure::SCOPE_DELEGATIONS
            || ! isset($payload['delegations']['delegation_rows'])
            || ! is_array($payload['delegations']['delegation_rows'])) {
            return $payload;
        }

        $payload['delegations']['delegation_rows'] = collect($payload['delegations']['delegation_rows'])
            ->map(function (mixed $row): mixed {
                if (! is_array($row)
                    || ($row['store_manager_plan'] ?? null) !== 'october_2026'
                    || ($row['store_manager_status'] ?? null) !== 'calculated'
                    || ! is_numeric($row['total_commission'] ?? null)) {
                    return $row;
                }

                return [
                    ...$row,
                    'store_manager_display_status_code' => 'definitive',
                    'store_manager_display_status_label' => 'Definitiva',
                ];
            })
            ->values()
            ->all();

        return $payload;
    }

    public function nextOpenMonth(?string $requested = null, string $scope = CommercialCommissionClosure::SCOPE_COMMERCIALS): string
    {
        $this->assertClosableScope($scope);
        $month = $this->monthResolver->resolve($requested);
        $this->assertScopeAvailableForMonth($scope, $month);
        for ($attempt = 0; $attempt < 120; $attempt++) {
            $status = CommercialCommissionClosure::query()->where(['month' => $month->format('Y-m'), 'closure_scope' => $scope])->value('status');
            if ($status !== CommercialCommissionClosure::STATUS_DEFINITIVE) {
                return $month->format('Y-m');
            }
            $month = $month->addMonthNoOverflow();
        }
        throw ValidationException::withMessages(['application_month' => 'No se encontró un mes económico abierto.']);
    }

    /** @return array<string, mixed> */
    public function approvalSummary(?string $month, string $scope): array
    {
        $this->assertClosableScope($scope);
        $monthKey = $this->monthResolver->resolve($month)->format('Y-m');
        $status = $this->status($monthKey, $scope);
        $snapshot = $this->candidateOrDefinitiveSnapshot($monthKey, $scope);
        $dashboard = $snapshot !== null
            ? $this->dashboardFromSnapshot($snapshot, $scope)
            : $this->buildLiveDashboard($monthKey, $scope, false);

        return [
            'scope' => $scope,
            'label' => $this->scopeLabel($scope),
            'month' => $monthKey,
            'final_total' => $this->finalTotal($dashboard, $scope),
            'status' => $status,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function approvalOverview(?string $month, ?string $knownScope = null, ?array $knownDashboard = null, ?array $allowedScopes = null): array
    {
        $monthKey = $this->monthResolver->resolve($month)->format('Y-m');

        return collect($this->availableScopes($monthKey))->filter(fn (string $scope): bool => $allowedScopes === null || in_array($scope, $allowedScopes, true))->map(function (string $scope) use ($monthKey): array {
            $status = $this->status($monthKey, $scope);
            $dashboard = null;

            if ($status['is_prepared'] && in_array($status['status'], [CommercialCommissionClosure::STATUS_PENDING_APPROVAL, CommercialCommissionClosure::STATUS_DEFINITIVE], true)) {
                $snapshot = $this->candidateOrDefinitiveSnapshot($monthKey, $scope);
                $dashboard = $snapshot === null ? null : $this->dashboardFromSnapshot($snapshot, $scope);
            }

            return [
                'scope' => $scope,
                'label' => $this->scopeLabel($scope),
                'month' => $monthKey,
                'final_total' => $dashboard === null ? null : $this->finalTotal($dashboard, $scope),
                'status' => $status,
                'alerts' => $scope === CommercialCommissionClosure::SCOPE_DELEGATIONS && $dashboard !== null
                    ? $this->delegationManagerAlerts($dashboard, $monthKey)
                    : [],
            ];
        })->values()->all();
    }

    /**
     * Build the single management view used by the dashboard.
     *
     * This deliberately reads closure metadata and already prepared snapshots
     * only. It never builds all live dashboards just to render the status card.
     * The active dashboard is still accepted so Administration can inspect the
     * current source readiness and prepare only the block that is open.
     *
     * @param  array<int, string>  $approvalScopes
     * @return array<int, array<string, mixed>>
     */
    public function managementOverview(
        ?string $month,
        bool $canPrepare,
        array $approvalScopes = [],
        ?string $knownScope = null,
        ?array $knownDashboard = null,
        ?array $knownExceptionalOverview = null,
    ): array {
        $monthKey = $this->monthResolver->resolve($month)->format('Y-m');
        $availableScopes = $this->availableScopes($monthKey);
        $visibleScopes = $canPrepare
            ? $availableScopes
            : array_values(array_intersect($availableScopes, $approvalScopes));

        return collect($availableScopes)
            ->filter(fn (string $scope): bool => in_array($scope, $visibleScopes, true))
            ->map(function (string $scope) use ($monthKey, $canPrepare, $approvalScopes, $knownScope, $knownDashboard, $knownExceptionalOverview): array {
                $status = $this->status($monthKey, $scope);
                $exceptional = $scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                    && $monthKey === self::EXCEPTIONAL_DELEGATIONS_MONTH
                    && is_array($knownExceptionalOverview)
                    ? $knownExceptionalOverview
                    : null;
                $snapshotModel = null;
                $snapshotDashboard = null;
                $snapshotStatuses = [];

                if ($status['is_prepared'] && in_array($status['status'], [
                    CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                    CommercialCommissionClosure::STATUS_DEFINITIVE,
                ], true)) {
                    $closure = CommercialCommissionClosure::query()
                        ->where(['month' => $monthKey, 'closure_scope' => $scope])
                        ->first();
                    $snapshotModel = $closure?->snapshots()->where('version', $closure->snapshot_version)->first();
                    $snapshotDashboard = is_array($snapshotModel?->payload)
                        ? $this->dashboardFromSnapshot($snapshotModel->payload, $scope)
                        : null;
                    $snapshotStatuses = is_array($status['component_statuses'] ?? null)
                        ? $status['component_statuses']
                        : [];
                }
                if ($exceptional !== null && is_array($exceptional['snapshot_dashboard'] ?? null)) {
                    $snapshotDashboard = $exceptional['snapshot_dashboard'];
                    $snapshotStatuses = is_array($exceptional['closure']['component_statuses'] ?? null)
                        ? $exceptional['closure']['component_statuses']
                        : [];
                }

                $readiness = $canPrepare && $knownScope === $scope && $knownDashboard !== null
                    ? $this->sourceReadiness->inspect($scope, $monthKey, $knownDashboard)
                    : null;
                $isCandidate = $status['status'] === CommercialCommissionClosure::STATUS_PENDING_APPROVAL;
                $candidateFormulaVersion = $snapshotModel?->formula_version;
                $hasCandidateSnapshot = $snapshotModel !== null;
                $requiredComponentsReady = ! $isCandidate
                    || collect($this->componentsFor($scope, $monthKey))->every(
                        fn (string $component): bool => data_get($snapshotStatuses, $component, false) === true,
                    );
                $formulaCompatible = ! $isCandidate
                    || ($hasCandidateSnapshot && $this->isCandidateFormulaCompatible(
                        (string) $candidateFormulaVersion,
                        $monthKey,
                        $scope,
                        $snapshotDashboard,
                    ));
                $candidateIntegrityValid = ! $isCandidate;
                $candidateBlockingMessage = null;

                if ($isCandidate && ! $hasCandidateSnapshot) {
                    $candidateBlockingMessage = 'No existe el snapshot candidato preparado. Debe prepararse de nuevo.';
                } elseif ($isCandidate && ! $requiredComponentsReady) {
                    $candidateBlockingMessage = 'Faltan componentes confirmados para este candidato. Debe prepararse de nuevo.';
                } elseif ($isCandidate && ! $formulaCompatible) {
                    $candidateBlockingMessage = 'El candidato usa una versión de reglas incompatible con el periodo. Debe prepararse de nuevo.';
                } elseif ($isCandidate) {
                    try {
                        $this->assertCandidateEconomicIntegrity($snapshotModel, $monthKey, $scope);
                        $candidateIntegrityValid = true;
                    } catch (ValidationException) {
                        $candidateBlockingMessage = 'El candidato no cumple la integridad económica requerida. Debe prepararse de nuevo.';
                    }
                }
                $candidateReady = ! $isCandidate
                    || ($hasCandidateSnapshot && $requiredComponentsReady && $formulaCompatible && $candidateIntegrityValid);
                $hasApprovalPermission = in_array($scope, $approvalScopes, true);
                $snapshotAuthorization = is_array($snapshotDashboard)
                    ? data_get($snapshotDashboard, 'closure_authorization')
                    : null;
                if ($exceptional !== null) {
                    $snapshotAuthorization = is_array($exceptional['authorization'] ?? null)
                        ? $exceptional['authorization']
                        : ['mode' => 'exceptional_historical_authorization'];
                    $isCandidate = ($exceptional['status'] ?? null) === CommercialCommissionClosure::STATUS_PENDING_APPROVAL;
                    $hasCandidateSnapshot = true;
                    $candidateReady = $exceptional['can_approve'] ?? $isCandidate;
                }
                $historicalAuthorizationAvailable = $this->historicalAuthorizationAvailable(
                    $scope,
                    is_array($snapshotDashboard)
                        ? $snapshotDashboard
                        : ($knownScope === $scope ? $knownDashboard : null),
                    $readiness,
                );
                $incidentSummary = $exceptional !== null
                    ? $this->exceptionalIncidentSummary($exceptional)
                    : $this->incidentSummary($readiness, $scope, $knownDashboard);
                $effectiveState = $this->managementEffectiveState(
                    $exceptional !== null
                        && ($exceptional['status'] ?? 'unprepared') !== 'unprepared'
                        ? ['is_prepared' => true, 'status' => $exceptional['status'] ?? null]
                        : $status,
                    $readiness,
                    $snapshotAuthorization,
                    $historicalAuthorizationAvailable,
                );

                return [
                    'scope' => $scope,
                    'label' => $this->scopeLabel($scope),
                    'month' => $monthKey,
                    'status' => $status,
                    'readiness' => $readiness,
                    'prepared_source_state' => $snapshotModel?->source_state ?? [],
                    'component_statuses' => $snapshotStatuses,
                    'final_total' => $exceptional !== null
                        ? (is_numeric($exceptional['proposed_visible_total'] ?? null) ? (float) $exceptional['proposed_visible_total'] : null)
                        : (is_array($snapshotDashboard)
                        ? $this->finalTotal($snapshotDashboard, $scope)
                        : null),
                    'alerts' => is_array($snapshotDashboard) && $scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                        ? $this->delegationManagerAlerts($snapshotDashboard, $monthKey)
                        : [],
                    'approval_permission' => $hasApprovalPermission,
                    'can_approve' => $exceptional !== null
                        ? ($exceptional['can_approve'] ?? false)
                        : ($hasApprovalPermission && $isCandidate && $candidateReady),
                    'candidate_ready' => $candidateReady,
                    'candidate_snapshot_exists' => $hasCandidateSnapshot,
                    'candidate_formula_version' => $candidateFormulaVersion,
                    'candidate_integrity_valid' => $candidateIntegrityValid,
                    'required_components_ready' => $requiredComponentsReady,
                    'formula_compatible' => $formulaCompatible,
                    'formula_blocking_message' => $formulaCompatible ? null : $candidateBlockingMessage,
                    'candidate_blocking_message' => $candidateBlockingMessage,
                    'effective_status_code' => $effectiveState['code'],
                    'effective_status_label' => $effectiveState['label'],
                    'source_status_code' => $readiness === null
                        ? 'not_checked'
                        : (($readiness['blocking'] ?? []) === [] ? 'verified' : 'pending'),
                    'source_status_label' => $readiness === null
                        ? 'Pendiente de verificación'
                        : ((($readiness['blocking'] ?? []) === []) ? 'Fuentes verificadas' : 'Fuentes pendientes'),
                    'historical_authorization' => is_array($snapshotAuthorization) ? $snapshotAuthorization : null,
                    'historical_authorization_available' => $historicalAuthorizationAvailable,
                    'dataset_fingerprint' => $knownScope === $scope && is_array($knownDashboard)
                        && $scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                        ? $this->exceptionalDatasetFingerprint($knownDashboard)
                        : null,
                    'incident_summary' => $incidentSummary,
                    'exceptional' => $exceptional,
                    'effective_exceptional' => $exceptional !== null,
                ];
            })
            ->values()
            ->all();
    }

    /** @param array<string, mixed>|null $dashboard
     * @param  array<string, mixed>|null  $readiness
     */
    private function historicalAuthorizationAvailable(string $scope, ?array $dashboard, ?array $readiness): bool
    {
        if ($scope !== CommercialCommissionClosure::SCOPE_DELEGATIONS
            || ! is_array($dashboard)
            || ! is_array($readiness)
            || ($readiness['blocking'] ?? []) === []
            || filled($dashboard['issues'] ?? [])
            || filled($dashboard['delegation_global_issues'] ?? [])
            || filled($readiness['global_issues'] ?? [])) {
            return false;
        }

        $rawRows = collect($dashboard['delegation_rows'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->values();
        $rowKeys = $rawRows->map(fn (array $row): string => trim((string) ($row['store_manager_target_key'] ?? '')));
        if ($rawRows->isEmpty()
            || $rowKeys->contains('')
            || $rowKeys->unique()->count() !== $rowKeys->count()) {
            return false;
        }
        $rows = $rawRows->keyBy(fn (array $row): string => trim((string) ($row['store_manager_target_key'] ?? '')));
        $details = collect($readiness['blocking_details'] ?? [])
            ->filter(fn (mixed $detail): bool => is_array($detail))
            ->values();
        if ($rows->isEmpty() || $details->isEmpty()) {
            return false;
        }

        $seenKeys = [];
        foreach ($details as $detail) {
            if (($detail['type'] ?? null) !== 'local_store_manager') {
                return false;
            }
            $storeKey = trim((string) ($detail['store_key'] ?? ''));
            if ($storeKey === '' || isset($seenKeys[$storeKey]) || ! $rows->has($storeKey)) {
                return false;
            }
            $seenKeys[$storeKey] = true;
            if (! $this->isAuthorizedExceptionalLocalReadinessRow($rows->get($storeKey), false)) {
                return false;
            }
        }

        $detailMessages = $details
            ->pluck('message')
            ->map(fn (mixed $message): string => trim((string) $message))
            ->filter()
            ->unique();
        if (collect($readiness['blocking'] ?? [])
            ->map(fn (mixed $message): string => trim((string) $message))
            ->filter()
            ->reject(fn (string $message): bool => $detailMessages->contains($message))
            ->isNotEmpty()) {
            return false;
        }

        return collect($rows)->every(function (array $row) use ($seenKeys): bool {
            $storeKey = trim((string) ($row['store_manager_target_key'] ?? ''));

            return isset($seenKeys[$storeKey]) || $this->isCalculatedStoreManagerRow($row);
        });
    }

    /** @param array<string, mixed> $row */
    private function isCalculatedStoreManagerRow(array $row): bool
    {
        if (($row['store_manager_plan'] ?? null) !== 'october_2026'
            || ($row['store_manager_status'] ?? null) !== 'calculated'
            || ($row['store_manager_status_code'] ?? null) !== 'calculated'
            || ($row['store_manager_local_status_code'] ?? null) !== 'calculated'
            || ! is_numeric($row['total_commission'] ?? null)) {
            return false;
        }

        foreach ([
            'store_manager_issues',
            'store_manager_certification_issues',
            'store_manager_economic_issues',
            'store_manager_membership_issues',
            'store_manager_blocking_membership_issues',
            'store_manager_uncertainty_issues',
            'store_manager_blocking_uncertainty_issues',
            'store_manager_operational_issues',
            'store_manager_identity_issues',
            'store_manager_global_issues',
        ] as $field) {
            if (collect($row[$field] ?? [])->filter()->isNotEmpty()) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed>|null $readiness */
    private function incidentSummary(?array $readiness, string $scope, ?array $dashboard): array
    {
        if (! is_array($readiness)) {
            return [
                'count' => 0,
                'affected_delegations' => 0,
                'blocking_count' => 0,
                'historical_authorizable_count' => 0,
                'warning_count' => 0,
            ];
        }

        $details = collect($readiness['blocking_details'] ?? [])
            ->filter(fn (mixed $detail): bool => is_array($detail))
            ->values();
        $historical = $scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && $this->historicalAuthorizationAvailable($scope, $dashboard, $readiness);
        $historicalCount = $historical
            ? $details->filter(fn (array $detail): bool => ($detail['type'] ?? null) === 'local_store_manager')->count()
            : 0;

        return [
            'count' => $details->count() + count(array_unique(array_filter(array_map('strval', $readiness['warnings'] ?? [])))),
            'affected_delegations' => $details->pluck('delegation')->filter()->unique()->count(),
            'blocking_count' => max(0, $details->count() - $historicalCount),
            'historical_authorizable_count' => $historicalCount,
            'warning_count' => count(array_unique(array_filter(array_map('strval', $readiness['warnings'] ?? [])))),
        ];
    }

    /** @param array<string, mixed> $exceptional */
    private function exceptionalIncidentSummary(array $exceptional): array
    {
        $incidents = collect($exceptional['original_incidents'] ?? [])
            ->filter(fn (mixed $incident): bool => is_array($incident))
            ->values();

        return [
            'count' => $incidents->count(),
            'affected_delegations' => $incidents->pluck('delegation')->filter()->unique()->count(),
            'blocking_count' => 0,
            'historical_authorizable_count' => $incidents->count(),
            'warning_count' => 0,
        ];
    }

    /** @param array<string, mixed> $status
     * @param  array<string, mixed>|null  $readiness
     * @param  array<string, mixed>|null  $authorization
     * @return array{code: string, label: string}
     */
    private function managementEffectiveState(
        array $status,
        ?array $readiness,
        ?array $authorization,
        bool $historicalAuthorizationAvailable,
    ): array {
        if (($status['is_prepared'] ?? false) !== true) {
            if ($readiness === null) {
                return ['code' => 'unprepared', 'label' => 'Sin preparar'];
            }
            if ($historicalAuthorizationAvailable) {
                return ['code' => 'requires_review', 'label' => 'Requiere revisión'];
            }
            if (($readiness['blocking'] ?? []) !== []) {
                return ['code' => 'sources_pending', 'label' => 'Fuentes pendientes'];
            }

            return ['code' => 'ready_to_prepare', 'label' => 'Listo para preparar'];
        }

        if (($status['status'] ?? null) === CommercialCommissionClosure::STATUS_REOPENED) {
            return ['code' => 'reopened', 'label' => 'Reabierto'];
        }

        if (($status['status'] ?? null) === CommercialCommissionClosure::STATUS_DEFINITIVE) {
            return is_array($authorization)
                ? ['code' => 'approved_with_authorized_incidents', 'label' => 'Aprobado con incidencias autorizadas']
                : ['code' => 'definitive', 'label' => 'Definitivo'];
        }

        return is_array($authorization)
            ? ['code' => 'prepared_with_authorized_incidents', 'label' => 'Preparado con incidencias autorizadas']
            : ['code' => 'prepared_pending_approval', 'label' => 'Preparado — pendiente de aprobación'];
    }

    /** @return array<int, array<string, mixed>> */
    public function preparationOverview(?string $month, ?string $knownScope = null, ?array $knownDashboard = null): array
    {
        $monthKey = $this->monthResolver->resolve($month)->format('Y-m');

        return collect($this->availableScopes($monthKey))->map(function (string $scope) use ($monthKey, $knownScope, $knownDashboard): array {
            $status = $this->status($monthKey, $scope);
            $snapshotModel = null;
            if ($status['is_prepared'] && in_array($status['status'], [
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL,
                CommercialCommissionClosure::STATUS_DEFINITIVE,
            ], true)) {
                $closure = CommercialCommissionClosure::query()->where(['month' => $monthKey, 'closure_scope' => $scope])->first();
                $snapshotModel = $closure?->snapshots()->where('version', $closure->snapshot_version)->first();
            }
            $readiness = $knownScope === $scope && $knownDashboard !== null
                ? $this->sourceReadiness->inspect($scope, $monthKey, $knownDashboard)
                : null;

            return [
                'scope' => $scope,
                'label' => $this->scopeLabel($scope),
                'month' => $monthKey,
                'status' => $status,
                'readiness' => $readiness,
                'prepared_source_state' => $snapshotModel?->source_state ?? [],
                'final_total' => $snapshotModel === null
                    ? null
                    : $this->finalTotal($this->dashboardFromSnapshot($snapshotModel->payload, $scope), $scope),
                'formula_compatible' => $status['status'] !== CommercialCommissionClosure::STATUS_PENDING_APPROVAL
                    || ($snapshotModel !== null && $this->isCandidateFormulaCompatible(
                        (string) $snapshotModel->formula_version,
                        $monthKey,
                        $scope,
                        $this->dashboardFromSnapshot($snapshotModel->payload, $scope),
                    )),
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    public function buildLiveDashboard(string $month, string $scope, bool $includeDetails = true): array
    {
        $this->assertClosableScope($scope);

        return match ($scope) {
            CommercialCommissionClosure::SCOPE_COMMERCIALS => $this->commercials->build($month, true, false, $includeDetails),
            CommercialCommissionClosure::SCOPE_DELEGATIONS => $this->commercials->build($month, false, true, false),
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => $this->areaManager->build($month),
            CommercialCommissionClosure::SCOPE_FINANCIALS => $this->financials->build($month),
            CommercialCommissionClosure::SCOPE_CALL_CENTER => $this->callCenter->build($month, includeDetails: $includeDetails),
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => $this->contactCenter->build($month, includeDetails: $includeDetails),
        };
    }

    /** @return array{dashboard: array<string, mixed>, issues: array<int, string>, data_cutoff_at: CarbonImmutable, source_state: array<string, mixed>, readiness: array<string, mixed>} */
    private function buildSnapshotPayload(string $month, string $scope): array
    {
        $capturedAt = CarbonImmutable::now(config('app.timezone'));
        $dashboard = match ($scope) {
            CommercialCommissionClosure::SCOPE_COMMERCIALS => [
                'commercials' => $this->buildLiveDashboard($month, $scope),
                'formula_settings' => $this->formulaConfig->forMonth($month),
                'review_audit' => $this->commercials->reviewAudit($month),
            ],
            CommercialCommissionClosure::SCOPE_DELEGATIONS => [
                'delegations' => $this->buildLiveDashboard($month, $scope),
                'formula_settings' => $this->formulaConfig->forMonth($month),
            ],
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => $this->areaManagerSnapshot($month),
            CommercialCommissionClosure::SCOPE_FINANCIALS => ['financials' => $this->buildLiveDashboard($month, $scope)],
            CommercialCommissionClosure::SCOPE_CALL_CENTER => ['call_center' => $this->buildLiveDashboard($month, $scope)],
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => $this->contactCenterSnapshot($month),
        };
        $issues = collect($dashboard)
            ->flatMap(fn (mixed $value): array => is_array($value) ? ($value['issues'] ?? []) : [])
            ->map(fn (mixed $issue): string => trim((string) $issue))
            ->filter()
            ->unique()->values()->all();
        $readiness = $this->sourceReadiness->inspect($scope, $month, $this->dashboardFromSnapshot($dashboard, $scope));
        if ($issues !== []) {
            $readiness['ready'] = false;
            $readiness['blocking'] = collect($readiness['blocking'])->merge($issues)->unique()->values()->all();
        }

        return [
            'dashboard' => $dashboard,
            'issues' => $issues,
            'data_cutoff_at' => $capturedAt,
            'source_state' => $readiness['source_state'],
            'readiness' => $readiness,
        ];
    }

    /** @return array<string, mixed> */
    private function areaManagerSnapshot(string $month): array
    {
        $byZone = ReportUser::query()->whereIn('role', [ReportUser::ROLE_AREA_MANAGER, ReportUser::LEGACY_ROLE_AREA_MANAGER_OWN_AREA])
            ->whereNotNull('area_zone')->pluck('area_zone')->unique()
            ->mapWithKeys(function (string $zoneKey) use ($month): array {
                $label = ReportUser::areaZoneLabel($zoneKey);

                return $label ? [$zoneKey => $this->areaManager->build($month, $label)] : [];
            })->all();

        return ['area_manager' => $this->areaManager->build($month), 'area_manager_by_zone' => $byZone, 'formula_settings' => $this->formulaConfig->forMonth($month)];
    }

    /** @return array<string, mixed> */
    private function statusPayload(CarbonImmutable $selected, string $scope, ?CommercialCommissionClosure $closure): array
    {
        $default = $selected->isCurrentMonth() ? CommercialCommissionClosure::STATUS_PROVISIONAL : CommercialCommissionClosure::STATUS_PENDING_APPROVAL;
        $preparedEvent = $closure?->events
            ? $closure->events
                ->whereIn('action', ['prepared', 'exceptional_prepared'])
                ->sortByDesc('created_at')
                ->first()
            : null;

        return [
            'month' => $selected->format('Y-m'), 'closure_scope' => $scope, 'status' => $closure?->status ?? $default,
            'is_prepared' => $closure !== null,
            'is_current_month' => $selected->isCurrentMonth(), 'component_statuses' => $closure?->component_statuses ?? array_fill_keys($this->componentsFor($scope, $selected->format('Y-m')), false),
            'required_components' => array_keys($this->requiredComponents($scope, $selected->format('Y-m'))),
            'component_labels' => $this->requiredComponents($scope, $selected->format('Y-m')),
            'issues' => $closure?->issues ?? [], 'data_cutoff_at' => $closure?->data_cutoff_at?->toIso8601String(),
            'formula_version' => $closure?->formula_version ?? CommercialCommissionFormulaConfigService::VERSION,
            'approved_by' => $closure?->approver ? ['id' => $closure->approver->id, 'name' => $closure->approver->name] : null,
            'approved_by_name' => $closure?->approver?->name,
            'approved_at' => $closure?->approved_at?->toIso8601String(), 'reopened_by' => $closure?->reopener ? ['id' => $closure->reopener->id, 'name' => $closure->reopener->name] : null,
            'reopened_at' => $closure?->reopened_at?->toIso8601String(), 'reopen_reason' => $closure?->reopen_reason,
            'prepared_by' => $preparedEvent?->reportUser ? ['id' => $preparedEvent->reportUser->id, 'name' => $preparedEvent->reportUser->name] : null,
            'prepared_at' => $preparedEvent?->created_at?->toIso8601String(),
            'effective_status' => $closure?->status ?? $default,
            'effective_status_label' => match ($closure?->status ?? $default) {
                CommercialCommissionClosure::STATUS_DEFINITIVE => 'Definitivo',
                CommercialCommissionClosure::STATUS_PENDING_APPROVAL => 'Preparado — pendiente de aprobación',
                CommercialCommissionClosure::STATUS_REOPENED => 'Reabierto',
                CommercialCommissionClosure::STATUS_PROVISIONAL => 'Provisional',
                default => 'Sin preparar',
            },
            'effective_closure_scope' => $scope,
            'snapshot_version' => (int) ($closure?->snapshot_version ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function dashboardFromSnapshot(array $snapshot, string $scope): array
    {
        return match ($scope) {
            CommercialCommissionClosure::SCOPE_COMMERCIALS => $snapshot['commercials'] ?? [],
            CommercialCommissionClosure::SCOPE_DELEGATIONS => $snapshot['delegations'] ?? [],
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => $snapshot['area_manager'] ?? [],
            CommercialCommissionClosure::SCOPE_FINANCIALS => $snapshot['financials'] ?? [],
            CommercialCommissionClosure::SCOPE_CALL_CENTER => $snapshot['call_center'] ?? [],
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => $snapshot['contact_center'] ?? [],
        };
    }

    private function isCandidateFormulaCompatible(
        string $candidateVersion,
        string $month,
        string $scope,
        ?array $candidateDashboard = null,
    ): bool {
        if (! in_array($scope, [
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
            CommercialCommissionClosure::SCOPE_AREA_MANAGER,
        ], true)) {
            return true;
        }

        if (! $this->formulaConfig->isEconomicFormulaVersionCompatibleForMonth(
            $candidateVersion,
            $month,
            $scope,
        )) {
            return false;
        }

        if ($scope !== CommercialCommissionClosure::SCOPE_COMMERCIALS
            || ! $this->dashboardContainsAppraiserChangePurchase($candidateDashboard)) {
            return true;
        }

        return data_get($candidateDashboard, 'appraiser_speed_rule_version')
            === CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION
            || data_get($candidateDashboard, 'diagnostics.appraiser_speed_rule_version')
                === CommercialCommissionFormulaConfigService::APPRAISER_SPEED_RULE_VERSION;
    }

    /** @param array<string, mixed>|null $dashboard */
    private function dashboardContainsAppraiserChangePurchase(?array $dashboard): bool
    {
        if (! is_array($dashboard)) {
            return false;
        }

        return collect($dashboard['summary_rows'] ?? [])->contains(function (mixed $row): bool {
            if (! is_array($row) || ($row['is_appraiser'] ?? false) !== true) {
                return false;
            }

            // Compatibility is driven by the independent speed rule only when
            // a later exit is a Cambio. A purchase count alone is not evidence
            // that the affected speed contract is present.
            return collect(data_get($row, 'details.appraiser_speed', []))->contains(function (mixed $detail): bool {
                if (! is_array($detail)) {
                    return false;
                }

                return Str::of((string) ($detail['exit_operation_type'] ?? $detail['sale_operation_type'] ?? ''))
                    ->lower()->ascii()->trim()->toString() === 'cambio';
            });
        });
    }

    /** @return array<int, string> */
    private function delegationManagerAlerts(array $dashboard, string $month): array
    {
        if (CarbonImmutable::parse($month.'-01')->lt(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))) {
            return [];
        }

        return collect($dashboard['delegation_rows'] ?? [])
            ->filter(fn (array $row): bool => (int) ($row['store_manager_distinct_count'] ?? 0) >= 2)
            ->pluck('store_manager_alert')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function finalTotal(array $dashboard, string $scope): ?float
    {
        if ($scope === CommercialCommissionClosure::SCOPE_CONTACT_CENTER
            && $this->isContactCenterRosterPlan($dashboard)
            && ! $this->hasCertifiableContactCenterTotals($dashboard)) {
            return null;
        }

        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && filled($dashboard['delegation_global_issues'] ?? [])) {
            return null;
        }

        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && is_numeric(data_get($dashboard, 'closure_authorization.accepted_operational_total'))) {
            return round((float) data_get($dashboard, 'closure_authorization.accepted_operational_total'), 2);
        }

        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && collect($dashboard['delegation_rows'] ?? [])->contains(fn (array $row): bool => ($row['store_manager_plan'] ?? null) === 'october_2026' && ! is_numeric($row['total_commission'] ?? null))) {
            return null;
        }

        return round((float) match ($scope) {
            CommercialCommissionClosure::SCOPE_COMMERCIALS => collect($dashboard['summary_rows'] ?? [])->sum('final_commission'),
            CommercialCommissionClosure::SCOPE_DELEGATIONS => collect($dashboard['delegation_rows'] ?? [])->sum('total_commission'),
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => collect($dashboard['summary_rows'] ?? [])->sum('final_total')
                + (float) data_get($dashboard, 'commercial_director.final_total', 0),
            CommercialCommissionClosure::SCOPE_FINANCIALS => collect($dashboard['summary_rows'] ?? [])->sum('final_commission'),
            CommercialCommissionClosure::SCOPE_CALL_CENTER => collect($dashboard['summary_rows'] ?? [])->sum('final_total'),
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => collect($dashboard['summary_rows'] ?? [])->sum('final_total')
                + (float) data_get($dashboard, 'responsible_contact_center.final_total', 0),
        }, 2);
    }

    /** @return array<string, mixed> */
    private function contactCenterSnapshot(string $month): array
    {
        $contactCenter = $this->buildLiveDashboard($month, CommercialCommissionClosure::SCOPE_CONTACT_CENTER);

        return [
            'contact_center' => $contactCenter,
            'formula_settings' => $contactCenter['formula_settings'] ?? [],
        ];
    }

    private function assertCandidateEconomicIntegrity(CommercialCommissionSnapshot $candidate, string $month, string $scope): void
    {
        $dashboard = $this->dashboardFromSnapshot($candidate->payload, $scope);
        if (in_array($scope, [
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
            CommercialCommissionClosure::SCOPE_AREA_MANAGER,
        ], true)
            && ! $this->isCandidateFormulaCompatible(
                (string) $candidate->formula_version,
                $month,
                $scope,
                $dashboard,
            )) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato económico no incorpora la versión de reglas vigente para su periodo y ámbito. Debe prepararse de nuevo.',
            ]);
        }

        if ($scope === CommercialCommissionClosure::SCOPE_FINANCIALS) {
            $issues = $this->financialDashboardIntegrityIssues(
                $this->dashboardFromSnapshot($candidate->payload, $scope),
                $month,
            );
            if ($issues !== []) {
                throw ValidationException::withMessages([
                    'snapshot' => 'El candidato financiero debe prepararse de nuevo antes de aprobarse: '.implode(' ', $issues),
                ]);
            }

            return;
        }

        if ($scope === CommercialCommissionClosure::SCOPE_COMMERCIALS) {
            $this->assertCommercialDashboardEconomicIntegrity(
                $dashboard,
            );
        }

        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && CarbonImmutable::parse($month.'-01')->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))) {
            $delegationDashboard = $this->dashboardFromSnapshot($candidate->payload, $scope);
            $authorization = data_get($delegationDashboard, 'closure_authorization');
            if (is_array($authorization) && ($authorization['mode'] ?? null) === 'historical_incidents_authorized') {
                $this->assertAuthorizedStoreManagerDashboardEconomicIntegrity(
                    $delegationDashboard,
                    $month,
                    $candidate->formula_version,
                    $authorization,
                );
            } else {
                $this->assertStoreManagerDashboardEconomicIntegrity(
                    $delegationDashboard,
                    $month,
                    $candidate->formula_version,
                );
            }
        }

        if ($scope !== CommercialCommissionClosure::SCOPE_CONTACT_CENTER
            || CarbonImmutable::parse($month.'-01')->lt(CarbonImmutable::parse('2026-09-01'))) {
            return;
        }

        $dashboard = $this->dashboardFromSnapshot($candidate->payload, $scope);
        if (! $this->isContactCenterRosterPlan($dashboard) || ! $this->hasCertifiableContactCenterTotals($dashboard)) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato Contact Center no contiene un cálculo económico certificable. Debe prepararse de nuevo.',
            ]);
        }

        $target = data_get($candidate->payload, 'formula_settings.company_delivery_target');
        if (! is_int($target) || $target <= 0) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato Contact Center no contiene un objetivo de compañía congelado válido.',
            ]);
        }

        $targetsMatch = collect($dashboard['summary_rows'] ?? [])
            ->every(fn (array $row): bool => ($row['company_delivery_target'] ?? null) === $target)
            && data_get($dashboard, 'responsible_contact_center.company_delivery_target') === $target;
        if (! $targetsMatch) {
            throw ValidationException::withMessages([
                'snapshot' => 'El objetivo congelado no coincide con los importes del candidato Contact Center.',
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function buildExceptionalDelegationsCandidate(string $month, array $dashboard): array
    {
        $readiness = $this->sourceReadiness->inspect(CommercialCommissionClosure::SCOPE_DELEGATIONS, $month, $dashboard);
        $blocking = [];
        $originalIncidents = [];
        $incidentKeys = [];
        $addIncident = static function (?string $delegation, string $type, mixed $message) use (&$originalIncidents, &$incidentKeys): void {
            $message = trim((string) $message);
            if ($message === '') {
                return;
            }
            $key = ($delegation ?? '').'|'.$type.'|'.$message;
            if (isset($incidentKeys[$key])) {
                return;
            }
            $incidentKeys[$key] = true;
            $originalIncidents[] = [
                'delegation' => $delegation,
                'type' => $type,
                'message' => $message,
            ];
        };
        $addBlocking = static function (mixed $message) use (&$blocking): void {
            $message = trim((string) $message);
            if ($message !== '') {
                $blocking[] = $message;
            }
        };

        $structuredReadinessDetails = collect($readiness['blocking_details'] ?? [])
            ->filter(fn (mixed $detail): bool => is_array($detail) && trim((string) ($detail['message'] ?? '')) !== '')
            ->values();
        if ($structuredReadinessDetails->isNotEmpty()) {
            $structuredMessages = $structuredReadinessDetails
                ->pluck('message')
                ->map(fn (mixed $message): string => trim((string) $message))
                ->unique()
                ->values();
            foreach ($structuredReadinessDetails as $detail) {
                $message = trim((string) $detail['message']);
                $type = match ($detail['type'] ?? null) {
                    'source' => 'readiness_source',
                    'global_reconciliation' => 'readiness_global',
                    'local_store_manager' => 'readiness_local',
                    default => 'readiness',
                };
                $delegation = ($detail['type'] ?? null) === 'local_store_manager'
                    ? (string) ($detail['delegation'] ?? '')
                    : null;
                $addIncident($delegation !== '' ? $delegation : null, $type, $message);

                if (($detail['type'] ?? null) !== 'local_store_manager') {
                    $addBlocking($message);

                    continue;
                }

                $row = collect($dashboard['delegation_rows'] ?? [])->first(function (mixed $candidate) use ($detail): bool {
                    if (! is_array($candidate)) {
                        return false;
                    }

                    $candidateKey = trim((string) ($candidate['store_manager_target_key'] ?? ''));
                    $detailKey = trim((string) ($detail['store_key'] ?? ''));
                    if ($detailKey !== '' && $candidateKey === $detailKey) {
                        return true;
                    }

                    return trim((string) ($candidate['delegation_name'] ?? '')) === trim((string) ($detail['delegation'] ?? ''));
                });
                // November 2026 has its own extraordinary, explicitly
                // authorized settlement contract. It preserves the original
                // operational proposal and historical incidents; the stricter
                // beneficiary/operational contract is reserved for ordinary
                // closures from the effective plan date onward.
                if (! is_array($row) || ! $this->isAuthorizedExceptionalLocalReadinessRow($row, true, false)) {
                    $addBlocking($message);
                }
            }

            foreach (($readiness['blocking'] ?? []) as $message) {
                $message = trim((string) $message);
                if ($message !== '' && ! $structuredMessages->contains($message)) {
                    $addIncident(null, 'readiness_unclassified', $message);
                    $addBlocking($message);
                }
            }
        } else {
            foreach (($readiness['components'] ?? []) as $component) {
                if (($component['blocking'] ?? false) === true) {
                    $message = $component['message'] ?? 'Fuente requerida no verificada.';
                    $addIncident(null, 'readiness', $message);
                    if (! $this->isHistoricalAccreditationIssue((string) $message)) {
                        $addBlocking($message);
                    }
                }
            }
            foreach (($readiness['blocking'] ?? []) as $message) {
                $addIncident(null, 'readiness', $message);
                if (! $this->isHistoricalAccreditationIssue((string) $message)) {
                    $addBlocking($message);
                }
            }
        }
        foreach (($readiness['warnings'] ?? []) as $message) {
            $addIncident(null, 'warning', $message);
        }

        foreach (($dashboard['delegation_global_issues'] ?? []) as $message) {
            $addIncident(null, 'global_reconciliation', $message);
            $addBlocking($message);
        }
        foreach (($dashboard['issues'] ?? []) as $message) {
            $addIncident(null, 'dashboard', $message);
            $addBlocking($message);
        }

        $targets = $this->canonicalTargetDefinitions($this->storeManagerTargets->forMonth($month));
        $dashboardTargets = $this->canonicalTargetDefinitions($dashboard['store_manager_targets'] ?? []);
        $targetKeys = array_values(array_map('strval', array_column($targets, 'store_key')));
        $dashboardTargetKeys = array_values(array_map('strval', array_column($dashboardTargets, 'store_key')));
        $rows = is_array($dashboard['delegation_rows'] ?? null) ? $dashboard['delegation_rows'] : [];
        $rowKeys = array_values(array_map(static fn (mixed $row): string => is_array($row) ? trim((string) ($row['store_manager_target_key'] ?? '')) : '', $rows));
        $sortedTargetKeys = $targetKeys;
        $sortedDashboardTargetKeys = $dashboardTargetKeys;
        $sortedRowKeys = $rowKeys;
        sort($sortedTargetKeys);
        sort($sortedDashboardTargetKeys);
        sort($sortedRowKeys);

        if ($targets === []) {
            $addBlocking('No existen objetivos persistidos y autorizados para noviembre de 2026.');
        }
        if ($targets !== $dashboardTargets) {
            $addBlocking('Los objetivos congelados del dashboard no coinciden con los objetivos autorizados persistidos.');
        }
        if ($rows === []
            || count($rows) !== count($targets)
            || count($rowKeys) !== count(array_unique($rowKeys))
            || in_array('', $rowKeys, true)
            || $sortedRowKeys !== $sortedTargetKeys
            || $sortedDashboardTargetKeys !== $sortedTargetKeys) {
            $addBlocking('El dashboard no contiene exactamente una fila auditable por cada delegación objetivo autorizada.');
        }

        $acceptedRows = [];
        $acceptedTotal = 0.0;
        $hasUnknownAmount = false;
        $provisionalCount = 0;
        $castellonRows = [];
        $reconciliation = data_get($dashboard, 'diagnostics.store_manager_economic_reconciliation', []);
        if (filled($reconciliation['issues_by_store'] ?? [])) {
            $addBlocking('La conciliación económica contiene incidencias por tienda no autorizadas para esta preparación extraordinaria.');
        }
        if (filled($reconciliation['unassigned_pending_rows'] ?? [])) {
            $addBlocking('La conciliación económica contiene operaciones sin tienda física verificable.');
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                $addBlocking('El dashboard contiene una fila de delegación no válida.');

                continue;
            }

            $delegation = trim((string) ($row['delegation_name'] ?? ''));
            $storeKey = trim((string) ($row['store_manager_target_key'] ?? ''));
            $isCastellon = $this->isCastellonDelegation($delegation, $storeKey);
            if ($isCastellon) {
                $castellonRows[] = $row;
            }
            if ($delegation === '' || $storeKey === '') {
                $addBlocking('Existe una delegación sin identidad física o clave de objetivo.');

                continue;
            }

            foreach ([
                'store_manager_certification_issues' => 'historical_accreditation',
                'store_manager_economic_issues' => 'economic',
                'store_manager_membership_issues' => 'membership',
                'store_manager_blocking_membership_issues' => 'membership_blocking',
                'store_manager_uncertainty_issues' => 'uncertainty',
                'store_manager_blocking_uncertainty_issues' => 'uncertainty_blocking',
                'store_manager_identity_issues' => 'identity',
                'store_manager_global_issues' => 'global_reconciliation',
            ] as $field => $type) {
                foreach ((array) ($row[$field] ?? []) as $message) {
                    $addIncident($delegation, $type, $message);
                }
            }

            $certificationIssues = collect($row['store_manager_certification_issues'] ?? [])
                ->map(fn (mixed $message): string => trim((string) $message))
                ->filter()
                ->values();
            if ($certificationIssues->contains(fn (string $message): bool => ! $this->isHistoricalAccreditationIssue($message))) {
                $certificationIssues
                    ->filter(fn (string $message): bool => ! $this->isHistoricalAccreditationIssue($message))
                    ->each($addBlocking);
            }

            $economicIssues = collect($row['store_manager_economic_issues'] ?? [])
                ->map(fn (mixed $message): string => trim((string) $message))
                ->filter()
                ->values();
            $castellonEmptyTeamIsExplicit = $isCastellon && $this->isAuthorizedCastellonEmptyEconomicTeam($row, $economicIssues->all());
            if ($economicIssues->isNotEmpty() && ! $castellonEmptyTeamIsExplicit) {
                $economicIssues->each($addBlocking);
            }
            if (($row['store_manager_status'] ?? null) !== 'calculated'
                && $certificationIssues->isEmpty()
                && ! $castellonEmptyTeamIsExplicit) {
                $addBlocking('La delegación '.$delegation.' mantiene un estado económico pendiente sin una incidencia histórica autorizada que lo explique.');
            }
            foreach ([
                'store_manager_blocking_membership_issues',
                'store_manager_blocking_uncertainty_issues',
                'store_manager_identity_issues',
                'store_manager_global_issues',
            ] as $blockingField) {
                collect($row[$blockingField] ?? [])->each($addBlocking);
            }
            if (($row['store_manager_status_code'] ?? null) === 'pending_reconciliation'
                || ($row['store_manager_global_status'] ?? null) === 'with_issues') {
                $addBlocking('La delegación '.$delegation.' mantiene una incidencia global de conciliación.');
            }
            if ($castellonEmptyTeamIsExplicit) {
                $addIncident($delegation, 'authorized_castellon_exception', $row['store_manager_economic_team_empty_reason'] ?? 'Equipo económico vacío pendiente autorizado expresamente para revisión extraordinaria.');
            }

            $visible = $this->exceptionalVisibleAmount($row);
            if ($visible === null) {
                $hasUnknownAmount = true;
                $addIncident($delegation, 'unknown_amount', 'La delegación no tiene importe visible propuesto.');
                $addBlocking('La delegación '.$delegation.' no tiene un importe visible propuesto verificable.');
            } else {
                $acceptedTotal += $visible['value'];
                if ($visible['category'] === 'operational_provisional') {
                    $provisionalCount++;
                }
            }
            $acceptedRows[] = [
                'store_key' => $storeKey,
                'delegation' => $delegation,
                'category' => $visible['category'] ?? 'unknown',
                'visible_amount' => $visible['value'] ?? null,
                'source_field' => $visible['source_field'] ?? null,
                'original_amounts' => $this->exceptionalOriginalAmounts($row),
                'original_status' => [
                    'store_manager_status' => $row['store_manager_status'] ?? null,
                    'store_manager_status_code' => $row['store_manager_status_code'] ?? null,
                    'store_manager_operational_status' => $row['store_manager_operational_status'] ?? null,
                    'store_manager_economic_team_status' => $row['store_manager_economic_team_status'] ?? null,
                ],
            ];
        }

        if (count($castellonRows) !== 1) {
            $addBlocking('Debe existir exactamente una identidad física de Castellón para confirmar su importe extraordinario.');
        }
        if ($hasUnknownAmount) {
            $addBlocking('No se puede determinar el importe completo propuesto de todas las delegaciones.');
        }

        $dataCutoffAt = CarbonImmutable::now(config('app.timezone'));

        return [
            'dashboard' => $dashboard,
            'readiness' => $readiness,
            'source_state' => $readiness['source_state'] ?? [],
            'dataset_fingerprint' => $this->exceptionalDatasetFingerprint($dashboard),
            'data_cutoff_at' => $dataCutoffAt,
            'original_incidents' => array_values($originalIncidents),
            'accepted_amounts' => [
                'rows' => $acceptedRows,
                'total' => $hasUnknownAmount ? null : round($acceptedTotal, 2),
                'count' => count($acceptedRows),
                'provisional_count' => $provisionalCount,
            ],
            'accepted_total' => $hasUnknownAmount ? null : round($acceptedTotal, 2),
            'requires_provisional_confirmation' => $provisionalCount > 0,
            'requires_castellon_confirmation' => true,
            'blocking' => array_values(array_unique($blocking)),
        ];
    }

    /** @param array<string, mixed> $candidate */
    private function assertExceptionalCandidateReady(array $candidate, bool $acceptProvisionalAmounts, bool $acceptCastellon): void
    {
        $errors = $candidate['blocking'] ?? [];
        if (($candidate['accepted_total'] ?? null) === null) {
            $errors[] = 'El importe completo propuesto no está determinado para todas las delegaciones.';
        }
        if (($candidate['requires_provisional_confirmation'] ?? false) === true && ! $acceptProvisionalAmounts) {
            $errors[] = 'Debe aceptarse explícitamente el importe provisional propuesto.';
        }
        if (($candidate['requires_castellon_confirmation'] ?? false) === true && ! $acceptCastellon) {
            $errors[] = 'Debe confirmarse explícitamente el importe propuesto para Castellón.';
        }
        $errors = array_values(array_unique(array_filter(array_map('strval', $errors))));
        if ($errors !== []) {
            throw ValidationException::withMessages(['exceptional' => $errors]);
        }
    }

    /** @return array<string, mixed> */
    private function assertExceptionalSnapshotIntegrity(CommercialCommissionSnapshot $snapshot, string $month): array
    {
        if (! $this->isCandidateFormulaCompatible(
            (string) $snapshot->formula_version,
            $month,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
        )) {
            throw ValidationException::withMessages(['snapshot' => 'El snapshot extraordinario usa una versión de reglas incompatible con noviembre de 2026.']);
        }
        $payload = $snapshot->payload;
        $dashboard = is_array($payload) ? ($payload['delegations'] ?? null) : null;
        $exceptional = is_array($payload) ? ($payload['exceptional'] ?? null) : null;
        $accepted = is_array($exceptional) ? ($exceptional['accepted_amounts'] ?? null) : null;
        if (! is_array($dashboard)
            || ! is_array($exceptional)
            || ($exceptional['mode'] ?? null) !== self::EXCEPTIONAL_SETTLEMENT_MODE
            || ($exceptional['month'] ?? null) !== $month
            || ! is_array($accepted)
            || ! is_array($accepted['rows'] ?? null)) {
            throw ValidationException::withMessages(['snapshot' => 'El snapshot extraordinario no contiene un contrato íntegro e inmutable.']);
        }
        $storedFingerprint = is_string($exceptional['dataset_fingerprint'] ?? null)
            ? strtolower($exceptional['dataset_fingerprint'])
            : '';
        $currentFingerprint = $this->exceptionalDatasetFingerprint($dashboard);
        if ($storedFingerprint === '' || ! hash_equals($currentFingerprint, $storedFingerprint)) {
            throw ValidationException::withMessages(['snapshot' => 'La huella del dataset extraordinario no coincide con sus importes, identidades, objetivos o incidencias congelados.']);
        }
        $rows = is_array($dashboard['delegation_rows'] ?? null) ? $dashboard['delegation_rows'] : [];
        $byKey = collect($rows)
            ->filter(fn (mixed $row): bool => is_array($row))
            ->keyBy(fn (array $row): string => (string) ($row['store_manager_target_key'] ?? ''));
        $acceptedRows = $accepted['rows'];
        if ($rows === [] || count($acceptedRows) !== count($rows) || $byKey->keys()->contains('')) {
            throw ValidationException::withMessages(['snapshot' => 'El snapshot extraordinario no contiene una fila aceptada por cada delegación física.']);
        }
        $recomputedTotal = 0.0;
        $seenKeys = [];
        foreach ($acceptedRows as $acceptedRow) {
            if (! is_array($acceptedRow)) {
                throw ValidationException::withMessages(['snapshot' => 'El desglose de importes aceptados no es válido.']);
            }
            $storeKey = (string) ($acceptedRow['store_key'] ?? '');
            if ($storeKey === '' || isset($seenKeys[$storeKey]) || ! $byKey->has($storeKey)) {
                throw ValidationException::withMessages(['snapshot' => 'El desglose de importes aceptados contiene una identidad física duplicada o desconocida.']);
            }
            $seenKeys[$storeKey] = true;
            $row = $byKey->get($storeKey);
            $visible = $this->exceptionalVisibleAmount($row);
            if ($visible === null
                || ! $this->sameEconomicValue($acceptedRow['visible_amount'] ?? null, $visible['value'])
                || ($acceptedRow['category'] ?? null) !== $visible['category']
                || ($acceptedRow['source_field'] ?? null) !== $visible['source_field']
                || ($acceptedRow['original_amounts'] ?? null) !== $this->exceptionalOriginalAmounts($row)) {
                throw ValidationException::withMessages(['snapshot' => 'El importe aceptado ya no coincide con los componentes originales congelados.']);
            }
            $recomputedTotal += $visible['value'];
        }
        if (! is_numeric($accepted['total'] ?? null) || abs((float) $accepted['total'] - round($recomputedTotal, 2)) > 0.009) {
            throw ValidationException::withMessages(['snapshot' => 'El total aceptado no coincide con el desglose congelado.']);
        }
        if (count($seenKeys) !== count($rows)) {
            throw ValidationException::withMessages(['snapshot' => 'El snapshot extraordinario contiene delegaciones no aceptadas o duplicadas.']);
        }

        return $accepted;
    }

    /** @param array<string, mixed> $row
     * @return array{value: float, category: string, source_field: string}|null
     */
    private function exceptionalVisibleAmount(array $row): ?array
    {
        if (is_numeric($row['total_commission'] ?? null)) {
            return ['value' => round((float) $row['total_commission'], 2), 'category' => 'calculated', 'source_field' => 'total_commission'];
        }
        if (is_numeric($row['store_manager_operational_total'] ?? null)) {
            return ['value' => round((float) $row['store_manager_operational_total'], 2), 'category' => 'operational_provisional', 'source_field' => 'store_manager_operational_total'];
        }
        if (is_numeric($row['store_manager_partial_estimate_total'] ?? null)) {
            return ['value' => max(0.0, round((float) $row['store_manager_partial_estimate_total'], 2)), 'category' => 'partial_estimate', 'source_field' => 'store_manager_partial_estimate_total'];
        }
        if (is_numeric($row['store_manager_partial_total'] ?? null)) {
            return ['value' => max(0.0, round((float) $row['store_manager_partial_total'], 2)), 'category' => 'partial_estimate', 'source_field' => 'store_manager_partial_total'];
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function exceptionalOriginalAmounts(array $row): array
    {
        return collect([
            'total_commission',
            'total_bruto',
            'total_final',
            'total_commission_local_provisional',
            'store_manager_operational_total',
            'store_manager_partial_total',
            'store_manager_partial_estimate_total',
        ])->mapWithKeys(fn (string $field): array => [$field => array_key_exists($field, $row) ? $row[$field] : null])->all();
    }

    private function sameEconomicValue(mixed $left, mixed $right): bool
    {
        if ($left === null || $right === null) {
            return $left === null && $right === null;
        }
        if (is_numeric($left) && is_numeric($right)) {
            return abs((float) $left - (float) $right) < 0.009;
        }

        return (string) $left === (string) $right;
    }

    private function isCastellonDelegation(string $delegation, string $storeKey): bool
    {
        $value = Str::ascii(mb_strtolower($delegation.' '.$storeKey));

        return Str::contains($value, 'castellon');
    }

    /** @param array<int, string> $economicIssues */
    private function isAuthorizedCastellonEmptyEconomicTeam(array $row, array $economicIssues): bool
    {
        if (($row['store_manager_economic_team_status'] ?? null) !== 'empty_pending'
            || $economicIssues === []
            || ! is_numeric($row['store_manager_partial_total'] ?? null)) {
            return false;
        }

        $reason = Str::ascii(mb_strtolower((string) ($row['store_manager_economic_team_empty_reason'] ?? '')));

        return Str::contains($reason, 'equipo economico vacio pendiente')
            && collect($economicIssues)->every(fn (string $issue): bool => Str::contains(Str::ascii(mb_strtolower($issue)), 'equipo economico vacio pendiente'));
    }

    private function normalizeExceptionalIssue(string $issue): string
    {
        return preg_replace(
            '/\s+/',
            ' ',
            trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::ascii(mb_strtolower($issue)))),
        ) ?? '';
    }

    private function sameExceptionalIssue(string $left, string $right): bool
    {
        return $this->normalizeExceptionalIssue($left) === $this->normalizeExceptionalIssue($right);
    }

    private function isHistoricalAccreditationIssue(string $issue): bool
    {
        $normalized = $this->normalizeExceptionalIssue($issue);

        return $normalized === 'la adscripcion del equipo contiene evidencia no verificada cada intervalo debe quedar acreditado'
            || (bool) preg_match('/^el usuario salesforce [a-z0-9]+ no tiene cobertura historica verificada continua para el periodo$/', $normalized)
            || $normalized === 'la confirmacion de cierre no acredita retrospectivamente la cobertura completa del mes'
            || $normalized === 'la asignacion provisional de cierre no acredita retrospectivamente la cobertura completa del mes'
            || $normalized === 'la adscripcion historica no contiene miembros verificables'
            || $normalized === 'adscripcion historica del equipo no verificada para el periodo'
            || $normalized === 'el responsable procede de la ultima observacion local y no acredita retrospectivamente todo el mes'
            || $normalized === 'el historial del responsable de tienda no esta verificado';
    }

    /**
     * Accept only the reusable historical-accreditation path. Economic,
     * identity, reconciliation, unknown-amount and source blocks remain
     * fail-closed. Castellón's November-only exception is deliberately not
     * eligible here.
     *
     * @param  array<string, mixed>  $dashboard
     * @param  array<string, mixed>  $readiness
     * @param  array<string, mixed>|null  $authorization
     * @return array<string, mixed>|null
     */
    private function resolveHistoricalAuthorization(
        string $scope,
        string $month,
        array $dashboard,
        array $readiness,
        ?array $authorization,
        ReportUser $user,
    ): ?array {
        if ($authorization === null) {
            return null;
        }

        if ($scope !== CommercialCommissionClosure::SCOPE_DELEGATIONS) {
            throw ValidationException::withMessages([
                'authorization' => 'La aceptación histórica solo está disponible para incidencias autorizables de Delegaciones.',
            ]);
        }

        if (($authorization['accept_historical_incidents'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'accept_historical_incidents' => 'Debe aceptarse expresamente el conjunto de incidencias históricas mostrado.',
            ]);
        }

        $reason = trim((string) ($authorization['authorization_reason'] ?? ''));
        $reference = trim((string) ($authorization['authorization_reference'] ?? ''));
        $fingerprint = strtolower(trim((string) ($authorization['dataset_fingerprint'] ?? '')));
        if (mb_strlen($reason) < 10 || $reference === '') {
            throw ValidationException::withMessages([
                'authorization' => 'La justificación y la referencia de autorización son obligatorias.',
            ]);
        }
        if (! preg_match('/\A[a-f0-9]{64}\z/i', $fingerprint)
            || ! hash_equals($this->exceptionalDatasetFingerprint($dashboard), $fingerprint)) {
            throw ValidationException::withMessages([
                'dataset' => 'El dataset económico mostrado ha cambiado. Revise las incidencias y vuelva a preparar.',
            ]);
        }

        if (filled($dashboard['issues'] ?? []) || filled($dashboard['delegation_global_issues'] ?? [])) {
            throw ValidationException::withMessages([
                'authorization' => 'Las incidencias globales de conciliación no son autorizables por este flujo.',
            ]);
        }

        $details = collect($readiness['blocking_details'] ?? [])
            ->filter(fn (mixed $detail): bool => is_array($detail))
            ->values();
        $rawRows = collect($dashboard['delegation_rows'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->values();
        $rowKeys = $rawRows->map(fn (array $row): string => trim((string) ($row['store_manager_target_key'] ?? '')));
        if ($details->isEmpty()
            || $rawRows->isEmpty()
            || $rowKeys->contains('')
            || $rowKeys->unique()->count() !== $rowKeys->count()) {
            throw ValidationException::withMessages([
                'authorization' => 'No existe un conjunto estructurado de incidencias históricas con identidades físicas únicas que pueda aceptarse.',
            ]);
        }
        $rows = $rawRows
            ->keyBy(fn (array $row): string => trim((string) ($row['store_manager_target_key'] ?? '')));
        $detailMessages = $details
            ->pluck('message')
            ->map(fn (mixed $message): string => trim((string) $message))
            ->filter()
            ->unique();
        if (collect($readiness['blocking'] ?? [])
            ->map(fn (mixed $message): string => trim((string) $message))
            ->filter()
            ->reject(fn (string $message): bool => $detailMessages->contains($message))
            ->isNotEmpty()) {
            throw ValidationException::withMessages([
                'authorization' => 'El cierre contiene bloqueos de origen o globales que no pueden autorizarse como incidencias históricas locales.',
            ]);
        }

        $seenKeys = [];
        $historicalOperationalTotals = [];
        $incidents = $details->map(function (array $detail) use ($rows, &$seenKeys, &$historicalOperationalTotals): array {
            if (($detail['type'] ?? null) !== 'local_store_manager') {
                throw ValidationException::withMessages([
                    'authorization' => 'Solo las incidencias históricas locales de responsable pueden aceptarse.',
                ]);
            }

            $storeKey = trim((string) ($detail['store_key'] ?? ''));
            if ($storeKey === '' || isset($seenKeys[$storeKey]) || ! $rows->has($storeKey)) {
                throw ValidationException::withMessages([
                    'authorization' => 'La incidencia histórica no tiene una identidad física única y verificable.',
                ]);
            }
            $seenKeys[$storeKey] = true;
            $row = $rows->get($storeKey);
            if (! $this->isAuthorizedExceptionalLocalReadinessRow($row, false)) {
                throw ValidationException::withMessages([
                    'authorization' => 'La incidencia de '.$storeKey.' contiene causas económicas, de identidad o no reconocidas.',
                ]);
            }
            $historicalOperationalTotals[$storeKey] = round((float) $row['store_manager_operational_total'], 2);

            return [
                'type' => 'historical_accreditation',
                'delegation' => $detail['delegation'] ?? ($row['delegation_name'] ?? $storeKey),
                'store_key' => $storeKey,
                'message' => trim((string) ($detail['message'] ?? '')),
                'underlying' => $detail['underlying'] ?? [],
            ];
        })->all();

        $calculatedRows = $rows->reject(fn (array $row, string $storeKey): bool => isset($seenKeys[$storeKey]));
        if ($details->count() !== count($seenKeys)
            || $calculatedRows->contains(fn (array $row): bool => ! $this->isCalculatedStoreManagerRow($row))) {
            throw ValidationException::withMessages([
                'authorization' => 'Cada fila no afectada debe estar calculada y cada incidencia histórica debe tener evidencia operativa completa antes de autorizar el cierre mixto.',
            ]);
        }

        $acceptedTotals = $rows->mapWithKeys(function (array $row, string $storeKey) use ($historicalOperationalTotals): array {
            $amount = isset($historicalOperationalTotals[$storeKey])
                ? $historicalOperationalTotals[$storeKey]
                : ($row['total_commission'] ?? null);
            if (! is_numeric($amount)) {
                throw ValidationException::withMessages([
                    'authorization' => 'La fila '.$storeKey.' no contiene un importe económico único y verificable.',
                ]);
            }

            return [$storeKey => round((float) $amount, 2)];
        })->all();
        $acceptedOperationalTotal = round(array_sum($acceptedTotals), 2);

        return [
            'mode' => 'historical_incidents_authorized',
            'scope' => $scope,
            'month' => $month,
            'reason' => $reason,
            'reference' => $reference,
            'dataset_fingerprint' => $fingerprint,
            'incidents' => $incidents,
            'prepared_by' => ['id' => $user->id, 'name' => $user->name],
            'prepared_at' => now()->toIso8601String(),
            // Keep the historical field name for existing consumers, but make
            // its contract explicit: one accepted amount per physical row,
            // using operational evidence only for historical rows and the
            // already-calculated total for ordinary rows.
            'accepted_operational_totals' => $acceptedTotals,
            'accepted_totals' => $acceptedTotals,
            'historical_operational_totals' => $historicalOperationalTotals,
            'historical_store_keys' => array_values(array_keys($historicalOperationalTotals)),
            'accepted_operational_total' => $acceptedOperationalTotal,
            'accepted_total' => $acceptedOperationalTotal,
        ];
    }

    private function isAuthorizedExceptionalLocalReadinessRow(
        array $row,
        bool $allowCastellonException = true,
        bool $requireOperationalContract = true,
    ): bool {
        // Historical accreditation may replace technical certification, never
        // the operational evidence itself. Every accepted row must therefore
        // have a complete operational total and an identified beneficiary.
        $isCastellon = $this->isCastellonDelegation(
            (string) ($row['delegation_name'] ?? ''),
            (string) ($row['store_manager_target_key'] ?? ''),
        );
        $requiresOperationalContract = $requireOperationalContract && ! ($allowCastellonException && $isCastellon);
        if ($requiresOperationalContract
            && (($row['store_manager_operational_complete'] ?? false) !== true
            || ! is_numeric($row['store_manager_operational_total'] ?? null)
            || blank($row['store_manager_salesforce_user_id'] ?? null)
            || blank($row['store_manager_name'] ?? null)
            || in_array($row['store_manager_identity_status'] ?? null, ['conflict', 'unresolved', 'ambiguous'], true)
            || collect($row['store_manager_identity_issues'] ?? [])->filter()->isNotEmpty()
            || (is_numeric($row['total_commission'] ?? null)
                && abs((float) $row['total_commission'] - (float) $row['store_manager_operational_total']) > 0.009))) {
            return false;
        }

        $certificationIssues = collect($row['store_manager_certification_issues'] ?? [])
            ->map(fn (mixed $issue): string => trim((string) $issue))
            ->filter()
            ->values();
        if ($certificationIssues->contains(fn (string $issue): bool => ! $this->isHistoricalAccreditationIssue($issue))) {
            return false;
        }

        $economicIssues = collect($row['store_manager_economic_issues'] ?? [])
            ->map(fn (mixed $issue): string => trim((string) $issue))
            ->filter()
            ->values();
        $castellonEmptyTeamIsAuthorized = $allowCastellonException && $isCastellon
            && $this->isAuthorizedCastellonEmptyEconomicTeam($row, $economicIssues->all());

        $aggregatedIssues = collect($row['store_manager_issues'] ?? [])
            ->map(fn (mixed $issue): string => trim((string) $issue))
            ->filter()
            ->values();
        foreach ($aggregatedIssues as $issue) {
            $isMirroredHistoricalIssue = $this->isHistoricalAccreditationIssue($issue)
                && $certificationIssues->contains(fn (string $structuredIssue): bool => $this->sameExceptionalIssue($issue, $structuredIssue));
            $isMirroredCastellonEconomicIssue = $castellonEmptyTeamIsAuthorized
                && $economicIssues->contains(fn (string $structuredIssue): bool => $this->sameExceptionalIssue($issue, $structuredIssue));

            if (! $isMirroredHistoricalIssue && ! $isMirroredCastellonEconomicIssue) {
                return false;
            }
        }

        $allowedOperationalIssues = [
            'la confirmacion de cierre no acredita retrospectivamente la cobertura completa del mes',
            'la asignacion provisional de cierre no acredita retrospectivamente la cobertura completa del mes',
        ];
        $operationalIssues = collect($row['store_manager_operational_issues'] ?? [])
            ->map(fn (mixed $issue): string => trim((string) $issue))
            ->filter()
            ->values();
        foreach ($operationalIssues as $issue) {
            $normalizedIssue = $this->normalizeExceptionalIssue($issue);
            $isAuthorizedOperationalIssue = in_array($normalizedIssue, $allowedOperationalIssues, true)
                && $this->isHistoricalAccreditationIssue($issue)
                && $certificationIssues->contains(fn (string $structuredIssue): bool => $this->sameExceptionalIssue($issue, $structuredIssue))
                && $aggregatedIssues->contains(fn (string $aggregatedIssue): bool => $this->sameExceptionalIssue($issue, $aggregatedIssue));

            if (! $isAuthorizedOperationalIssue) {
                return false;
            }
        }

        foreach ([
            'store_manager_membership_issues',
            'store_manager_blocking_membership_issues',
            'store_manager_uncertainty_issues',
            'store_manager_blocking_uncertainty_issues',
            'store_manager_identity_issues',
            'store_manager_global_issues',
        ] as $field) {
            if (collect($row[$field] ?? [])->map(fn (mixed $issue): string => trim((string) $issue))->filter()->isNotEmpty()) {
                return false;
            }
        }

        if ($isCastellon && $allowCastellonException) {
            return $castellonEmptyTeamIsAuthorized;
        }

        return $economicIssues->isEmpty() && $certificationIssues->isNotEmpty();
    }

    private function lockDelegationsSettlementGuard(): CommercialCommissionApprover
    {
        $assignment = CommercialCommissionApprover::query()
            ->where('closure_scope', CommercialCommissionClosure::SCOPE_DELEGATIONS)
            ->lockForUpdate()
            ->first();
        if ($assignment === null) {
            throw ValidationException::withMessages([
                'concurrency' => 'No existe la fila de control de Delegaciones necesaria para serializar los cierres ordinario y extraordinario.',
            ]);
        }

        return $assignment;
    }

    private function assertOrdinaryDelegationsNotBlockedByExceptional(string $scope, string $month): void
    {
        if ($scope !== CommercialCommissionClosure::SCOPE_DELEGATIONS
            || $month !== self::EXCEPTIONAL_DELEGATIONS_MONTH) {
            return;
        }

        $exceptional = CommercialCommissionClosure::query()
            ->where([
                'month' => $month,
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL,
            ])
            ->first();
        if ($exceptional !== null) {
            throw ValidationException::withMessages([
                'closure_scope' => 'Existe una liquidación extraordinaria de Delegaciones para noviembre de 2026; no se puede preparar, aprobar ni reabrir un cierre ordinario incompatible.',
            ]);
        }
    }

    private function assertNoOrdinaryDelegationsForExceptional(string $month): void
    {
        $ordinary = CommercialCommissionClosure::query()
            ->where([
                'month' => $month,
                'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            ])
            ->first();
        if ($ordinary !== null) {
            throw ValidationException::withMessages([
                'closure_scope' => 'Existe un candidato o cierre ordinario de Delegaciones para noviembre de 2026; la liquidación extraordinaria no puede coexistir con él.',
            ]);
        }
    }

    private function canonicalizeFingerprintValue(mixed $value): mixed
    {
        if (is_int($value) || is_float($value)) {
            if (is_float($value) && ! is_finite($value)) {
                return (string) $value;
            }

            $normalized = rtrim(rtrim(number_format((float) $value, 12, '.', ''), '0'), '.');

            return $normalized === '-0' || $normalized === '' ? '0' : $normalized;
        }

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalizeFingerprintValue($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonicalizeFingerprintValue($item), $value);
    }

    private function canonicalAdjustmentSalesforceId(mixed $value): string
    {
        $value = trim((string) $value);

        return strlen($value) === 18 ? strtolower($value) : $value;
    }

    private function normalizeAdjustmentPlate(mixed $value): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string) $value) ?? '');
    }

    private function normalizeAdjustmentRecordType(mixed $value): string
    {
        return Str::of((string) $value)->lower()->ascii()->trim()->toString();
    }

    private function snapshotAppraiserSpeedDetailMatchesPurchase(
        array $detail,
        string $month,
        string $beneficiaryId,
        string $purchaseId,
        string $plate,
    ): bool {
        if ($this->canonicalAdjustmentSalesforceId($detail['owner_id'] ?? '') !== $beneficiaryId
            || $this->canonicalAdjustmentSalesforceId($detail['purchase_opportunity_id'] ?? '') !== $purchaseId
            || $this->normalizeAdjustmentPlate($detail['vehicle_plate'] ?? '') !== $plate
            || ! is_numeric($detail['commission_amount'] ?? null)
            || blank($detail['purchase_date'] ?? null)) {
            return false;
        }

        try {
            return CarbonImmutable::parse((string) $detail['purchase_date'])->format('Y-m') === $month;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function snapshotAppraiserSpeedDetailEvidence(array $detail): array
    {
        return [
            'owner_id' => (string) ($detail['owner_id'] ?? ''),
            'purchase_opportunity_id' => (string) ($detail['purchase_opportunity_id'] ?? ''),
            'sale_opportunity_id' => $detail['sale_opportunity_id'] ?? null,
            'vehicle_plate' => $this->normalizeAdjustmentPlate($detail['vehicle_plate'] ?? ''),
            'purchase_date' => (string) ($detail['purchase_date'] ?? ''),
            'sale_date' => $detail['sale_date'] ?? null,
            'days_to_sale' => $detail['days_to_sale'] ?? null,
            'commission_amount' => round((float) $detail['commission_amount'], 2),
        ];
    }

    private function historicalChangeEvidenceIsValid(
        array $evidence,
        string $month,
        string $beneficiaryId,
        string $purchaseId,
        string $exitId,
        string $plate,
    ): bool {
        if (($evidence['source'] ?? null) !== 'local_salesforce_opportunities'
            || $this->canonicalAdjustmentSalesforceId(data_get($evidence, 'beneficiary.salesforce_id')) !== $beneficiaryId
            || $this->canonicalAdjustmentSalesforceId(data_get($evidence, 'purchase.salesforce_id')) !== $purchaseId
            || $this->canonicalAdjustmentSalesforceId(data_get($evidence, 'exit.salesforce_id')) !== $exitId
            || $this->normalizeAdjustmentPlate($evidence['vehicle_plate'] ?? '') !== $plate
            || $this->normalizeAdjustmentRecordType(data_get($evidence, 'exit.record_type')) !== 'cambio'
            || ! is_numeric($evidence['days_to_sale'] ?? null)
            || ! is_numeric($evidence['expected_amount'] ?? null)) {
            return false;
        }

        try {
            $purchaseDate = CarbonImmutable::parse((string) data_get($evidence, 'purchase.signed_date'))->startOfDay();
            $exitDate = CarbonImmutable::parse((string) data_get($evidence, 'exit.signed_date'))->startOfDay();
        } catch (\Throwable) {
            return false;
        }

        return $purchaseDate->format('Y-m') === $month
            && $exitDate->greaterThan($purchaseDate)
            && abs($purchaseDate->diffInDays($exitDate) - (float) $evidence['days_to_sale']) < 0.001;
    }

    private function assertExceptionalDelegationsMonth(string $month): void
    {
        if ($month !== self::EXCEPTIONAL_DELEGATIONS_MONTH) {
            throw ValidationException::withMessages(['month' => 'La preparación extraordinaria solo está autorizada para noviembre de 2026.']);
        }
    }

    /** @return array<string, mixed> */
    private function exceptionalStatusPayload(CommercialCommissionClosure $closure): array
    {
        $preparedEvent = $closure->events
            ->where('action', 'exceptional_prepared')
            ->sortByDesc('created_at')
            ->first();

        return [
            'month' => $closure->month,
            'closure_scope' => $closure->closure_scope,
            'status' => $closure->status,
            'is_prepared' => true,
            'component_statuses' => $closure->component_statuses ?? [],
            'issues' => $closure->issues ?? [],
            'data_cutoff_at' => $closure->data_cutoff_at?->toIso8601String(),
            'formula_version' => $closure->formula_version,
            'approved_by' => $closure->approver ? ['id' => $closure->approver->id, 'name' => $closure->approver->name] : null,
            'approved_at' => $closure->approved_at?->toIso8601String(),
            'prepared_by' => $preparedEvent?->reportUser ? ['id' => $preparedEvent->reportUser->id, 'name' => $preparedEvent->reportUser->name] : null,
            'prepared_at' => $preparedEvent?->created_at?->toIso8601String(),
            'snapshot_version' => (int) $closure->snapshot_version,
        ];
    }

    /** @param array<string, mixed> $dashboard */
    private function assertCommercialDashboardEconomicIntegrity(array $dashboard): void
    {
        $rows = $dashboard['summary_rows'] ?? null;
        if (! is_array($rows)) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato de Comerciales no contiene un resumen económico íntegro.',
            ]);
        }

        $representatives = [];
        $accounts = [];

        foreach ($rows as $rawRow) {
            if (! is_array($rawRow)) {
                throw ValidationException::withMessages([
                    'snapshot' => 'El candidato de Comerciales contiene una fila económica inválida.',
                ]);
            }

            $commercialId = trim((string) ($rawRow['commercial_id'] ?? ''));
            $representativeId = trim((string) ($rawRow['economic_identity_representative_id'] ?? ''));
            $accountIds = is_array($rawRow['economic_identity_account_ids'] ?? null)
                ? array_values(array_map(
                    static fn (mixed $accountId): string => trim((string) $accountId),
                    $rawRow['economic_identity_account_ids'],
                ))
                : [];

            if ($commercialId === ''
                || $representativeId === ''
                || $commercialId !== $representativeId
                || $accountIds === []
                || in_array('', $accountIds, true)
                || count($accountIds) !== count(array_unique($accountIds))
                || ! in_array($representativeId, $accountIds, true)
                || isset($representatives[$representativeId])) {
                throw ValidationException::withMessages([
                    'snapshot' => 'El candidato de Comerciales contiene identidades económicas duplicadas o contradictorias.',
                ]);
            }

            foreach ($accountIds as $accountId) {
                if (isset($accounts[$accountId]) && $accounts[$accountId] !== $representativeId) {
                    throw ValidationException::withMessages([
                        'snapshot' => 'El candidato de Comerciales contiene una cuenta económica atribuida a más de un representante.',
                    ]);
                }

                $accounts[$accountId] = $representativeId;
            }

            $representatives[$representativeId] = true;
        }
    }

    /**
     * Validate the authorized-operational contract before the shared economic
     * arithmetic validator runs. This path is deliberately separate from
     * ordinary certification: it accepts only historical accreditation issues
     * and complete operational totals, while leaving every technical state in
     * the frozen payload unchanged.
     *
     * @param  array<string, mixed>  $dashboard
     * @param  array<string, mixed>  $authorization
     */
    private function assertAuthorizedStoreManagerDashboardEconomicIntegrity(
        array $dashboard,
        string $month,
        string $formulaVersion,
        array $authorization,
    ): void {
        $acceptedTotals = is_array($authorization['accepted_totals'] ?? null)
            ? $authorization['accepted_totals']
            : ($authorization['accepted_operational_totals'] ?? null);
        if (($authorization['mode'] ?? null) !== 'historical_incidents_authorized'
            || ! is_numeric($authorization['accepted_operational_total'] ?? null)
            || ! is_array($acceptedTotals)) {
            throw ValidationException::withMessages([
                'snapshot' => 'La autorización histórica no contiene un total operativo aceptado e inmutable.',
            ]);
        }

        if (filled($dashboard['issues'] ?? []) || filled($dashboard['delegation_global_issues'] ?? [])) {
            throw ValidationException::withMessages([
                'snapshot' => 'Las incidencias globales de conciliación no son autorizables por este flujo.',
            ]);
        }

        $rows = collect($dashboard['delegation_rows'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->keyBy(fn (array $row): string => (string) ($row['store_manager_target_key'] ?? ''));
        if ($rows->isEmpty() || $rows->keys()->contains('')) {
            throw ValidationException::withMessages([
                'snapshot' => 'El snapshot autorizado no contiene identidades físicas completas de Delegaciones.',
            ]);
        }
        $historicalStoreKeys = is_array($authorization['historical_store_keys'] ?? null)
            ? array_fill_keys(array_map('strval', $authorization['historical_store_keys']), true)
            : array_fill_keys(array_map('strval', array_keys($acceptedTotals)), true);
        if ($historicalStoreKeys === []
            || collect(array_keys($historicalStoreKeys))->contains(fn (string $storeKey): bool => ! $rows->has($storeKey))) {
            throw ValidationException::withMessages([
                'snapshot' => 'El snapshot autorizado contiene identidades históricas que no pertenecen al desglose físico congelado.',
            ]);
        }

        $recomputed = 0.0;
        foreach ($rows as $storeKey => $row) {
            $isHistorical = isset($historicalStoreKeys[$storeKey]);
            $rowAmount = $isHistorical
                ? ($row['store_manager_operational_total'] ?? null)
                : ($row['total_commission'] ?? null);
            $rowIsValid = $isHistorical
                ? $this->isAuthorizedExceptionalLocalReadinessRow($row, false)
                : $this->isCalculatedStoreManagerRow($row);
            if (! $rowIsValid
                || ! array_key_exists($storeKey, $acceptedTotals)
                || ! is_numeric($acceptedTotals[$storeKey])
                || ! is_numeric($rowAmount)
                || abs((float) $acceptedTotals[$storeKey] - (float) $rowAmount) > 0.009) {
                throw ValidationException::withMessages([
                    'snapshot' => 'El importe autorizado no coincide con la evidencia completa de la delegación '.$storeKey.'.',
                ]);
            }

            $recomputed += (float) $acceptedTotals[$storeKey];
        }

        if (count($acceptedTotals) !== $rows->count()
            || abs(round($recomputed, 2) - (float) $authorization['accepted_operational_total']) > 0.009) {
            throw ValidationException::withMessages([
                'snapshot' => 'El total operativo autorizado no coincide con el desglose físico congelado.',
            ]);
        }

        $this->assertStoreManagerDashboardEconomicIntegrity(
            $dashboard,
            $month,
            $formulaVersion,
            $historicalStoreKeys,
        );
    }

    /** @param array<string, mixed> $dashboard */
    private function assertStoreManagerDashboardEconomicIntegrity(
        array $dashboard,
        string $month,
        string $formulaVersion,
        array $historicalStoreKeys = [],
    ): void {
        if (! $this->isCandidateFormulaCompatible(
            $formulaVersion,
            $month,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
        )) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato no incorpora la versión de reglas vigente para su periodo. Debe prepararse de nuevo.',
            ]);
        }

        if (filled($dashboard['delegation_global_issues'] ?? [])) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato de jefes de tienda contiene incidencias globales de conciliación que deben resolverse antes del cierre.',
            ]);
        }

        $rows = $dashboard['delegation_rows'] ?? [];
        $frozenTargets = $dashboard['store_manager_targets'] ?? null;
        $authorizedTargets = $this->storeManagerTargets->forMonth($month);
        $reference = $this->storeManagerTargets->approvedReferenceForMonth($month);
        $frozenTargets = is_array($frozenTargets) ? $this->canonicalTargetDefinitions($frozenTargets) : [];
        $authorizedTargets = $this->canonicalTargetDefinitions($authorizedTargets);
        $referenceTargets = $reference === null ? [] : $this->canonicalTargetDefinitions($reference['targets']);
        $isOctober = $month === '2026-10';
        if ($isOctober && $reference === null) {
            throw ValidationException::withMessages([
                'snapshot' => 'La referencia aprobada de objetivos de octubre no está disponible o no es válida.',
            ]);
        }
        if ($reference !== null) {
            $referenceIsComplete = count($referenceTargets) === 34
                && $reference['delivery_total'] === 907
                && $reference['purchase_total'] === 499
                && filled($reference['source_sha256'])
                && filled($reference['source_label'])
                && collect($referenceTargets)->every(fn (array $target): bool => data_get($target, 'target_source.sha256') === $reference['source_sha256']
                    && data_get($target, 'target_source.label') === $reference['source_label']);
            if (! $referenceIsComplete || $authorizedTargets !== $referenceTargets || $frozenTargets !== $referenceTargets) {
                throw ValidationException::withMessages([
                    'snapshot' => 'Los objetivos congelados no coinciden con la referencia autorizada e inmutable del periodo.',
                ]);
            }
        } elseif ($authorizedTargets === [] || $frozenTargets !== $authorizedTargets) {
            throw ValidationException::withMessages([
                'snapshot' => 'Los objetivos congelados no coinciden con los objetivos autorizados persistidos del periodo.',
            ]);
        }

        $targetKeys = array_map('strval', array_column($frozenTargets, 'store_key'));
        $dashboardTargetKeys = $dashboard['store_manager_target_keys'] ?? null;
        $dashboardTargetKeys = is_array($dashboardTargetKeys) ? array_values(array_map('strval', $dashboardTargetKeys)) : [];
        $expectedTargetKeys = $targetKeys;
        sort($expectedTargetKeys);
        $actualDashboardTargetKeys = $dashboardTargetKeys;
        sort($actualDashboardTargetKeys);
        $expectedTargetCount = count($frozenTargets);
        $targetByKey = collect($frozenTargets)->keyBy('store_key')->all();
        $expectedStoreManagerPlan = 'october_2026';

        if (! is_array($rows)
            || $rows === []
            || $frozenTargets === []
            || $targetKeys === []
            || count($targetKeys) !== count(array_unique($targetKeys))
            || $actualDashboardTargetKeys !== $expectedTargetKeys
            || count($rows) !== count($targetKeys)
            || ($isOctober && count($targetKeys) !== 34)) {
            throw ValidationException::withMessages([
                'snapshot' => $isOctober
                    ? 'El candidato de jefes de tienda no contiene las 34 tiendas objetivo del plan vigente.'
                    : 'El candidato de jefes de tienda no contiene un conjunto íntegro de tiendas objetivo congelado.',
            ]);
        }

        $invalidRow = collect($rows)->first(function (mixed $rawRow) use ($targetKeys, $targetByKey, $expectedStoreManagerPlan, $isOctober, $month, $historicalStoreKeys): bool {
            if (! is_array($rawRow)) {
                return true;
            }

            $row = $rawRow;
            $targetKey = (string) ($row['store_manager_target_key'] ?? '');
            $usesOperationalContract = isset($historicalStoreKeys[$targetKey]);
            $subtotals = $row['team_subtotals'] ?? null;
            $components = $row['team_components'] ?? null;
            $required = [
                $row['target_deliveries'] ?? null,
                $row['target_purchases'] ?? null,
                $row['deliveries_count'] ?? null,
                $row['individual_deliveries_count'] ?? null,
                $row['shared_deliveries_count'] ?? null,
                $row['purchases_count'] ?? null,
                $row['store_deliveries_incentive'] ?? null,
                $row['store_purchases_incentive'] ?? null,
                $row['store_reviews_adjustment'] ?? null,
                $usesOperationalContract
                    ? ($row['store_manager_operational_total'] ?? null)
                    : ($row['total_commission'] ?? null),
            ];
            $targetDefinition = $targetByKey[$targetKey] ?? null;
            $reviewException = $this->formulaConfig->storeManagerReviewExceptionFor(
                (string) ($row['delegation_name'] ?? ''),
                $month,
                is_string($row['reviews_technical_status'] ?? null) ? $row['reviews_technical_status'] : null,
            );
            $reviewExceptionIsValid = $reviewException !== null
                && ($row['reviews_exception_applied'] ?? false) === true
                && ($row['reviews_exception_code'] ?? null) === $reviewException['code']
                && ($row['reviews_exception_label'] ?? null) === $reviewException['display_label']
                && ($row['reviews_economic_status'] ?? null) === 'not_applicable'
                && is_numeric($row['store_reviews_adjustment'] ?? null)
                && abs((float) $row['store_reviews_adjustment'] - (float) $reviewException['adjustment']) < 0.009;
            $expectedReviewAdjustment = $reviewException !== null
                ? (float) $reviewException['adjustment']
                : $this->storeManagerCalculator->storeReviewAdjustment(
                    $row['reviews_count'] ?? null,
                    $row['reviews_average_rating'] ?? null,
                );
            $reviewPayloadIsValid = $reviewException !== null
                ? $reviewExceptionIsValid
                : ($row['reviews_technical_status'] ?? null) === 'available'
                    && blank($row['reviews_fetched_at'] ?? null) === false
                    && array_key_exists('reviews_count', $row)
                    && array_key_exists('reviews_average_rating', $row)
                    && $expectedReviewAdjustment !== null;
            $componentKeys = is_array($components) ? array_map('strval', array_keys($components)) : [];
            $subtotalKeys = is_array($subtotals) ? array_map('strval', array_keys($subtotals)) : [];
            $countsCoherent = is_numeric($row['deliveries_count'] ?? null)
                && is_numeric($row['individual_deliveries_count'] ?? null)
                && is_numeric($row['shared_deliveries_count'] ?? null)
                && (int) $row['deliveries_count'] === (int) $row['individual_deliveries_count'] + (int) $row['shared_deliveries_count'];
            $expectedDelivery = is_numeric($row['deliveries_count'] ?? null) && is_numeric($row['target_deliveries'] ?? null)
                ? $this->storeManagerCalculator->storeKpiIncentive((int) $row['deliveries_count'], (int) $row['target_deliveries'])['incentive']
                : null;
            $expectedPurchase = is_numeric($row['purchases_count'] ?? null) && is_numeric($row['target_purchases'] ?? null)
                ? $this->storeManagerCalculator->storeKpiIncentive((int) $row['purchases_count'], (int) $row['target_purchases'])['incentive']
                : null;

            if (($row['store_manager_plan'] ?? null) !== $expectedStoreManagerPlan
                || (! $usesOperationalContract && ($row['store_manager_status'] ?? null) !== 'calculated')
                || ! $reviewPayloadIsValid
                || (! $usesOperationalContract && ($row['store_manager_history_status'] ?? null) !== 'verified')
                || (! $usesOperationalContract && ($row['team_roster_status'] ?? null) !== 'verified')
                || (! $usesOperationalContract && filled($row['store_manager_issues'] ?? []))
                || ($usesOperationalContract && (($row['store_manager_operational_complete'] ?? false) !== true
                    || ! is_numeric($row['store_manager_operational_total'] ?? null)))
                || blank($row['delegation_name'] ?? null)
                || ! in_array($targetKey, $targetKeys, true)
                || ! is_array($targetDefinition)
                || (string) ($row['delegation_name'] ?? '') !== (string) $targetDefinition['store_name']
                || (int) ($row['target_deliveries'] ?? -1) !== (int) $targetDefinition['target_deliveries']
                || (int) ($row['target_purchases'] ?? -1) !== (int) $targetDefinition['target_purchases']
                || ! is_array($subtotals)
                || ! is_array($components)
                || ! is_numeric($row['team_member_count'] ?? null)
                || (int) ($row['team_member_count'] ?? -1) !== count($components)
                || count($componentKeys) !== count(array_unique($componentKeys))
                || count($componentKeys) !== count($subtotalKeys)
                || array_diff($componentKeys, $subtotalKeys) !== []
                || array_diff($subtotalKeys, $componentKeys) !== []
                || ! $countsCoherent
                || $expectedDelivery === null
                || $expectedPurchase === null
                || ! is_numeric($row['store_deliveries_incentive'] ?? null)
                || ! is_numeric($row['store_purchases_incentive'] ?? null)
                || ! is_numeric($row['store_reviews_adjustment'] ?? null)
                || abs((float) $expectedReviewAdjustment - (float) $row['store_reviews_adjustment']) > 0.009
                || abs((float) $expectedDelivery - (float) $row['store_deliveries_incentive']) > 0.009
                || abs((float) $expectedPurchase - (float) $row['store_purchases_incentive']) > 0.009
                || collect($required)->contains(fn (mixed $value): bool => ! is_numeric($value))
                || collect($components)->contains(fn (mixed $component, string|int $userId): bool => is_array($component)
                    && ! $this->economicExceptionPayloadIsValid($component, (string) $userId, $month, $targetKey))
                || collect($components)->contains(fn (mixed $component, string|int $userId): bool => ! is_array($component)
                    || ! array_key_exists((string) $userId, $subtotals)
                    || (! $isOctober && ! $this->componentEmploymentEvidenceIsValid($component, $month))
                    || collect(['delivery_incentive', 'financing', 'guarantee', 'penalty', 'subtotal'])
                        ->contains(fn (string $field): bool => ! is_numeric($component[$field] ?? null))
                    || ! is_numeric($subtotals[(string) $userId] ?? null)
                    || abs(round(
                        (float) $component['delivery_incentive']
                        + (float) $component['financing']
                        + (float) $component['guarantee']
                        - (float) $component['penalty'],
                        2,
                    ) - (float) $component['subtotal']) > 0.009
                    || abs((float) $component['subtotal'] - (float) $subtotals[(string) $userId]) > 0.009)) {
                return true;
            }

            $expected = max(0.0, round(
                (float) $row['store_deliveries_incentive']
                + (float) $row['store_purchases_incentive']
                + (float) $row['store_reviews_adjustment']
                + (float) collect($subtotals)->sum(),
                2,
            ));

            $expectedTotal = $usesOperationalContract
                ? (float) $row['store_manager_operational_total']
                : (float) $row['total_commission'];

            return abs($expected - $expectedTotal) > 0.009;
        });

        $economicReconciliationRows = collect(data_get($dashboard, 'diagnostics.store_manager_economic_reconciliation.rows', []))
            ->filter(fn (mixed $row): bool => is_array($row))
            ->values();
        $activeEconomicExceptions = $this->formulaConfig->commercialEconomicExceptionsForMonth($month);
        $economicExceptionsAreComplete = collect($activeEconomicExceptions)
            ->every(function (array $exception, string $userId) use ($rows, $economicReconciliationRows, $month): bool {
                $components = collect($rows)
                    ->filter(fn (mixed $row): bool => is_array($row))
                    ->flatMap(fn (array $row): Collection => collect($row['team_components'] ?? [])
                        ->map(fn (mixed $component, string|int $componentUserId): array => [
                            'user_id' => (string) $componentUserId,
                            'component' => $component,
                            'target_key' => (string) ($row['store_manager_target_key'] ?? ''),
                        ]))
                    ->filter(fn (array $entry): bool => $entry['user_id'] === $userId)
                    ->values();

                if (($exception['type'] ?? null) === 'eligibility_exclusion') {
                    return $components->isEmpty();
                }

                if (($exception['type'] ?? null) !== 'economic_attribution') {
                    return true;
                }

                $hasEconomicOperation = $economicReconciliationRows->contains(
                    fn (array $row): bool => (string) ($row['owner_id'] ?? '') === $userId
                );
                if (! $hasEconomicOperation) {
                    return true;
                }

                return $components->contains(function (array $entry) use ($userId, $month): bool {
                    $component = $entry['component'];

                    return is_array($component)
                        && $this->economicExceptionPayloadIsValid(
                            $component,
                            $userId,
                            $month,
                            (string) $entry['target_key'],
                        );
                });
            });

        if ($invalidRow !== null
            || ! $economicExceptionsAreComplete
            || collect($rows)->pluck('delegation_name')->filter()->unique()->count() !== $expectedTargetCount
            || collect($rows)->pluck('store_manager_target_key')->filter()->unique()->count() !== $expectedTargetCount) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato de jefes de tienda no contiene liquidaciones íntegras y conciliables para todas las tiendas objetivo congeladas.',
            ]);
        }
    }

    /** @param array<string, mixed> $component */
    private function economicExceptionPayloadIsValid(array $component, string $userId, string $month, string $targetKey): bool
    {
        $payload = $component['economic_exception'] ?? null;
        $configured = $this->formulaConfig->commercialEconomicExceptionFor($userId, $month);
        if ($configured === null) {
            return $payload === null;
        }

        if (($configured['type'] ?? null) === 'eligibility_exclusion') {
            // An excluded user must not be represented as an economic team
            // component, even if a forged or stale payload is attached.
            return false;
        }

        if (! is_array($payload)
            || ($payload['salesforce_user_id'] ?? null) !== $userId
            || ($payload['type'] ?? null) !== ($configured['type'] ?? null)
            || ($payload['code'] ?? null) !== ($configured['code'] ?? null)
            || ($payload['month'] ?? null) !== ($configured['month'] ?? null)) {
            return false;
        }

        if (($configured['type'] ?? null) === 'economic_attribution') {
            $configuredDelegationKey = $this->formulaConfig->canonicalEconomicDelegationKey($configured['delegation_key'] ?? null);
            $payloadDelegationKey = $this->formulaConfig->canonicalEconomicDelegationKey($payload['delegation_key'] ?? null);

            return ($component['economic_attribution_status'] ?? null) === 'economic_attribution_exception'
                && ($component['economic_attribution_pending'] ?? null) === false
                && $payloadDelegationKey === $configuredDelegationKey
                && $this->formulaConfig->canonicalEconomicDelegationKey($targetKey) === $configuredDelegationKey
                && ($component['economic_exception_authorized'] ?? false) === true;
        }

        return false;
    }

    /** @param array<string, mixed> $component */
    private function componentEmploymentEvidenceIsValid(array $component, string $month): bool
    {
        if (($component['is_appraiser'] ?? false) === true || ($component['is_verified_manager'] ?? false) === true) {
            return true;
        }

        $field = config('commercial_commissions.salesforce_employment_date_field');
        if (! is_string($field) || preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/D', trim($field)) !== 1) {
            return false;
        }

        $field = trim($field);
        $date = $component['employment_date'] ?? null;
        if (($component['employment_evidence_status'] ?? null) !== 'approved'
            || blank($date)
            || ($component['employment_date_field'] ?? null) !== $field
            || ($component['employment_date_source'] ?? null) !== 'salesforce.User.'.$field) {
            return false;
        }

        try {
            return CarbonImmutable::parse((string) $date)->startOfDay()
                ->lessThanOrEqualTo(CarbonImmutable::parse($month.'-01')->endOfMonth()->startOfDay());
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<int, mixed> $targets
     * @return array<int, array{zone: string, store_key: string, store_name: string, target_deliveries: int, target_purchases: int, target_source: array{sha256: string, label: string, type: string, source_month: string}}
     */
    private function canonicalTargetDefinitions(array $targets): array
    {
        return collect($targets)
            ->filter(fn (mixed $target): bool => is_array($target))
            ->map(fn (array $target): array => [
                'zone' => (string) ($target['zone'] ?? ''),
                'store_key' => (string) ($target['store_key'] ?? ''),
                'store_name' => (string) ($target['store_name'] ?? ''),
                'target_deliveries' => (int) ($target['target_deliveries'] ?? -1),
                'target_purchases' => (int) ($target['target_purchases'] ?? -1),
                'target_source' => [
                    'sha256' => (string) data_get($target, 'target_source.sha256', ''),
                    'label' => (string) data_get($target, 'target_source.label', ''),
                    'type' => (string) data_get($target, 'target_source.type', ''),
                    'source_month' => (string) data_get($target, 'target_source.source_month', ''),
                ],
            ])
            ->sortBy('store_key')
            ->values()
            ->all();
    }

    private function isContactCenterRosterPlan(array $dashboard): bool
    {
        return ($dashboard['plan'] ?? null) === 'roster_evidence';
    }

    private function hasCertifiableContactCenterTotals(array $dashboard): bool
    {
        $rows = $dashboard['summary_rows'] ?? null;
        $responsible = $dashboard['responsible_contact_center'] ?? null;

        if (! is_array($rows) || ! is_array($responsible)) {
            return false;
        }

        if ($rows === []) {
            return false;
        }

        return collect($rows)->every(fn (mixed $row): bool => is_array($row)
            && ($row['certifiable'] ?? false) === true
            && is_numeric($row['final_total'] ?? null))
            && ($responsible['certifiable'] ?? false) === true
            && is_numeric($responsible['final_total'] ?? null);
    }

    /** @return array<int, string> */
    private function componentsFor(string $scope, ?string $month): array
    {
        if ($scope === CommercialCommissionClosure::SCOPE_CONTACT_CENTER
            && $month !== null
            && CarbonImmutable::parse($month.'-01')->greaterThanOrEqualTo(CarbonImmutable::parse('2026-09-01'))) {
            return ['appointments', 'sales'];
        }

        return self::REQUIRED_COMPONENTS_BY_SCOPE[$scope];
    }

    private function scopeLabel(string $scope): string
    {
        return match ($scope) {
            CommercialCommissionClosure::SCOPE_COMMERCIALS => 'Comerciales',
            CommercialCommissionClosure::SCOPE_DELEGATIONS => 'Delegaciones',
            CommercialCommissionClosure::SCOPE_AREA_MANAGER => 'Área Manager',
            CommercialCommissionClosure::SCOPE_FINANCIALS => 'Financieros',
            CommercialCommissionClosure::SCOPE_CALL_CENTER => 'Call Center',
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER => 'Contact Center',
            CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL => 'Delegaciones · preparación extraordinaria',
        };
    }

    private function assertClosableScope(string $scope): void
    {
        if (! in_array($scope, CommercialCommissionClosure::CLOSABLE_SCOPES, true)) {
            throw ValidationException::withMessages(['closure_scope' => 'El bloque de cierre no es válido.']);
        }
    }

    private function assertScopeAvailableForMonth(string $scope, CarbonImmutable $month): void
    {
        if (! in_array($scope, $this->availableScopes($month), true)) {
            throw ValidationException::withMessages([
                'closure_scope' => 'Este bloque de cierre solo está disponible desde julio de 2026.',
            ]);
        }
    }

    private function assertNaturalMonthFinished(CarbonImmutable $month): void
    {
        if ($month->greaterThanOrEqualTo(CarbonImmutable::now(config('app.timezone'))->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'El mes natural debe haber terminado antes de poder cerrarse.']);
        }
    }

    /** @param array<string, mixed> $context */
    private function event(CommercialCommissionClosure $closure, string $action, ?string $from, string $to, ReportUser $user, ?string $reason = null, array $context = []): void
    {
        CommercialCommissionClosureEvent::query()->create(['closure_id' => $closure->id, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'report_user_id' => $user->id, 'reason' => $reason, 'context' => $context, 'created_at' => now()]);
    }
}
