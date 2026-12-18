<?php

namespace App\Services\Reports\CommercialCommissions;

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
use Illuminate\Validation\ValidationException;

class CommercialCommissionClosureService
{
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
            ->with(['approver:id,name', 'reopener:id,name'])
            ->where(['month' => $monthKey, 'closure_scope' => $scope])
            ->first();

        return $this->statusPayload($selected, $scope, $closure);
    }

    /** @return array<string, array<string, mixed>> */
    public function statuses(?string $month): array
    {
        $selected = $this->monthResolver->resolve($month);

        return collect($this->availableScopes($selected))
            ->mapWithKeys(fn (string $scope): array => [$scope => $this->status($month, $scope)])
            ->all();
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

    public function prepare(string $month, string $scope, array|ReportUser $legacyComponentsOrUser, ?ReportUser $user = null): CommercialCommissionClosure
    {
        $user ??= $legacyComponentsOrUser instanceof ReportUser ? $legacyComponentsOrUser : null;
        if (! $user instanceof ReportUser) {
            throw ValidationException::withMessages(['user' => 'No se ha podido resolver el usuario que prepara el cierre.']);
        }
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $this->assertNaturalMonthFinished($selected);
        $candidate = $this->buildSnapshotPayload($selected->format('Y-m'), $scope);
        if (! $candidate['readiness']['ready']) {
            throw ValidationException::withMessages([
                'sources' => $candidate['readiness']['blocking'],
            ]);
        }
        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && $selected->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))) {
            $this->assertStoreManagerDashboardEconomicIntegrity(
                $this->dashboardFromSnapshot($candidate['dashboard'], $scope),
                $selected->format('Y-m'),
                CommercialCommissionFormulaConfigService::VERSION,
            );
        }
        $components = collect($candidate['readiness']['components'])
            ->map(fn (array $component): bool => ! $component['blocking'])
            ->all();

        return DB::transaction(function () use ($selected, $scope, $components, $candidate, $user): CommercialCommissionClosure {
            $monthKey = $selected->format('Y-m');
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
                'issues' => $candidate['readiness']['warnings'],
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
            ]);

            return $closure->fresh();
        });
    }

    public function approve(string $month, string $scope, ReportUser $user): CommercialCommissionClosure
    {
        $this->assertClosableScope($scope);
        $selected = $this->monthResolver->resolve($month);
        $this->assertScopeAvailableForMonth($scope, $selected);
        $this->assertNaturalMonthFinished($selected);
        $monthKey = $selected->format('Y-m');

        return DB::transaction(function () use ($monthKey, $scope, $user): CommercialCommissionClosure {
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
            : $this->decorateApprovedSnapshot($snapshot->payload, $scope);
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

        return $closure->status === CommercialCommissionClosure::STATUS_DEFINITIVE
            ? $this->decorateApprovedSnapshot($snapshot->payload, $scope)
            : $snapshot->payload;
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
    ): array {
        $monthKey = $this->monthResolver->resolve($month)->format('Y-m');
        $availableScopes = $this->availableScopes($monthKey);
        $visibleScopes = $canPrepare
            ? $availableScopes
            : array_values(array_intersect($availableScopes, $approvalScopes));

        return collect($availableScopes)
            ->filter(fn (string $scope): bool => in_array($scope, $visibleScopes, true))
            ->map(function (string $scope) use ($monthKey, $canPrepare, $approvalScopes, $knownScope, $knownDashboard): array {
                $status = $this->status($monthKey, $scope);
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

                return [
                    'scope' => $scope,
                    'label' => $this->scopeLabel($scope),
                    'month' => $monthKey,
                    'status' => $status,
                    'readiness' => $readiness,
                    'prepared_source_state' => $snapshotModel?->source_state ?? [],
                    'component_statuses' => $snapshotStatuses,
                    'final_total' => is_array($snapshotDashboard)
                        ? $this->finalTotal($snapshotDashboard, $scope)
                        : null,
                    'alerts' => is_array($snapshotDashboard) && $scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
                        ? $this->delegationManagerAlerts($snapshotDashboard, $monthKey)
                        : [],
                    'approval_permission' => $hasApprovalPermission,
                    'can_approve' => $hasApprovalPermission && $isCandidate && $candidateReady,
                    'candidate_ready' => $candidateReady,
                    'candidate_snapshot_exists' => $hasCandidateSnapshot,
                    'candidate_formula_version' => $candidateFormulaVersion,
                    'candidate_integrity_valid' => $candidateIntegrityValid,
                    'required_components_ready' => $requiredComponentsReady,
                    'formula_compatible' => $formulaCompatible,
                    'formula_blocking_message' => $formulaCompatible ? null : $candidateBlockingMessage,
                    'candidate_blocking_message' => $candidateBlockingMessage,
                ];
            })
            ->values()
            ->all();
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

    private function isCandidateFormulaCompatible(string $candidateVersion, string $month, string $scope): bool
    {
        if (! in_array($scope, [
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
            CommercialCommissionClosure::SCOPE_AREA_MANAGER,
        ], true)) {
            return true;
        }

        return $this->formulaConfig->isEconomicFormulaVersionCompatibleForMonth(
            $candidateVersion,
            $month,
            $scope,
        );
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
        if (in_array($scope, [
            CommercialCommissionClosure::SCOPE_COMMERCIALS,
            CommercialCommissionClosure::SCOPE_DELEGATIONS,
            CommercialCommissionClosure::SCOPE_AREA_MANAGER,
        ], true)
            && ! $this->isCandidateFormulaCompatible(
                (string) $candidate->formula_version,
                $month,
                $scope,
            )) {
            throw ValidationException::withMessages([
                'snapshot' => 'El candidato económico no incorpora la versión de reglas vigente para su periodo y ámbito. Debe prepararse de nuevo.',
            ]);
        }

        if ($scope === CommercialCommissionClosure::SCOPE_COMMERCIALS) {
            $this->assertCommercialDashboardEconomicIntegrity(
                $this->dashboardFromSnapshot($candidate->payload, $scope),
            );
        }

        if ($scope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && CarbonImmutable::parse($month.'-01')->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))) {
            $this->assertStoreManagerDashboardEconomicIntegrity(
                $this->dashboardFromSnapshot($candidate->payload, $scope),
                $month,
                $candidate->formula_version,
            );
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

    /** @param array<string, mixed> $dashboard */
    private function assertStoreManagerDashboardEconomicIntegrity(array $dashboard, string $month, string $formulaVersion): void
    {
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

        $invalidRow = collect($rows)->first(function (mixed $rawRow) use ($targetKeys, $targetByKey, $expectedStoreManagerPlan, $isOctober, $month): bool {
            if (! is_array($rawRow)) {
                return true;
            }

            $row = $rawRow;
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
                $row['total_commission'] ?? null,
            ];
            $targetKey = (string) ($row['store_manager_target_key'] ?? '');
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
                || ($row['store_manager_status'] ?? null) !== 'calculated'
                || ! $reviewPayloadIsValid
                || ($row['store_manager_history_status'] ?? null) !== 'verified'
                || ($row['team_roster_status'] ?? null) !== 'verified'
                || filled($row['store_manager_issues'] ?? [])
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

            return abs($expected - (float) $row['total_commission']) > 0.009;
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
