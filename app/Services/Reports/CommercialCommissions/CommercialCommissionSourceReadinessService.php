<?php

namespace App\Services\Reports\CommercialCommissions;

use App\Models\ReportSyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CommercialCommissionSourceReadinessService
{
    public function __construct(
        private readonly CommercialCommissionFormulaConfigService $formulaConfig,
    ) {}

    /** @return array{ready: bool, components: array<string, array<string, mixed>>, blocking: array<int, string>, blocking_details: array<int, array<string, mixed>>, warnings: array<int, string>, source_state: array<string, mixed>} */
    public function inspect(string $scope, string $month, array $dashboard): array
    {
        $period = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $components = match ($scope) {
            'commercials' => [
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
                'purchases' => $this->syncRunState('salesforce_opportunities', 'Compras producidas', $period),
                'cancellations' => $this->localTableState('commercial_financing_penalties', 'Penalizaciones financieras'),
                'reviews' => $this->syncRunState('commercial_reviews', 'Reseñas comerciales', $period),
                'adjustments' => $this->localTableState('commercial_commission_adjustments', 'Ajustes auditados'),
            ],
            'delegations' => [
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
                ...($period->greaterThanOrEqualTo(CarbonImmutable::parse('2026-10-01')) ? [
                    'store_manager_targets' => $this->storeManagerTargetsState($month),
                ] : []),
                'reviews' => $this->delegationReviewsState($dashboard, $period),
            ],
            'area_manager' => [
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
                'objectives' => $this->localTableState('commercial_commission_month_settings', 'Objetivos mensuales', $month),
            ],
            'financials' => [
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
                'incentives' => $this->localTableState('commercial_commission_month_settings', 'Tramos de incentivos', $month),
            ],
            'call_center' => [
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
                'tasaciones' => $this->syncRunState('salesforce_tasaciones', 'Tasaciones', $period),
            ],
            'contact_center' => $period->greaterThanOrEqualTo(CarbonImmutable::parse('2026-09-01')) ? [
                'appointments' => $this->syncRunState(
                    'leads_dashboard',
                    'Leads y citas',
                    $period,
                    fn (ReportSyncRun $run): ?string => $this->leadAppointmentSyncIssue($run),
                ),
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
            ] : [
                'leads' => $this->syncRunState('leads_dashboard', 'Leads y citas', $period),
                'sales' => $this->syncRunState('salesforce_opportunities', 'Oportunidades', $period),
            ],
        };

        $dashboardIssues = collect($dashboard['issues'] ?? [])->map(fn ($issue): string => trim((string) $issue))->filter()->values();
        $blocking = collect($components)->where('blocking', true)->pluck('message')->filter()->merge($dashboardIssues)->unique()->values()->all();
        $blockingDetails = collect($components)
            ->filter(fn (array $state): bool => ($state['blocking'] ?? false) === true && filled($state['message'] ?? null))
            ->map(fn (array $state, string $component): array => [
                'type' => 'source',
                'component' => $component,
                'delegation' => null,
                'store_key' => null,
                'message' => trim((string) $state['message']),
            ])
            ->values();
        $blockingDetails = $blockingDetails->merge($dashboardIssues->map(fn (string $message): array => [
            'type' => 'dashboard',
            'component' => null,
            'delegation' => null,
            'store_key' => null,
            'message' => $message,
        ]));
        $warnings = collect($dashboard['warnings'] ?? [])->map(fn ($warning): string => trim((string) $warning))->filter();
        $presentationStatus = collect($components)->contains(fn (array $state): bool => ($state['blocking'] ?? false)) || $dashboardIssues->isNotEmpty()
            ? 'sources_pending'
            : 'sources_verified_ready';
        $presentationStatusLabel = $presentationStatus === 'sources_pending'
            ? 'Fuentes pendientes'
            : 'Fuentes verificadas y bloque listo para preparar';
        $presentationMessage = $presentationStatus === 'sources_pending'
            ? 'Fuentes pendientes.'
            : 'Fuentes verificadas y el bloque está listo para preparar.';
        $globalIssues = collect();
        $localPendingRows = collect();

        if ($scope === 'delegations') {
            $delegationRows = collect($dashboard['delegation_rows'] ?? []);
            $globalIssues = collect($dashboard['delegation_global_issues'] ?? [])
                ->map(fn (mixed $issue): string => trim((string) $issue))
                ->filter();
            $blocking = collect($blocking)->merge($globalIssues);
            $blockingDetails = $blockingDetails->merge($globalIssues->map(fn (string $message): array => [
                'type' => 'global_reconciliation',
                'component' => null,
                'delegation' => null,
                'store_key' => null,
                'message' => $message,
            ]));
            $managerAlerts = $delegationRows->pluck('store_manager_alert')->filter();
            $validManagerAlerts = $delegationRows
                ->filter(fn (array $row): bool => (int) ($row['store_manager_distinct_count'] ?? 0) >= 2)
                ->pluck('store_manager_alert')
                ->filter();
            $effectiveManagerAlerts = $period->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
                ? $validManagerAlerts
                : $delegationRows
                    ->filter(fn (array $row): bool => (int) ($row['store_manager_distinct_count'] ?? 0) > 2)
                    ->pluck('store_manager_alert')
                    ->filter();

            $localPendingRows = $delegationRows->filter(function (array $row) use ($period): bool {
                if (! array_key_exists('store_manager_local_status_code', $row)
                    && ! array_key_exists('store_manager_local_status', $row)
                    && ! array_key_exists('store_manager_status', $row)) {
                    return false;
                }

                $expectedStatus = $period->greaterThanOrEqualTo(CarbonImmutable::parse(StoreManagerCommissionPlanCalculator::EFFECTIVE_FROM))
                    && ($row['store_manager_plan'] ?? null) === 'october_2026'
                    ? 'calculated'
                    : 'ready';
                $localStatus = $row['store_manager_local_status_code']
                    ?? (($row['store_manager_local_status'] ?? null) === 'calculated_provisional'
                        ? 'calculated'
                        : ($row['store_manager_status'] ?? null));

                return $localStatus !== $expectedStatus;
            });
            $localPendingDetails = $localPendingRows->map(function (array $row): array {
                $underlying = collect([
                    'store_manager_issues' => $row['store_manager_issues'] ?? [],
                    'certification' => $row['store_manager_certification_issues'] ?? [],
                    'economic' => $row['store_manager_economic_issues'] ?? [],
                    'membership' => $row['store_manager_membership_issues'] ?? [],
                    'membership_blocking' => $row['store_manager_blocking_membership_issues'] ?? [],
                    'uncertainty' => $row['store_manager_uncertainty_issues'] ?? [],
                    'uncertainty_blocking' => $row['store_manager_blocking_uncertainty_issues'] ?? [],
                    'operational' => $row['store_manager_operational_issues'] ?? [],
                    'identity' => $row['store_manager_identity_issues'] ?? [],
                    'global' => $row['store_manager_global_issues'] ?? [],
                ])->map(fn (mixed $issues): array => array_values(array_filter((array) $issues, fn (mixed $issue): bool => trim((string) $issue) !== '')))
                    ->filter(fn (array $issues): bool => $issues !== [])
                    ->all();

                return [
                    'type' => 'local_store_manager',
                    'component' => 'store_manager_economic_team',
                    'delegation' => (string) ($row['delegation_name'] ?? 'desconocida'),
                    'store_key' => (string) ($row['store_manager_target_key'] ?? ''),
                    'message' => 'La tienda '.($row['delegation_name'] ?? 'desconocida').' tiene componentes económicos pendientes.',
                    'expected_status' => 'calculated',
                    'actual_status' => $row['store_manager_local_status_code']
                        ?? (($row['store_manager_local_status'] ?? null) === 'calculated_provisional'
                            ? 'calculated'
                            : ($row['store_manager_status'] ?? null)),
                    'underlying' => $underlying,
                ];
            });
            $blocking = collect($blocking)->merge($localPendingDetails->pluck('message'));
            $blockingDetails = $blockingDetails->merge($localPendingDetails);
            // From the October 2026 Store Manager plan onward, the closing
            // manager owns the whole monthly attribution. Multiple historical
            // managers remain an audit warning and must not block preparation
            // by themselves.

            // Legacy snapshots may retain obsolete coverage warnings. Remove only
            // alerts explicitly linked to manager rows, preserving source warnings.
            $warnings = $warnings
                ->reject(fn (string $warning): bool => $managerAlerts->contains($warning))
                ->merge($effectiveManagerAlerts);

            $hasSourceBlocks = collect($components)->contains(fn (array $state): bool => ($state['blocking'] ?? false));
            if ($hasSourceBlocks) {
                $presentationStatus = 'sources_pending';
                $presentationStatusLabel = 'Fuentes pendientes';
                $presentationMessage = 'Fuentes pendientes.';
            } elseif ($dashboardIssues->isNotEmpty() || $globalIssues->isNotEmpty()) {
                $presentationStatus = 'sources_verified_global_block';
                $presentationStatusLabel = 'Fuentes verificadas con bloqueos globales';
                $presentationMessage = 'Fuentes verificadas. Preparación bloqueada por bloqueos globales.';
            } elseif ($localPendingRows->isNotEmpty()) {
                $presentationStatus = 'sources_verified_local_economic_block';
                $presentationStatusLabel = 'Fuentes verificadas con incidencias económicas locales';
                $presentationMessage = 'Fuentes verificadas. Preparación bloqueada por incidencias económicas locales.';
            } else {
                $presentationStatus = 'sources_verified_ready';
                $presentationStatusLabel = 'Fuentes verificadas y bloque listo para preparar';
                $presentationMessage = 'Fuentes verificadas y el bloque está listo para preparar.';
            }
        }

        $blocking = collect($blocking)->unique()->values()->all();
        $blockingDetails = $blockingDetails
            ->filter(fn (mixed $detail): bool => is_array($detail) && trim((string) ($detail['message'] ?? '')) !== '')
            ->unique(fn (array $detail): string => implode('|', [
                (string) ($detail['type'] ?? ''),
                (string) ($detail['component'] ?? ''),
                (string) ($detail['delegation'] ?? ''),
                (string) ($detail['store_key'] ?? ''),
                (string) ($detail['message'] ?? ''),
            ]))
            ->values()
            ->all();

        return [
            'ready' => $blocking === [],
            'components' => $components,
            'blocking' => $blocking,
            'blocking_details' => $blockingDetails,
            'warnings' => $warnings->unique()->values()->all(),
            'presentation_status' => $presentationStatus,
            'presentation_status_label' => $presentationStatusLabel,
            'presentation_message' => $presentationMessage,
            'global_issues' => $globalIssues->unique()->values()->all(),
            'local_pending_store_count' => $localPendingRows->count(),
            'local_pending_stores' => $localPendingRows
                ->map(fn (array $row): string => (string) ($row['delegation_name'] ?? 'desconocida'))
                ->values()
                ->all(),
            'source_state' => collect($components)->map(fn (array $state): array => [
                'status' => $state['status'],
                'checked_at' => $state['checked_at'],
                'updated_at' => $state['updated_at'],
                'message' => $state['message'],
            ])->all(),
        ];
    }

    private function syncRunState(string $dataset, string $label, CarbonImmutable $month, ?callable $runValidator = null): array
    {
        if (! Schema::hasTable('report_sync_runs')) {
            return $this->state($label, 'error', true, null, 'No existe metadata de sincronización.');
        }

        return $month->isCurrentMonth()
            ? $this->currentMonthSyncRunState($dataset, $label, $month, $runValidator)
            : $this->completedFullMonthState($dataset, $label, $month, true, $runValidator);
    }

    /**
     * Returns verifiable complete historical coverage without applying the
     * freshness policy. Historical reference months must not become invalid
     * merely because their successful synchronization is old.
     */
    public function historicalFullMonthCoverageState(string $dataset, string $label, CarbonImmutable $month): array
    {
        if (! Schema::hasTable('report_sync_runs')) {
            return $this->state($label, 'error', true, null, 'No existe metadata de sincronización.');
        }

        return $this->completedFullMonthState($dataset, $label, $month, false);
    }

    private function completedFullMonthState(string $dataset, string $label, CarbonImmutable $month, bool $requireFresh, ?callable $runValidator = null): array
    {
        $monthEnd = $month->addMonth();
        $run = ReportSyncRun::query()
            ->where('dataset', $dataset)
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->where('period_start_at', '<=', $month)
            ->where('period_end_at', '>=', $monthEnd)
            ->latest('started_at')
            ->first();

        if ($run === null) {
            return $this->state($label, 'error', true, null, 'No existe una sincronización verificable que cubra el mes.');
        }

        $maxAge = max(1, (int) config('commercial_commissions.closure_source_max_age_hours', 48));
        if ($requireFresh && $run->completed_at->lt(now()->subHours($maxAge))) {
            return $this->state($label, 'stale', true, $run->completed_at->toIso8601String(), 'La sincronización está desactualizada.');
        }

        if ($runValidator !== null && ($message = $runValidator($run)) !== null) {
            return $this->state($label, 'error', true, $run->completed_at->toIso8601String(), $message);
        }

        return $this->state($label, 'ready', false, $run->completed_at->toIso8601String(), 'Fuente sincronizada correctamente.');
    }

    private function currentMonthSyncRunState(string $dataset, string $label, CarbonImmutable $month, ?callable $runValidator = null): array
    {
        $now = CarbonImmutable::now($month->getTimezone())->min($month->addMonth());
        $runs = ReportSyncRun::query()
            ->where('dataset', $dataset)
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->where('period_end_at', '>', $month)
            ->where('period_start_at', '<', $now)
            ->orderBy('period_start_at')
            ->orderBy('period_end_at')
            ->get(['period_start_at', 'period_end_at', 'completed_at', 'stats']);

        if ($runs->isEmpty()) {
            return $this->state($label, 'error', true, null, 'No hay datos completos para el mes seleccionado.');
        }

        $coveredUntil = $month;
        foreach ($runs as $run) {
            $start = CarbonImmutable::parse($run->period_start_at);
            $end = CarbonImmutable::parse($run->period_end_at);

            if ($start->greaterThan($coveredUntil)) {
                return $this->state($label, 'error', true, $run->completed_at->toIso8601String(), 'Faltan datos de una parte del mes seleccionado.');
            }

            if ($end->greaterThan($coveredUntil)) {
                $coveredUntil = $end;
            }
        }

        $maxAge = max(1, (int) config('commercial_commissions.closure_source_max_age_hours', 48));
        if ($coveredUntil->lt($now->subHours($maxAge))) {
            return $this->state($label, 'stale', true, $coveredUntil->toIso8601String(), 'Datos pendientes de actualización.');
        }

        if ($runValidator !== null) {
            foreach ($runs as $run) {
                if (($message = $runValidator($run)) !== null) {
                    return $this->state($label, 'error', true, $run->completed_at->toIso8601String(), $message);
                }
            }
        }

        return $this->state($label, 'ready', false, $coveredUntil->toIso8601String(), 'Datos disponibles para el mes seleccionado.');
    }

    /**
     * Solo una sincronización nueva que informe true explícitamente es
     * certificable; los runs históricos sin el indicador quedan bloqueados.
     */
    private function leadAppointmentSyncIssue(ReportSyncRun $run): ?string
    {
        $appointmentFieldsAvailable = data_get($run->stats, 'leads.appointment_fields_available');

        if ($appointmentFieldsAvailable !== true) {
            if ($appointmentFieldsAvailable === false) {
                return 'La sincronización de Leads no contiene todos los campos de citas requeridos.';
            }

            return 'La sincronización de Leads no certifica los campos de citas requeridos; debe ejecutarse una nueva sincronización.';
        }

        return null;
    }

    private function localTableState(string $table, string $label, ?string $month = null): array
    {
        if (! Schema::hasTable($table)) {
            return $this->state($label, 'error', true, null, 'Falta el esquema local requerido.');
        }

        $query = DB::table($table);
        if ($month !== null && Schema::hasColumn($table, 'month')) {
            $query->where('month', $month);
        }
        $updated = Schema::hasColumn($table, 'updated_at') ? $query->max('updated_at') : null;

        return $this->state($label, 'ready', false, $updated ? CarbonImmutable::parse($updated)->toIso8601String() : null, 'Fuente local disponible; cero registros es un resultado válido.');
    }

    private function delegationReviewsState(array $dashboard, CarbonImmutable $month): array
    {
        $rows = collect($dashboard['delegation_rows'] ?? []);
        if ($rows->isEmpty()) {
            return $this->state('Reseñas de Delegaciones', 'ready', false, null, 'No hay delegaciones comisionables; cero consultas es válido.');
        }

        $rowsRequiringEndpoint = $rows->reject(
            fn (array $row): bool => $this->isAuthorizedStoreManagerReviewException($row, $month)
                || $this->isEconomicallyInertNotApplicableReviewRow($row)
        );

        if ($rowsRequiringEndpoint->isEmpty()) {
            return $this->state('Reseñas de Delegaciones', 'ready', false, null, 'No hay delegaciones que requieran consulta de reseñas; cero consultas es válido.');
        }

        $invalid = $rowsRequiringEndpoint->filter(fn (array $row): bool => ($row['reviews_technical_status'] ?? null) !== 'available');
        $oldest = $rowsRequiringEndpoint->pluck('reviews_fetched_at')->filter()->map(fn ($value) => CarbonImmutable::parse($value))->sort()->first();
        $maxAgeMinutes = max(1, (int) config('services.internal_reviews.cache_minutes', 15)) + 5;

        if ($invalid->isNotEmpty()) {
            return $this->state('Reseñas de Delegaciones', 'error', true, $oldest?->toIso8601String(), 'El endpoint interno no devolvió datos válidos para todas las delegaciones.');
        }
        if ($oldest === null || $oldest->lt(now()->subMinutes($maxAgeMinutes))) {
            return $this->state('Reseñas de Delegaciones', 'stale', true, $oldest?->toIso8601String(), 'La caché del endpoint interno no tiene una verificación reciente.');
        }

        return $this->state('Reseñas de Delegaciones', 'ready', false, $oldest->toIso8601String(), 'Endpoint interno y caché verificados para '.$month->translatedFormat('F \d\e Y').'.');
    }

    private function storeManagerTargetsState(string $month): array
    {
        if (! Schema::hasTable('store_manager_commission_targets')) {
            return $this->state('Objetivos de jefes de tienda', 'error', true, null, 'Falta el esquema persistente de objetivos de jefes de tienda.');
        }

        $count = DB::table('store_manager_commission_targets')->where('month', $month)->count();
        if ($count === 0) {
            return $this->state('Objetivos de jefes de tienda', 'pending', true, null, 'No hay objetivos persistidos para el mes seleccionado.');
        }
        if ($month === '2026-10' && $count !== 34) {
            return $this->state('Objetivos de jefes de tienda', 'error', true, null, 'La configuración debe contener exactamente 34 objetivos por tienda.');
        }

        $invalid = DB::table('store_manager_commission_targets')
            ->where('month', $month)
            ->where(function ($query): void {
                $query->whereNull('delivery_target')
                    ->orWhereNull('purchase_target');
            })
            ->exists();
        if ($invalid) {
            return $this->state('Objetivos de jefes de tienda', 'error', true, null, 'Hay objetivos de jefes de tienda incompletos o no verificables.');
        }

        return $this->state('Objetivos de jefes de tienda', 'ready', false, DB::table('store_manager_commission_targets')->where('month', $month)->max('updated_at'), 'Objetivos persistidos y auditables.');
    }

    private function isEconomicallyInertNotApplicableReviewRow(array $row): bool
    {
        if (($row['reviews_technical_status'] ?? null) !== 'not_applicable') {
            return false;
        }

        $numericFields = [
            'target_deliveries',
            'deliveries_count',
            'rentability_total',
            'prima_final_before_reviews',
            'reviews_commission_amount',
            'total_commission',
        ];

        foreach ([...$numericFields, 'objective_reached'] as $field) {
            if (! array_key_exists($field, $row)) {
                return false;
            }
        }

        foreach ($numericFields as $field) {
            if (! is_numeric($row[$field])) {
                return false;
            }
        }

        return (float) $row['target_deliveries'] <= 0.0
            && (float) $row['deliveries_count'] <= 0.0
            && $row['objective_reached'] === false
            && (float) $row['rentability_total'] === 0.0
            && (float) $row['prima_final_before_reviews'] === 0.0
            && (float) $row['reviews_commission_amount'] === 0.0
            && (float) $row['total_commission'] === 0.0;
    }

    private function isAuthorizedStoreManagerReviewException(array $row, CarbonImmutable $month): bool
    {
        if (($row['store_manager_plan'] ?? null) !== 'october_2026'
            || ($row['reviews_exception_applied'] ?? false) !== true
            || ($row['reviews_economic_status'] ?? null) !== 'not_applicable'
            || ! is_numeric($row['store_reviews_adjustment'] ?? null)
            || (float) $row['store_reviews_adjustment'] !== 0.0) {
            return false;
        }

        $exception = $this->formulaConfig->storeManagerReviewExceptionFor(
            (string) ($row['delegation_name'] ?? ''),
            $month,
            is_string($row['reviews_technical_status'] ?? null) ? $row['reviews_technical_status'] : null,
        );

        return $exception !== null
            && ($row['reviews_exception_code'] ?? null) === $exception['code']
            && ($row['reviews_exception_label'] ?? null) === $exception['display_label'];
    }

    private function state(string $label, string $status, bool $blocking, ?string $updatedAt, string $message): array
    {
        return [
            'label' => $label,
            'status' => $status,
            'blocking' => $blocking,
            'updated_at' => $updatedAt,
            'checked_at' => now()->toIso8601String(),
            'message' => $message,
        ];
    }
}
