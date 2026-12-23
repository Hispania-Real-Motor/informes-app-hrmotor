<?php

namespace App\Http\Controllers\Reports\CommercialCommissions;

use App\Http\Controllers\Controller;
use App\Models\CommercialCommissionAdjustment;
use App\Models\CommercialCommissionClosure;
use App\Models\ReportUser;
use App\Services\Reports\AreaManagerCommissions\AreaManagerCommissionDashboardService;
use App\Services\Reports\CallCenterCommissions\CallCenterCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\AreaRestrictedCommissionScope;
use App\Services\Reports\CommercialCommissions\CommercialCommissionAuditProjectionService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionClosureService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\CommissionMonthResolver;
use App\Services\Reports\ContactCenterCommissions\ContactCenterCommissionDashboardService;
use App\Services\Reports\FinancialCommissions\FinancialCommissionDashboardService;
use App\Support\ReportUserAccess;
use App\Support\SimpleXlsxWorkbookWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CommercialCommissionDashboardController extends Controller
{
    public function index(
        Request $request,
        CommercialCommissionDashboardService $dashboard,
        CommercialCommissionFormulaConfigService $formulaConfig,
        CallCenterCommissionDashboardService $callCenterDashboard,
        ContactCenterCommissionDashboardService $contactCenterDashboard,
        AreaManagerCommissionDashboardService $areaManagerDashboard,
        FinancialCommissionDashboardService $financialDashboard,
        AreaRestrictedCommissionScope $areaScope,
        CommercialCommissionClosureService $closureService,
        CommercialCommissionAuditProjectionService $auditProjection,
        CommissionMonthResolver $monthResolver,
    ) {
        $selectedMonth = $request->query('month');
        $callCenterContractFrom = $request->query('call_center_contract_from');
        $callCenterContractTo = $request->query('call_center_contract_to');
        $isAreaRestricted = ReportUserAccess::isAreaManager($request);
        $areaZoneLabel = ReportUserAccess::areaZoneLabel($request);
        $role = ReportUserAccess::role($request);
        $delegationScope = ReportUserAccess::delegationName($request);
        $commercialScope = ReportUserAccess::salesforceUserId($request);
        $canViewCallContactDetails = ReportUserAccess::canViewCallContactCommissionDetails($request);
        $activeCommissionTab = match ($role) {
            ReportUser::ROLE_FINANCIAL => 'financials',
            ReportUser::ROLE_DELEGATION_MANAGER => 'delegations',
            ReportUser::ROLE_COMMERCIAL => 'summary',
            default => $this->resolveActiveTab($request->query('tab'), $isAreaRestricted, $canViewCallContactDetails),
        };

        if (! ReportUserAccess::canViewCommercialCommissions($request)) {
            return redirect()->route('reports.leads.index');
        }

        if (ReportUserAccess::isContactCenterViewer($request)) {
            $query = $request->query();
            if (array_key_exists('tab', $query) && $request->query('tab') !== 'contact-center') {
                abort(403);
            }

            return $this->renderContactCenterViewer(
                $request,
                $contactCenterDashboard,
                $closureService,
                $monthResolver,
            );
        }

        if (ReportUserAccess::isCommissionAuditor($request)) {
            $requestedAuditScope = is_string($request->query('audit_scope', $request->query('scope')))
                ? $request->query('audit_scope', $request->query('scope'))
                : null;
            $approvalScopes = ReportUserAccess::commissionApprovalScopes($request);
            $canViewFinancialApprovalDetail = $requestedAuditScope === CommercialCommissionClosure::SCOPE_FINANCIALS
                && in_array(CommercialCommissionClosure::SCOPE_FINANCIALS, $approvalScopes, true);
            $projection = $canViewFinancialApprovalDetail
                ? $auditProjection->build(
                    is_string($selectedMonth) ? $selectedMonth : null,
                    $requestedAuditScope,
                    true,
                )
                : $auditProjection->build(
                    is_string($selectedMonth) ? $selectedMonth : null,
                    $requestedAuditScope,
                );

            return view('reports.commercial-commissions.audit-summary', [
                'auditProjection' => $projection,
                'auditProjectionService' => $auditProjection,
                'financialApprovalDashboard' => $projection['financial_approval_dashboard'] ?? null,
                'directorApprovalOverview' => $closureService->approvalOverview(is_string($selectedMonth) ? $selectedMonth : null, allowedScopes: $approvalScopes),
                'canSeeSyncDiagnostics' => false,
                'canReopenEconomicClosures' => false,
            ]);
        }

        $payload = $dashboard->build(
            $selectedMonth,
            includeSummaryRows: $activeCommissionTab === 'summary',
            includeDelegationRows: $activeCommissionTab === 'delegations',
            includeDetails: $activeCommissionTab === 'summary',
        );
        $closureScope = match ($activeCommissionTab) {
            'summary' => 'commercials',
            'delegations' => 'delegations',
            'area-manager' => 'area_manager',
            'financials' => 'financials',
            'call-center' => 'call_center',
            'contact-center' => 'contact_center',
            default => null,
        };
        $availableClosureScopes = $closureService->availableScopes($payload['month']);
        if ($closureScope !== null && ! in_array($closureScope, $availableClosureScopes, true)) {
            $closureScope = null;
        }
        $commissionClosure = $closureScope ? $closureService->status($payload['month'], $closureScope) : null;
        $hasCustomCallCenterFilters = $closureScope === 'call_center'
            && (filled($callCenterContractFrom) || filled($callCenterContractTo));
        $canonicalCallCenterClosureSummary = $hasCustomCallCenterFilters
            ? $closureService->approvalSummary($payload['month'], 'call_center')
            : null;
        $livePayload = $payload;
        $closureSnapshot = $closureScope ? $closureService->candidateOrDefinitiveSnapshot($payload['month'], $closureScope) : null;
        if ($closureSnapshot !== null && $closureScope === 'commercials') {
            $payload = $closureSnapshot['commercials'];
            $payload['economic_status'] = $commissionClosure['status'];
            $payload['dataset_cutoff_at'] = $commissionClosure['data_cutoff_at'];
            $payload['formula_version'] = $commissionClosure['formula_version'];
        }
        if ($closureSnapshot !== null && $closureScope === 'delegations') {
            $payload = $closureSnapshot['delegations'];
            $payload['economic_status'] = $commissionClosure['status'];
            $payload['dataset_cutoff_at'] = $commissionClosure['data_cutoff_at'];
            $payload['formula_version'] = $commissionClosure['formula_version'];
        }
        if ($closureSnapshot !== null && $closureScope === 'financials') {
            $financialSnapshot = $closureSnapshot['financials'] ?? null;
            if (is_array($financialSnapshot)
                && ($commissionClosure['status'] ?? null) !== CommercialCommissionClosure::STATUS_DEFINITIVE) {
                $snapshotIssues = $closureService->financialDashboardIntegrityIssues($financialSnapshot, $payload['month']);
                if ($snapshotIssues !== []) {
                    $existingIssues = is_array($financialSnapshot['issues'] ?? null)
                        ? $financialSnapshot['issues']
                        : [];
                    $financialSnapshot = [
                        ...$financialSnapshot,
                        'ready' => false,
                        'issues' => array_values(array_unique([
                            ...$existingIssues,
                            ...$snapshotIssues,
                        ])),
                        'summary_rows' => [],
                        'segment_summary_rows' => [],
                        'delegation_rows' => [],
                        'detail_rows' => [],
                    ];
                }
            }
        }
        if ($closureSnapshot !== null && $closureScope === 'call_center') {
            $callCenterSnapshot = $closureSnapshot['call_center'] ?? null;
        }
        if ($closureSnapshot !== null && $closureScope === 'contact_center') {
            $contactCenterSnapshot = $closureSnapshot['contact_center'] ?? null;
        }

        $canApproveExceptionalDelegations = ReportUserAccess::canApproveExceptionalDelegations($request);
        $canViewExceptionalDelegationsSnapshot = ReportUserAccess::isAdmin($request) || $canApproveExceptionalDelegations;
        $exceptionalDelegationsSnapshotForView = $activeCommissionTab === 'delegations'
            && $canViewExceptionalDelegationsSnapshot
            ? $closureService->exceptionalDelegationsSnapshot($payload['month'])
            : null;
        if ($exceptionalDelegationsSnapshotForView !== null) {
            $payload = $exceptionalDelegationsSnapshotForView['payload']['delegations'];
            $payload['economic_status'] = 'exceptional_'.$exceptionalDelegationsSnapshotForView['closure']['status'];
            $payload['dataset_cutoff_at'] = $exceptionalDelegationsSnapshotForView['closure']['data_cutoff_at'];
            $payload['formula_version'] = $exceptionalDelegationsSnapshotForView['closure']['formula_version'];
            $payload['settlement_mode'] = CommercialCommissionClosureService::EXCEPTIONAL_SETTLEMENT_MODE;
        }

        if ($isAreaRestricted) {
            if ($areaZoneLabel === null) {
                $payload['summary_rows'] = [];
                $payload['delegation_rows'] = [];
                $payload['issues'][] = 'El usuario Area Manager no tiene una zona configurada.';
            } else {
                $payload = $areaScope->commercialDashboard(
                    $payload,
                    $areaZoneLabel,
                    ReportUserAccess::current($request)['email'] ?? null,
                );
            }
        }
        if ($role === ReportUser::ROLE_DELEGATION_MANAGER) {
            abort_if($delegationScope === null, 403, 'El responsable no tiene delegación configurada.');
            $payload = $areaScope->delegationDashboard($payload, $delegationScope);
        }
        if ($role === ReportUser::ROLE_COMMERCIAL) {
            abort_if($commercialScope === null, 403, 'El comercial no tiene Salesforce User ID configurado.');
            $payload = $areaScope->commercialDashboardByUser($payload, $commercialScope);
        }

        // Keep the live dataset for readiness checks when a frozen candidate is
        // displayed. Only the active scope is built here; the snapshot remains
        // the source of the amounts shown in the page.
        $canPrepareEconomicClosures = ReportUserAccess::canPrepareEconomicClosures($request);
        $needsLiveActiveClosureDashboard = $closureSnapshot === null
            || ($canPrepareEconomicClosures && ($commissionClosure['status'] ?? null) !== CommercialCommissionClosure::STATUS_DEFINITIVE);
        $liveActiveClosureDashboard = $needsLiveActiveClosureDashboard ? match ($closureScope) {
            'commercials', 'delegations' => $livePayload,
            'area_manager' => $areaManagerDashboard->build($payload['month'], $isAreaRestricted ? $areaZoneLabel : null),
            'financials' => $financialDashboard->build($payload['month']),
            'call_center' => $callCenterDashboard->build(
                $payload['month'],
                is_string($callCenterContractFrom) ? $callCenterContractFrom : null,
                is_string($callCenterContractTo) ? $callCenterContractTo : null,
            ),
            'contact_center' => $contactCenterDashboard->build($payload['month']),
            default => null,
        } : null;

        $callCenterPayload = $activeCommissionTab === 'call-center'
            ? (($callCenterSnapshot ?? null) ?? $liveActiveClosureDashboard ?? $callCenterDashboard->build(
                $payload['month'],
                is_string($callCenterContractFrom) ? $callCenterContractFrom : null,
                is_string($callCenterContractTo) ? $callCenterContractTo : null,
            ))
            : $this->emptyCallCenterDashboard(
                $payload['month'],
                $payload['month_label'],
                is_string($callCenterContractFrom) ? $callCenterContractFrom : null,
                is_string($callCenterContractTo) ? $callCenterContractTo : null
            );
        $contactCenterPayload = $activeCommissionTab === 'contact-center'
            ? (($contactCenterSnapshot ?? null) ?? $liveActiveClosureDashboard ?? $contactCenterDashboard->build($payload['month']))
            : $this->emptyContactCenterDashboard($payload['month'], $payload['month_label']);
        $areaManagerPayload = $activeCommissionTab === 'area-manager'
            ? (($isAreaRestricted
                ? data_get($closureSnapshot, 'area_manager_by_zone.'.ReportUserAccess::areaZoneKey($request))
                : ($closureSnapshot['area_manager'] ?? null))
                ?? $liveActiveClosureDashboard
                ?? $areaManagerDashboard->build($payload['month'], $isAreaRestricted ? $areaZoneLabel : null))
            : $this->emptyAreaManagerDashboard($payload['month'], $payload['month_label']);
        $financialPayload = $activeCommissionTab === 'financials'
            ? (($financialSnapshot ?? null) ?? $liveActiveClosureDashboard ?? $financialDashboard->build($payload['month']))
            : $this->emptyFinancialDashboard($payload['month'], $payload['month_label']);
        $universeReconciliation = $this->universeReconciliation(
            $activeCommissionTab,
            $payload,
            $callCenterPayload,
            $contactCenterPayload,
            $areaManagerPayload,
            $financialPayload,
        );
        $activeClosureDashboard = $canPrepareEconomicClosures ? $liveActiveClosureDashboard : null;
        $approvalScopes = ReportUserAccess::commissionApprovalScopes($request);
        if ($role === ReportUser::ROLE_FINANCIAL) {
            $approvalScopes = array_values(array_intersect($approvalScopes, ['financials']));
        }
        $exceptionalDelegationsOverview = $payload['month'] === CommercialCommissionClosureService::EXCEPTIONAL_DELEGATIONS_MONTH
            && ($canPrepareEconomicClosures || $canApproveExceptionalDelegations)
            ? $closureService->exceptionalDelegationsOverview(
                $payload['month'],
                $activeCommissionTab === 'delegations' && $canPrepareEconomicClosures ? $payload : null,
                $canPrepareEconomicClosures,
                $canApproveExceptionalDelegations,
            )
            : null;
        $commissionManagementOverview = $closureService->managementOverview(
            $payload['month'],
            $canPrepareEconomicClosures,
            $approvalScopes,
            $closureScope,
            $activeClosureDashboard,
            $exceptionalDelegationsOverview,
        );
        // Keep the existing view data contracts for audit helpers and tests,
        // while the page renders the single merged management card.
        $directorApprovalOverview = collect($commissionManagementOverview)
            ->filter(fn (array $row): bool => ($row['approval_permission'] ?? false) === true)
            ->values()
            ->all();
        $adminPreparationOverview = $canPrepareEconomicClosures
            ? $commissionManagementOverview
            : [];
        $hasDefinitiveStoreManagerSnapshot = $closureScope === CommercialCommissionClosure::SCOPE_DELEGATIONS
            && ($commissionClosure['status'] ?? null) === CommercialCommissionClosure::STATUS_DEFINITIVE
            && collect($payload['delegation_rows'] ?? [])->contains(
                fn (array $row): bool => ($row['store_manager_plan'] ?? null) === 'october_2026'
            );
        $isNewStoreManagerPlan = collect($payload['delegation_rows'] ?? [])->contains(
            fn (array $row): bool => ($row['store_manager_plan'] ?? null) === 'october_2026'
        );

        return view('reports.commercial-commissions.index', [
            'activeCommissionTab' => $activeCommissionTab,
            'reportUserRole' => ReportUserAccess::role($request),
            'canSeeSyncDiagnostics' => ReportUserAccess::canSeeSyncDiagnostics($request),
            'canBrowseAreaManagers' => ReportUserAccess::canBrowseAreaManagers($request),
            'isAreaRestricted' => $isAreaRestricted,
            'areaZoneLabel' => $areaZoneLabel,
            'selectedMonth' => $selectedMonth,
            'dashboard' => $payload,
            'callCenterDashboard' => $callCenterPayload,
            'contactCenterDashboard' => $contactCenterPayload,
            'areaManagerDashboard' => $areaManagerPayload,
            'financialDashboard' => $financialPayload,
            'formulaSettings' => $closureSnapshot['formula_settings'] ?? $formulaConfig->forMonth($payload['month']),
            'commissionClosure' => $commissionClosure,
            'closureScope' => $closureScope,
            'canManageEconomicClosures' => ReportUserAccess::canManageEconomicClosures($request),
            'canPrepareEconomicClosures' => $canPrepareEconomicClosures,
            'canApproveEconomicClosures' => $closureScope !== null && ReportUserAccess::canApproveCommissionClosure($request, $closureScope),
            'canApproveExceptionalDelegations' => $canApproveExceptionalDelegations,
            'approvalScopes' => $approvalScopes,
            'canReopenEconomicClosures' => ReportUserAccess::canReopenEconomicClosures($request),
            'canSeeClosureApprovalMetadata' => ReportUserAccess::isAdmin($request) || $approvalScopes !== [],
            'canViewCallContactDetails' => $canViewCallContactDetails,
            'canManageFinancingPenalties' => ReportUserAccess::canManageFinancingPenalties($request),
            'canSeeUniverseReconciliation' => ReportUserAccess::isAdmin($request),
            'canAuditEconomicReviews' => ReportUserAccess::canAudit($request),
            'canViewEmploymentDates' => ReportUserAccess::canAudit($request),
            'canAuditDelegationDeliveries' => in_array($role, [
                ReportUser::ROLE_ADMIN,
                ReportUser::ROLE_DIRECTOR,
                ReportUser::ROLE_AREA_MANAGER,
                ReportUser::ROLE_DELEGATION_MANAGER,
            ], true),
            'universeReconciliation' => $universeReconciliation,
            'canonicalCallCenterClosureSummary' => $canonicalCallCenterClosureSummary,
            'hasCustomCallCenterFilters' => $hasCustomCallCenterFilters,
            'directorApprovalOverview' => $directorApprovalOverview,
            'isDirectorApprovalView' => ReportUserAccess::isDirector($request),
            'adminPreparationOverview' => $adminPreparationOverview,
            'commissionManagementOverview' => $commissionManagementOverview,
            'recentCommercialCommissionAdjustments' => ReportUserAccess::canManageEconomicClosures($request)
                ? CommercialCommissionAdjustment::query()->latest('created_at')->limit(20)->get()
                : collect(),
            'exceptionalDelegationsOverview' => $exceptionalDelegationsOverview,
            'exceptionalDelegationsSnapshot' => $exceptionalDelegationsSnapshotForView,
            'isExceptionalDelegationsView' => $exceptionalDelegationsSnapshotForView !== null,
            'delegationEconomicSummary' => $activeCommissionTab === 'delegations' && $isNewStoreManagerPlan
                ? $this->storeManagerEconomicPresentation(
                    $payload['delegation_rows'] ?? [],
                    $hasDefinitiveStoreManagerSnapshot,
                    $payload,
                    $commissionClosure,
                )
                : null,
        ]);
    }

    private function renderContactCenterViewer(
        Request $request,
        ContactCenterCommissionDashboardService $contactCenterDashboard,
        CommercialCommissionClosureService $closureService,
        CommissionMonthResolver $monthResolver,
    ) {
        $requestedMonth = $request->query('month');
        $monthContext = $monthResolver->resolveWithContext(is_string($requestedMonth) ? $requestedMonth : null);
        $selectedMonth = $monthContext['month'];
        $month = $selectedMonth->format('Y-m');
        $contactCenterPayload = null;

        if (in_array(
            CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            $closureService->availableScopes($selectedMonth),
            true,
        )) {
            $snapshot = $closureService->candidateOrDefinitiveSnapshot(
                $month,
                CommercialCommissionClosure::SCOPE_CONTACT_CENTER,
            );
            $contactCenterPayload = is_array($snapshot)
                ? data_get($snapshot, 'contact_center')
                : null;
        }

        if (! is_array($contactCenterPayload)) {
            $contactCenterPayload = $contactCenterDashboard->build($month, includeDetails: true);
        }

        $contactCenterPayload['month'] ??= $month;
        $contactCenterPayload['month_label'] ??= $selectedMonth->locale('es')->translatedFormat('F Y');

        if ($monthContext['warning'] !== null) {
            $contactCenterPayload['warnings'] = array_values(array_unique(array_filter([
                ...($contactCenterPayload['warnings'] ?? []),
                $monthContext['warning'],
            ])));
        }

        return view('reports.commercial-commissions.contact-center-viewer', [
            'reportUserRole' => ReportUserAccess::role($request),
            'contactCenterDashboard' => $contactCenterPayload,
        ]);
    }

    private function universeReconciliation(
        string $tab,
        array $commercials,
        array $callCenter,
        array $contactCenter,
        array $areaManager,
        array $financials,
    ): array {
        return match ($tab) {
            'delegations' => $this->bridge(
                (int) data_get($commercials, 'diagnostics.opportunities_total', 0),
                max(0, (int) data_get($commercials, 'diagnostics.opportunities_total', 0)
                    - (int) data_get($commercials, 'diagnostics.sales_count', 0)),
                0,
                (int) data_get($commercials, 'diagnostics.sales_count', 0),
                'Oportunidades del mes', 'No son entregas validas de Delegaciones', 'Inclusiones especiales', 'Entregas mostradas'
            ),
            'call-center' => $this->bridge(
                (int) data_get($callCenter, 'diagnostics.monthly_opportunities', 0),
                0,
                (int) data_get($callCenter, 'diagnostics.monthly_tasaciones', 0),
                (int) data_get($callCenter, 'diagnostics.monthly_opportunities', 0)
                    + (int) data_get($callCenter, 'diagnostics.monthly_tasaciones', 0),
                'Oportunidades procesadas', 'Exclusiones previas segun reglas actuales', 'Incluye tasaciones sincronizadas', 'Registros fuente evaluados'
            ),
            'contact-center' => $this->bridge(
                (int) data_get($contactCenter, 'diagnostics.appointments_count', 0),
                0,
                (int) data_get($contactCenter, 'diagnostics.sales_without_appointment_count', 0),
                (int) data_get($contactCenter, 'diagnostics.appointments_count', 0)
                    + (int) data_get($contactCenter, 'diagnostics.sales_without_appointment_count', 0),
                'Citas del mes', 'Exclusiones previas segun reglas actuales', 'Ventas sin cita vinculable', 'Apariciones auditables'
            ),
            'area-manager' => $this->bridge(
                (int) data_get($areaManager, 'diagnostics.delivery_operations_count', 0),
                0,
                (int) data_get($areaManager, 'diagnostics.purchase_operations_count', 0),
                (int) data_get($areaManager, 'diagnostics.delivery_operations_count', 0)
                    + (int) data_get($areaManager, 'diagnostics.purchase_operations_count', 0),
                'Entregas', 'Exclusiones previas segun reglas actuales', 'Compras', 'Apariciones evaluadas'
            ),
            'financials' => $this->bridge(
                (int) data_get($financials, 'diagnostics.eligible_operations_count', 0),
                0,
                0,
                (int) data_get($financials, 'diagnostics.eligible_operations_count', 0),
                'Operaciones elegibles', 'Exclusiones del universo general', 'Inclusiones especiales', 'Operaciones mostradas',
                [(int) data_get($financials, 'diagnostics.profitability_excluded_operations_count', 0).' excluidas solo del bloque de rentabilidad']
            ),
            default => $this->bridge(
                (int) data_get($commercials, 'diagnostics.opportunities_total', 0),
                max(0, (int) data_get($commercials, 'diagnostics.opportunities_total', 0)
                    - (int) data_get($commercials, 'diagnostics.operations_count', 0)),
                0,
                (int) data_get($commercials, 'diagnostics.operations_count', 0),
                'Base comun del mes', 'Exclusiones de Comerciales', 'Inclusiones especiales', 'Operaciones mostradas'
            ),
        };
    }

    private function bridge(
        int $base,
        int $excluded,
        int $included,
        int $shown,
        string $baseLabel,
        string $excludedLabel,
        string $includedLabel,
        string $shownLabel,
        array $notes = [],
    ): array {
        return compact('base', 'excluded', 'included', 'shown', 'baseLabel', 'excludedLabel', 'includedLabel', 'shownLabel', 'notes');
    }

    public function exportCallCenterMissingCaptadorCsv(
        Request $request,
        CallCenterCommissionDashboardService $callCenterDashboard,
    ) {
        abort_unless(ReportUserAccess::isAdmin($request), 403);

        $audit = $callCenterDashboard->missingCaptadorAudit(
            $request->query('month'),
            is_string($request->query('call_center_contract_from')) ? $request->query('call_center_contract_from') : null,
            is_string($request->query('call_center_contract_to')) ? $request->query('call_center_contract_to') : null,
        );

        abort_unless($audit['ready'], 409, implode(' | ', $audit['issues'] ?? ['No se pudo preparar la auditoria.']));

        $rows = $audit['rows'] ?? [];
        $headers = [
            'Opportunity Id',
            'Opportunity Name',
            'Record Type',
            'Stage',
            'Owner',
            'Account',
            'Fecha firma contrato',
            'Fuente',
            'Campos senal',
        ];
        $filename = 'call-center-sin-captador-'.$audit['month'].'.csv';

        return response()->streamDownload(function () use ($rows, $headers): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, $headers);

            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['opportunity_id'] ?? '',
                    $row['opportunity_name'] ?? '',
                    $row['record_type_name'] ?? '',
                    $row['stage_name'] ?? '',
                    $row['owner_name'] ?? '',
                    $row['account_name'] ?? '',
                    $row['contract_signed_date'] ?? '',
                    $row['source'] ?? '',
                    $row['signal_fields'] ?? '',
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportDelegationDeliveriesCsv(
        Request $request,
        CommercialCommissionDashboardService $dashboard,
        AreaRestrictedCommissionScope $areaScope,
    ) {
        $role = ReportUserAccess::role($request);
        abort_unless(in_array($role, [
            ReportUser::ROLE_ADMIN,
            ReportUser::ROLE_DIRECTOR,
            ReportUser::ROLE_AREA_MANAGER,
            ReportUser::ROLE_DELEGATION_MANAGER,
        ], true), 403);
        $audit = $dashboard->delegationDeliveriesAudit($request->query('month'));

        abort_unless($audit['ready'], 409, implode(' | ', $audit['issues'] ?? ['No se pudo preparar la auditoria.']));

        if (ReportUserAccess::isAreaManager($request)) {
            $zoneLabel = ReportUserAccess::areaZoneLabel($request);
            abort_if($zoneLabel === null, 403, 'El usuario no tiene una zona configurada.');
            $audit['rows'] = $areaScope->delegationAuditRows($audit['rows'] ?? [], $zoneLabel);
        }
        if ($role === ReportUser::ROLE_DELEGATION_MANAGER) {
            $delegation = ReportUserAccess::delegationName($request);
            abort_if($delegation === null, 403);
            $audit['rows'] = $areaScope->delegationAuditRowsByDelegation($audit['rows'] ?? [], $delegation);
        }

        $headers = [
            'Opportunity ID',
            'Opportunity Name',
            'Fecha firma contrato',
            'Record Type',
            'Stage',
            'Contrato CV firmado',
            'Motivo de inclusion',
            'Es Facilitea',
            'Owner ID',
            'Owner',
            'Owner activo',
            'Delegacion owner actual',
            'Delegacion owner informe',
            'Tienda entrega-compra',
            'Delegacion calculada',
            'Gestion de venta',
            'Cuenta',
            'Matricula',
            'Vehiculo interes ID',
        ];
        $filename = 'auditoria-entregas-delegaciones-'.$audit['month'].'.csv';

        return response()->streamDownload(function () use ($audit, $headers): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers);

            foreach ($audit['rows'] as $row) {
                fputcsv($output, [
                    $row['opportunity_id'],
                    $row['opportunity_name'],
                    $row['contract_signed_date'],
                    $row['record_type_name'],
                    $row['stage_name'],
                    $row['cv_signed'] ? 'Si' : 'No',
                    $row['inclusion_reason'],
                    $row['is_facilitea'] ? 'Si' : 'No',
                    $row['owner_id'],
                    $row['owner_name'],
                    $row['owner_is_active'] ? 'Si' : 'No',
                    $row['owner_delegation'],
                    $row['report_owner_delegation'],
                    $row['delivery_store'],
                    $row['delegation_calculated'],
                    is_null($row['sale_management']) ? '' : ($row['sale_management'] ? 'Si' : 'No'),
                    $row['account_name'],
                    $row['vehicle_plate'],
                    $row['vehicle_interest_id'],
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportDelegationsXlsx(
        Request $request,
        CommercialCommissionDashboardService $dashboard,
        SimpleXlsxWorkbookWriter $workbookWriter,
        AreaRestrictedCommissionScope $areaScope,
        CommercialCommissionClosureService $closureService,
        CommissionMonthResolver $monthResolver,
    ) {
        $role = ReportUserAccess::role($request);
        abort_unless(in_array($role, [
            ReportUser::ROLE_ADMIN,
            ReportUser::ROLE_DIRECTOR,
            ReportUser::ROLE_AREA_MANAGER,
            ReportUser::ROLE_DELEGATION_MANAGER,
        ], true), 403);
        abort_unless(ReportUserAccess::canExportReport($request, 'commercial-commissions'), 403);

        $isAreaRestricted = ReportUserAccess::isAreaManager($request);
        $areaZoneLabel = ReportUserAccess::areaZoneLabel($request);
        abort_if($isAreaRestricted && $areaZoneLabel === null, 403, 'El usuario no tiene una zona configurada.');

        $month = $monthResolver->resolve($request->query('month'))->format('Y-m');
        $closure = null;
        $snapshot = null;
        $exceptionalSnapshot = (ReportUserAccess::isAdmin($request) || ReportUserAccess::canApproveExceptionalDelegations($request))
            ? $closureService->exceptionalDelegationsSnapshot($month)
            : null;

        if ($exceptionalSnapshot !== null) {
            $closure = $exceptionalSnapshot['closure'];
            $snapshot = $exceptionalSnapshot['payload'];
        } elseif (in_array(CommercialCommissionClosure::SCOPE_DELEGATIONS, $closureService->availableScopes($month), true)) {
            $closure = $closureService->status($month, CommercialCommissionClosure::SCOPE_DELEGATIONS);
            $snapshot = $closureService->candidateOrDefinitiveSnapshot($month, CommercialCommissionClosure::SCOPE_DELEGATIONS);
        }

        if (is_array($snapshot) && is_array($snapshot['delegations'] ?? null)) {
            $payload = $snapshot['delegations'];
            $payload['economic_status'] = $closure['status'] ?? null;
            $payload['dataset_cutoff_at'] = $closure['data_cutoff_at'] ?? null;
            $payload['formula_version'] = $closure['formula_version'] ?? null;
        } else {
            $payload = $dashboard->build(
                $month,
                includeSummaryRows: false,
                includeDelegationRows: true,
                includeDetails: false,
            );
        }

        if ($isAreaRestricted) {
            $payload = $areaScope->commercialDashboard(
                $payload,
                $areaZoneLabel,
                ReportUserAccess::current($request)['email'] ?? null,
            );
        }
        if ($role === ReportUser::ROLE_DELEGATION_MANAGER) {
            $delegation = ReportUserAccess::delegationName($request);
            abort_if($delegation === null, 403);
            $payload = $areaScope->delegationDashboard($payload, $delegation);
        }

        $exportStatusLabel = $this->delegationExportStatusLabel($closure, $payload);
        $economicPresentation = $this->storeManagerEconomicPresentation(
            $payload['delegation_rows'] ?? [],
            $exportStatusLabel === 'Definitivo',
            $payload,
            $closure,
        );
        $exceptionalAcceptedTotal = $exceptionalSnapshot === null
            ? null
            : (is_numeric(data_get($snapshot, 'exceptional.accepted_amounts.total'))
                ? (float) data_get($snapshot, 'exceptional.accepted_amounts.total')
                : null);
        $path = $workbookWriter->write([$this->storeManagerExecutiveCommissionSheet(
            $payload['delegation_rows'] ?? [],
            $month,
            $exportStatusLabel,
            $economicPresentation,
            $exceptionalAcceptedTotal,
        )]);

        return response()
            ->download($path, 'Comisiones_Delegaciones_'.$month.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    public function exportReviewsAuditCsv(
        Request $request,
        CommercialCommissionDashboardService $dashboard,
        CommercialCommissionClosureService $closures,
    ) {
        abort_unless(ReportUserAccess::canAudit($request) && ! ReportUserAccess::isCommissionAuditor($request), 403);
        $month = $request->query('month');
        $snapshot = $closures->definitiveSnapshot($month, 'commercials');
        $audit = $snapshot['review_audit'] ?? $dashboard->reviewAudit($month);
        $filename = 'auditoria-resenas-'.$audit['month'].'.csv';

        return response()->streamDownload(function () use ($audit): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Regla', $audit['rule']], ';');
            fputcsv($output, [
                'Review ID', 'CreatedDate', 'Owner ID', 'Owner', 'Opportunity ID', 'Opportunity',
                'Opportunity Owner ID', 'Opportunity Owner', 'Record Type', 'Fecha firma', 'Motivo', 'Fuente',
            ], ';');
            foreach ($audit['rows'] as $row) {
                fputcsv($output, [
                    $row['review_id'], $row['created_date'], $row['owner_id'], $row['owner_name'],
                    $row['opportunity_id'], $row['opportunity_name'], $row['opportunity_owner_id'],
                    $row['opportunity_owner_name'], $row['opportunity_record_type'],
                    $row['opportunity_signed_date'], $row['inclusion_reason'], $row['source'],
                ], ';');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportCommissionsXlsx(
        Request $request,
        CommercialCommissionDashboardService $dashboard,
        CallCenterCommissionDashboardService $callCenterDashboard,
        ContactCenterCommissionDashboardService $contactCenterDashboard,
        AreaManagerCommissionDashboardService $areaManagerDashboard,
        SimpleXlsxWorkbookWriter $workbookWriter,
        AreaRestrictedCommissionScope $areaScope,
        CommercialCommissionClosureService $closureService,
        CommissionMonthResolver $monthResolver,
    ) {
        abort_unless(ReportUserAccess::canViewCommercialCommissions($request), 403);
        if (ReportUserAccess::isCommissionAuditor($request)) {
            abort_unless(ReportUserAccess::canExportFinancialCommissions($request), 403);
        } else {
            abort_unless(ReportUserAccess::canExportReport($request, 'commercial-commissions'), 403);
        }
        $role = ReportUserAccess::role($request);
        $isAreaRestricted = ReportUserAccess::isAreaManager($request);
        $areaZoneLabel = ReportUserAccess::areaZoneLabel($request);
        abort_if($isAreaRestricted && $areaZoneLabel === null, 403, 'El usuario no tiene una zona configurada.');

        try {
            // The export evaluates six independent dashboards. Keep only one payload
            // in memory at a time so the audit detail arrays cannot exhaust PHP.
            @ini_set('memory_limit', '512M');
            @set_time_limit(120);

            $sheets = [];
            if (in_array($role, [ReportUser::ROLE_FINANCIAL, ReportUser::ROLE_COMMISSION_AUDITOR], true)) {
                $financialExport = $closureService->financialExportPayload($request->query('month'));
                abort_unless($financialExport['ready'], 409, implode(' | ', $financialExport['issues']));
                $month = $financialExport['month'];
                $sheets = $this->financialExportSheets($financialExport);
                $path = $workbookWriter->write($sheets);

                return response()
                    ->download($path, 'comisiones-'.$month.'-financieros.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->deleteFileAfterSend(true);
            }
            $commercialDashboard = $dashboard->build(
                $request->query('month'),
                includeSummaryRows: true,
                includeDelegationRows: true,
                includeDetails: false,
            );
            $commercialSnapshot = $closureService->definitiveSnapshot($commercialDashboard['month'], 'commercials');
            $delegationSnapshot = $closureService->definitiveSnapshot($commercialDashboard['month'], 'delegations');
            $exceptionalDelegationSnapshot = (ReportUserAccess::isAdmin($request) || ReportUserAccess::canApproveExceptionalDelegations($request))
                ? $closureService->exceptionalDelegationsSnapshot($commercialDashboard['month'])
                : null;
            if ($commercialSnapshot !== null) {
                $commercialDashboard = array_replace($commercialDashboard, $commercialSnapshot['commercials']);
            }
            if ($exceptionalDelegationSnapshot !== null) {
                $commercialDashboard['delegation_rows'] = data_get($exceptionalDelegationSnapshot, 'payload.delegations.delegation_rows', []);
            } elseif ($delegationSnapshot !== null) {
                $commercialDashboard['delegation_rows'] = data_get($delegationSnapshot, 'delegations.delegation_rows', []);
            }
            if ($isAreaRestricted) {
                $commercialDashboard = $areaScope->commercialDashboard(
                    $commercialDashboard,
                    $areaZoneLabel,
                    ReportUserAccess::current($request)['email'] ?? null,
                );
            }
            if ($role === ReportUser::ROLE_DELEGATION_MANAGER) {
                $delegation = ReportUserAccess::delegationName($request);
                abort_if($delegation === null, 403);
                $commercialDashboard = $areaScope->delegationDashboard($commercialDashboard, $delegation);
            }
            if ($role === ReportUser::ROLE_COMMERCIAL) {
                $salesforceUserId = ReportUserAccess::salesforceUserId($request);
                abort_if($salesforceUserId === null, 403);
                $commercialDashboard = $areaScope->commercialDashboardByUser($commercialDashboard, $salesforceUserId);
            }
            $month = $commercialDashboard['month'];
            $sheets[] = $this->commercialCommissionSheet(
                'Comerciales',
                'Comercial',
                $commercialDashboard['summary_rows'] ?? [],
            );
            $delegationRows = $commercialDashboard['delegation_rows'] ?? [];
            $isExceptionalDelegationExport = $exceptionalDelegationSnapshot !== null;
            $isDefinitiveDelegationSnapshot = ! $isExceptionalDelegationExport && $delegationSnapshot !== null;
            $exceptionalAcceptedTotal = $isExceptionalDelegationExport
                && is_numeric(data_get($exceptionalDelegationSnapshot, 'payload.exceptional.accepted_amounts.total'))
                ? (float) data_get($exceptionalDelegationSnapshot, 'payload.exceptional.accepted_amounts.total')
                : null;
            $sheets[] = collect($delegationRows)->contains(
                fn (array $row): bool => ($row['store_manager_plan'] ?? null) === 'october_2026'
            )
                ? $this->storeManagerCommissionSheet(
                    $delegationRows,
                    $commercialDashboard['delegation_global_issues'] ?? [],
                    ReportUserAccess::canAudit($request),
                    $isDefinitiveDelegationSnapshot,
                    $isExceptionalDelegationExport,
                    $exceptionalAcceptedTotal,
                )
                : $this->commissionSheet(
                    'Delegaciones',
                    'Delegacion',
                    $delegationRows,
                    'delegation_name',
                    'total_commission',
                );
            unset($commercialDashboard);
            gc_collect_cycles();

            if ($isAreaRestricted) {
                $areaManagerSnapshot = $closureService->definitiveSnapshot($month, 'area_manager');
                $areaManagerPayload = data_get($areaManagerSnapshot, 'area_manager_by_zone.'.ReportUserAccess::areaZoneKey($request))
                    ?? $areaManagerDashboard->build($month, $areaZoneLabel);
                $areaManagerRows = collect($areaManagerPayload['summary_rows'] ?? []);
                $sheets[] = $this->commissionSheet(
                    'Area Managers',
                    'Area Manager',
                    $areaManagerRows->all(),
                    'manager_name',
                    'final_total',
                );

                unset($areaManagerPayload, $areaManagerRows);
                gc_collect_cycles();

                $path = $workbookWriter->write($sheets);

                return response()
                    ->download($path, 'comisiones-'.$month.'-'.str_replace(' ', '-', mb_strtolower($areaZoneLabel)).'.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->deleteFileAfterSend(true);
            }

            if (in_array($role, [ReportUser::ROLE_DELEGATION_MANAGER, ReportUser::ROLE_COMMERCIAL], true)) {
                $path = $workbookWriter->write($sheets);

                return response()
                    ->download($path, 'comisiones-'.$month.'-'.$role.'.xlsx', [
                        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->deleteFileAfterSend(true);
            }

            $callCenterPayload = $callCenterDashboard->build(
                $month,
                is_string($request->query('call_center_contract_from')) ? $request->query('call_center_contract_from') : null,
                is_string($request->query('call_center_contract_to')) ? $request->query('call_center_contract_to') : null,
                includeDetails: false,
            );
            $sheets[] = $this->commissionSheet(
                'Call Center',
                'Agente / captador',
                $callCenterPayload['summary_rows'] ?? [],
                'agent_name',
                'final_total',
            );
            unset($callCenterPayload);
            gc_collect_cycles();

            $contactCenterSnapshot = in_array('contact_center', $closureService->availableScopes($month), true)
                ? $closureService->definitiveSnapshot($month, 'contact_center')
                : null;
            $contactCenterPayload = $contactCenterSnapshot !== null
                ? ($contactCenterSnapshot['contact_center'] ?? [])
                : $contactCenterDashboard->build($month, includeDetails: false);
            if ($this->usesContactCenterRosterPlan($month)) {
                if (! $this->hasCertifiableContactCenterExport($contactCenterPayload, $contactCenterSnapshot)) {
                    return response('Contact Center no dispone de un cálculo económico certificable para el mes seleccionado.', 409);
                }
                $sheets[] = $this->contactCenterRosterSheet($contactCenterPayload['summary_rows'] ?? []);
            } else {
                $sheets[] = $this->commissionSheet(
                    'Contact Center',
                    'Agente / captador',
                    $contactCenterPayload['summary_rows'] ?? [],
                    'agent_name',
                    'final_total',
                );
            }
            if (is_array($contactCenterPayload['responsible_contact_center'] ?? null)) {
                $sheets[] = $this->responsibleContactCenterSheet(
                    $contactCenterPayload['responsible_contact_center'],
                    $this->usesContactCenterRosterPlan($month),
                );
            }
            unset($contactCenterPayload);
            gc_collect_cycles();

            $areaManagerSnapshot = $closureService->definitiveSnapshot($month, 'area_manager');
            $areaManagerPayload = $areaManagerSnapshot['area_manager'] ?? $areaManagerDashboard->build($month);
            $sheets[] = $this->commissionSheet(
                'Area Managers',
                'Area Manager',
                $this->globalAreaManagerExportRows($areaManagerPayload),
                'manager_name',
                'final_total',
            );
            unset($areaManagerPayload);
            gc_collect_cycles();

            $financialExport = $closureService->financialExportPayload($month);
            $sheets = [...$sheets, ...$this->financialExportSheets($financialExport)];
            unset($financialExport);
            gc_collect_cycles();

            $path = $workbookWriter->write($sheets);

            return response()
                ->download($path, 'comisiones-'.$month.'.xlsx', [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->deleteFileAfterSend(true);
        } catch (HttpExceptionInterface $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('No se pudo exportar el XLSX de comisiones.', [
                'month' => $request->query('month'),
                'user_id' => ReportUserAccess::current($request)['id'] ?? null,
                'exception' => $exception,
            ]);

            return redirect()
                ->route('reports.commercial-commissions.index', array_filter([
                    'month' => $request->query('month'),
                    'tab' => 'summary',
                ]))
                ->withErrors(['export' => 'No se pudo generar el Excel de comisiones. El motivo se ha registrado para revision tecnica.']);
        }
    }

    /** @param array<string, mixed>|null $closure */
    private function delegationExportStatusLabel(?array $closure, array $payload): string
    {
        if (($closure['closure_scope'] ?? null) === CommercialCommissionClosure::SCOPE_DELEGATIONS_EXCEPTIONAL) {
            return ($closure['status'] ?? null) === CommercialCommissionClosure::STATUS_DEFINITIVE
                ? 'Aprobado extraordinariamente'
                : 'Preparado excepcionalmente';
        }

        return match ($closure['status'] ?? null) {
            CommercialCommissionClosure::STATUS_DEFINITIVE => 'Definitivo',
            CommercialCommissionClosure::STATUS_PENDING_APPROVAL => 'Pendiente de aprobación',
            CommercialCommissionClosure::STATUS_REOPENED => 'Cálculo reabierto',
            default => ($payload['ready'] ?? false) === true
                ? 'Calculada · pendiente de aprobación'
                : 'Cálculo provisional',
        };
    }

    /**
     * Resolve the mutually exclusive economic presentation categories used by
     * the Delegations screen and the executive XLSX.
     *
     * The values are presentation data only. The source row fields remain the
     * authority for calculations, readiness and approval. In particular, the
     * raw arithmetic subtotal is an audit universe over every numeric row,
     * while a partial row is shown once as a zero-floored, non-approvable
     * estimate.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $closure
     * @return array<string, mixed>
     */
    private function storeManagerEconomicPresentation(
        array $rows,
        bool $isDefinitiveSnapshot,
        array $payload = [],
        ?array $closure = null,
    ): array {
        $totals = [
            'calculated' => 0.0,
            'operational_provisional' => 0.0,
            'partial_estimate' => 0.0,
            'partial_arithmetic' => 0.0,
            'definitive' => 0.0,
            'visible' => 0.0,
            'review_adjustment' => 0.0,
        ];
        $counts = [
            'calculated' => 0,
            'definitive' => 0,
            'operational_provisional' => 0,
            'partial_estimate' => 0,
            'partial_arithmetic_audit' => 0,
            'no_visible_amount' => 0,
            'pending_certification' => 0,
            'visible' => 0,
            'review_adjustment' => 0,
        ];
        $rowCategories = [];

        foreach ($rows as $index => $row) {
            $rawPartial = is_numeric($row['store_manager_partial_total'] ?? null)
                ? round((float) $row['store_manager_partial_total'], 2)
                : null;
            $category = 'no_visible_amount';
            $visibleValue = null;

            if (is_numeric($row['total_commission'] ?? null)) {
                $category = $isDefinitiveSnapshot ? 'definitive' : 'calculated';
                $visibleValue = round((float) $row['total_commission'], 2);
            } elseif (is_numeric($row['store_manager_operational_total'] ?? null)) {
                $category = 'operational_provisional';
                $visibleValue = round((float) $row['store_manager_operational_total'], 2);
            } elseif (is_numeric($row['store_manager_partial_estimate_total'] ?? null)) {
                $category = 'partial_estimate';
                $visibleValue = max(0.0, round((float) $row['store_manager_partial_estimate_total'], 2));
            } elseif ($rawPartial !== null) {
                $category = 'partial_estimate';
                $visibleValue = max(0.0, $rawPartial);
            }

            $hasExplicitCertificationState = array_key_exists('store_manager_status', $row)
                || array_key_exists('store_manager_status_code', $row)
                || array_key_exists('store_manager_certification_issues', $row)
                || array_key_exists('store_manager_economic_issues', $row)
                || array_key_exists('store_manager_global_issues', $row);
            $certificationIssues = collect([
                $row['store_manager_certification_issues'] ?? [],
                $row['store_manager_economic_issues'] ?? [],
                $row['store_manager_global_issues'] ?? [],
            ])->flatMap(static function (mixed $issues): array {
                if (is_array($issues)) {
                    return $issues;
                }

                return blank($issues) ? [] : [(string) $issues];
            });
            $rowIsCertifiable = $isDefinitiveSnapshot
                ? $visibleValue !== null
                : $category === 'calculated'
                    && $visibleValue !== null
                    && (! $hasExplicitCertificationState
                        || (($row['store_manager_status'] ?? null) === 'calculated'
                            && ($row['store_manager_status_code'] ?? 'calculated') === 'calculated'
                            && $certificationIssues->isEmpty()));

            $rowCategories[$index] = [
                'category' => $category,
                'visible_value' => $visibleValue,
                'partial_arithmetic' => $rawPartial,
                'certifiable' => $rowIsCertifiable,
            ];

            if ($rawPartial !== null) {
                $totals['partial_arithmetic'] += $rawPartial;
                $counts['partial_arithmetic_audit']++;
            }
            if (is_numeric($row['store_reviews_adjustment'] ?? null)) {
                $totals['review_adjustment'] += round((float) $row['store_reviews_adjustment'], 2);
                $counts['review_adjustment']++;
            }
            if (! $rowIsCertifiable) {
                $counts['pending_certification']++;
            }
            if ($visibleValue === null) {
                $counts['no_visible_amount']++;

                continue;
            }

            $counts[$category]++;
            $counts['visible']++;
            $totals[$category] += $visibleValue;
            $totals['visible'] += $visibleValue;
        }

        $rowCount = count($rows);
        $hasNoVisibleAmount = $counts['no_visible_amount'] > 0;
        $hasPartial = $counts['partial_estimate'] > 0;
        $completeOperationalTotal = $rowCount > 0 && ! $hasNoVisibleAmount && ! $hasPartial
            ? round($totals['visible'], 2)
            : null;
        $allCalculated = $rowCount > 0
            && ! $hasNoVisibleAmount
            && collect($rowCategories)->every(fn (array $category): bool => $category['category'] === 'calculated'
                && $category['certifiable'] === true);
        $certifiableCalculatedTotal = ($payload['ready'] ?? false) === true && $allCalculated
            ? round($totals['calculated'], 2)
            : null;
        $definitiveTotal = $isDefinitiveSnapshot
            && $rowCount > 0
            && ! $hasNoVisibleAmount
            && collect($rowCategories)->every(fn (array $category): bool => $category['category'] === 'definitive')
            ? round($totals['definitive'], 2)
            : null;
        $visibleAmountSum = $counts['visible'] > 0 ? round($totals['visible'], 2) : null;
        $visibleNonCertifiedSum = ! $isDefinitiveSnapshot ? $visibleAmountSum : null;

        return [
            'rows' => $rowCategories,
            'delegation_count' => $rowCount,
            'calculated_subtotal' => $counts['calculated'] > 0 ? round($totals['calculated'], 2) : null,
            'calculated_count' => $counts['calculated'],
            'definitive_subtotal' => $counts['definitive'] > 0 ? round($totals['definitive'], 2) : null,
            'definitive_count' => $counts['definitive'],
            'operational_provisional_subtotal' => $counts['operational_provisional'] > 0
                ? round($totals['operational_provisional'], 2)
                : null,
            'operational_provisional_additional_subtotal' => $counts['operational_provisional'] > 0
                ? round($totals['operational_provisional'], 2)
                : null,
            'operational_provisional_count' => $counts['operational_provisional'],
            'partial_estimate_subtotal' => $counts['partial_estimate'] > 0 ? round($totals['partial_estimate'], 2) : null,
            'partial_estimate_count' => $counts['partial_estimate'],
            'partial_arithmetic_subtotal' => $counts['partial_arithmetic_audit'] > 0 ? round($totals['partial_arithmetic'], 2) : null,
            // Partial arithmetic is an audit universe, not a second visible row category.
            'partial_arithmetic_count' => 0,
            'partial_arithmetic_audit_count' => $counts['partial_arithmetic_audit'],
            'review_adjustment_subtotal' => $counts['review_adjustment'] > 0 ? round($totals['review_adjustment'], 2) : null,
            'review_adjustment_count' => $counts['review_adjustment'],
            'visible_amount_sum' => $visibleAmountSum,
            'visible_sum' => $visibleAmountSum,
            'visible_non_certified_sum' => $visibleNonCertifiedSum,
            'visible_amount_count' => $counts['visible'],
            'no_visible_amount_count' => $counts['no_visible_amount'],
            'pending_certification_count' => $counts['pending_certification'],
            // Backwards-compatible key: its meaning is now certification state,
            // never merely the absence of a visible amount.
            'pending_delegation_count' => $counts['pending_certification'],
            'complete_operational_total' => $completeOperationalTotal,
            'certifiable_calculated_total' => $certifiableCalculatedTotal,
            'definitive_total' => $definitiveTotal,
            'status_label' => $definitiveTotal !== null
                ? 'Total definitivo'
                : ($hasPartial
                    ? 'Importe visible · parcial no aprobable'
                    : ($hasNoVisibleAmount
                        ? 'Importe visible · pendiente de certificación'
                        : ($counts['pending_certification'] > 0
                            ? 'Importe visible · pendiente de certificación'
                            : 'Total calculado · pendiente de aprobación'))),
            'closure_status' => $closure['status'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function storeManagerExecutiveCommissionSheet(
        array $rows,
        string $month,
        string $statusLabel,
        ?array $economicPresentation = null,
        ?float $exceptionalAcceptedTotal = null,
    ): array {
        $headers = [
            'Tienda',
            'Jefe',
            'Meta entregas',
            'Entregas',
            'Ventas',
            'Meta compras',
            'Compras',
            'Incentivo entregas',
            'Incentivo compras',
            'Reseñas — importe',
            'Número de reseñas',
            'Valoración media',
            'Total',
        ];
        $count = static fn (mixed $value): int|float|null => is_numeric($value) ? (int) $value : null;
        $money = static fn (mixed $value): ?float => is_numeric($value) ? round((float) $value, 2) : null;
        $sheetRows = [];
        $cellFormats = [];
        $resolvedColumns = array_fill_keys([2, 3, 4, 5, 6, 7, 8, 9, 10], []);
        $economicPresentation ??= $this->storeManagerEconomicPresentation(
            $rows,
            $statusLabel === 'Definitivo',
            [],
        );

        foreach ($rows as $row) {
            $isLegacyStoreManagerPlan = ($row['store_manager_plan'] ?? null) !== 'october_2026';
            $totalCell = $this->storeManagerExecutiveTotalCell($row, $statusLabel);
            $resolvedValues = [
                2 => $count($row['target_deliveries'] ?? null),
                3 => $count($row['deliveries_count'] ?? null),
                4 => $count($row['individual_deliveries_count'] ?? ($isLegacyStoreManagerPlan ? ($row['deliveries_count'] ?? null) : null)),
                5 => $count($row['target_purchases'] ?? null),
                6 => $count($row['purchases_count'] ?? null),
                7 => $money($row['store_deliveries_incentive'] ?? ($isLegacyStoreManagerPlan ? ($row['prima_final'] ?? null) : null)),
                8 => $money($row['store_purchases_incentive'] ?? null),
                9 => $money($row['store_reviews_adjustment'] ?? ($isLegacyStoreManagerPlan ? ($row['reviews_commission_amount'] ?? null) : null)),
                10 => $count($row['reviews_count'] ?? null),
            ];
            $sheetRows[] = [
                (string) ($row['delegation_name'] ?? '-'),
                (string) ($row['store_manager_name'] ?? 'Pendiente'),
                $resolvedValues[2],
                $resolvedValues[3],
                $resolvedValues[4],
                $resolvedValues[5],
                $resolvedValues[6],
                $resolvedValues[7],
                $resolvedValues[8],
                $resolvedValues[9],
                $resolvedValues[10],
                $money($row['reviews_average_rating'] ?? null),
                $totalCell['value'],
            ];
            foreach ($resolvedValues as $index => $value) {
                $resolvedColumns[$index][] = $value;
            }
            $cellFormats[] = $totalCell['format'] === null ? [] : [12 => $totalCell['format']];
        }

        $total = array_fill(0, count($headers), null);
        if ($rows === []) {
            $total[0] = 'Sin datos';
        } elseif ($exceptionalAcceptedTotal !== null) {
            $total[0] = $statusLabel;
            $total[12] = round($exceptionalAcceptedTotal, 2);
        } elseif (($economicPresentation['definitive_total'] ?? null) !== null) {
            $total[0] = 'Total definitivo';
            $total[12] = $economicPresentation['definitive_total'];
        } else {
            $pendingCertificationCount = (int) ($economicPresentation['pending_certification_count'] ?? 0);
            $noVisibleAmountCount = (int) ($economicPresentation['no_visible_amount_count'] ?? 0);
            $calculatedCount = (int) ($economicPresentation['calculated_count'] ?? 0);
            $operationalCount = (int) ($economicPresentation['operational_provisional_count'] ?? 0);
            $partialCount = (int) ($economicPresentation['partial_estimate_count'] ?? 0);
            $total[0] = match (true) {
                $noVisibleAmountCount > 0 && $partialCount > 0 => 'Importe visible · parcial y pendiente de certificación',
                $noVisibleAmountCount > 0 => 'Importe visible · pendiente de certificación',
                $partialCount > 0 && $partialCount === count($rows) => 'Estimación parcial · no aprobable',
                $partialCount > 0 => 'Importe visible · parcial no aprobable',
                $pendingCertificationCount > 0 && $operationalCount > 0 => 'Total operativo provisional · pendiente de certificación',
                $pendingCertificationCount > 0 && $calculatedCount > 0 => 'Total calculado · pendiente de certificación',
                $operationalCount > 0 => 'Total operativo provisional',
                default => 'Total calculado · pendiente de aprobación',
            };
            $total[12] = $economicPresentation['visible_amount_sum'] ?? null;
        }

        foreach ([2, 3, 4, 5, 6, 7, 8, 9, 10] as $index) {
            $values = collect($resolvedColumns[$index] ?? []);
            if ($rows !== [] && $values->every(fn (mixed $value): bool => is_numeric($value))) {
                $total[$index] = $index >= 7 && $index <= 9
                    ? round((float) $values->sum(), 2)
                    : (int) $values->sum();
            }
        }

        $moneyMetadata = static fn (mixed $value): string => $value === null
            ? 'Pendiente'
            : number_format((float) $value, 2, ',', '.').' EUR';
        $countMetadata = static fn (mixed $count, mixed $value): string => ((int) $count).' · '.$moneyMetadata($value);
        $hasHistoricalAuthorizedRows = collect($rows)->contains(
            fn (array $row): bool => ($row['store_manager_display_status_code'] ?? null) === 'authorized_historical'
                || is_numeric($row['store_manager_authorized_operational_total'] ?? null),
        );

        return [
            'name' => 'Delegaciones',
            'title' => 'Comisiones de Delegaciones',
            'metadata' => [
                ...($hasHistoricalAuthorizedRows ? [[
                    'label' => 'Modo de importe',
                    'value' => 'Autorizada históricamente · importe operativo no certificado',
                ]] : []),
                ...($exceptionalAcceptedTotal !== null ? [[
                    'label' => 'Liquidación',
                    'value' => 'Extraordinaria · snapshot congelado · no certificación técnica',
                ]] : []),
                ['label' => 'Periodo seleccionado', 'value' => $month],
                ['label' => 'Estado', 'value' => $statusLabel],
                ['label' => 'Calculado', 'value' => $countMetadata($economicPresentation['calculated_count'] ?? 0, $economicPresentation['calculated_subtotal'] ?? null)],
                ['label' => 'Definitivo', 'value' => $countMetadata($economicPresentation['definitive_count'] ?? 0, $economicPresentation['definitive_subtotal'] ?? null)],
                ['label' => 'Operativo provisional adicional', 'value' => $countMetadata($economicPresentation['operational_provisional_count'] ?? 0, $economicPresentation['operational_provisional_additional_subtotal'] ?? null)],
                ['label' => 'Estimación parcial no aprobable', 'value' => $countMetadata($economicPresentation['partial_estimate_count'] ?? 0, $economicPresentation['partial_estimate_subtotal'] ?? null)],
                ['label' => 'Subtotal aritmético parcial · auditoría', 'value' => $countMetadata($economicPresentation['partial_arithmetic_audit_count'] ?? 0, $economicPresentation['partial_arithmetic_subtotal'] ?? null)],
                ['label' => 'Ajuste total de reseñas', 'value' => $moneyMetadata($economicPresentation['review_adjustment_subtotal'] ?? null)],
                ['label' => 'Importe visible · '.($exceptionalAcceptedTotal !== null
                    ? 'preparación extraordinaria'
                    : (($economicPresentation['definitive_total'] ?? null) !== null ? 'snapshot definitivo' : 'no certificable')), 'value' => $moneyMetadata($exceptionalAcceptedTotal ?? ($economicPresentation['visible_amount_sum'] ?? null))],
                ['label' => 'Delegaciones sin importe visible', 'value' => (string) ((int) ($economicPresentation['no_visible_amount_count'] ?? 0))],
                ['label' => 'Delegaciones pendientes de certificación', 'value' => (string) ((int) ($economicPresentation['pending_certification_count'] ?? 0))],
                ['label' => 'Total operativo completo', 'value' => $moneyMetadata($economicPresentation['complete_operational_total'] ?? null)],
                ['label' => 'Total calculado certificable', 'value' => $moneyMetadata($economicPresentation['certifiable_calculated_total'] ?? null)],
                ['label' => 'Total definitivo', 'value' => $moneyMetadata($economicPresentation['definitive_total'] ?? null)],
            ],
            'headers' => $headers,
            'rows' => $sheetRows,
            'totals' => $total,
            'cell_formats' => $cellFormats,
            'column_formats' => [
                2 => 'integer',
                3 => 'integer',
                4 => 'integer',
                5 => 'integer',
                6 => 'integer',
                7 => 'currency',
                8 => 'currency',
                9 => 'currency',
                10 => 'integer',
                11 => 'decimal',
                12 => 'currency',
            ],
        ];
    }

    /** @return array{value: string|float, format: string|null} */
    private function storeManagerExecutiveTotalCell(array $row, string $statusLabel): array
    {
        if (is_numeric($row['store_manager_authorized_operational_total'] ?? null)) {
            return [
                'value' => round((float) $row['store_manager_authorized_operational_total'], 2),
                'format' => 'currency_authorized',
            ];
        }

        if (is_numeric($row['total_commission'] ?? null)) {
            return [
                'value' => round((float) $row['total_commission'], 2),
                'format' => match ($statusLabel) {
                    'Definitivo' => 'currency_definitive',
                    'Pendiente de aprobación', 'Calculada · pendiente de aprobación' => 'currency_pending',
                    'Cálculo reabierto' => 'currency_reopened',
                    default => 'currency_provisional',
                },
            ];
        }

        if (is_numeric($row['store_manager_operational_total'] ?? null)) {
            return [
                'value' => round((float) $row['store_manager_operational_total'], 2),
                'format' => 'currency_operational',
            ];
        }

        if (is_numeric($row['store_manager_partial_estimate_total'] ?? null)) {
            return [
                'value' => max(0.0, round((float) $row['store_manager_partial_estimate_total'], 2)),
                'format' => 'currency_partial',
            ];
        }

        if (is_numeric($row['store_manager_partial_total'] ?? null)) {
            return [
                'value' => max(0.0, round((float) $row['store_manager_partial_total'], 2)),
                'format' => 'currency_partial',
            ];
        }

        return ['value' => 'Pendiente', 'format' => null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string|float>>}
     */
    private function commissionSheet(string $name, string $entityLabel, array $rows, string $nameKey, string $commissionKey): array
    {
        return [
            'name' => $name,
            'headers' => [$entityLabel, 'Comision final'],
            'rows' => collect($rows)
                ->map(fn (array $row): array => [
                    (string) ($row[$nameKey] ?? '-'),
                    round((float) ($row[$commissionKey] ?? 0), 2),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Keep the historical first columns and append the penalty breakdown used
     * by the commercial dashboard. Discount impact is informational only: it
     * is adjusted by the delivery bracket and is never added to final_commission.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string|float>>}
     */
    private function commercialCommissionSheet(string $name, string $entityLabel, array $rows): array
    {
        return [
            'name' => $name,
            'headers' => [
                $entityLabel,
                'Comision final',
                'Pen. descuentos',
                'Impacto descuento (tramo)',
                'Pen. garantías',
                'Pen. reseñas',
                'Pen. financiación',
                'Pen. cancelación fin.',
                'Pen. posteriores',
                'Impacto pen. total',
            ],
            'rows' => collect($rows)
                ->map(function (array $row): array {
                    $discountPenalty = $this->exportEconomicAmount($row, 'discount_penalty_amount');
                    $deliveryBracket = $row['delivery_bracket_percent'] ?? null;
                    $discountImpact = is_numeric($discountPenalty) && is_numeric($deliveryBracket)
                        ? round((float) $discountPenalty * ((float) $deliveryBracket / 100), 2)
                        : 'Pendiente';
                    $postPenalties = $this->exportEconomicAmount($row, 'total_penalties');
                    $totalImpact = is_numeric($discountImpact) && is_numeric($postPenalties)
                        ? round((float) $discountImpact + (float) $postPenalties, 2)
                        : 'Pendiente';

                    return [
                        (string) ($row['commercial_name'] ?? '-'),
                        $this->exportEconomicAmount($row, 'final_commission'),
                        $discountPenalty,
                        $discountImpact,
                        $this->exportEconomicAmount($row, 'guarantee_penalty'),
                        $this->exportEconomicAmount($row, 'reviews_penalty'),
                        $this->exportEconomicAmount($row, 'financing_penalty'),
                        $this->exportEconomicAmount($row, 'financing_cancellation_penalty_amount'),
                        $postPenalties,
                        $totalImpact,
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    private function exportEconomicAmount(array $row, string $key): float|string
    {
        return is_numeric($row[$key] ?? null)
            ? round((float) $row[$key], 2)
            : 'Pendiente';
    }

    /**
     * Keep the historical financial summary sheet and add a read-only detail
     * sheet. The detail never derives VN/VO from Venta/Cambio: without an
     * explicit Salesforce classification it says so and never invents one.
     *
     * @param  array<string, mixed>  $financialExport
     * @return array<int, array<string, mixed>>
     */
    private function financialExportSheets(array $financialExport): array
    {
        if (($financialExport['ready'] ?? false) !== true) {
            return [$this->financialUnavailableSheet([
                'month' => $financialExport['month'] ?? '-',
            ])];
        }

        $payload = is_array($financialExport['payload'] ?? null) ? $financialExport['payload'] : [];
        $sheets = [$this->commissionSheet(
            'Financieros',
            'Responsable/Zona financiera',
            $payload['summary_rows'] ?? [],
            'summary_label',
            'final_commission',
        )];

        $hasSegmentBreakdown = collect($payload['segment_summary_rows'] ?? [])->isNotEmpty();
        $hasOperationDetail = collect($payload['detail_rows'] ?? [])->isNotEmpty();
        $vnVoSheet = $this->financialVnVoSheet($financialExport, $payload);

        if ($hasSegmentBreakdown) {
            $sheets[] = $this->financialBreakdownSheet($payload);
            if ($hasOperationDetail) {
                $sheets[] = $this->financialDetailSheet($payload);
            }
            if ($vnVoSheet !== null) {
                $sheets[] = $vnVoSheet;
            }
        } else {
            if ($vnVoSheet !== null) {
                $sheets[] = $vnVoSheet;
            }
            if ($hasOperationDetail) {
                $sheets[] = $this->financialDetailSheet($payload);
            }
        }

        return $sheets;
    }

    /** @return array<string, mixed>|null */
    private function financialVnVoSheet(array $financialExport, array $payload): ?array
    {
        $detailRows = collect($payload['vn_vo_rows'] ?? $payload['detail_rows'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(function (array $row): array {
                $classification = trim((string) ($row['vehicle_classification']
                    ?? $row['vn_vo_classification']
                    ?? $row['vn_vo']
                    ?? $row['segment_label']
                    ?? $row['segment']
                    ?? ''));

                return [
                    (string) ($row['opportunity_id'] ?? $row['salesforce_id'] ?? '-'),
                    (string) ($row['operation_type'] ?? $row['record_type'] ?? $row['opportunity_record_type'] ?? 'No informado'),
                    $classification !== '' ? $classification : 'Pendiente de certificación Salesforce',
                    (string) ($row['summary_label'] ?? $row['responsible_label'] ?? '-'),
                    (string) ($row['delegation_name'] ?? '-'),
                    is_numeric($row['amount_total'] ?? null) ? round((float) $row['amount_total'], 2) : 'Pendiente',
                    is_numeric($row['amount_financed'] ?? null) ? round((float) $row['amount_financed'], 2) : 'Pendiente',
                    is_numeric($row['financial_commission'] ?? null) ? round((float) $row['financial_commission'], 2) : 'Pendiente',
                    is_numeric($row['financial_discount'] ?? null) ? round((float) $row['financial_discount'], 2) : 'Pendiente',
                ];
            })
            ->values()
            ->all();

        if ($detailRows === []) {
            return null;
        }

        return [
            'name' => 'Financieros VN VO',
            'metadata' => [
                ['label' => 'Fuente', 'value' => match ($financialExport['source'] ?? null) {
                    'definitive_snapshot' => 'Snapshot financiero definitivo',
                    'candidate_snapshot' => 'Snapshot financiero candidato válido',
                    default => 'Cálculo financiero provisional',
                }],
                ['label' => 'Clasificación VN/VO', 'value' => 'Solo valores explícitos de Salesforce; no se aplican heurísticas.'],
            ],
            'headers' => [
                'Opportunity', 'Tipo Salesforce', 'Clasificacion VN/VO', 'Responsable/Zona', 'Delegacion',
                'Importe total', 'Importe financiado', 'Comision financiera base', 'Descuento financiero',
            ],
            'rows' => $detailRows,
            'column_formats' => [5 => 'currency', 6 => 'currency', 7 => 'currency', 8 => 'currency'],
        ];
    }

    /** @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string>>} */
    private function financialUnavailableSheet(array $payload): array
    {
        return [
            'name' => 'Financieros',
            'headers' => ['Estado financiero (pendiente de certificación)', 'Periodo', 'Detalle · Sin importe económico'],
            'rows' => [[
                'Pendiente de certificación',
                (string) ($payload['month'] ?? '-'),
                'No disponible: no se exportan importes ni desglose financiero.',
            ]],
        ];
    }

    /** @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string|float>>} */
    private function financialBreakdownSheet(array $payload): array
    {
        $money = static fn (mixed $value): float => round((float) ($value ?? 0), 2);
        $percent = static fn (mixed $value): float|string => is_numeric($value) ? round((float) $value, 4) : '-';
        $rows = [];

        foreach ($payload['segment_summary_rows'] ?? [] as $row) {
            $rows[] = [
                (string) ($payload['month'] ?? '-'),
                'Segmento',
                (string) ($row['summary_label'] ?? '-'),
                (string) ($row['original_responsible_label'] ?? '-'),
                (string) ($row['segment_label'] ?? $row['segment'] ?? '-'),
                (string) ($row['portfolio_label'] ?? '-'),
                '-',
                (string) ($row['commission_mode'] ?? '-'),
                $percent(((float) ($row['special_responsible_percent'] ?? 0)) * 100),
                (int) ($row['operations_count'] ?? 0),
                $money($row['amount_total'] ?? 0),
                $money($row['amount_financed'] ?? 0),
                $money($row['profitability_eligible_amount_financed'] ?? 0),
                $percent($row['financed_percentage'] ?? null),
                $money($row['financial_commission_total'] ?? 0),
                $money($row['financial_discount_total'] ?? 0),
                $money($row['net_commission'] ?? 0),
                $percent($row['financed_incentive'] ?? null),
                $money($row['block_1_commission'] ?? 0),
                $percent($row['profitability_percentage'] ?? null),
                $percent($row['profitability_incentive'] ?? null),
                $money($row['block_2_commission'] ?? 0),
                $money($row['premium_guarantee_total'] ?? 0),
                $percent($row['guarantee_percentage'] ?? null),
                $percent($row['guarantee_incentive'] ?? null),
                $money($row['block_3_commission'] ?? 0),
                $money($row['final_commission'] ?? 0),
                'Desglose de segmento; no sumar con Total responsable, delegaciones ni detalle.',
            ];
        }

        foreach ($payload['delegation_rows'] ?? [] as $row) {
            $rows[] = [
                (string) ($payload['month'] ?? '-'),
                'Delegación',
                (string) ($row['summary_label'] ?? '-'),
                (string) ($row['original_responsible_label'] ?? '-'),
                (string) ($row['segment_label'] ?? $row['segment'] ?? '-'),
                (string) ($row['portfolio_label'] ?? '-'),
                (string) ($row['delegation_name'] ?? '-'),
                (string) ($row['commission_mode'] ?? '-'),
                $percent(((float) ($row['special_responsible_percent'] ?? 0)) * 100),
                (int) ($row['operations_count'] ?? 0),
                $money($row['amount_total'] ?? 0),
                $money($row['amount_financed'] ?? 0),
                $money($row['profitability_eligible_amount_financed'] ?? 0),
                $percent($row['financed_percentage'] ?? null),
                $money($row['financial_commission_total'] ?? 0),
                $money($row['financial_discount_total'] ?? 0),
                $money($row['net_commission'] ?? 0),
                $percent($row['financed_incentive'] ?? null),
                $money($row['block_1_commission'] ?? 0),
                $percent($row['profitability_percentage'] ?? null),
                $percent($row['profitability_incentive'] ?? null),
                $money($row['block_2_commission'] ?? 0),
                $money($row['premium_guarantee_total'] ?? 0),
                $percent($row['guarantee_percentage'] ?? null),
                $percent($row['guarantee_incentive'] ?? null),
                $money($row['block_3_commission'] ?? 0),
                $money($row['final_commission'] ?? 0),
                'Desglose de delegación; no sumar con Total responsable, segmentos ni detalle. IDs: '.implode(', ', $row['opportunity_ids'] ?? []),
            ];
        }

        return [
            'name' => 'Financieros detalle',
            'headers' => [
                'Periodo', 'Tipo de fila', 'Responsable efectivo', 'Responsable original', 'Segmento', 'Cartera', 'Delegacion',
                'Regla/mode', '% regla especial', 'Ops.', 'Imp. total', 'Imp. financiado', 'Financiado elegible B2', '% financiado',
                'Com. financiera', 'Desc. financiera', 'Com. neta', 'Coeficiente incentivo bloque 1', 'Bloque 1',
                '% rentabilidad (elegible B2)', 'Coeficiente incentivo bloque 2', 'Bloque 2', 'Garantia', '% garantias',
                'Coeficiente incentivo bloque 3', 'Bloque 3', 'Comision final',
                'Opportunity IDs / Observaciones',
            ],
            'rows' => $rows,
        ];
    }

    /** @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string|float>>} */
    private function financialDetailSheet(array $payload): array
    {
        return [
            'name' => 'Detalle financieros',
            'headers' => [
                'Periodo', 'Responsable efectivo', 'Email responsable', 'Responsable original', 'Segmento', 'Cartera original', 'Delegacion',
                'Opportunity ID', 'Opportunity', 'Estado clasificación', 'Estado financiación',
                'Tipo interes', 'Estado bloque 2', 'Imp. total', 'Imp. financiado',
                'Com. financiera', 'Desc. financiera', 'Garantia', 'Vigencia atribucion',
            ],
            'rows' => collect($payload['detail_rows'] ?? [])->map(function (array $row) use ($payload): array {
                $from = $row['attribution_effective_from'] ?? null;
                $until = $row['attribution_effective_until'] ?? null;

                return [
                    (string) ($payload['month'] ?? '-'),
                    (string) ($row['summary_label'] ?? '-'),
                    (string) ($row['responsible_email'] ?? '-'),
                    (string) ($row['original_responsible_label'] ?? '-'),
                    (string) ($row['segment_label'] ?? $row['segment'] ?? 'Histórico'),
                    (string) ($row['portfolio_label'] ?? $row['original_responsible_label'] ?? '-'),
                    (string) ($row['delegation_name'] ?? '-'),
                    (string) ($row['opportunity_id'] ?? '-'),
                    (string) ($row['opportunity_name'] ?? '-'),
                    (bool) ($row['vehicle_classification_review'] ?? false) ? 'Revisión' : 'OK',
                    (string) ($row['financial_financing_status'] ?? '-'),
                    (string) (($row['interest_rate'] ?? '') !== '' ? $row['interest_rate'] : '-'),
                    (string) ($row['profitability_reason'] ?? '-'),
                    round((float) ($row['amount_total'] ?? 0), 2),
                    round((float) ($row['amount_financed'] ?? 0), 2),
                    round((float) ($row['financial_commission'] ?? 0), 2),
                    round((float) ($row['financial_discount'] ?? 0), 2),
                    round((float) ($row['premium_guarantee'] ?? 0), 2),
                    $from === null ? '-' : $from.' → '.($until ?? 'abierta'),
                ];
            })->values()->all(),
        ];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function storeManagerCommissionSheet(
        array $rows,
        array $globalIssues = [],
        bool $includeEmploymentDates = false,
        bool $isDefinitiveSnapshot = false,
        bool $isExceptionalSettlement = false,
        ?float $exceptionalAcceptedTotal = null,
    ): array {
        $money = static fn (mixed $value): string|float => is_numeric($value) ? round((float) $value, 2) : 'Pendiente';
        $totalHeader = $isExceptionalSettlement
            ? 'Total extraordinario aceptado · no certificable'
            : ($isDefinitiveSnapshot ? 'Total definitivo' : 'Total calculado');
        $extraordinaryTotals = null;
        if ($isExceptionalSettlement && $exceptionalAcceptedTotal !== null) {
            $extraordinaryTotals = array_fill(0, 44, null);
            $extraordinaryTotals[0] = 'TOTAL EXTRAORDINARIO ACEPTADO · NO CERTIFICACIÓN TÉCNICA';
            $extraordinaryTotals[35] = round($exceptionalAcceptedTotal, 2);
        }

        return [
            'name' => 'Delegaciones',
            'metadata' => $isExceptionalSettlement ? [
                ['label' => 'Liquidación', 'value' => 'Extraordinaria · snapshot congelado · no certificación técnica'],
                ['label' => 'Total aceptado', 'value' => $exceptionalAcceptedTotal === null ? 'Pendiente' : number_format($exceptionalAcceptedTotal, 2, ',', '.').' EUR'],
            ] : [],
            'headers' => [
                'Tienda', 'Jefe', 'Procedencia jefe', 'Meta entregas', 'Entregas físicas', 'Entregas individuales', 'Estado objetivo', 'Compartidas', 'Meta compras', 'Compras',
                'Incentivo entregas', 'Incentivo compras', 'Reseñas', 'Estado técnico reseñas', 'Motivo reseñas', 'Estado económico reseñas', 'Excepción reseñas', 'Localización reseñas', 'HTTP reseñas', 'Última obtención reseñas', 'Ajuste reseñas',
                'Roster', 'Miembros económicos', 'Miembros verificados', 'Miembros provisionales', 'Participantes externos', 'Participantes sin adscripción',
                'Desglose equipo', 'Desglose compartidas', 'Estado visible', 'Estado local', 'Estado global', 'Subtotal parcial', 'Estimación parcial visible', 'Total operativo', $totalHeader,
                'Incidencias certificación', 'Incidencias económicas', 'Incidencias incertidumbre', 'Incidencias globales',
                'Incidencias pertenencia', 'Exclusiones CreatedDate', 'Causas subtotales pendientes', 'Diagnóstico económico',
            ],
            'rows' => collect($rows)->map(function (array $row, int $index) use ($money, $globalIssues, $includeEmploymentDates): array {
                $components = collect($row['team_components'] ?? [])->map(
                    function (array $component, string $userId) use ($money, $includeEmploymentDates): array {
                        $detail = [
                            'user_id' => $userId,
                            'name' => $component['member_name'] ?? null,
                            'assignment_status' => $component['assignment_status'] ?? 'unverified',
                            'operational_status' => $component['operational_status'] ?? 'unverified',
                            'operational_source' => $component['operational_source'] ?? null,
                            'operational_coverage_fallback' => ($component['operational_coverage_fallback'] ?? false) === true,
                            'operational_fallback_reason' => $component['operational_fallback_reason'] ?? null,
                            'operational_provisional' => ($component['operational_provisional'] ?? true) === true,
                            'is_roster_verified' => ($component['is_roster_verified'] ?? false) === true,
                            'condition' => $component['exemption_reason'] ?? null,
                            'employment_status' => $component['employment_status'] ?? null,
                            'owner_total_deliveries' => $component['owner_total_deliveries'] ?? 0,
                            'own_non_shared_deliveries' => $component['own_non_shared_deliveries']
                                ?? ($component['primary_deliveries'] ?? ($component['individual_deliveries'] ?? 0)),
                            'computable_individual_deliveries' => $component['computable_individual_deliveries'] ?? ($component['individual_deliveries'] ?? 0),
                            'own_shared_deliveries' => $component['own_shared_deliveries'] ?? ($component['owner_shared_deliveries'] ?? 0),
                            'monthly_computable_deliveries' => $component['monthly_computable_deliveries']
                                ?? ($component['computable_individual_deliveries'] ?? ($component['individual_deliveries'] ?? 0)),
                            'computable_delivery_semantics' => $component['computable_delivery_semantics'] ?? 'owner_non_shared_deliveries',
                            'owner_shared_delivery_credit_enabled' => ($component['owner_shared_delivery_credit_enabled'] ?? false) === true,
                            'shared_deliveries_excluded_from_individual_counter' => ($component['shared_deliveries_excluded_from_individual_counter'] ?? true) === true,
                            'individual_deliveries' => $component['individual_deliveries'] ?? 0,
                            'shared_deliveries' => $component['shared_deliveries'] ?? 0,
                            'owner_shared_deliveries' => $component['owner_shared_deliveries'] ?? 0,
                            'economic_operations' => $component['economic_operations'] ?? 0,
                            'economic_operation_ids' => $component['economic_operation_ids'] ?? [],
                            'financial_commission_base' => $money($component['financial_commission_base'] ?? null),
                            'guarantee_total_base' => $money($component['guarantee_total_base'] ?? null),
                            'delivery_incentive' => $money($component['delivery_incentive'] ?? null),
                            'financing_incentive' => $money($component['financing'] ?? null),
                            'guarantee_incentive' => $money($component['guarantee'] ?? null),
                            'ordinary_penalty' => $money($component['penalty'] ?? null),
                            'penalty_kpi_status' => $component['penalty_kpi_status'] ?? [],
                            'penalty_rule' => $component['penalty_rule'] ?? null,
                            'penalty_pending_reason' => $component['penalty_pending_reason'] ?? null,
                            'financial_data_status' => $component['financial_data_status'] ?? null,
                            'guarantee_data_status' => $component['guarantee_data_status'] ?? null,
                            'economic_attribution_status' => $component['economic_attribution_status'] ?? null,
                            'economic_attribution_pending' => ($component['economic_attribution_pending'] ?? false) === true,
                            'economic_attribution_issue' => $component['economic_attribution_issue'] ?? null,
                            'economic_exception_authorized' => ($component['economic_exception_authorized'] ?? false) === true,
                            'economic_exception' => $component['economic_exception'] ?? null,
                            'subtotal' => $money($component['subtotal'] ?? null),
                        ];
                        if ($includeEmploymentDates) {
                            $detail['employment_date'] = $component['employment_date'] ?? null;
                            $detail['employment_date_source'] = $component['employment_date_source'] ?? null;
                            $detail['employment_age_months'] = $component['employment_age_months'] ?? null;
                        }

                        return $detail;
                    }
                )->values()->all();
                $statusCode = (string) ($row['store_manager_status_code'] ?? $row['store_manager_status'] ?? 'pending_source');
                $statusLabel = $row['store_manager_status_label'] ?? match ($statusCode) {
                    'calculated' => 'Calculada',
                    'pending_salesforce' => 'Pendiente de Salesforce',
                    'pending_roster' => 'Pendiente de roster',
                    'pending_employment' => 'Pendiente de antigüedad',
                    'pending_manager' => 'Pendiente de responsable',
                    'pending_reconciliation' => 'Pendiente de conciliación',
                    default => 'Pendiente de datos económicos',
                };

                return [
                    (string) ($row['delegation_name'] ?? '-'),
                    (string) ($row['store_manager_name'] ?? 'Pendiente'),
                    (string) ($row['store_manager_operational_source'] ?? 'Sin procedencia'),
                    $row['target_deliveries'] ?? 'Pendiente',
                    $row['deliveries_count'] ?? 'Pendiente',
                    $row['individual_deliveries_count'] ?? 'Pendiente',
                    (string) ($row['objective_status_label'] ?? match ($row['objective_status'] ?? ((($row['store_manager_target_status'] ?? null) === 'not_applicable')
                        ? 'not_applicable'
                        : (($row['objective_reached'] ?? false) ? 'reached' : 'not_reached'))) {
                        'reached' => 'Objetivo alcanzado',
                        'not_reached' => 'Objetivo no alcanzado',
                        'not_applicable' => 'Objetivo no aplicable',
                        default => 'Objetivo pendiente',
                    }),
                    $row['shared_deliveries_count'] ?? 'Pendiente',
                    $row['target_purchases'] ?? 'Pendiente',
                    $row['purchases_count'] ?? 'Pendiente',
                    $money($row['store_deliveries_incentive'] ?? null),
                    $money($row['store_purchases_incentive'] ?? null),
                    $row['reviews_count'] ?? 'Pendiente',
                    (string) ($row['reviews_technical_status'] ?? 'not_available'),
                    (string) ($row['reviews_technical_reason'] ?? 'Pendiente'),
                    (string) ($row['reviews_economic_status'] ?? 'Pendiente'),
                    (string) ($row['reviews_exception_label'] ?? '—'),
                    (string) ($row['reviews_mapping_location'] ?? 'No configurada'),
                    $row['reviews_remote_status'] ?? '—',
                    (string) ($row['reviews_fetched_at'] ?? '—'),
                    $money($row['store_reviews_adjustment'] ?? null),
                    (string) ($row['team_roster_status'] ?? 'Pendiente'),
                    $row['team_operational_member_count'] ?? 'Pendiente',
                    $row['team_member_count'] ?? 'Pendiente',
                    $row['team_provisional_member_count'] ?? 'Pendiente',
                    $row['team_external_participant_count'] ?? 0,
                    $row['team_unresolved_participant_count'] ?? 0,
                    json_encode($components, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode($row['team_external_participants'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    (string) ($row['store_manager_display_status_label'] ?? $statusLabel),
                    (string) ($row['store_manager_local_status_label'] ?? $statusLabel),
                    (string) ($row['store_manager_global_status_label'] ?? 'Sin incidencias globales'),
                    $money($row['store_manager_partial_total'] ?? null),
                    $money($row['store_manager_partial_estimate_total'] ?? null),
                    $money($row['store_manager_operational_total'] ?? null),
                    $money($row['total_commission'] ?? null),
                    implode(' ', $row['store_manager_certification_issues'] ?? []),
                    implode(' ', $row['store_manager_economic_issues'] ?? []),
                    implode(' ', $row['store_manager_uncertainty_issues'] ?? []),
                    $index === 0 ? implode(' ', $globalIssues) : '',
                    implode(' ', $row['store_manager_membership_issues'] ?? []),
                    json_encode($row['store_manager_created_date_exclusions'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode($row['store_manager_subtotal_pending_causes'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    json_encode($row['store_manager_economic_data_diagnostics'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ];
            })->values()->all(),
            'totals' => $extraordinaryTotals,
        ];
    }

    /** @param array<int, array<string, mixed>> $rows
     *  @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string|float|int>}
     */
    private function contactCenterRosterSheet(array $rows): array
    {
        return [
            'name' => 'Contact Center',
            'headers' => ['Agente', 'Salesforce UserId', 'CreatedDate', 'Umbral %', 'Citas', 'Reservas', 'Conversión %', 'Supera conversión', 'Entregas', 'Entregas 1-9', 'Entregas 10-20', 'Entregas 21+', 'Importe progresivo', 'Objetivo compañía', 'Entregas compañía', 'Cumplimiento compañía %', 'Bonus compañía', 'Comisión final', 'Certificable', 'Incidencias / observaciones'],
            'rows' => collect($rows)->map(fn (array $row): array => [
                (string) ($row['agent_name'] ?? '-'),
                (string) ($row['salesforce_user_id'] ?? '-'),
                (string) ($row['salesforce_created_date'] ?? '-'),
                $row['conversion_threshold'] === null ? '-' : (int) $row['conversion_threshold'],
                (int) ($row['appointment_count'] ?? 0),
                (int) ($row['reservation_count'] ?? 0),
                $row['conversion_percent'] === null ? '-' : (float) $row['conversion_percent'],
                ($row['conversion_passed'] ?? false) === true ? 'Sí' : 'No',
                (int) ($row['delivery_count'] ?? 0),
                (int) ($row['deliveries_1_9'] ?? 0),
                (int) ($row['deliveries_10_20'] ?? 0),
                (int) ($row['deliveries_21_plus'] ?? 0),
                $row['delivery_incentive'] === null ? '-' : (float) $row['delivery_incentive'],
                $row['company_delivery_target'] === null ? '-' : (int) $row['company_delivery_target'],
                (int) ($row['company_deliveries'] ?? 0),
                $row['company_compliance_percent'] === null ? '-' : (float) $row['company_compliance_percent'],
                $row['company_bonus'] === null ? '-' : (float) $row['company_bonus'],
                $row['final_total'] === null ? 'No certificable' : (float) $row['final_total'],
                ($row['certifiable'] ?? false) === true ? 'Sí' : 'No',
                (string) ($row['observations'] ?? '-'),
            ])->values()->all(),
        ];
    }

    /** @param array<string, mixed> $responsible
     *  @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string|float|int>} */
    private function responsibleContactCenterSheet(array $responsible, bool $rosterPlan): array
    {
        if ($rosterPlan) {
            return [
                'name' => 'Responsable Contact Center',
                'headers' => ['Responsable', 'Mes', 'Objetivo compañía', 'Entregas reales', 'Cumplimiento %', 'Tramo', 'Importe base', 'Entregas adicionales', 'Importe adicional', 'Total final', 'Certificable'],
                'rows' => [[
                    (string) ($responsible['responsible_name'] ?? '-'),
                    (string) ($responsible['month'] ?? '-'),
                    $responsible['company_delivery_target'] === null ? '-' : (int) $responsible['company_delivery_target'],
                    (int) ($responsible['actual_deliveries'] ?? 0),
                    $responsible['compliance_percent'] === null ? '-' : (float) $responsible['compliance_percent'],
                    (string) ($responsible['bracket'] ?? '-'),
                    $responsible['base_amount'] === null ? '-' : (float) $responsible['base_amount'],
                    $responsible['additional_deliveries'] === null ? '-' : (int) $responsible['additional_deliveries'],
                    $responsible['additional_amount'] === null ? '-' : (float) $responsible['additional_amount'],
                    $responsible['final_total'] === null ? 'No certificable' : (float) $responsible['final_total'],
                    ($responsible['certifiable'] ?? false) === true ? 'Sí' : 'No',
                ]],
            ];
        }

        return [
            'name' => 'Responsable Contact Center',
            'headers' => ['Responsable', 'Mes liquidado', 'Mes referencia', 'Entregas actuales', 'Entregas referencia', 'Cumplimiento %', 'Tramo', 'Entregas adicionales', 'Importe base', 'Importe adicional', 'Total final'],
            'rows' => [[
                (string) ($responsible['responsible_name'] ?? '-'),
                (string) ($responsible['month'] ?? '-'),
                (string) ($responsible['reference_month'] ?? '-'),
                (int) ($responsible['actual_deliveries'] ?? 0),
                (int) ($responsible['reference_deliveries'] ?? 0),
                $responsible['compliance_percent'] === null ? '-' : (float) $responsible['compliance_percent'],
                (string) ($responsible['bracket'] ?? '-'),
                (int) ($responsible['additional_deliveries'] ?? 0),
                (float) ($responsible['base_amount'] ?? 0),
                (float) ($responsible['additional_amount'] ?? 0),
                (float) ($responsible['final_total'] ?? 0),
            ]],
        ];
    }

    private function usesContactCenterRosterPlan(string $month): bool
    {
        return CarbonImmutable::parse($month.'-01')->greaterThanOrEqualTo(CarbonImmutable::parse('2026-09-01'));
    }

    /** @param array<string, mixed> $payload
     * @param  array<string, mixed>|null  $snapshot
     */
    private function hasCertifiableContactCenterExport(array $payload, ?array $snapshot): bool
    {
        if ($snapshot === null && ($payload['ready'] ?? false) !== true) {
            return false;
        }

        $rows = $payload['summary_rows'] ?? null;
        $responsible = $payload['responsible_contact_center'] ?? null;
        if (! is_array($rows) || ! is_array($responsible)) {
            return false;
        }

        if ($rows === []) {
            return false;
        }

        if (! collect($rows)->every(fn (mixed $row): bool => is_array($row))) {
            return false;
        }

        if ($snapshot !== null) {
            $target = data_get($snapshot, 'formula_settings.company_delivery_target');
            if (! is_array($snapshot['formula_settings'] ?? null)
                || ! is_int($target)
                || ! collect($rows)->every(fn (array $row): bool => ($row['company_delivery_target'] ?? null) === $target)
                || ($responsible['company_delivery_target'] ?? null) !== $target) {
                return false;
            }
        }

        return collect($rows)->every(fn (mixed $row): bool => is_array($row)
            && ($row['certifiable'] ?? false) === true
            && is_numeric($row['final_total'] ?? null))
            && ($responsible['certifiable'] ?? false) === true
            && is_numeric($responsible['final_total'] ?? null);
    }

    /** @return array<int, array<string, mixed>> */
    private function globalAreaManagerExportRows(array $payload): array
    {
        $rows = collect($payload['summary_rows'] ?? []);
        $commercialDirector = $payload['commercial_director'] ?? null;

        if (is_array($commercialDirector)) {
            $rows->push([
                'manager_name' => (string) ($commercialDirector['name'] ?? '-'),
                'final_total' => round((float) ($commercialDirector['final_total'] ?? 0), 2),
            ]);
        }

        return $rows->values()->all();
    }

    private function resolveActiveTab(mixed $value, bool $isAreaRestricted = false, bool $canViewCallContactDetails = false): string
    {
        if ($value === 'detail') {
            return 'summary';
        }

        $allowedTabs = $isAreaRestricted
            ? ['summary', 'delegations', 'area-manager']
            : ['summary', 'delegations', 'call-center', 'contact-center', 'area-manager', 'financials'];

        if (! $canViewCallContactDetails) {
            $allowedTabs = array_values(array_diff($allowedTabs, ['call-center', 'contact-center']));
        }

        return in_array($value, $allowedTabs, true) ? $value : 'summary';
    }

    private function emptyCallCenterDashboard(string $month, string $monthLabel, ?string $contractFrom, ?string $contractTo): array
    {
        return [
            'ready' => false,
            'month' => $month,
            'month_label' => $monthLabel,
            'contract_from' => $contractFrom,
            'contract_to' => $contractTo,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [],
            'summary_rows' => [],
        ];
    }

    private function emptyContactCenterDashboard(string $month, string $monthLabel): array
    {
        $monthStart = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();

        return [
            'ready' => false,
            'month' => $month,
            'month_label' => $monthLabel,
            'closure_cutoff_date' => $monthStart->endOfMonth()->toDateString(),
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [],
            'summary_rows' => [],
            'responsible_contact_center' => null,
            'commercial_director' => null,
            'global_incidents' => [],
        ];
    }

    private function emptyAreaManagerDashboard(string $month, string $monthLabel): array
    {
        return [
            'ready' => false,
            'month' => $month,
            'month_label' => $monthLabel,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [],
            'summary_rows' => [],
            'global_incidents' => [],
        ];
    }

    private function emptyFinancialDashboard(string $month, string $monthLabel): array
    {
        return [
            'ready' => false,
            'month' => $month,
            'month_label' => $monthLabel,
            'issues' => [],
            'warnings' => [],
            'diagnostics' => [],
            'summary_rows' => [],
        ];
    }
}
