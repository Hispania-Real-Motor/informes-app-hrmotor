<?php

namespace App\Console\Commands;

use App\Models\CommercialCommissionClosure;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DiagnoseStoreManagerCommissionsCommand extends Command
{
    protected $signature = 'commissions:diagnose-store-manager
        {month : Mes en formato YYYY-MM}
        {--owner= : Propietario Salesforce para conciliar los universos económico y físico}
        {--delegation=* : Filtra una o varias delegaciones físicas}
        {--manager=* : Filtra por ID o nombre de responsable}
        {--identity=* : Filtra por clave de identidad canónica o ID económico}
        {--team-member=* : Filtra por miembro o composición económica del equipo}
        {--pending-economic : Muestra solo tiendas con conciliación económica pendiente}
        {--identity-conflicts : Muestra solo conflictos o identidades económicas no resueltas}
        {--global-incidents : Devuelve las incidencias físicas/globales una sola vez, sin repetirlas por tienda}';

    protected $description = 'Emite un diagnóstico de solo lectura de las comisiones operativas de jefes de tienda.';

    public function __construct(
        private readonly CommercialCommissionDashboardService $dashboard,
        private readonly CommercialCommissionClosureService $closure,
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $month = (string) $this->argument('month');
        if (preg_match('/^\d{4}-\d{2}$/', $month) !== 1) {
            $this->error('El mes debe tener formato YYYY-MM.');

            return self::INVALID;
        }

        $dashboard = $this->dashboard->build(
            $month,
            includeSummaryRows: false,
            includeDelegationRows: true,
            includeDetails: false,
            materializeStoreManagerTargets: false,
        );
        $rows = collect($dashboard['delegation_rows'] ?? [])
            ->sortBy('delegation_name')
            ->values();

        $closureStatus = null;
        try {
            $closureStatus = $this->closure->status(
                $month,
                CommercialCommissionClosure::SCOPE_DELEGATIONS,
            );
        } catch (\Throwable) {
            $closureStatus = ['status' => 'unavailable'];
        }
        if (($closureStatus['status'] ?? null) === CommercialCommissionClosure::STATUS_DEFINITIVE) {
            try {
                $snapshot = $this->closure->definitiveSnapshot(
                    $month,
                    CommercialCommissionClosure::SCOPE_DELEGATIONS,
                );
                if (is_array($snapshot) && is_array($snapshot['delegations'] ?? null)) {
                    $dashboard = $snapshot['delegations'];
                    $rows = collect($dashboard['delegation_rows'] ?? [])
                        ->sortBy('delegation_name')
                        ->values();
                }
            } catch (\Throwable) {
                // Keep the live read-only diagnostic if the frozen payload is unavailable.
            }
        }

        $ownerId = trim((string) $this->option('owner'));
        $hasNonGlobalFilters = $this->hasNonGlobalFilters($ownerId);
        $hasScopedFilter = $hasNonGlobalFilters || (bool) $this->option('global-incidents');
        $unfilteredRows = $rows;
        $rows = $this->filterRows($rows);
        $globalIncidents = $this->globalIncidents(
            $dashboard,
            $hasNonGlobalFilters ? $rows : $unfilteredRows,
        );
        if ($this->option('global-incidents')) {
            $rows = collect();
        }

        $operationalBlockerCauses = $rows
            ->flatMap(fn (array $row): array => [
                ...($row['store_manager_economic_issues'] ?? []),
                ...($row['store_manager_blocking_membership_issues'] ?? []),
                ...($row['store_manager_blocking_uncertainty_issues'] ?? []),
            ])
            ->filter(fn (mixed $issue): bool => is_string($issue) && trim($issue) !== '')
            ->countBy()
            ->sortDesc()
            ->all();
        $subtotalPendingCauses = $rows
            ->flatMap(fn (array $row): array => collect($row['store_manager_subtotal_pending_causes'] ?? [])->flatten()->all())
            ->filter(fn (mixed $issue): bool => is_string($issue) && trim($issue) !== '')
            ->countBy()
            ->sortDesc()
            ->all();
        $deliveryReconciliation = $dashboard['diagnostics']['store_manager_delivery_reconciliation'] ?? [];
        $economicReconciliation = $this->normalizeEconomicReconciliation(
            $dashboard['diagnostics']['store_manager_economic_reconciliation'] ?? [],
        );
        if ($hasScopedFilter) {
            $economicReconciliation = $this->scopeEconomicReconciliation(
                $economicReconciliation,
                $rows,
                $ownerId,
                $month,
                (bool) $this->option('global-incidents'),
            );
        }
        $ownerReconciliation = $ownerId === ''
            ? null
            : $this->dashboard->reconcileStoreManagerOwnerDeliveries($month, $ownerId);

        $payload = [
            'month' => $dashboard['month'] ?? $month,
            'read_only' => true,
            'dashboard_ready' => (bool) ($dashboard['ready'] ?? false),
            'closure_status' => $closureStatus['status'] ?? 'unavailable',
            'summary' => [
                'stores' => $rows->count(),
                'canonical_rows' => $rows->filter(fn (array $row): bool => is_numeric($row['total_commission'] ?? null))->count(),
                'operational_complete_rows' => $rows->where('store_manager_operational_complete', true)->count(),
                'estimated_provisional_rows' => $rows->where('store_manager_operational_status', 'estimated_provisional')->count(),
                'partial_rows' => $rows->where('store_manager_operational_status', 'partial')->count(),
                'partial_estimate_rows' => $rows->filter(fn (array $row): bool => is_numeric($row['store_manager_partial_estimate_total'] ?? null))->count(),
                'pending_economic_rows' => $rows->where('store_manager_operational_status', 'pending_economic')->count(),
                'cross_delegation_shared_participant_rows' => $rows->filter(
                    fn (array $row): bool => (int) ($row['team_external_participant_count'] ?? 0) > 0
                )->count(),
                'manager_rotation_warning_rows' => $rows->filter(fn (array $row): bool => filled($row['store_manager_alert'] ?? null))->count(),
                'global_issue_count' => $globalIncidents->count(),
                'created_date_exclusion_count' => $rows->sum(fn (array $row): int => count($row['store_manager_created_date_exclusions'] ?? [])),
                'operational_blocker_causes' => $operationalBlockerCauses,
                'subtotal_pending_causes' => $subtotalPendingCauses,
                'reviews_by_technical_status' => $rows
                    ->map(fn (array $row): string => (string) ($row['reviews_technical_status'] ?? 'not_available'))
                    ->countBy()
                    ->sortDesc()
                    ->all(),
                'reviews_by_economic_status' => $rows
                    ->map(fn (array $row): string => (string) ($row['reviews_economic_status'] ?? 'not_available'))
                    ->countBy()
                    ->sortDesc()
                    ->all(),
            ],
            'delivery_reconciliation' => [
                'target_missing_count' => (int) ($deliveryReconciliation['target_missing_count'] ?? 0),
                'identity_error_count' => (int) ($deliveryReconciliation['identity_error_count'] ?? 0),
                'target_missing_rows' => $deliveryReconciliation['target_missing_rows'] ?? [],
                'identity_error_rows' => $deliveryReconciliation['identity_error_rows'] ?? [],
            ],
            'economic_reconciliation' => $economicReconciliation,
            'global_incidents' => $globalIncidents->all(),
            'filters' => [
                'delegation' => $this->optionValues('delegation'),
                'manager' => $this->optionValues('manager'),
                'identity' => $this->optionValues('identity'),
                'team_member' => $this->optionValues('team-member'),
                'pending_economic' => (bool) $this->option('pending-economic'),
                'identity_conflicts' => (bool) $this->option('identity-conflicts'),
                'global_incidents' => (bool) $this->option('global-incidents'),
            ],
            'rows' => $rows->map(fn (array $row): array => [
                'store' => $row['delegation_name'] ?? null,
                'manager' => [
                    'name' => $row['store_manager_name'] ?? null,
                    'history_status' => $row['store_manager_history_status'] ?? 'unverified',
                    'closing_status' => $row['store_manager_closing_status'] ?? 'unverified',
                    'closing_evidence_type' => $row['store_manager_closing_evidence_type'] ?? null,
                    'status' => $row['store_manager_manager_operational_status'] ?? 'unresolved',
                    'source' => $row['store_manager_operational_source'] ?? null,
                    'provisional' => (bool) ($row['store_manager_operational_provisional'] ?? true),
                    'rotation_status' => $row['store_manager_rotation_history_status'] ?? 'unverified',
                    'alert' => $row['store_manager_alert'] ?? null,
                ],
                'physical_deliveries' => $row['deliveries_count'] ?? null,
                'shared_deliveries' => $row['shared_deliveries_count'] ?? null,
                'economic_delivery_breakdown' => [
                    'owner_total_deliveries' => collect($row['team_components'] ?? [])
                        ->sum(fn (mixed $component): int => is_array($component) ? (int) ($component['owner_total_deliveries'] ?? 0) : 0),
                    'own_non_shared_deliveries' => collect($row['team_components'] ?? [])
                        ->sum(fn (mixed $component): int => is_array($component)
                            ? (int) ($component['own_non_shared_deliveries'] ?? ($component['primary_deliveries'] ?? ($component['individual_deliveries'] ?? 0)))
                            : 0),
                    'computable_individual_deliveries' => collect($row['team_components'] ?? [])
                        ->sum(fn (mixed $component): int => is_array($component)
                            ? (int) ($component['computable_individual_deliveries'] ?? ($component['individual_deliveries'] ?? 0))
                            : 0),
                    'own_shared_deliveries' => collect($row['team_components'] ?? [])
                        ->sum(fn (mixed $component): int => is_array($component)
                            ? (int) ($component['own_shared_deliveries'] ?? ($component['owner_shared_deliveries'] ?? 0))
                            : 0),
                    'owner_shared_delivery_credit_enabled' => collect($row['team_components'] ?? [])
                        ->contains(fn (mixed $component): bool => is_array($component) && ($component['owner_shared_delivery_credit_enabled'] ?? false) === true),
                    'computable_delivery_semantics' => collect($row['team_components'] ?? [])
                        ->map(fn (mixed $component): mixed => is_array($component) ? ($component['computable_delivery_semantics'] ?? null) : null)
                        ->filter()
                        ->unique()
                        ->values()
                        ->all(),
                ],
                'objective' => [
                    'status' => $row['objective_status'] ?? (($row['store_manager_target_status'] ?? null) === 'not_applicable'
                        ? 'not_applicable'
                        : (($row['objective_reached'] ?? false) ? 'reached' : 'not_reached')),
                    'label' => $row['objective_status_label'] ?? match ($row['objective_status'] ?? (($row['store_manager_target_status'] ?? null) === 'not_applicable'
                        ? 'not_applicable'
                        : (($row['objective_reached'] ?? false) ? 'reached' : 'not_reached'))) {
                        'reached' => 'Objetivo alcanzado',
                        'not_reached' => 'Objetivo no alcanzado',
                        'not_applicable' => 'Objetivo no aplicable',
                        default => 'Objetivo pendiente',
                    },
                    'reached' => (bool) ($row['objective_reached'] ?? false),
                ],
                'members' => [
                    'economic' => $row['team_operational_member_count'] ?? 0,
                    'verified' => $row['team_operational_verified_member_count'] ?? 0,
                    'provisional' => $row['team_provisional_member_count'] ?? 0,
                    'external_shared' => $row['team_external_participant_count'] ?? 0,
                    'unresolved' => $row['team_unresolved_participant_count'] ?? 0,
                ],
                'economic_team' => [
                    'status' => $row['store_manager_economic_team_status'] ?? 'empty_pending',
                    'label' => $row['store_manager_economic_team_status_label'] ?? null,
                    'subtotal' => $row['store_manager_economic_team_subtotal'] ?? null,
                    'empty_reason' => $row['store_manager_economic_team_empty_reason'] ?? null,
                ],
                'economic_exceptions' => collect($row['team_components'] ?? [])
                    ->filter(fn (mixed $component): bool => is_array($component) && is_array($component['economic_exception'] ?? null))
                    ->map(function (array $component, string|int $userId): array {
                        $exception = $component['economic_exception'];

                        return [
                            'user_id' => (string) $userId,
                            'name' => $component['member_name'] ?? null,
                            'type' => $exception['type'] ?? null,
                            'code' => $exception['code'] ?? null,
                            'month' => $exception['month'] ?? null,
                            'delegation_key' => $exception['delegation_key'] ?? null,
                            'delegation_name' => $exception['delegation_name'] ?? null,
                            'reason' => $exception['reason'] ?? null,
                            'decision_reference' => $exception['decision_reference'] ?? null,
                        ];
                    })
                    ->values()
                    ->all(),
                'economic_breakdown' => collect($row['team_components'] ?? [])
                    ->map(function (mixed $component, string|int $userId): array {
                        $component = is_array($component) ? $component : [];

                        return [
                            'user_id' => (string) $userId,
                            'name' => $component['member_name'] ?? null,
                            'owner_total_deliveries' => $component['owner_total_deliveries'] ?? 0,
                            'own_non_shared_deliveries' => $component['own_non_shared_deliveries']
                                ?? ($component['primary_deliveries'] ?? ($component['individual_deliveries'] ?? 0)),
                            'computable_individual_deliveries' => $component['computable_individual_deliveries']
                                ?? ($component['individual_deliveries'] ?? 0),
                            'own_shared_deliveries' => $component['own_shared_deliveries']
                                ?? ($component['owner_shared_deliveries'] ?? 0),
                            'monthly_computable_deliveries' => $component['monthly_computable_deliveries']
                                ?? ($component['computable_individual_deliveries'] ?? ($component['individual_deliveries'] ?? 0)),
                            'computable_delivery_semantics' => $component['computable_delivery_semantics'] ?? 'owner_non_shared_deliveries',
                            'owner_shared_delivery_credit_enabled' => (bool) ($component['owner_shared_delivery_credit_enabled'] ?? false),
                            'economic_operations' => $component['economic_operations'] ?? 0,
                            'delivery_incentive' => $component['delivery_incentive'] ?? null,
                            'financial_commission_base' => $component['financial_commission_base'] ?? null,
                            'guarantee_total_base' => $component['guarantee_total_base'] ?? null,
                            'penalty' => $component['penalty'] ?? null,
                            'subtotal' => $component['subtotal'] ?? null,
                            'employment_date' => $component['employment_date'] ?? null,
                            'employment_age_months' => $component['employment_age_months'] ?? null,
                            'shared_deliveries_excluded_from_individual_counter' => (bool) ($component['shared_deliveries_excluded_from_individual_counter'] ?? true),
                        ];
                    })
                    ->values()
                    ->all(),
                'totals' => [
                    'partial_arithmetic' => $row['store_manager_partial_total'] ?? null,
                    'partial_estimate' => $row['store_manager_partial_estimate_total'] ?? null,
                    'operational' => $row['store_manager_operational_total'] ?? null,
                    'canonical' => $row['total_commission'] ?? null,
                ],
                'reviews' => [
                    'technical_status' => $row['reviews_technical_status'] ?? 'not_available',
                    'technical_reason' => $row['reviews_technical_reason'] ?? null,
                    'mapping_location' => $row['reviews_mapping_location'] ?? null,
                    'remote_status' => $row['reviews_remote_status'] ?? null,
                    'fetched_at' => $row['reviews_fetched_at'] ?? null,
                    'economic_status' => $row['reviews_economic_status'] ?? null,
                    'exception_applied' => (bool) ($row['reviews_exception_applied'] ?? false),
                    'exception_code' => $row['reviews_exception_code'] ?? null,
                    'exception_label' => $row['reviews_exception_label'] ?? null,
                    'reviews_count' => $row['reviews_count'] ?? null,
                    'average_rating' => $row['reviews_average_rating'] ?? null,
                ],
                'external_shared_participants' => collect($row['team_external_participants'] ?? [])
                    ->map(fn (array $participant): array => [
                        'user_id' => $participant['salesforce_user_id'] ?? null,
                        'name' => $participant['member_name'] ?? null,
                        'classification' => $participant['classification'] ?? 'external_participant',
                        'economic_role' => $participant['economic_role'] ?? 'secondary',
                        'owner_shared_deliveries' => $participant['owner_shared_deliveries'] ?? 0,
                        'physical_deliveries' => $participant['physical_shared_deliveries'] ?? 0,
                        'pending_decision' => $participant['pending_decision'] ?? null,
                    ])
                    ->values()
                    ->all(),
                'created_date_exclusions' => collect($row['store_manager_created_date_exclusions'] ?? [])
                    ->map(fn (array $exclusion): array => [
                        'user_id' => $exclusion['salesforce_user_id'] ?? null,
                        'created_date' => $exclusion['created_date'] ?? null,
                        'period_end' => $exclusion['period_end'] ?? null,
                        'source' => $exclusion['source'] ?? null,
                        'reason' => $exclusion['reason'] ?? null,
                        'historical_evidence_present' => (bool) ($exclusion['historical_evidence_present'] ?? false),
                    ])
                    ->values()
                    ->all(),
                'status' => $row['store_manager_display_status_code'] ?? 'pending_economic',
                'issues_by_category' => [
                    'economic' => array_values(array_unique($row['store_manager_economic_issues'] ?? [])),
                    'membership' => array_values(array_unique([
                        ...($row['store_manager_membership_issues'] ?? []),
                        ...($row['store_manager_blocking_membership_issues'] ?? []),
                    ])),
                    'operational_uncertainty' => array_values(array_unique($row['store_manager_uncertainty_issues'] ?? [])),
                    'certification' => array_values(array_unique($row['store_manager_certification_issues'] ?? [])),
                    'global' => array_values(array_unique($row['store_manager_global_issues'] ?? [])),
                ],
                'subtotal_pending_causes' => $row['store_manager_subtotal_pending_causes'] ?? [],
                'issues' => array_values(array_unique([
                    ...($row['store_manager_certification_issues'] ?? []),
                    ...($row['store_manager_economic_issues'] ?? []),
                    ...($row['store_manager_membership_issues'] ?? []),
                    ...($row['store_manager_uncertainty_issues'] ?? []),
                    ...($row['store_manager_global_issues'] ?? []),
                ])),
            ])->all(),
        ];
        if ($ownerReconciliation !== null) {
            $payload['owner_delivery_reconciliation'] = $ownerReconciliation;
        }

        $this->line(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function optionValues(string $name): array
    {
        return collect((array) $this->option($name))
            ->map(fn (mixed $value): string => trim((string) $value))
            ->filter()
            ->values()
            ->all();
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function filterRows(Collection $rows): Collection
    {
        $ownerId = trim((string) $this->option('owner'));
        $delegations = $this->optionValues('delegation');
        $managers = $this->optionValues('manager');
        $identities = $this->optionValues('identity');
        $teamMembers = $this->optionValues('team-member');
        $pendingEconomic = (bool) $this->option('pending-economic');
        $identityConflicts = (bool) $this->option('identity-conflicts');

        if ($ownerId === '' && $delegations === [] && $managers === [] && $identities === [] && $teamMembers === [] && ! $pendingEconomic && ! $identityConflicts) {
            return $rows;
        }

        return $rows->filter(function (array $row) use ($ownerId, $delegations, $managers, $identities, $teamMembers, $pendingEconomic, $identityConflicts): bool {
            if ($ownerId !== '' && ! $this->rowMatchesAny([
                ...$this->rowIdentityValues($row),
                ...$this->rowTeamMemberValues($row),
            ], [$ownerId])) {
                return false;
            }
            if ($delegations !== [] && ! $this->rowMatchesDelegation($row, $delegations)) {
                return false;
            }
            if ($managers !== [] && ! $this->rowMatchesAny($this->rowManagerValues($row), $managers)) {
                return false;
            }
            if ($identities !== [] && ! $this->rowMatchesAny($this->rowIdentityValues($row), $identities)) {
                return false;
            }
            if ($teamMembers !== [] && ! $this->rowMatchesAny($this->rowTeamMemberValues($row), $teamMembers)) {
                return false;
            }
            if ($pendingEconomic && ! $this->rowHasPendingEconomic($row)) {
                return false;
            }
            if ($identityConflicts && ! $this->rowHasIdentityConflict($row)) {
                return false;
            }

            return true;
        })->values();
    }

    private function hasNonGlobalFilters(string $ownerId = ''): bool
    {
        return $ownerId !== ''
            || $this->optionValues('delegation') !== []
            || $this->optionValues('manager') !== []
            || $this->optionValues('identity') !== []
            || $this->optionValues('team-member') !== []
            || (bool) $this->option('pending-economic')
            || (bool) $this->option('identity-conflicts');
    }

    /** @param array<string, mixed> $row @param array<int, string> $delegations */
    private function rowMatchesDelegation(array $row, array $delegations): bool
    {
        $values = [
            (string) ($row['delegation_name'] ?? ''),
            (string) ($row['store_manager_target_key'] ?? ''),
        ];

        foreach ($delegations as $delegation) {
            $canonical = $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $delegation)
                ?? $this->formulaConfig->delegationKey($delegation);
            if ($canonical !== null && in_array($canonical, array_map(
                fn (string $value): string => $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $value)
                    ?? $this->formulaConfig->delegationKey($value),
                $values,
            ), true)) {
                return true;
            }
        }

        return $this->rowMatchesAny($values, $delegations);
    }

    /** @param array<string, mixed> $row @return array<int, string> */
    private function rowManagerValues(array $row): array
    {
        return array_values(array_filter([
            (string) ($row['store_manager_salesforce_user_id'] ?? ''),
            (string) ($row['store_manager_name'] ?? ''),
        ]));
    }

    /** @param array<string, mixed> $row @return array<int, string> */
    private function rowIdentityValues(array $row): array
    {
        $values = [
            (string) ($row['store_manager_target_key'] ?? ''),
            (string) ($row['delegation_name'] ?? ''),
            (string) ($row['store_manager_salesforce_user_id'] ?? ''),
        ];
        foreach (collect($row['team_components'] ?? []) as $component) {
            if (! is_array($component)) {
                continue;
            }
            $values[] = (string) ($component['economic_identity_representative_id'] ?? '');
            $values = [...$values, ...array_map('strval', $component['economic_identity_account_ids'] ?? [])];
        }
        foreach (collect($row['store_manager_economic_exceptions'] ?? []) as $exception) {
            if (is_array($exception)) {
                $values[] = (string) ($exception['delegation_key'] ?? '');
            }
        }

        return array_values(array_filter([
            ...$values,
            ...collect($values)->map(fn (string $value): string => $this->formulaConfig->canonicalEconomicDelegationKey($value) ?? $value)->all(),
        ]));
    }

    /** @param array<string, mixed> $row @return array<int, string> */
    private function rowTeamMemberValues(array $row): array
    {
        $values = [];
        foreach (collect($row['team_components'] ?? []) as $component) {
            if (! is_array($component)) {
                continue;
            }
            $values[] = (string) ($component['economic_identity_representative_id'] ?? '');
            $values[] = (string) ($component['salesforce_user_id'] ?? '');
            $values[] = (string) ($component['member_name'] ?? '');
            $values = [...$values, ...array_map('strval', $component['economic_identity_account_ids'] ?? [])];
        }
        foreach (collect($row['team_external_participants'] ?? [])->merge($row['team_unresolved_participants'] ?? []) as $participant) {
            if (! is_array($participant)) {
                continue;
            }
            $values[] = (string) ($participant['salesforce_user_id'] ?? '');
            $values[] = (string) ($participant['member_name'] ?? '');
        }

        return array_values(array_filter($values));
    }

    /** @param array<int, string> $values @param array<int, string> $needles */
    private function rowMatchesAny(array $values, array $needles): bool
    {
        $comparableValues = array_map(fn (string $value): string => $this->comparable($value), $values);

        foreach ($needles as $needle) {
            $comparableNeedle = $this->comparable($needle);
            if (in_array($needle, $values, true) || in_array($comparableNeedle, $comparableValues, true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $row */
    private function rowHasPendingEconomic(array $row): bool
    {
        return in_array($row['store_manager_operational_status'] ?? null, ['partial', 'pending_economic'], true)
            || ($row['store_manager_operational_total'] ?? null) === null
            || collect($row['store_manager_economic_issues'] ?? [])->isNotEmpty()
            || collect($row['store_manager_subtotal_pending_causes'] ?? [])->isNotEmpty();
    }

    /** @param array<string, mixed> $row */
    private function rowHasIdentityConflict(array $row): bool
    {
        $status = (string) ($row['store_manager_identity_status'] ?? '');

        return $status === 'conflict'
            || collect($row['store_manager_identity_issues'] ?? [])->isNotEmpty()
            || collect($row['team_unresolved_participants'] ?? [])->contains(fn (mixed $participant): bool => is_array($participant)
                && ($participant['classification'] ?? null) === 'membership_unknown')
            || collect($row['store_manager_economic_issues'] ?? [])->contains(fn (mixed $issue): bool => is_string($issue)
                && Str::contains(Str::lower($issue), ['identidad', 'atribución', 'conflict', 'traslad']));
    }

    /** @param array<string, mixed> $dashboard @param Collection<int, array<string, mixed>> $rows */
    private function globalIncidents(array $dashboard, Collection $rows): Collection
    {
        return collect($dashboard['delegation_global_issues'] ?? [])
            ->merge($rows->flatMap(fn (array $row): array => $row['store_manager_global_issues'] ?? []))
            ->filter(fn (mixed $issue): bool => is_string($issue) && trim($issue) !== '')
            ->unique()
            ->values();
    }

    /**
     * Restrict the economic reconciliation to the same diagnostic scope as
     * the selected store rows. Without this projection, a compact diagnostic
     * could display one filtered store while still returning every economic
     * operation of the month.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function scopeEconomicReconciliation(
        array $reconciliation,
        Collection $rows,
        string $ownerId,
        string $month,
        bool $globalIncidents,
    ): array {
        if ($globalIncidents || $rows->isEmpty()) {
            return [
                ...$reconciliation,
                'ready' => true,
                'source_economic_operations_count' => 0,
                'material_pending_count' => 0,
                'status_counts' => [],
                'owner_statuses' => [],
                'rows' => [],
                'pending_rows' => [],
                'unassigned_pending_rows' => [],
                'issues_by_store' => [],
                'authorized_exception_owner_ids' => [],
                'scope_applied' => true,
                'scope_empty' => true,
            ];
        }

        $delegations = $this->optionValues('delegation');
        $managers = $this->optionValues('manager');
        $identities = $this->optionValues('identity');
        $teamMembers = $this->optionValues('team-member');
        $pendingEconomic = (bool) $this->option('pending-economic');
        $identityConflicts = (bool) $this->option('identity-conflicts');
        $delegationKeys = collect($delegations)
            ->map(fn (string $delegation): string => $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $delegation)
                ?? $this->formulaConfig->delegationKey($delegation))
            ->filter()
            ->unique()
            ->values();

        $rowStoreKeys = function (array $row): array {
            $values = array_filter([
                (string) ($row['store_manager_target_key'] ?? ''),
                (string) ($row['delegation_name'] ?? ''),
            ]);

            return collect($values)
                ->flatMap(fn (string $value): array => array_values(array_filter([
                    $value,
                    $this->formulaConfig->canonicalStoreManagerDelegationKey(null, $value),
                    $this->formulaConfig->delegationKey($value),
                ])))
                ->map(fn (string $value): string => $this->formulaConfig->canonicalEconomicDelegationKey($value) ?? $value)
                ->unique()
                ->values()
                ->all();
        };
        $selectedRowStoreKeys = $rows
            ->flatMap(fn (array $row): array => $rowStoreKeys($row))
            ->unique()
            ->values();
        $selectedRowIdentityValues = $rows
            ->flatMap(fn (array $row): array => [
                ...$this->rowIdentityValues($row),
                ...$this->rowTeamMemberValues($row),
            ])
            ->filter()
            ->unique()
            ->values();

        $matches = function (mixed $candidate) use (
            $ownerId,
            $delegationKeys,
            $managers,
            $identities,
            $teamMembers,
            $pendingEconomic,
            $identityConflicts,
            $selectedRowStoreKeys,
            $selectedRowIdentityValues,
            $month,
        ): bool {
            if (! is_array($candidate)) {
                return false;
            }

            $physicalStoreKeys = collect($candidate['physical_store_keys'] ?? [])
                ->map(fn (mixed $key): string => trim((string) $key))
                ->filter()
                ->values();
            $economicStoreKeys = collect($candidate['economic_team_delegation_keys'] ?? [])
                ->map(fn (mixed $key): string => trim((string) $key))
                ->filter()
                ->values();
            $storeKeys = $physicalStoreKeys->merge($economicStoreKeys)->unique();
            $values = [
                (string) ($candidate['owner_id'] ?? ''),
                (string) ($candidate['source_owner_id'] ?? ''),
                (string) ($candidate['economic_identity_representative_id'] ?? ''),
                ...array_map('strval', $candidate['economic_identity_account_ids'] ?? []),
                ...$physicalStoreKeys->all(),
                ...$economicStoreKeys->all(),
            ];
            $canonicalIdentityValues = collect($values)
                ->filter()
                ->flatMap(fn (string $value): array => [
                    $value,
                    $this->formulaConfig->commercialEconomicIdentityId($value, $month),
                ])
                ->filter()
                ->unique()
                ->all();
            $identityScoped = $selectedRowIdentityValues->isNotEmpty()
                && $this->rowMatchesAny($values, $selectedRowIdentityValues->all());

            if ($ownerId !== '' && ! $this->rowMatchesAny($canonicalIdentityValues, [
                $ownerId,
                $this->formulaConfig->commercialEconomicIdentityId($ownerId, $month),
            ])) {
                return false;
            }
            if ($delegationKeys->isNotEmpty()
                && $delegationKeys->intersect($storeKeys)->isEmpty()
                && ! $identityScoped) {
                return false;
            }
            if ($identities !== [] && ! $this->rowMatchesAny($canonicalIdentityValues, [
                ...$identities,
                ...array_map(fn (string $identity): string => $this->formulaConfig->commercialEconomicIdentityId($identity, $month), $identities),
            ])) {
                return false;
            }
            if ($teamMembers !== [] && ! $this->rowMatchesAny($canonicalIdentityValues, [
                ...$teamMembers,
                ...array_map(fn (string $identity): string => $this->formulaConfig->commercialEconomicIdentityId($identity, $month), $teamMembers),
            ])) {
                return false;
            }

            $storeScoped = $selectedRowStoreKeys->isNotEmpty()
                && $selectedRowStoreKeys->intersect($storeKeys)->isNotEmpty();
            if ($managers !== [] && ! $storeScoped && ! $identityScoped) {
                return false;
            }
            if (($pendingEconomic || $identityConflicts) && ! $storeScoped && ! $identityScoped && $ownerId === '') {
                return false;
            }

            return true;
        };

        $allRows = collect($reconciliation['rows'] ?? [])
            ->filter($matches)
            ->values();
        $pendingRows = collect($reconciliation['pending_rows'] ?? [])
            ->filter($matches)
            ->concat($allRows->filter(fn (array $row): bool => ($row['material_pending'] ?? false) === true))
            ->unique(fn (array $row): string => (string) ($row['operation_id'] ?? $row['opportunity_id'] ?? spl_object_id((object) $row)))
            ->values();
        $unassignedPendingRows = collect($reconciliation['unassigned_pending_rows'] ?? [])
            ->filter($matches)
            ->concat($pendingRows->filter(fn (array $row): bool => ($row['physical_store_keys'] ?? []) === []))
            ->unique(fn (array $row): string => (string) ($row['operation_id'] ?? $row['opportunity_id'] ?? spl_object_id((object) $row)))
            ->values();
        $scopedStoreKeys = $selectedRowStoreKeys
            ->merge($allRows->flatMap(fn (array $row): array => array_map('strval', $row['physical_store_keys'] ?? [])))
            ->unique()
            ->values();
        $ownerStatuses = $allRows
            ->groupBy(fn (array $row): string => (string) ($row['owner_id'] ?? ''))
            ->map(function (Collection $ownerRows, string $scopedOwnerId): array {
                return [
                    'owner_id' => $scopedOwnerId !== '' ? $scopedOwnerId : null,
                    'operation_count' => $ownerRows->count(),
                    'statuses' => $ownerRows->pluck('status')->unique()->values()->all(),
                    'material_pending' => $ownerRows->contains(fn (array $row): bool => ($row['material_pending'] ?? false) === true),
                ];
            })
            ->values()
            ->all();
        $issuesByStore = collect($reconciliation['issues_by_store'] ?? [])
            ->filter(fn (mixed $issues, string $storeKey): bool => $scopedStoreKeys->contains($storeKey))
            ->all();
        $authorizedOwners = $allRows
            ->filter(fn (array $row): bool => ($row['economic_exception_authorized'] ?? false) === true)
            ->pluck('owner_id')
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->unique()
            ->values()
            ->all();

        return [
            ...$reconciliation,
            'ready' => $pendingRows->isEmpty(),
            'source_economic_operations_count' => $allRows->count(),
            'material_pending_count' => $pendingRows->count(),
            'status_counts' => $allRows->countBy('status')->map(fn (mixed $count): int => (int) $count)->all(),
            'owner_statuses' => $ownerStatuses,
            'rows' => $allRows->all(),
            'pending_rows' => $pendingRows->all(),
            'unassigned_pending_rows' => $unassignedPendingRows->all(),
            'issues_by_store' => $issuesByStore,
            'authorized_exception_owner_ids' => $authorizedOwners,
            'scope_applied' => true,
            'scope_empty' => false,
        ];
    }

    /** @param array<string, mixed> $reconciliation @return array<string, mixed> */
    private function normalizeEconomicReconciliation(array $reconciliation): array
    {
        $normalize = static function (mixed $row): mixed {
            if (! is_array($row)) {
                return $row;
            }

            $operationId = $row['operation_id'] ?? $row['opportunity_id'] ?? null;

            return [
                ...$row,
                'operation_id' => $operationId,
                'opportunity_id' => $row['opportunity_id'] ?? $operationId,
            ];
        };

        foreach (['rows', 'pending_rows', 'unassigned_pending_rows'] as $key) {
            if (array_key_exists($key, $reconciliation)) {
                $reconciliation[$key] = collect($reconciliation[$key])->map($normalize)->values()->all();
            }
        }

        return $reconciliation;
    }

    private function comparable(string $value): string
    {
        return Str::of($value)
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->trim()
            ->toString();
    }
}
