<?php

namespace App\Console\Commands;

use App\Models\CommercialCommissionClosure;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use Illuminate\Console\Command;

class DiagnoseStoreManagerCommissionsCommand extends Command
{
    protected $signature = 'commissions:diagnose-store-manager
        {month : Mes en formato YYYY-MM}
        {--owner= : Propietario Salesforce para conciliar los universos económico y físico}';

    protected $description = 'Emite un diagnóstico de solo lectura de las comisiones operativas de jefes de tienda.';

    public function __construct(
        private readonly CommercialCommissionDashboardService $dashboard,
        private readonly CommercialCommissionClosureService $closure,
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
        $ownerId = trim((string) $this->option('owner'));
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
                'global_issue_count' => collect($dashboard['delegation_global_issues'] ?? [])->unique()->count(),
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
            'economic_reconciliation' => $dashboard['diagnostics']['store_manager_economic_reconciliation'] ?? [],
            'rows' => $rows->map(fn (array $row): array => [
                'store' => $row['delegation_name'] ?? null,
                'manager' => [
                    'name' => $row['store_manager_name'] ?? null,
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
                    'computable_individual_deliveries' => collect($row['team_components'] ?? [])
                        ->sum(fn (mixed $component): int => is_array($component)
                            ? (int) ($component['computable_individual_deliveries'] ?? ($component['individual_deliveries'] ?? 0))
                            : 0),
                    'own_shared_deliveries' => collect($row['team_components'] ?? [])
                        ->sum(fn (mixed $component): int => is_array($component)
                            ? (int) ($component['own_shared_deliveries'] ?? ($component['owner_shared_deliveries'] ?? 0))
                            : 0),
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
                            'computable_individual_deliveries' => $component['computable_individual_deliveries']
                                ?? ($component['individual_deliveries'] ?? 0),
                            'own_shared_deliveries' => $component['own_shared_deliveries']
                                ?? ($component['owner_shared_deliveries'] ?? 0),
                            'economic_operations' => $component['economic_operations'] ?? 0,
                            'delivery_incentive' => $component['delivery_incentive'] ?? null,
                            'financial_commission_base' => $component['financial_commission_base'] ?? null,
                            'guarantee_total_base' => $component['guarantee_total_base'] ?? null,
                            'penalty' => $component['penalty'] ?? null,
                            'subtotal' => $component['subtotal'] ?? null,
                            'employment_date' => $component['employment_date'] ?? null,
                            'employment_age_months' => $component['employment_age_months'] ?? null,
                            'shared_deliveries_excluded_from_individual_counter' => true,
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
}
