<x-reports.app-shell
    title="Comisiones Comerciales"
    current-report="commercial-commissions"
    body-class="campaigns-report commercial-commissions-report"
    :updated-badge-text="! empty($dashboard['last_updated_label'])
        ? 'Datos actualizados: '.$dashboard['last_updated_label']
        : 'Datos actualizados: pendiente'"
>
    <x-slot:head>
    @vite([
        'resources/css/reports/leads-dashboard.css',
        'resources/js/reports/commercial-commissions-dashboard.js',
    ])
    <script>
        window.reportUserRole = @json($reportUserRole ?? 'viewer');
    </script>
    </x-slot:head>
@php
    $activeCommissionTab = $activeCommissionTab ?? 'summary';
    $summaryRows = collect($dashboard['summary_rows'] ?? []);
    $delegationRows = collect($dashboard['delegation_rows'] ?? []);
    $isNewStoreManagerPlan = $delegationRows->contains(fn (array $row): bool => ($row['store_manager_plan'] ?? null) === 'october_2026');
    $globalStoreManagerIssues = collect([
        ...($dashboard['delegation_global_issues'] ?? []),
        ...$delegationRows->flatMap(fn (array $row): array => $row['store_manager_global_issues'] ?? [])->all(),
    ])
        ->map(fn (mixed $issue): string => trim((string) $issue))
        ->filter()
        ->unique()
        ->values()
        ->all();
    $callCenterSummaryRows = collect($callCenterDashboard['summary_rows'] ?? []);
    $contactCenterSummaryRows = collect($contactCenterDashboard['summary_rows'] ?? []);
    $areaManagerSummaryRows = collect($areaManagerDashboard['summary_rows'] ?? []);
    $financialSummaryRows = collect($financialDashboard['summary_rows'] ?? []);
    $summaryTabUrl = request()->fullUrlWithQuery(['tab' => 'summary']);
    $delegationsTabUrl = request()->fullUrlWithQuery(['tab' => 'delegations']);
    $callCenterTabUrl = request()->fullUrlWithQuery(['tab' => 'call-center']);
    $contactCenterTabUrl = request()->fullUrlWithQuery(['tab' => 'contact-center']);
    $areaManagerTabUrl = request()->fullUrlWithQuery(['tab' => 'area-manager']);
    $financialsTabUrl = request()->fullUrlWithQuery(['tab' => 'financials']);
    $delegationsExportUrl = route('reports.commercial-commissions.export.delegations', [
        'month' => $dashboard['month'] ?? null,
    ]);
    $commissionExportUrl = route('reports.commercial-commissions.export.commissions', array_filter([
        'month' => $dashboard['month'] ?? null,
        'call_center_contract_from' => $callCenterDashboard['contract_from'] ?? null,
        'call_center_contract_to' => $callCenterDashboard['contract_to'] ?? null,
    ]));
    $stockLabel = 'Stock +'.(int) ($formulaSettings['stock']['days_threshold'] ?? 150);
    $bonusLabel = 'Bonus +'.(int) ($formulaSettings['bonus']['start_after_delivery'] ?? 15);
    $defaultCommercialId = $summaryRows->first()['commercial_id'] ?? null;
    $callCenterDefaultAgentKey = $callCenterSummaryRows->first()['agent_key'] ?? null;
    $totalFinalCommission = (float) $summaryRows->sum('final_commission');
    $totalPrimaAdjusted = (float) $summaryRows->sum('prima_adjusted');
    $totalPenalties = $summaryRows->every(
        fn (array $row): bool => is_numeric($row['total_penalties'] ?? null)
    )
        ? round((float) $summaryRows->sum(fn (array $row): float => (float) $row['total_penalties']), 2)
        : null;
    $effectiveDiscountPenalty = static function (array $row): ?float {
        if (! is_numeric($row['discount_penalty_amount'] ?? null)
            || ! is_numeric($row['delivery_bracket_percent'] ?? null)) {
            return null;
        }

        return round(
            (float) $row['discount_penalty_amount'] * ((float) $row['delivery_bracket_percent'] / 100),
            2,
        );
    };
    $penaltyImpactTotal = static function (array $row) use ($effectiveDiscountPenalty): ?float {
        $discountImpact = $effectiveDiscountPenalty($row);
        if ($discountImpact === null || ! is_numeric($row['total_penalties'] ?? null)) {
            return null;
        }

        return round($discountImpact + (float) $row['total_penalties'], 2);
    };
    $totalDiscountPenaltyAmount = $summaryRows->every(
        fn (array $row): bool => is_numeric($row['discount_penalty_amount'] ?? null)
    )
        ? round((float) $summaryRows->sum(fn (array $row): float => (float) $row['discount_penalty_amount']), 2)
        : null;
    $totalPenaltyImpact = $summaryRows->every(fn (array $row): bool => $penaltyImpactTotal($row) !== null)
        ? round((float) $summaryRows->sum(fn (array $row): float => (float) $penaltyImpactTotal($row)), 2)
        : null;
    $totalDeliveries = (int) $summaryRows->sum('deliveries_count');
    $totalDelegationDeliveries = (int) $delegationRows->sum('deliveries_count');
    $totalDelegationPrimaFinal = (float) $delegationRows->sum('prima_final');
    $totalDelegationCommissions = (float) $delegationRows->sum('total_commission');
    $delegationGoalsConfigured = (int) $delegationRows->filter(fn (array $row) => ($row['target_deliveries'] ?? 0) > 0)->count();
    $pendingSafeSum = static function (string $field) use ($delegationRows): ?float {
        if ($delegationRows->contains(fn (array $row): bool => ! is_numeric($row[$field] ?? null))) {
            return null;
        }

        return round((float) $delegationRows->sum($field), 2);
    };
    $formatEuro = static fn (mixed $value): string => $value === null
        ? 'Pendiente'
        : number_format((float) $value, 2, ',', '.').' €';
    $newStoreDeliveriesIncentive = $pendingSafeSum('store_deliveries_incentive');
    $newStorePurchasesIncentive = $pendingSafeSum('store_purchases_incentive');
    $newStoreReviewsAdjustment = $pendingSafeSum('store_reviews_adjustment');
    $newStoreTotal = $pendingSafeSum('total_commission');
    $newStoreOperationalTotal = $pendingSafeSum('store_manager_operational_total');
    $delegationEconomicSummary = is_array($delegationEconomicSummary ?? null) ? $delegationEconomicSummary : null;
    $isExceptionalDelegationsView = ($isExceptionalDelegationsView ?? false) === true;
    if ($delegationEconomicSummary !== null) {
        $newStoreTotal = $delegationEconomicSummary['visible_amount_sum'] ?? null;
        $newStoreOperationalTotal = $delegationEconomicSummary['operational_provisional_additional_subtotal'] ?? null;
    }
    $hasDefinitiveStoreManagerSnapshot = $isNewStoreManagerPlan
        && $closureScope === 'delegations'
        && ($commissionClosure['status'] ?? null) === 'definitive';
    $partialTotalRows = $delegationRows
        ->filter(fn (array $row): bool => is_numeric($row['store_manager_partial_total'] ?? null));
    $newStorePartialTotal = $partialTotalRows->isEmpty()
        ? null
        : round((float) $partialTotalRows->sum('store_manager_partial_total'), 2);
    $partialEstimateRows = $delegationRows
        ->filter(fn (array $row): bool => is_numeric($row['store_manager_partial_estimate_total'] ?? null))
        ->values();
    $newStorePartialEstimateTotal = $partialEstimateRows->isEmpty()
        ? null
        : round((float) $partialEstimateRows->sum('store_manager_partial_estimate_total'), 2);
    $callCenterTotalAutomatic = (float) $callCenterSummaryRows->sum('automatic_total');
    $callCenterTotalPurchases = (float) $callCenterSummaryRows->sum('purchase_commission');
    $callCenterTotalSales = (float) $callCenterSummaryRows->sum('sales_commission');
    $callCenterTotalChanges = (float) $callCenterSummaryRows->sum('changes_commission');
    $callCenterTotalGerman = (float) $callCenterSummaryRows->sum('german_negotiation_commission');
    $callCenterTotalFacilitea = (float) $callCenterSummaryRows->sum('facilitea_commission');
    $callCenterCountPurchases = (int) $callCenterSummaryRows->sum('purchase_count');
    $callCenterCountSales = (int) $callCenterSummaryRows->sum('sales_count');
    $callCenterCountChanges = (int) $callCenterSummaryRows->sum('changes_count');
    $callCenterCountGerman = (int) $callCenterSummaryRows->sum('german_negotiation_count');
    $callCenterCountFacilitea = (int) $callCenterSummaryRows->sum('facilitea_count');
    $kpiTooltips = [
        'Mes analizado' => 'Mes cerrado usado por el informe. Pivota por cv_signed_date, que viene de Fecha_firma_contrato__c.',
        'Oportunidades' => 'Conteo de salesforce_opportunities con cv_signed=true, stage_name distinto de Cerrada perdida, record_type Venta/Cambio/Tasacion y gestion_de_venta false o null.',
        'Resenas' => 'Regla actual: reseñas cuyo CreatedDate cae dentro del mes, atribuidas por OwnerId. El porcentaje divide esas reseñas entre las operaciones elegibles del comercial del mismo mes. Puede superar el 100 % si hay varias reseñas por operación o si ambos universos no tienen relación uno-a-uno.',
        'Comerciales' => 'Numero de usuarios visibles en resumen. Solo perfiles Salesforce Compra/Venta y Comerciales Partner Community con actividad real del mes.',
        'Comision final' => 'Formula: max(prima ajustada - penalizaciones, 0) + producto financiacion + producto garantias.',
        'Prima ajustada' => 'Formula: prima total x tramo de entregas.',
        'Pen. descuentos' => 'Importe nominal de descuento aplicado antes del tramo de entregas. Su impacto efectivo es este importe multiplicado por el porcentaje del tramo.',
        'Pen. garantías' => 'Penalizacion por garantias aplicada despues del tramo.',
        'Pen. posteriores' => 'Campo total_penalties: suma de garantias, resenas y financiacion, sin volver a sumar el descuento.',
        'Impacto pen. total' => 'Impacto informativo acumulado: descuento ajustado por tramo mas total_penalties.',
        'Entregas' => 'Conteo de oportunidades de tipo Venta y Cambio del mes. Cada entrega no compartida suma '.number_format((float) ($formulaSettings['sales']['solo_delivery_amount'] ?? 60), 2, ',', '.').' EUR.',
        'Compras liquidadas' => 'Hasta mayo de 2026 son compras historicas liquidadas cuando se vende el vehiculo. Desde junio de 2026: comercial cobra Tasacion 60 EUR y Cambio 85 EUR en el mes; tasador cobra Tasacion + Cambio por tramo mensual.',
        'Compartidas' => 'La entrega compartida reparte '.number_format((float) ($formulaSettings['sales']['shared_owner_delivery_amount'] ?? 30), 2, ',', '.').' EUR para owner y '.number_format((float) ($formulaSettings['sales']['shared_secondary_delivery_amount'] ?? 30), 2, ',', '.').' EUR para el comercial compartido.',
        'Ventas' => 'Desde junio de 2026: Venta 60 EUR, Tasacion 60 EUR y Cambio 85 EUR para comerciales. El tasador cobra sus ventas a 60 EUR y sus compras por tramo mensual.',
        'Stock label' => 'Suma de '.number_format((float) ($formulaSettings['stock']['amount'] ?? 10), 2, ',', '.').' EUR por cada entrega con dias de stock >= '.number_format((float) ($formulaSettings['stock']['days_threshold'] ?? 150), 0, ',', '.').'.',
        'Bonus label' => 'Suma de '.number_format((float) ($formulaSettings['bonus']['amount_per_delivery'] ?? 30), 2, ',', '.').' EUR por cada entrega por encima de la numero '.number_format((float) ($formulaSettings['bonus']['start_after_delivery'] ?? 15), 0, ',', '.').'.',
        'Prima total' => 'Formula: ventas + compras + compartidas - descuento 5% + '.$stockLabel.' + '.$bonusLabel.'.',
        'Prima neta' => 'Formula: max(prima ajustada - penalizaciones, 0).',
        'Prod. financiacion' => 'Producto calculado por tramos sobre Beneficio_financiacion_comercial__c.',
        'Prod. garantias' => 'Producto calculado por tramos sobre Garant_a_Total__c.',
    ];
    $tooltip = static fn (string $label): string => $kpiTooltips[$label] ?? '';
    $closureStatusLabels = [
        'provisional' => 'Cálculo en curso',
        'pending_approval' => 'Pendiente de aprobación',
        'definitive' => 'Definitivo',
        'reopened' => 'Reabierto',
    ];
    $closureStatus = $commissionClosure['status'] ?? 'provisional';
    $visibleDashboardWarnings = $activeCommissionTab === 'delegations'
        ? $delegationRows
            ->filter(fn (array $row): bool => (int) ($row['store_manager_distinct_count'] ?? 0) >= 2)
            ->pluck('store_manager_alert')->filter()->unique()->values()
        : collect($dashboard['warnings'] ?? []);
    $delegationPreparationIssues = collect($adminPreparationOverview ?? [])
        ->filter(fn (array $preparation): bool => ($preparation['scope'] ?? null) === 'delegations')
        ->flatMap(fn (array $preparation) => collect(data_get($preparation, 'readiness.blocking', []))
            ->concat(data_get($preparation, 'readiness.warnings', [])))
        ->map(fn (mixed $issue): string => trim((string) $issue))
        ->filter()
        ->values();
    $delegationLocalIncidentIssues = $delegationRows
        ->flatMap(function (array $row): array {
            $store = (string) ($row['delegation_name'] ?? 'Tienda desconocida');
            $issues = collect([
                ...($row['store_manager_certification_issues'] ?? []),
                ...($row['store_manager_economic_issues'] ?? []),
                ...($row['store_manager_blocking_membership_issues'] ?? []),
                ...($row['store_manager_blocking_uncertainty_issues'] ?? []),
                ...($row['store_manager_operational_issues'] ?? []),
                ...($row['store_manager_subtotal_pending_causes'] ?? []),
                (($row['store_manager_local_status_code'] ?? 'calculated') !== 'calculated'
                    ? 'Estado local: '.($row['store_manager_local_status_label'] ?? $row['store_manager_local_status_code'])
                    : null),
                (($row['store_manager_economic_team_status'] ?? 'unknown') === 'empty_pending'
                    || ! in_array((string) ($row['store_manager_economic_team_status'] ?? 'unknown'), ['populated', 'empty_justified', 'complete'], true)
                    ? 'Equipo económico: '.($row['store_manager_economic_team_status_label'] ?? $row['store_manager_economic_team_status'] ?? 'estado no reconocido')
                    : null),
                (($row['reviews_exception_applied'] ?? false) !== true
                    && ($row['reviews_technical_status'] ?? 'available') !== 'available'
                    ? 'Reseñas: '.($row['reviews_technical_reason'] ?? $row['reviews_technical_status'])
                    : null),
            ])
                ->flatten()
                ->map(fn (mixed $issue): string => trim((string) $issue))
                ->filter()
                ->unique()
                ->map(fn (string $issue): string => $store.': '.$issue)
                ->all();

            return $issues;
        })
        ->unique()
        ->values()
        ->all();
    $delegationPreparationWarningIssues = collect([
        ...($dashboard['warnings'] ?? []),
        ...$delegationPreparationIssues->all(),
    ])
        ->map(fn (mixed $issue): string => trim((string) $issue))
        ->filter()
        ->unique()
        ->values()
        ->all();
    $delegationIncidentIssues = collect([
        ...($dashboard['issues'] ?? []),
        ...$globalStoreManagerIssues,
        ...$delegationLocalIncidentIssues,
        ...$delegationPreparationWarningIssues,
    ])->unique()->values()->all();
    $delegationIncidentDialogId = 'delegation-global-issues-dialog';
    $delegationIncidentCount = count($delegationIncidentIssues);
@endphp
<div class="wrap">
    <main>
        <section class="tab-panel active">
            <section class="filters card commission-filters">
                <form method="GET" class="commission-filter-form">
                    <input type="hidden" name="tab" value="{{ $activeCommissionTab }}">
                    @if (! empty($callCenterDashboard['contract_from']))
                        <input type="hidden" name="call_center_contract_from" value="{{ $callCenterDashboard['contract_from'] }}">
                    @endif
                    @if (! empty($callCenterDashboard['contract_to']))
                        <input type="hidden" name="call_center_contract_to" value="{{ $callCenterDashboard['contract_to'] }}">
                    @endif
                    <div class="filter-group">
                        <label for="month">Mes del informe</label>
                        <input type="month" id="month" name="month" value="{{ $dashboard['month'] }}">
                    </div>
                    <div class="filter-actions commission-filter-actions">
                        <button type="submit" class="main-tab">Cargar informe</button>
                        <a href="{{ route('reports.commercial-commissions.index', ['month' => '2026-10', 'tab' => $activeCommissionTab]) }}" class="main-tab">Octubre 2026</a>
                        @if ($activeCommissionTab === 'delegations')
                            <a id="commissionExport" href="{{ $delegationsExportUrl }}" class="main-tab active">Exportar comisiones de delegaciones</a>
                        @else
                            <a id="commissionExport" href="{{ $commissionExportUrl }}" class="main-tab active">Exportar comisiones</a>
                        @endif
                        @if ($canAuditEconomicReviews)
                            <a href="{{ route('reports.commercial-commissions.export.reviews-audit', ['month' => $dashboard['month']]) }}" class="main-tab">Auditar reseñas</a>
                        @endif
                    </div>
                </form>
            </section>

            @if ($canSeeUniverseReconciliation && $activeCommissionTab !== 'delegations')
            <section class="card panel commission-universe-panel">
                <div class="panel-title">
                    <div>
                        <h2>Conciliacion del universo</h2>
                        <div class="small">Los IDs y motivos se conservan en los detalles y exportaciones del bloque activo.</div>
                    </div>
                </div>
                <div class="commission-formula-strip">
                    <span><strong>{{ number_format($universeReconciliation['base'], 0, ',', '.') }}</strong> {{ $universeReconciliation['baseLabel'] }}</span>
                    <span>− <strong>{{ number_format($universeReconciliation['excluded'], 0, ',', '.') }}</strong> {{ $universeReconciliation['excludedLabel'] }}</span>
                    <span>+ <strong>{{ number_format($universeReconciliation['included'], 0, ',', '.') }}</strong> {{ $universeReconciliation['includedLabel'] }}</span>
                    <span>= <strong>{{ number_format($universeReconciliation['shown'], 0, ',', '.') }}</strong> {{ $universeReconciliation['shownLabel'] }}</span>
                </div>
                @foreach ($universeReconciliation['notes'] as $note)
                    <div class="small">{{ $note }}</div>
                @endforeach
            </section>
            @endif

            @include('reports.commercial-commissions.partials.commission-management', ['approvalMonth' => $dashboard['month']])

            @if ($errors->has('export'))
                <div class="notice commission-warning" role="alert">
                    {{ $errors->first('export') }}
                </div>
            @endif

            @if ($activeCommissionTab !== 'delegations' && ! ($isDirectorApprovalView ?? false) && ! $dashboard['ready'])
                <div class="notice">
                    El informe no esta listo para calculo final. Hay bloqueos de configuracion o logica que impiden sacar comisiones definitivas.
                </div>
            @endif

            @if ($activeCommissionTab !== 'delegations')
                @foreach ($dashboard['issues'] as $issue)
                    @if (! in_array((string) $issue, $globalStoreManagerIssues, true))
                        <div class="notice">{{ $issue }}</div>
                    @endif
                @endforeach

                @if (! ($isDirectorApprovalView ?? false) && $globalStoreManagerIssues !== [])
                    <section class="notice commission-warning" aria-labelledby="delegation-global-issues-title">
                        <strong id="delegation-global-issues-title">Incidencias de preparación de Delegaciones</strong>
                        <ul>
                            @foreach ($globalStoreManagerIssues as $issue)<li>{{ $issue }}</li>@endforeach
                        </ul>
                        <small>Estas incidencias bloquean la certificación del periodo, pero no se contabilizan como incidencias locales de cada tienda.</small>
                    </section>
                @endif

                @foreach ($visibleDashboardWarnings as $warning)
                    <div class="notice commission-warning">{{ $warning }}</div>
                @endforeach
            @endif

            <section class="kpis dashboard-kpis">
                <article class="card campaign-kpi">
                    <div class="kpi-label"><span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Mes analizado') }}">Mes analizado</span></div>
                    <div class="kpi-value">{{ $dashboard['month_label'] }}</div>
                    <div class="kpi-hint">Periodo cerrado seleccionado para contraste.</div>
                </article>
                <article class="card campaign-kpi">
                    <div class="kpi-label"><span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Oportunidades') }}">Oportunidades</span></div>
                    <div class="kpi-value">{{ number_format($dashboard['diagnostics']['opportunities_total'], 0, ',', '.') }}</div>
                    <div class="kpi-hint">CV firmados de Venta, Cambio y Tasacion en el mes.</div>
                </article>
                <article class="card campaign-kpi">
                    <div class="kpi-label"><span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Resenas') }}">Resenas</span></div>
                    <div class="kpi-value">{{ number_format($dashboard['diagnostics']['reviews_count'], 0, ',', '.') }}</div>
                    <div class="kpi-hint">Objeto Resena__c creado dentro del mes.</div>
                </article>
            </section>

            @if (($canSeeSyncDiagnostics ?? false) && $activeCommissionTab !== 'delegations')
                <section class="card panel">
                    <div class="panel-title">
                        <div>
                            <h2>Diagnostico de datos base</h2>
                            <div class="small">Volumen real sincronizado para el mes seleccionado.</div>
                        </div>
                    </div>
                    <div class="campaign-diagnostics commission-diagnostics-grid">
                        <div class="diagnostic-item">
                            <span>Ventas / Cambios</span>
                            <strong>{{ number_format($dashboard['diagnostics']['sales_count'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Compras base</span>
                            <strong>{{ number_format($dashboard['diagnostics']['purchases_count'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Operaciones</span>
                            <strong>{{ number_format($dashboard['diagnostics']['operations_count'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Compartidas</span>
                            <strong>{{ number_format($dashboard['diagnostics']['shared_sales_count'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>{{ $stockLabel }}</span>
                            <strong>{{ number_format($dashboard['diagnostics']['stock_150_count'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Comerciales detectados</span>
                            <strong>{{ number_format($dashboard['diagnostics']['commercials_count'], 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Usuarios sincronizados</span>
                            <strong>{{ number_format($dashboard['diagnostics']['synced_users_count'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Filtro Gestion de venta</span>
                            <strong>{{ $dashboard['diagnostics']['sale_management_filter_applied'] ? 'Aplicado' : 'No aplicado' }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Vehiculos vendibles enlazados</span>
                            <strong>{{ number_format($dashboard['diagnostics']['sold_vehicle_links_count'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Ventas con comprador Product2</span>
                            <strong>{{ number_format($dashboard['diagnostics']['sales_with_product_buyer_count'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Compras historicas candidatas</span>
                            <strong>{{ number_format($dashboard['diagnostics']['historical_purchase_candidates_count'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                        <div class="diagnostic-item">
                            <span>Compras liquidadas</span>
                            <strong>{{ number_format($dashboard['diagnostics']['matched_purchase_commissions_count'] ?? 0, 0, ',', '.') }}</strong>
                        </div>
                    </div>
                </section>
            @endif

            <section class="card panel">
                    <div class="panel-title">
                        <div>
                            <h2>Comerciales</h2>
                            <div class="small">La financiacion se calcula sobre Venta + Cambio + Tasacion y las compras solo se liquidan al propietario de la compra cuando ese vehiculo se vende.</div>
                        </div>
                    </div>

                    <nav class="tabs-main commission-inner-tabs" aria-label="Vista de comisiones">
                        <a href="{{ $summaryTabUrl }}" class="main-tab{{ $activeCommissionTab === 'summary' ? ' active' : '' }}" data-commission-tab-trigger="summary" data-commission-tab-url="{{ $summaryTabUrl }}" data-commission-tab-current="{{ $activeCommissionTab === 'summary' ? 'true' : 'false' }}">Comerciales</a>
                        <a href="{{ $delegationsTabUrl }}" class="main-tab{{ $activeCommissionTab === 'delegations' ? ' active' : '' }}" data-commission-tab-trigger="delegations" data-commission-tab-url="{{ $delegationsTabUrl }}" data-commission-tab-current="{{ $activeCommissionTab === 'delegations' ? 'true' : 'false' }}">Delegaciones</a>
                        @unless ($isAreaRestricted ?? false)
                            @if ($canViewCallContactDetails ?? false)
                                <a href="{{ $callCenterTabUrl }}" class="main-tab{{ $activeCommissionTab === 'call-center' ? ' active' : '' }}" data-commission-tab-trigger="call-center" data-commission-tab-url="{{ $callCenterTabUrl }}" data-commission-tab-current="{{ $activeCommissionTab === 'call-center' ? 'true' : 'false' }}">Call Center</a>
                                <a href="{{ $contactCenterTabUrl }}" class="main-tab{{ $activeCommissionTab === 'contact-center' ? ' active' : '' }}" data-commission-tab-trigger="contact-center" data-commission-tab-url="{{ $contactCenterTabUrl }}" data-commission-tab-current="{{ $activeCommissionTab === 'contact-center' ? 'true' : 'false' }}">Contact Center</a>
                            @else
                                <span class="main-tab is-disabled" aria-disabled="true">Call Center</span>
                                <span class="main-tab is-disabled" aria-disabled="true">Contact Center</span>
                            @endif
                        @endunless
                        <a href="{{ $areaManagerTabUrl }}" class="main-tab{{ $activeCommissionTab === 'area-manager' ? ' active' : '' }}" data-commission-tab-trigger="area-manager" data-commission-tab-url="{{ $areaManagerTabUrl }}" data-commission-tab-current="{{ $activeCommissionTab === 'area-manager' ? 'true' : 'false' }}">Area Manager</a>
                        @unless ($isAreaRestricted ?? false)
                            <a href="{{ $financialsTabUrl }}" class="main-tab{{ $activeCommissionTab === 'financials' ? ' active' : '' }}" data-commission-tab-trigger="financials" data-commission-tab-url="{{ $financialsTabUrl }}" data-commission-tab-current="{{ $activeCommissionTab === 'financials' ? 'true' : 'false' }}">Financieros</a>
                        @endunless
                        @if ($canManageFinancingPenalties ?? false)
                            <a href="{{ route('reports.commission-penalties.index') }}" class="main-tab">Penalizaciones financieras</a>
                        @endif
                    </nav>

                    <div @class(['is-hidden' => $activeCommissionTab !== 'summary']) data-commission-tab-panel="summary">
                        <section class="campaign-context-grid commission-context-grid">
                            <article class="card campaign-context-card">
                                <span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Comerciales') }}">Comerciales</span>
                                <strong>{{ number_format($summaryRows->count(), 0, ',', '.') }}</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Comision final') }}">Comision final</span>
                                <strong>{{ number_format($totalFinalCommission, 2, ',', '.') }} EUR</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Prima ajustada') }}">Prima ajustada</span>
                                <strong>{{ number_format($totalPrimaAdjusted, 2, ',', '.') }} EUR</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Pen. descuentos') }}">Pen. descuentos</span>
                                <strong class="commission-penalty-text">{{ $totalDiscountPenaltyAmount === null ? 'Pendiente' : number_format($totalDiscountPenaltyAmount, 2, ',', '.').' EUR' }}</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Pen. posteriores') }}">Pen. posteriores</span>
                                <strong class="commission-penalty-text">{{ $totalPenalties === null ? 'Pendiente' : number_format($totalPenalties, 2, ',', '.').' EUR' }}</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span class="kpi-tooltip" data-kpi-tooltip="{{ $tooltip('Impacto pen. total') }}">Impacto pen. total</span>
                                <strong class="commission-penalty-text">{{ $totalPenaltyImpact === null ? 'Pendiente' : number_format($totalPenaltyImpact, 2, ',', '.').' EUR' }}</strong>
                            </article>
                        </section>

                        <section class="platform-comparison-grid commission-overview-grid">
                            <article class="card platform-comparison-card">
                                <div class="platform-comparison-head">
                                    <strong>Volumen comercial</strong>
                                    <span>Conteos agregados del mes seleccionado.</span>
                                </div>
                                <div class="platform-comparison-metrics">
                                    <div class="platform-metric-item"><span>Entregas</span><strong>{{ number_format($totalDeliveries, 0, ',', '.') }}</strong></div>
                                    <div class="platform-metric-item"><span>Compras liquidadas</span><strong>{{ number_format($summaryRows->sum('purchases_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Compartidas</span><strong>{{ number_format($summaryRows->sum('shared_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Comerciales visibles</span><strong>{{ number_format($summaryRows->count(), 0, ',', '.') }}</strong></div>
                                </div>
                            </article>
                            <article class="card platform-comparison-card">
                                <div class="platform-comparison-head">
                                    <strong>Base variable</strong>
                                    <span>Conceptos antes de ajustar por tramos y penalizaciones.</span>
                                </div>
                                <div class="platform-comparison-metrics">
                                    <div class="platform-metric-item"><span>Ventas</span><strong>{{ number_format($summaryRows->sum('sales_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>{{ $stockLabel }}</span><strong>{{ number_format($summaryRows->sum('stock_150_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>{{ $bonusLabel }}</span><strong>{{ number_format($summaryRows->sum('bonus_15_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Prima total</span><strong>{{ number_format($summaryRows->sum('prima_total'), 2, ',', '.') }} EUR</strong></div>
                                </div>
                            </article>
                            <article class="card platform-comparison-card">
                                <div class="platform-comparison-head">
                                    <strong>Penalizaciones y productos</strong>
                                    <span>El descuento se muestra nominal y ajustado por tramo; total_penalties conserva solo las penalizaciones posteriores.</span>
                                </div>
                                <div class="platform-comparison-metrics">
                                    <div class="platform-metric-item"><span>Pen. descuentos</span><strong class="commission-penalty-text">{{ $totalDiscountPenaltyAmount === null ? 'Pendiente' : number_format($totalDiscountPenaltyAmount, 2, ',', '.').' EUR' }}</strong></div>
                                    <div class="platform-metric-item"><span>Pen. posteriores</span><strong class="commission-penalty-text">{{ $totalPenalties === null ? 'Pendiente' : number_format($totalPenalties, 2, ',', '.').' EUR' }}</strong></div>
                                    <div class="platform-metric-item"><span>Impacto pen. total</span><strong class="commission-penalty-text">{{ $totalPenaltyImpact === null ? 'Pendiente' : number_format($totalPenaltyImpact, 2, ',', '.').' EUR' }}</strong></div>
                                    <div class="platform-metric-item"><span>Prima neta</span><strong>{{ number_format($summaryRows->sum('prima_after_penalties'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Prod. financiacion</span><strong>{{ number_format($summaryRows->sum('financing_product_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Prod. garantias</span><strong>{{ number_format($summaryRows->sum('guarantee_product_amount'), 2, ',', '.') }} EUR</strong></div>
                                </div>
                            </article>
                        </section>

                        <div class="commission-summary-toolbar">
                            <div class="commission-summary-toolbar-copy">
                                <div class="small">
                                    Resumen limitado a perfiles Salesforce <strong>Compra/Venta</strong> y <strong>Comerciales Partner Community</strong>.
                                </div>
                                <div class="filter-group commission-summary-filter-group">
                                    <label for="commissionSummarySearch">Filtrar comercial</label>
                                    <input
                                        type="search"
                                        id="commissionSummarySearch"
                                        placeholder="Nombre o ID de Salesforce"
                                        autocomplete="off"
                                        data-commercial-summary-search-input
                                    >
                                </div>
                            </div>
                            <div class="columns-menu">
                                <button type="button" class="filter-reset" id="commissionSummaryColumnsButton">Columnas</button>
                                <div class="columns-popover card is-hidden" id="commissionSummaryColumnsPopover"></div>
                            </div>
                        </div>

                        <div class="commission-summary-table-wrap">
                            <div class="table-scrollbar-top" id="commissionSummaryTableScrollTop" aria-hidden="true">
                                <div class="table-scrollbar-spacer" id="commissionSummaryTableScrollTopSpacer"></div>
                            </div>
                            <div class="table-shell" id="commissionSummaryTableShell">
                                <table id="commissionSummaryTable" data-sortable-table="commission-summary">
                                    <thead>
                                    <tr>
                                    <th data-sortable="true" data-column="commercial_name">Comercial</th>
                                    <th data-sortable="true" data-column="commission_mode">Tipo</th>
                                    <th class="num" data-sortable="true" data-column="final_commission">Comision final</th>
                                    <th class="num" data-sortable="true" data-column="deliveries_count">Entregas</th>
                                    <th class="num" data-sortable="true" data-column="sales_count">N ventas</th>
                                    <th class="num" data-sortable="true" data-column="sales_amount">Ventas</th>
                                    <th class="num" data-sortable="true" data-column="appraisals_count">N tasaciones</th>
                                    <th class="num" data-sortable="true" data-column="appraisals_amount">Tasaciones</th>
                                    <th class="num" data-sortable="true" data-column="changes_count">N cambios</th>
                                    <th class="num" data-sortable="true" data-column="changes_amount">Cambios</th>
                                    <th class="num" data-sortable="true" data-column="purchases_amount">Compras</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="appraiser_purchase_tier">Tramo tasador</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="appraiser_purchase_rate">EUR/compra tasador</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="appraiser_financing_commission">Financiacion tasador 3%</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="appraiser_speed_amount">Incentivo rapidez tasador</th>
                                    <th class="num" data-sortable="true" data-column="shared_amount">Compartidas</th>
                                    <th class="num" data-sortable="true" data-column="discount_penalty_amount">Pen. descuentos</th>
                                    <th class="num" data-sortable="true" data-column="guarantee_penalty">Pen. garantías</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="stock_150_amount">{{ $stockLabel }}</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="bonus_15_amount">{{ $bonusLabel }}</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="prima_total">Prima total</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="delivery_bracket">Tramo</th>
                                    <th class="num" data-sortable="true" data-column="prima_adjusted">Prima ajustada</th>
                                    <th class="num" data-sortable="true" data-column="reviews_penalty">Pen. reseñas</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="reviews_percentage">% resenas</th>
                                    <th class="num" data-sortable="true" data-column="financing_penalty">Pen. financiación</th>
                                    <th class="num" data-sortable="true" data-column="financing_cancellation_penalty_amount">Pen. cancelación fin.</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="financing_percentage">% financiacion</th>
                                    <th class="num" data-sortable="true" data-column="total_penalties">Pen. posteriores</th>
                                    <th class="num" data-sortable="true" data-column="penalty_impact_total">Impacto pen. total</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="financing_product_amount">Prod. financiacion</th>
                                    <th class="num is-hidden" data-sortable="true" data-column="guarantee_product_amount">Prod. garantias</th>
                                    </tr>
                                    </thead>
                                    <tbody data-sort-body="commission-summary">
                                    @foreach ($summaryRows as $row)
                                        @php
                                            $rowPenaltyImpactTotal = $penaltyImpactTotal($row);
                                        @endphp
                                        <tr data-commercial-summary-row data-commercial-summary-search="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($row['commercial_name'].' '.$row['commercial_id'])) }}">
                                            <td data-column="commercial_name">{{ $row['commercial_name'] }}</td>
                                            <td data-column="commission_mode">{{ $row['commission_mode'] ?? 'Comercial' }}</td>
                                            <td class="num" data-column="final_commission" data-sort-value="{{ $row['final_commission'] }}"><strong>{{ number_format($row['final_commission'], 2, ',', '.') }}</strong></td>
                                        <td class="num" data-column="deliveries_count" data-sort-value="{{ $row['deliveries_count'] }}">{{ number_format($row['deliveries_count'], 0, ',', '.') }}</td>
                                        <td class="num" data-column="sales_count" data-sort-value="{{ $row['sales_count'] ?? 0 }}">{{ number_format($row['sales_count'] ?? $row['deliveries_count'], 0, ',', '.') }}</td>
                                        <td class="num" data-column="sales_amount" data-sort-value="{{ $row['sales_amount'] }}">{{ number_format($row['sales_amount'], 2, ',', '.') }}</td>
                                        <td class="num" data-column="appraisals_count" data-sort-value="{{ $row['appraisals_count'] ?? 0 }}">{{ number_format($row['appraisals_count'] ?? 0, 0, ',', '.') }}</td>
                                        <td class="num" data-column="appraisals_amount" data-sort-value="{{ $row['appraisals_amount'] ?? 0 }}">{{ number_format($row['appraisals_amount'] ?? 0, 2, ',', '.') }}</td>
                                        <td class="num" data-column="changes_count" data-sort-value="{{ $row['changes_count'] ?? 0 }}">{{ number_format($row['changes_count'] ?? 0, 0, ',', '.') }}</td>
                                        <td class="num" data-column="changes_amount" data-sort-value="{{ $row['changes_amount'] ?? 0 }}">{{ number_format($row['changes_amount'] ?? 0, 2, ',', '.') }}</td>
                                        <td class="num" data-column="purchases_amount" data-sort-value="{{ $row['purchases_amount'] }}">{{ number_format($row['purchases_amount'], 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="appraiser_purchase_tier">{{ $row['appraiser_purchase_tier'] ?? '-' }}</td>
                                        <td class="num is-hidden" data-column="appraiser_purchase_rate" data-sort-value="{{ $row['appraiser_purchase_rate'] ?? 0 }}">{{ number_format($row['appraiser_purchase_rate'] ?? 0, 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="appraiser_financing_commission" data-sort-value="{{ $row['appraiser_financing_commission'] ?? 0 }}">{{ number_format($row['appraiser_financing_commission'] ?? 0, 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="appraiser_speed_amount" data-sort-value="{{ $row['appraiser_speed_amount'] ?? 0 }}">{{ number_format($row['appraiser_speed_amount'] ?? 0, 2, ',', '.') }}</td>
                                        <td class="num" data-column="shared_amount" data-sort-value="{{ $row['shared_amount'] }}">{{ number_format($row['shared_amount'], 2, ',', '.') }}</td>
                                            <td class="num commission-penalty-text" data-column="discount_penalty_amount" data-sort-value="{{ $row['discount_penalty_amount'] ?? '' }}">{{ is_numeric($row['discount_penalty_amount'] ?? null) ? number_format((float) $row['discount_penalty_amount'], 2, ',', '.') : 'Pendiente' }}</td>
                                            <td class="num commission-penalty-text" data-column="guarantee_penalty" data-sort-value="{{ $row['guarantee_penalty'] ?? '' }}">{{ is_numeric($row['guarantee_penalty'] ?? null) ? number_format((float) $row['guarantee_penalty'], 2, ',', '.') : 'Pendiente' }}</td>
                                        <td class="num is-hidden" data-column="stock_150_amount" data-sort-value="{{ $row['stock_150_amount'] }}">{{ number_format($row['stock_150_amount'], 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="bonus_15_amount" data-sort-value="{{ $row['bonus_15_amount'] }}">{{ number_format($row['bonus_15_amount'], 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="prima_total" data-sort-value="{{ $row['prima_total'] }}">{{ number_format($row['prima_total'], 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="delivery_bracket" data-sort-value="{{ $row['delivery_bracket_percent'] }}">{{ $row['delivery_bracket_label'] }} · {{ number_format($row['delivery_bracket_percent'], 0, ',', '.') }}%</td>
                                        <td class="num" data-column="prima_adjusted" data-sort-value="{{ $row['prima_adjusted'] }}">{{ number_format($row['prima_adjusted'], 2, ',', '.') }}</td>
                                        <td class="num commission-penalty-text" data-column="reviews_penalty" data-sort-value="{{ $row['reviews_penalty'] }}">{{ number_format($row['reviews_penalty'], 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="reviews_percentage" data-sort-value="{{ $row['reviews_percentage'] }}">{{ number_format($row['reviews_percentage'], 2, ',', '.') }}%</td>
                                        <td class="num commission-penalty-text" data-column="financing_penalty" data-sort-value="{{ $row['financing_penalty'] }}">{{ number_format($row['financing_penalty'], 2, ',', '.') }}</td>
                                        <td class="num commission-penalty-text" data-column="financing_cancellation_penalty_amount" data-sort-value="{{ $row['financing_cancellation_penalty_amount'] ?? 0 }}">{{ number_format($row['financing_cancellation_penalty_amount'] ?? 0, 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="financing_percentage" data-sort-value="{{ $row['financing_percentage'] }}">{{ number_format($row['financing_percentage'], 2, ',', '.') }}%</td>
                                            <td class="num commission-penalty-text" data-column="total_penalties" data-sort-value="{{ $row['total_penalties'] ?? '' }}">{{ is_numeric($row['total_penalties'] ?? null) ? number_format((float) $row['total_penalties'], 2, ',', '.') : 'Pendiente' }}</td>
                                            <td class="num commission-penalty-text" data-column="penalty_impact_total" data-sort-value="{{ $rowPenaltyImpactTotal ?? '' }}">{{ $rowPenaltyImpactTotal === null ? 'Pendiente' : number_format($rowPenaltyImpactTotal, 2, ',', '.') }}</td>
                                        <td class="num is-hidden" data-column="financing_product_amount" data-sort-value="{{ $row['financing_product_amount'] }}">{{ number_format($row['financing_product_amount'], 2, ',', '.') }}</td>
                                            <td class="num is-hidden" data-column="guarantee_product_amount" data-sort-value="{{ $row['guarantee_product_amount'] }}">{{ number_format($row['guarantee_product_amount'], 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>

                    </div>

                    <div @class(['is-hidden' => $activeCommissionTab !== 'delegations']) data-commission-tab-panel="delegations">
                        <section class="campaign-context-grid commission-context-grid">
                            <article class="card campaign-context-card">
                                <span>Delegaciones</span>
                                <strong>{{ number_format($delegationRows->count(), 0, ',', '.') }}</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span>Metas configuradas</span>
                                <strong>{{ number_format($delegationGoalsConfigured, 0, ',', '.') }}</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span>{{ $isNewStoreManagerPlan ? 'Incentivos entregas tienda' : 'Prima final delegaciones' }}</span>
                                <strong>{{ $isNewStoreManagerPlan ? $formatEuro($newStoreDeliveriesIncentive) : number_format($totalDelegationPrimaFinal, 2, ',', '.').' EUR' }}</strong>
                            </article>
                            <article class="card campaign-context-card">
                                <span>{{ $isNewStoreManagerPlan ? 'Incentivos compras tienda' : 'Comisiones delegaciones' }}</span>
                                <strong>{{ $isNewStoreManagerPlan ? $formatEuro($newStorePurchasesIncentive) : number_format($totalDelegationCommissions, 2, ',', '.').' EUR' }}</strong>
                            </article>
                        </section>

                        @if ($activeCommissionTab === 'delegations')
                            <div class="filter-actions commission-filter-actions">
                                <span class="small">Estado del bloque: <strong>{{ $closureStatusLabels[$closureStatus] ?? 'Cálculo provisional' }}</strong></span>
                                @if ($isExceptionalDelegationsView)
                                    <span class="small commission-source-warning">Fotografía extraordinaria congelada · no certificación técnica</span>
                                @endif
                                @if (! ($isDirectorApprovalView ?? false) && $delegationIncidentCount > 0)
                                    <button type="button" class="commission-incident-trigger" data-commission-incident-trigger="{{ $delegationIncidentDialogId }}" aria-haspopup="dialog" aria-controls="{{ $delegationIncidentDialogId }}">Incidencias de preparación ({{ $delegationIncidentCount }})</button>
                                    <dialog id="{{ $delegationIncidentDialogId }}" class="commission-incident-dialog" aria-labelledby="{{ $delegationIncidentDialogId }}-title">
                                        <div class="commission-incident-dialog-header">
                                            <div>
                                                <h2 id="{{ $delegationIncidentDialogId }}-title">Incidencias de preparación de Delegaciones</h2>
                                                <p>Se separan los bloqueos globales de las causas locales por tienda; todas las validaciones de certificación permanecen activas.</p>
                                            </div>
                                            <form method="dialog"><button type="submit" class="filter-reset">Cerrar</button></form>
                                        </div>
                                        @if ($globalStoreManagerIssues !== [])
                                            <strong>Bloqueos globales</strong>
                                            <ul>@foreach ($globalStoreManagerIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                                        @endif
                                        @if ($delegationLocalIncidentIssues !== [])
                                            <strong>Incidencias locales por tienda</strong>
                                            <ul>@foreach ($delegationLocalIncidentIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                                        @endif
                                        @if ($delegationPreparationWarningIssues !== [])
                                            <strong>Advertencias y fuentes</strong>
                                            <ul>@foreach ($delegationPreparationWarningIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                                        @endif
                                    </dialog>
                                @endif
                            </div>
                        @endif

                        <section class="platform-comparison-grid commission-overview-grid">
                            @if ($isNewStoreManagerPlan)
                                <article class="card platform-comparison-card">
                                    <div class="platform-comparison-head">
                                        <strong>Totales económicos de Delegaciones</strong>
                                        <span>{{ $isExceptionalDelegationsView ? 'Snapshot extraordinario congelado; el importe aceptado no equivale a certificación técnica.' : ($hasDefinitiveStoreManagerSnapshot ? 'Snapshot aprobado del cierre de Delegaciones.' : 'Categorías mutuamente excluyentes; las estimaciones parciales no son aprobables.') }}</span>
                                    </div>
                                    <div class="platform-comparison-metrics">
                                        <div class="platform-metric-item"><span>Calculado ({{ (int) ($delegationEconomicSummary['calculated_count'] ?? 0) }})</span><strong>{{ $formatEuro($delegationEconomicSummary['calculated_subtotal'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Operativo provisional adicional ({{ (int) ($delegationEconomicSummary['operational_provisional_count'] ?? 0) }})</span><strong>{{ $formatEuro($delegationEconomicSummary['operational_provisional_additional_subtotal'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Estimación parcial no aprobable ({{ (int) ($delegationEconomicSummary['partial_estimate_count'] ?? 0) }})</span><strong>{{ $formatEuro($delegationEconomicSummary['partial_estimate_subtotal'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Subtotal aritmético parcial · auditoría ({{ (int) ($delegationEconomicSummary['partial_arithmetic_audit_count'] ?? 0) }})</span><strong>{{ $formatEuro($delegationEconomicSummary['partial_arithmetic_subtotal'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Ajuste total de reseñas</span><strong>{{ $formatEuro($delegationEconomicSummary['review_adjustment_subtotal'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Importe visible · {{ $isExceptionalDelegationsView ? 'fotografía extraordinaria · no certificable' : ($hasDefinitiveStoreManagerSnapshot ? 'snapshot definitivo' : 'no certificable') }} ({{ (int) ($delegationEconomicSummary['visible_amount_count'] ?? 0) }})</span><strong>{{ $formatEuro($delegationEconomicSummary['visible_amount_sum'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Delegaciones definitivas</span><strong>{{ number_format((int) ($delegationEconomicSummary['definitive_count'] ?? 0), 0, ',', '.') }}</strong></div>
                                        <div class="platform-metric-item"><span>Delegaciones sin importe visible</span><strong>{{ number_format((int) ($delegationEconomicSummary['no_visible_amount_count'] ?? 0), 0, ',', '.') }}</strong></div>
                                        <div class="platform-metric-item"><span>Delegaciones pendientes de certificación</span><strong>{{ number_format((int) ($delegationEconomicSummary['pending_certification_count'] ?? 0), 0, ',', '.') }}</strong></div>
                                        <div class="platform-metric-item"><span>Total operativo completo</span><strong>{{ $formatEuro($delegationEconomicSummary['complete_operational_total'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Total calculado certificable</span><strong>{{ $formatEuro($delegationEconomicSummary['certifiable_calculated_total'] ?? null) }}</strong></div>
                                        <div class="platform-metric-item"><span>Total definitivo</span><strong>{{ $formatEuro($delegationEconomicSummary['definitive_total'] ?? null) }}</strong></div>
                                    </div>
                                </article>
                            @else
                            <article class="card platform-comparison-card">
                                <div class="platform-comparison-head">
                                    <strong>Volumen por delegacion</strong>
                                    <span>Se usan todas las entregas de la delegacion, aunque la compra proceda de otra.</span>
                                </div>
                                <div class="platform-comparison-metrics">
                                    <div class="platform-metric-item"><span>Entregas</span><strong>{{ number_format($totalDelegationDeliveries, 0, ',', '.') }}</strong></div>
                                    <div class="platform-metric-item"><span>Rentabilidad total</span><strong>{{ number_format($delegationRows->sum('rentability_total'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Bonus importe financiado</span><strong>{{ number_format($delegationRows->sum('financed_amount_bonus_amount'), 2, ',', '.') }} EUR</strong></div>
                                    <div class="platform-metric-item"><span>Bonus rentabilidad</span><strong>{{ number_format($delegationRows->sum('profitability_bonus_amount'), 2, ',', '.') }} EUR</strong></div>
                                </div>
                            </article>
                            @endif
                        </section>

                        <div class="small commission-delegation-note">
                            Entregas: oportunidades con contrato CV firmado y fecha de firma en el mes, no cerradas perdidas, de tipo Venta o Cambio; tambien se incluye cualquier oportunidad cuyo nombre contenga Facilitea. La delegacion se obtiene de Tienda de entrega-compra.
                        </div>

                        <div class="commission-delegation-table-wrap">
                            <div class="table-scrollbar-top" id="commissionDelegationTableScrollTop" aria-hidden="true">
                                <div class="table-scrollbar-spacer" id="commissionDelegationTableScrollTopSpacer"></div>
                            </div>

                            <div class="table-shell commission-delegation-table-shell" id="commissionDelegationTableShell">
                            @if ($isNewStoreManagerPlan)
                            <table data-sortable-table="commission-delegations" id="commissionDelegationTable">
                                <thead><tr>
                                    <th>Tienda</th><th>Jefe</th><th class="num">Meta entregas</th><th class="num">Entregas</th><th class="num">Ventas</th><th class="num">Meta compras</th><th class="num">Compras</th>
                                    <th class="num">Incentivo entregas</th><th class="num">Incentivo compras</th><th class="num">Reseñas</th><th class="team">Equipo económico</th><th class="num">Total</th><th class="num">Incidencias</th>
                                </tr></thead>
                                <tbody data-sort-body="commission-delegations">
                                @foreach ($delegationRows as $row)
                                    @php
                                        $storeManagerIssues = array_values(array_filter($row['store_manager_issues'] ?? [], static fn ($issue) => filled($issue)));
                                        $storeManagerIssueCount = count($storeManagerIssues);
                                        $storeManagerIssueDialogId = 'store-manager-issues-'.\Illuminate\Support\Str::slug(($row['delegation_name'] ?? 'store').'-'.$loop->index);
                                         $executiveTotalValue = null;
                                         $executiveTotalStatus = 'Pendiente';
                                         $executivePartialArithmetic = is_numeric($row['store_manager_partial_total'] ?? null)
                                             ? (float) $row['store_manager_partial_total']
                                             : null;
                                         if (is_numeric($row['store_manager_authorized_operational_total'] ?? null)) {
                                             $executiveTotalValue = (float) $row['store_manager_authorized_operational_total'];
                                             $executiveTotalStatus = 'Autorizada históricamente · pendiente de aprobación';
                                         } elseif (is_numeric($row['total_commission'] ?? null)) {
                                             $executiveTotalValue = (float) $row['total_commission'];
                                             $executiveTotalStatus = $hasDefinitiveStoreManagerSnapshot
                                                 ? 'Definitivo'
                                                 : (($commissionClosure['status'] ?? null) === \App\Models\CommercialCommissionClosure::STATUS_REOPENED
                                                     ? 'Cálculo reabierto'
                                                     : 'Calculada · pendiente de aprobación');
                                         } elseif (is_numeric($row['store_manager_operational_total'] ?? null)) {
                                             $executiveTotalValue = (float) $row['store_manager_operational_total'];
                                             $executiveTotalStatus = 'Operativo provisional';
                                         } elseif (is_numeric($row['store_manager_partial_estimate_total'] ?? null)) {
                                             $executiveTotalValue = max(0.0, (float) $row['store_manager_partial_estimate_total']);
                                             $executiveTotalStatus = 'Estimación parcial · no aprobable';
                                         } elseif ($executivePartialArithmetic !== null) {
                                             $executiveTotalValue = max(0.0, $executivePartialArithmetic);
                                             $executiveTotalStatus = 'Subtotal parcial · no aprobable';
                                         }
                                    @endphp
                                    <tr>
                                        <td>{{ $row['delegation_name'] }}</td>
                                        <td>{{ $row['store_manager_name'] ?? 'Pendiente' }}</td>
                                        <td class="num">{{ number_format($row['target_deliveries'], 0, ',', '.') }}</td>
                                        <td class="num">{{ number_format($row['deliveries_count'], 0, ',', '.') }}</td>
                                        <td class="num">{{ number_format($row['individual_deliveries_count'] ?? 0, 0, ',', '.') }}</td>
                                        <td class="num">{{ number_format($row['target_purchases'], 0, ',', '.') }}</td>
                                        <td class="num">{{ number_format($row['purchases_count'], 0, ',', '.') }}</td>
                                        <td class="num">
                                            {{ $formatEuro($row['store_deliveries_incentive'] ?? null) }}
                                        </td>
                                        <td class="num">
                                            {{ $formatEuro($row['store_purchases_incentive'] ?? null) }}
                                        </td>
                                         <td class="num">
                                             <div>{{ $formatEuro($row['store_reviews_adjustment'] ?? null) }}</div>
                                             @if (($row['reviews_exception_applied'] ?? false) === true)
                                                 <small>{{ $row['reviews_exception_label'] ?? 'No aplicable' }}</small>
                                             @elseif (($row['reviews_technical_status'] ?? null) === 'remote_error')
                                                 <small>Error técnico · reseñas pendientes</small>
                                             @elseif (($row['reviews_technical_status'] ?? null) === 'not_mapped')
                                                 <small>Reseñas pendientes · localización no mapeada</small>
                                             @elseif ($row['reviews_count'] === null)
                                                 <small>Reseñas pendientes</small>
                                             @else
                                                 <small>{{ (int) $row['reviews_count'] }} reseñas · {{ $row['reviews_average_rating'] === null ? 'sin media' : number_format($row['reviews_average_rating'], 2, ',', '.') }}</small>
                                             @endif
                                         </td>
                                          <td class="commission-team-cell">
                                              @if (! empty($row['team_components']))
                                                  <details class="commission-team-details">
                                                      <summary>Ver desglose</summary>
                                                          @php
                                                              $ownerSharedDeliveryCreditEnabled = collect($row['team_components'] ?? [])
                                                                  ->contains(fn (mixed $teamComponent): bool => is_array($teamComponent)
                                                                      && ($teamComponent['owner_shared_delivery_credit_enabled'] ?? false) === true);
                                                          @endphp
                                                       @foreach ($row['team_components'] as $memberId => $component)
                                                           @php
                                                               $componentAgeMonths = $component['employment_age_months'] ?? null;
                                                               $componentEmploymentStatus = $component['employment_status'] ?? null;
                                                               $componentIndividualDeliveries = $component['individual_deliveries']
                                                                   ?? $component['deliveries']
                                                                   ?? 0;
                                                           @endphp
                                                            <div class="commission-team-component">
                                                                <div class="commission-team-component-heading">
                                                                    <strong>{{ $component['member_name'] ?? 'Miembro sin nombre' }}</strong>
                                                                    <strong>Subtotal: {{ $formatEuro($component['subtotal'] ?? null) }}</strong>
                                                                </div>
                                                                @if (is_array($component['economic_exception'] ?? null))
                                                                    <div class="commission-team-component-line commission-team-component-secondary">
                                                                        <span>Atribución económica</span>
                                                                        <strong>Excepción autorizada · {{ $component['economic_exception']['delegation_name'] ?? 'periodo configurado' }}</strong>
                                                                    </div>
                                                                @endif
                                                                <div class="commission-team-component-line">
                                                                    <span>Ventas como propietario</span>
                                                                    <strong>{{ $component['own_non_shared_deliveries'] ?? ($component['primary_deliveries'] ?? $componentIndividualDeliveries) }}</strong>
                                                                </div>
                                                                <div class="commission-team-component-line">
                                                                    <span>Ventas compartidas propias</span>
                                                                    <strong>{{ $component['own_shared_deliveries'] ?? ($component['owner_shared_deliveries'] ?? 0) }}</strong>
                                                                </div>
                                                                <div class="commission-team-component-line">
                                                                    <span>Total ventas</span>
                                                                    <strong>{{ $component['owner_total_deliveries'] ?? (($component['individual_deliveries'] ?? 0) + ($component['owner_shared_deliveries'] ?? 0)) }}</strong>
                                                                </div>
                                                                @if (! $ownerSharedDeliveryCreditEnabled)
                                                                    <div class="commission-team-component-line commission-team-component-secondary">
                                                                        <span>Ventas computables (histórico)</span>
                                                                        <strong>{{ $component['computable_individual_deliveries'] ?? $componentIndividualDeliveries }}</strong>
                                                                    </div>
                                                                @endif
                                                                <div class="commission-team-component-line">
                                                                    <span>Incentivo ventas</span>
                                                                    <strong>{{ $formatEuro($component['delivery_incentive'] ?? null) }}</strong>
                                                                </div>
                                                                <div class="commission-team-component-line">
                                                                    <span>Financiación</span>
                                                                    <strong>{{ $formatEuro($component['financing'] ?? null) }}</strong>
                                                                </div>
                                                                <div class="commission-team-component-line">
                                                                    <span>Garantías</span>
                                                                    <strong>{{ $formatEuro($component['guarantee'] ?? null) }}</strong>
                                                                </div>
                                                                <div class="commission-team-component-line">
                                                                    <span>Penalización ordinaria</span>
                                                                    <strong>{{ $formatEuro($component['penalty'] ?? null) }}</strong>
                                                                </div>
                                                                @if (($canViewEmploymentDates ?? false) && filled($component['employment_date'] ?? null))
                                                                    <div class="commission-team-component-line">
                                                                        <span>Fecha laboral</span>
                                                                        <strong>{{ $component['employment_date'] }}</strong>
                                                                    </div>
                                                                    <div class="commission-team-component-line">
                                                                        <span>Antigüedad</span>
                                                                        <strong>{{ $componentAgeMonths === null ? 'No disponible' : $componentAgeMonths.' meses' }}</strong>
                                                                    </div>
                                                                @elseif (is_string($componentEmploymentStatus) && str_starts_with($componentEmploymentStatus, 'pending'))
                                                                    <div class="commission-team-component-line commission-team-component-secondary">
                                                                        <span>Antigüedad</span>
                                                                        <strong>Pendiente</strong>
                                                                    </div>
                                                                @endif
                                                           </div>
                                                      @endforeach
                                                  </details>
                                              @else
                                                  <span class="small">{{ $row['store_manager_economic_team_status_label'] ?? 'Sin miembros económicos' }}</span>
                                              @endif
                                          </td>
                                         <td class="num" data-sort-value="{{ $executiveTotalValue ?? -1 }}">
                                             @if ($executiveTotalValue !== null)
                                                 <strong>{{ number_format($executiveTotalValue, 2, ',', '.').' €' }}</strong>
                                                 <small class="commission-provisional-note">{{ $executiveTotalStatus }}</small>
                                                 @if (in_array($executiveTotalStatus, ['Estimación parcial · no aprobable', 'Subtotal parcial · no aprobable'], true) && $executivePartialArithmetic !== null)
                                                     <small>Subtotal aritmético: {{ number_format($executivePartialArithmetic, 2, ',', '.') }} €</small>
                                                 @endif
                                             @else
                                                 Pendiente
                                             @endif
                                         </td>
                                        <td class="num commission-issues-cell">
                                            @if ($storeManagerIssueCount > 0)
                                                <button type="button" class="commission-incident-trigger" data-commission-incident-trigger="{{ $storeManagerIssueDialogId }}" aria-haspopup="dialog" aria-controls="{{ $storeManagerIssueDialogId }}" title="Ver {{ $storeManagerIssueCount }} incidencia(s)">{{ $storeManagerIssueCount }}</button>
                                                <dialog id="{{ $storeManagerIssueDialogId }}" class="commission-incident-dialog" aria-labelledby="{{ $storeManagerIssueDialogId }}-title">
                                                    <div class="commission-incident-dialog-header">
                                                        <div>
                                                            <h2 id="{{ $storeManagerIssueDialogId }}-title">Incidencias · {{ $row['delegation_name'] }}</h2>
                                                            <p>{{ $storeManagerIssueCount }} incidencia(s) pendiente(s) de revisión.</p>
                                                        </div>
                                                        <form method="dialog"><button type="submit" class="filter-reset">Cerrar</button></form>
                                                    </div>
                                                    <ul>
                                                        @foreach ($storeManagerIssues as $issue)<li>{{ $issue }}</li>@endforeach
                                                    </ul>
                                                </dialog>
                                            @else
                                                0
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                            @else
                            <table data-sortable-table="commission-delegations" id="commissionDelegationTable">
                                <thead>
                                <tr>
                                    <th data-sortable="true">Delegacion</th>
                                    <th data-sortable="true">Jefe de tienda</th>
                                    <th class="num" data-sortable="true">Comision total</th>
                                    <th class="num" data-sortable="true">Meta entregas</th>
                                    <th class="num" data-sortable="true">Entregas</th>
                                    <th class="num" data-sortable="true">% objetivo</th>
                                    <th class="num" data-sortable="true">% comision</th>
                                    <th class="num" data-sortable="true">Rentabilidad total</th>
                                    <th class="num" data-sortable="true">Rent. op. media</th>
                                    <th class="num" data-sortable="true">Prima final</th>
                                    <th class="num" data-sortable="true">Reseñas</th>
                                    <th class="num" data-sortable="true">Media nota</th>
                                    <th class="num" data-sortable="true">Com. reseñas</th>
                                    <th class="num" data-sortable="true">% rentabilidad</th>
                                    <th class="num" data-sortable="true">Bonus rent.</th>
                                    <th class="num" data-sortable="true">% imp. financiado</th>
                                    <th class="num" data-sortable="true">Bonus imp. fin.</th>
                                </tr>
                                </thead>
                                <tbody data-sort-body="commission-delegations">
                                @foreach ($delegationRows as $row)
                                    @php
                                        $objectiveStatus = $row['objective_status'] ?? (($row['store_manager_target_status'] ?? null) === 'not_applicable'
                                            ? 'not_applicable'
                                            : (($row['objective_reached'] ?? false) ? 'reached' : 'not_reached'));
                                        $objectiveStatusLabel = $row['objective_status_label'] ?? match ($objectiveStatus) {
                                            'reached' => 'Objetivo alcanzado',
                                            'not_reached' => 'Objetivo no alcanzado',
                                            'not_applicable' => 'Objetivo no aplicable',
                                            default => 'Objetivo pendiente',
                                        };
                                        $objectivePillVariant = match ($objectiveStatus) {
                                            'reached' => 'group',
                                            'pending' => 'pending',
                                            default => '',
                                        };
                                    @endphp
                                    <tr>
                                        <td>
                                            {{ $row['delegation_name'] }}
                                            <span class="type-pill {{ $objectivePillVariant }}" title="Estado del objetivo">{{ $objectiveStatusLabel }}</span>
                                        </td>
                                        <td>
                                            {{ $row['store_manager_name'] ?? 'Sin datos suficientes' }}
                                            @if ((int) ($row['store_manager_distinct_count'] ?? 0) >= 2 && filled($row['store_manager_alert'] ?? null))
                                                <span class="type-pill pending" title="{{ $row['store_manager_alert'] }}">Revisar</span>
                                            @endif
                                        </td>
                                        <td @class([
                                            'num',
                                            'commission-goal-hit' => $objectiveStatus === 'reached',
                                            'commission-goal-miss' => $objectiveStatus === 'not_reached',
                                        ]) data-sort-value="{{ $row['total_commission'] }}">
                                            <strong>{{ number_format($row['total_commission'], 2, ',', '.') }}</strong>
                                        </td>
                                        <td class="num" data-sort-value="{{ $row['target_deliveries'] }}">{{ number_format($row['target_deliveries'], 0, ',', '.') }}</td>
                                        <td class="num" data-sort-value="{{ $row['deliveries_count'] }}">{{ number_format($row['deliveries_count'], 0, ',', '.') }}</td>
                                        <td @class([
                                            'num',
                                            'commission-goal-hit' => $objectiveStatus === 'reached',
                                            'commission-goal-miss' => $objectiveStatus === 'not_reached',
                                        ]) data-sort-value="{{ $row['objective_percentage'] ?? -1 }}">
                                            {{ $row['objective_percentage'] === null ? '-' : number_format($row['objective_percentage'], 2, ',', '.').'%' }}
                                        </td>
                                        <td @class([
                                            'num',
                                            'commission-goal-hit' => $objectiveStatus === 'reached',
                                            'commission-goal-miss' => $objectiveStatus === 'not_reached',
                                        ]) data-sort-value="{{ $row['objective_commission_percent'] }}">
                                            {{ number_format($row['objective_commission_percent'], 2, ',', '.') }}%
                                        </td>
                                        <td class="num" data-sort-value="{{ $row['rentability_total'] }}">{{ number_format($row['rentability_total'], 2, ',', '.') }}</td>
                                        <td class="num" data-sort-value="{{ $row['average_rentability'] }}">{{ number_format($row['average_rentability'], 2, ',', '.') }}</td>
                                        <td @class([
                                            'num',
                                            'commission-goal-hit' => $objectiveStatus === 'reached',
                                            'commission-goal-miss' => $objectiveStatus === 'not_reached',
                                        ]) data-sort-value="{{ $row['prima_final'] }}">
                                            <strong>{{ number_format($row['prima_final'], 2, ',', '.') }}</strong>
                                        </td>
                                        <td class="num" data-sort-value="{{ $row['reviews_count'] }}">{{ number_format($row['reviews_count'], 0, ',', '.') }}</td>
                                        <td class="num" data-sort-value="{{ $row['reviews_average_rating'] ?? -1 }}">
                                            {{ $row['reviews_average_rating'] === null ? '-' : number_format($row['reviews_average_rating'], 2, ',', '.') }}
                                        </td>
                                        <td class="num" data-sort-value="{{ $row['reviews_commission_amount'] }}">
                                            {{ $row['reviews_commission_amount'] > 0 ? '+' : '' }}{{ number_format($row['reviews_commission_amount'], 2, ',', '.') }}
                                        </td>
                                        <td class="num" data-sort-value="{{ $row['financing_profitability_percentage'] }}">{{ number_format($row['financing_profitability_percentage'], 2, ',', '.') }}%</td>
                                        <td class="num" data-sort-value="{{ $row['profitability_bonus_amount'] }}">
                                            {{ $row['profitability_bonus_percent'] > 0 ? '+' : '' }}{{ number_format($row['profitability_bonus_amount'], 2, ',', '.') }}
                                        </td>
                                        <td class="num" data-sort-value="{{ $row['financed_amount_percentage'] }}">{{ number_format($row['financed_amount_percentage'], 2, ',', '.') }}%</td>
                                        <td class="num" data-sort-value="{{ $row['financed_amount_bonus_amount'] }}">
                                            {{ $row['financed_amount_bonus_percent'] > 0 ? '+' : '' }}{{ number_format($row['financed_amount_bonus_amount'], 2, ',', '.') }}
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                            @endif
                            </div>
                        </div>
                    </div>

                    <div @class(['is-hidden' => $activeCommissionTab !== 'summary']) data-commission-tab-panel="summary">
                        @if ($activeCommissionTab === 'summary')
                        <section class="panel-title compact commission-commercial-detail-header">
                            <div>
                                <h2>Detalle por comercial</h2>
                                <div class="small">Selecciona un comercial para auditar entregas, compras, compartidas, stock y resenas debajo del resumen global.</div>
                            </div>
                        </section>
                        <div class="commission-detail-shell" data-agent-browser>
                            <aside class="card commission-commercial-picker">
                                <div class="filter-group">
                                    <label for="commissionCommercialSearch">Buscar comercial</label>
                                    <input
                                        type="search"
                                        id="commissionCommercialSearch"
                                        placeholder="Nombre o ID de Salesforce"
                                        autocomplete="off"
                                        data-agent-search-input
                                    >
                                </div>
                                <div class="commission-commercial-list">
                                    @foreach ($summaryRows as $row)
                                        <button
                                            type="button"
                                            class="commission-commercial-option{{ $row['commercial_id'] === $defaultCommercialId ? ' is-active' : '' }}"
                                            data-agent-option
                                            data-agent-id="{{ $row['commercial_id'] }}"
                                            data-agent-search="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($row['commercial_name'].' '.$row['commercial_id'])) }}"
                                        >
                                            <strong>{{ $row['commercial_name'] }}</strong>
                                            <span>{{ $row['commercial_id'] }}</span>
                                            <small>
                                                Entregas {{ number_format($row['deliveries_count'], 0, ',', '.') }}
                                                · Comision {{ number_format($row['final_commission'], 2, ',', '.') }} EUR
                                            </small>
                                        </button>
                                    @endforeach
                                </div>
                            </aside>

                            <section class="commission-detail-stage">
                                <div class="empty-state is-hidden" data-agent-empty>
                                    No hay comerciales que coincidan con la busqueda.
                                </div>

                                @foreach ($summaryRows as $row)
                                    @php
                                        $isMonthlyOperationCommission = array_key_exists('commission_mode', $row);
                                        $isAppraiserCommission = (bool) ($row['is_appraiser'] ?? false);
                                        $deliveriesDetails = $isMonthlyOperationCommission
                                            ? ($row['details']['operations'] ?? [])
                                            : ($row['details']['deliveries'] ?? []);
                                        $purchasesDetails = $row['details']['purchases'] ?? [];
                                        $sharedDetails = $row['details']['shared'] ?? [];
                                        $stockDetails = $row['details']['stock_150'] ?? [];
                                        $reviewsDetails = $row['details']['reviews'] ?? [];
                                        $financingCancellationDetails = $row['details']['financing_cancellations'] ?? [];
                                        $appraiserSalesDetails = $row['details']['appraiser_sales'] ?? [];
                                        $appraiserFinancingDetails = $row['details']['appraiser_financing'] ?? [];
                                        $appraiserSpeedDetails = $row['details']['appraiser_speed'] ?? [];
                                        $detailDiscountPenaltyImpact = $effectiveDiscountPenalty($row);
                                        $detailPenaltyImpactTotal = $penaltyImpactTotal($row);
                                    @endphp
                                    <article
                                        class="commission-commercial-panel{{ $row['commercial_id'] === $defaultCommercialId ? ' is-active' : ' is-hidden' }}"
                                        data-agent-panel
                                        data-agent-id="{{ $row['commercial_id'] }}"
                                    >
                                        <section class="card panel commission-commercial-hero">
                                            <div class="panel-title compact">
                                                <div>
                                                    <h2>{{ $row['commercial_name'] }}</h2>
                                                    <div class="small">ID {{ $row['commercial_id'] }} · Comision final {{ number_format($row['final_commission'], 2, ',', '.') }} EUR</div>
                                                </div>
                                            </div>
                                            <div class="campaign-context-grid commission-commercial-metrics">
                                                <article class="card campaign-context-card">
                                                    <span>Entregas</span>
                                                    <strong>{{ number_format($row['deliveries_count'], 0, ',', '.') }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Prima ajustada</span>
                                                    <strong>{{ number_format($row['prima_adjusted'], 2, ',', '.') }} EUR</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Pen. descuentos</span>
                                                    <strong class="commission-penalty-text">{{ is_numeric($row['discount_penalty_amount'] ?? null) ? number_format((float) $row['discount_penalty_amount'], 2, ',', '.').' EUR' : 'Pendiente' }}</strong>
                                                    <small>Impacto por tramo: {{ $detailDiscountPenaltyImpact === null ? 'Pendiente' : number_format($detailDiscountPenaltyImpact, 2, ',', '.').' EUR' }}</small>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Pen. garantías</span>
                                                    <strong class="commission-penalty-text">{{ is_numeric($row['guarantee_penalty'] ?? null) ? number_format((float) $row['guarantee_penalty'], 2, ',', '.').' EUR' : 'Pendiente' }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Pen. reseñas</span>
                                                    <strong class="commission-penalty-text">{{ is_numeric($row['reviews_penalty'] ?? null) ? number_format((float) $row['reviews_penalty'], 2, ',', '.').' EUR' : 'Pendiente' }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Pen. financiación</span>
                                                    <strong class="commission-penalty-text">{{ is_numeric($row['financing_penalty'] ?? null) ? number_format((float) $row['financing_penalty'], 2, ',', '.').' EUR' : 'Pendiente' }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Pen. cancelación fin.</span>
                                                    <strong class="commission-penalty-text">{{ is_numeric($row['financing_cancellation_penalty_amount'] ?? null) ? number_format((float) $row['financing_cancellation_penalty_amount'], 2, ',', '.').' EUR' : 'Pendiente' }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Pen. posteriores</span>
                                                    <strong class="commission-penalty-text">{{ is_numeric($row['total_penalties'] ?? null) ? number_format((float) $row['total_penalties'], 2, ',', '.').' EUR' : 'Pendiente' }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Impacto pen. total</span>
                                                    <strong class="commission-penalty-text">{{ $detailPenaltyImpactTotal === null ? 'Pendiente' : number_format($detailPenaltyImpactTotal, 2, ',', '.').' EUR' }}</strong>
                                                </article>
                                                <article class="card campaign-context-card">
                                                    <span>Prod. financiacion</span>
                                                    <strong>{{ number_format($row['financing_product_amount'], 2, ',', '.') }} EUR</strong>
                                                </article>
                                            </div>
                                            <nav class="tabs-main commission-detail-tabs" aria-label="Detalle del comercial">
                                                @if ($isAppraiserCommission)
                                                    <button type="button" class="main-tab active" data-commercial-detail-tab-trigger="purchases">Compras tasador</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="appraiser-sales">Ventas tasador</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="appraiser-financing">Financiacion 3%</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="appraiser-speed">Rapidez venta</button>
                                                @else
                                                    <button type="button" class="main-tab active" data-commercial-detail-tab-trigger="{{ $isMonthlyOperationCommission ? 'operations' : 'deliveries' }}">{{ $isMonthlyOperationCommission ? 'Operaciones' : 'Entregas' }}</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="purchases">{{ $isMonthlyOperationCommission ? 'Tasaciones y cambios' : 'Compras cobradas' }}</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="shared">Compartidas</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="stock">{{ $stockLabel }}</button>
                                                    <button type="button" class="main-tab" data-commercial-detail-tab-trigger="reviews">Resenas</button>
                                                @endif
                                                <button type="button" class="main-tab" data-commercial-detail-tab-trigger="financing-cancellations">Cancelaciones financiacion</button>
                                            </nav>
                                        </section>

                                        <section class="commission-detail-grid">
                                            @if ($isMonthlyOperationCommission && ! $isAppraiserCommission)
                                                <div class="table-shell" data-commercial-detail-tab-panel="operations">
                                                    <table data-sortable-table="operations-{{ $row['commercial_id'] }}">
                                                        <thead>
                                                        <tr><th colspan="7">Operaciones del mes</th></tr>
                                                        <tr><th data-sortable="true">ID</th><th data-sortable="true">Oportunidad</th><th data-sortable="true">Tipo</th><th data-sortable="true">Fecha</th><th data-sortable="true">Matricula</th><th data-sortable="true">Motivo</th><th class="num" data-sortable="true">Comision</th></tr>
                                                        </thead>
                                                        <tbody data-sort-body="operations-{{ $row['commercial_id'] }}">
                                                        @forelse ($deliveriesDetails as $detail)
                                                            <tr><td>{{ $detail['opportunity_id'] }}</td><td>{{ $detail['opportunity_name'] }}</td><td>{{ $detail['record_type_name'] }}</td><td>{{ $detail['cv_signed_date'] }}</td><td>{{ $detail['vehicle_plate'] ?: '-' }}</td><td>{{ $detail['reason'] }}</td><td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td></tr>
                                                        @empty
                                                            <tr><td colspan="7">Sin operaciones comisionables.</td></tr>
                                                        @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <div class="table-shell is-hidden" data-commercial-detail-tab-panel="purchases">
                                                    <table data-sortable-table="monthly-purchases-{{ $row['commercial_id'] }}">
                                                        <thead>
                                                        <tr><th colspan="7">Tasaciones y cambios del mes</th></tr>
                                                        <tr><th data-sortable="true">ID</th><th data-sortable="true">Oportunidad</th><th data-sortable="true">Tipo</th><th data-sortable="true">Fecha</th><th data-sortable="true">Matricula</th><th data-sortable="true">Motivo</th><th class="num" data-sortable="true">Comision</th></tr>
                                                        </thead>
                                                        <tbody data-sort-body="monthly-purchases-{{ $row['commercial_id'] }}">
                                                        @forelse ($purchasesDetails as $detail)
                                                            <tr><td>{{ $detail['opportunity_id'] }}</td><td>{{ $detail['opportunity_name'] }}</td><td>{{ $detail['record_type_name'] }}</td><td>{{ $detail['cv_signed_date'] }}</td><td>{{ $detail['vehicle_plate'] ?: '-' }}</td><td>{{ $detail['reason'] }}</td><td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td></tr>
                                                        @empty
                                                            <tr><td colspan="7">Sin tasaciones ni cambios comisionables.</td></tr>
                                                        @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @endif

                                            @if ($isAppraiserCommission)
                                                <div class="table-shell" data-commercial-detail-tab-panel="purchases">
                                                    <table data-sortable-table="appraiser-purchases-{{ $row['commercial_id'] }}">
                                                        <thead>
                                                        <tr><th colspan="8">Compras tasador</th></tr>
                                                        <tr><th data-sortable="true">ID</th><th data-sortable="true">Oportunidad</th><th data-sortable="true">Tipo</th><th data-sortable="true">Fecha compra</th><th data-sortable="true">Matricula</th><th data-sortable="true">Tramo</th><th class="num" data-sortable="true">EUR/op.</th><th class="num" data-sortable="true">Comision</th></tr>
                                                        </thead>
                                                        <tbody data-sort-body="appraiser-purchases-{{ $row['commercial_id'] }}">
                                                        @forelse ($purchasesDetails as $detail)
                                                            <tr><td>{{ $detail['opportunity_id'] }}</td><td>{{ $detail['opportunity_name'] }}</td><td>{{ $detail['record_type_name'] }}</td><td>{{ $detail['cv_signed_date'] }}</td><td>{{ $detail['vehicle_plate'] ?: '-' }}</td><td>{{ $detail['tier_label'] }}</td><td class="num">{{ number_format($detail['rate_per_operation'], 2, ',', '.') }}</td><td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td></tr>
                                                        @empty
                                                            <tr><td colspan="8">Sin compras tasador en el mes.</td></tr>
                                                        @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <div class="table-shell is-hidden" data-commercial-detail-tab-panel="appraiser-sales">
                                                    <table data-sortable-table="appraiser-sales-{{ $row['commercial_id'] }}">
                                                        <thead><tr><th colspan="6">Ventas tasador</th></tr><tr><th data-sortable="true">ID</th><th data-sortable="true">Oportunidad</th><th data-sortable="true">Fecha</th><th data-sortable="true">Matricula</th><th data-sortable="true">Motivo</th><th class="num" data-sortable="true">Comision</th></tr></thead>
                                                        <tbody data-sort-body="appraiser-sales-{{ $row['commercial_id'] }}">
                                                        @forelse ($appraiserSalesDetails as $detail)
                                                            <tr><td>{{ $detail['opportunity_id'] }}</td><td>{{ $detail['opportunity_name'] }}</td><td>{{ $detail['cv_signed_date'] }}</td><td>{{ $detail['vehicle_plate'] ?: '-' }}</td><td>{{ $detail['reason'] }}</td><td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td></tr>
                                                        @empty
                                                            <tr><td colspan="6">Sin ventas tasador en el mes.</td></tr>
                                                        @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <div class="table-shell is-hidden" data-commercial-detail-tab-panel="appraiser-financing">
                                                    <table data-sortable-table="appraiser-financing-{{ $row['commercial_id'] }}">
                                                        <thead><tr><th colspan="5">Financiacion tasador al 3%</th></tr><tr><th data-sortable="true">ID</th><th data-sortable="true">Oportunidad</th><th data-sortable="true">Fecha</th><th class="num" data-sortable="true">Beneficio</th><th class="num" data-sortable="true">Comision 3%</th></tr></thead>
                                                        <tbody data-sort-body="appraiser-financing-{{ $row['commercial_id'] }}">
                                                        @forelse ($appraiserFinancingDetails as $detail)
                                                            <tr><td>{{ $detail['opportunity_id'] }}</td><td>{{ $detail['opportunity_name'] }}</td><td>{{ $detail['cv_signed_date'] }}</td><td class="num">{{ number_format($detail['financing_benefit'], 2, ',', '.') }}</td><td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td></tr>
                                                        @empty
                                                            <tr><td colspan="5">Sin financiacion comisionable.</td></tr>
                                                        @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <div class="table-shell is-hidden" data-commercial-detail-tab-panel="appraiser-speed">
                                                    <table data-sortable-table="appraiser-speed-{{ $row['commercial_id'] }}">
                                                        <thead><tr><th colspan="9">Incentivo rapidez de salida</th></tr><tr><th data-sortable="true">Matricula</th><th data-sortable="true">Compra</th><th data-sortable="true">Fecha compra</th><th data-sortable="true">Salida</th><th data-sortable="true">Tipo salida</th><th data-sortable="true">Fecha salida</th><th class="num" data-sortable="true">Dias</th><th data-sortable="true">Tramo</th><th class="num" data-sortable="true">Incentivo</th></tr></thead>
                                                        <tbody data-sort-body="appraiser-speed-{{ $row['commercial_id'] }}">
                                                        @forelse ($appraiserSpeedDetails as $detail)
                                                            <tr><td>{{ $detail['vehicle_plate'] ?: '-' }}</td><td>{{ $detail['purchase_opportunity_name'] }}</td><td>{{ $detail['purchase_date'] }}</td><td>{{ $detail['sale_opportunity_name'] ?: '-' }}</td><td>{{ ($detail['exit_operation_type'] ?? null) ?: '-' }}</td><td>{{ $detail['sale_date'] ?: '-' }}</td><td class="num">{{ $detail['days_to_sale'] ?? '-' }}</td><td>{{ $detail['incentive_band'] }}</td><td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td></tr>
                                                        @empty
                                                            <tr><td colspan="9">Sin compras para auditar rapidez.</td></tr>
                                                        @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>
                                            @endif

                                            <div class="table-shell is-hidden" data-commercial-detail-tab-panel="financing-cancellations">
                                                <table data-sortable-table="financing-cancellations-{{ $row['commercial_id'] }}">
                                                    <thead>
                                                    <tr><th colspan="6">Cancelaciones anticipadas de financiacion</th></tr>
                                                    <tr><th>Comercial</th><th>Email</th><th>ID Salesforce</th><th>Hoja</th><th class="num">Fila</th><th class="num">Penalizacion</th></tr>
                                                    </thead>
                                                    <tbody data-sort-body="financing-cancellations-{{ $row['commercial_id'] }}">
                                                    @forelse ($financingCancellationDetails as $detail)
                                                        <tr>
                                                            <td>{{ $detail['commercial_name'] }}</td>
                                                            <td>{{ $detail['commercial_email'] }}</td>
                                                            <td>{{ $detail['commercial_id'] }}</td>
                                                            <td>{{ $detail['source_sheet'] ?: '-' }}</td>
                                                            <td class="num">{{ $detail['source_row'] ?: '-' }}</td>
                                                            <td class="num commission-penalty-text">{{ number_format($detail['amount'], 2, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="6">Sin cancelaciones anticipadas cargadas para este comercial.</td></tr>
                                                    @endforelse
                                                    </tbody>
                                                </table>
                                            </div>

                                            @if (! $isMonthlyOperationCommission)
                                            <div class="table-shell" data-commercial-detail-tab-panel="deliveries">
                                                <table data-sortable-table="deliveries-{{ $row['commercial_id'] }}">
                                                    <thead>
                                                    <tr><th colspan="6">Entregas · {{ number_format(count($deliveriesDetails), 0, ',', '.') }}</th></tr>
                                                    <tr>
                                                        <th data-sortable="true">ID</th>
                                                        <th data-sortable="true">Oportunidad</th>
                                                        <th data-sortable="true">Tipo</th>
                                                        <th data-sortable="true">Fecha</th>
                                                        <th data-sortable="true">Matricula</th>
                                                        <th class="num" data-sortable="true">Importe</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody data-sort-body="deliveries-{{ $row['commercial_id'] }}">
                                                    @forelse ($deliveriesDetails as $detail)
                                                        <tr>
                                                            <td>{{ $detail['opportunity_id'] }}</td>
                                                            <td>{{ $detail['opportunity_name'] }}</td>
                                                            <td>{{ $detail['record_type_name'] }}</td>
                                                            <td>{{ $detail['cv_signed_date'] }}</td>
                                                            <td>{{ $detail['vehicle_plate'] ?: '-' }}</td>
                                                            <td class="num">{{ number_format($detail['amount'], 2, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="6">Sin entregas.</td></tr>
                                                    @endforelse
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="table-shell is-hidden" data-commercial-detail-tab-panel="purchases">
                                                <table data-sortable-table="purchases-{{ $row['commercial_id'] }}">
                                                    <thead>
                                                    <tr><th colspan="7">Compras cobradas este mes · {{ number_format(count($purchasesDetails), 0, ',', '.') }}</th></tr>
                                                    <tr>
                                                        <th data-sortable="true">Matricula</th>
                                                        <th data-sortable="true">Compra</th>
                                                        <th data-sortable="true">Tipo compra</th>
                                                        <th data-sortable="true">Fecha compra</th>
                                                        <th data-sortable="true">Venta posterior</th>
                                                        <th class="num" data-sortable="true">Rentabilidad</th>
                                                        <th class="num" data-sortable="true">Comision</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody data-sort-body="purchases-{{ $row['commercial_id'] }}">
                                                    @forelse ($purchasesDetails as $detail)
                                                        <tr>
                                                            <td>{{ $detail['vehicle_plate'] }}</td>
                                                            <td>{{ $detail['purchase_opportunity_name'] }}</td>
                                                            <td>{{ $detail['purchase_record_type_name'] }}</td>
                                                            <td>{{ $detail['purchase_date'] }}</td>
                                                            <td>{{ $detail['sale_opportunity_name'] }}</td>
                                                            <td class="num">{{ number_format($detail['rentability_amount'], 2, ',', '.') }}</td>
                                                            <td class="num">{{ number_format($detail['commission_amount'], 2, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="7">Sin compras liquidadas en el mes.</td></tr>
                                                    @endforelse
                                                    </tbody>
                                                </table>
                                            </div>
                                            @endif

                                            <div class="table-shell is-hidden" data-commercial-detail-tab-panel="shared">
                                                <table data-sortable-table="shared-{{ $row['commercial_id'] }}">
                                                    <thead>
                                                    <tr><th colspan="5">Compartidas · {{ number_format(count($sharedDetails), 0, ',', '.') }}</th></tr>
                                                    <tr>
                                                        <th data-sortable="true">ID</th>
                                                        <th data-sortable="true">Oportunidad</th>
                                                        <th data-sortable="true">Propietario</th>
                                                        <th data-sortable="true">Fecha</th>
                                                        <th class="num" data-sortable="true">Importe</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody data-sort-body="shared-{{ $row['commercial_id'] }}">
                                                    @forelse ($sharedDetails as $detail)
                                                        <tr>
                                                            <td>{{ $detail['opportunity_id'] }}</td>
                                                            <td>{{ $detail['opportunity_name'] }}</td>
                                                            <td>{{ $detail['owner_name'] }}</td>
                                                            <td>{{ $detail['cv_signed_date'] }}</td>
                                                            <td class="num">{{ number_format($detail['amount'], 2, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="5">Sin compartidas.</td></tr>
                                                    @endforelse
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="table-shell is-hidden" data-commercial-detail-tab-panel="stock">
                                                <table data-sortable-table="stock-{{ $row['commercial_id'] }}">
                                                    <thead>
                                                    <tr><th colspan="6">{{ $stockLabel }} · {{ number_format(count($stockDetails), 0, ',', '.') }}</th></tr>
                                                    <tr>
                                                        <th data-sortable="true">ID</th>
                                                        <th data-sortable="true">Oportunidad</th>
                                                        <th data-sortable="true">Matricula</th>
                                                        <th data-sortable="true">Fecha entrada</th>
                                                        <th class="num" data-sortable="true">Dias</th>
                                                        <th class="num" data-sortable="true">Importe</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody data-sort-body="stock-{{ $row['commercial_id'] }}">
                                                    @forelse ($stockDetails as $detail)
                                                        <tr>
                                                            <td>{{ $detail['opportunity_id'] }}</td>
                                                            <td>{{ $detail['opportunity_name'] }}</td>
                                                            <td>{{ $detail['vehicle_plate'] }}</td>
                                                            <td>{{ $detail['vehicle_entry_date'] }}</td>
                                                            <td class="num">{{ number_format($detail['vehicle_days_in_stock'], 0, ',', '.') }}</td>
                                                            <td class="num">{{ number_format($detail['amount'], 2, ',', '.') }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="6">Sin vehiculos +150.</td></tr>
                                                    @endforelse
                                                    </tbody>
                                                </table>
                                            </div>

                                            <div class="table-shell commission-reviews-table is-hidden" data-commercial-detail-tab-panel="reviews">
                                                <table data-sortable-table="reviews-{{ $row['commercial_id'] }}">
                                                    <thead>
                                                    <tr><th colspan="5">Resenas del mes · {{ number_format(count($reviewsDetails), 0, ',', '.') }}</th></tr>
                                                    <tr>
                                                        <th data-sortable="true">ID resena</th>
                                                        <th data-sortable="true">Fecha</th>
                                                        <th data-sortable="true">Oportunidad</th>
                                                        <th data-sortable="true">Propietario oportunidad</th>
                                                        <th data-sortable="true">Propietario resena</th>
                                                    </tr>
                                                    </thead>
                                                    <tbody data-sort-body="reviews-{{ $row['commercial_id'] }}">
                                                    @forelse ($reviewsDetails as $detail)
                                                        <tr>
                                                            <td>{{ $detail['review_id'] }}</td>
                                                            <td>{{ $detail['created_date'] }}</td>
                                                            <td>{{ $detail['opportunity_name'] ?: $detail['opportunity_id'] }}</td>
                                                            <td>{{ $detail['opportunity_owner_name'] }}</td>
                                                            <td>{{ $detail['review_owner_name'] }}</td>
                                                        </tr>
                                                    @empty
                                                        <tr><td colspan="5">Sin resenas en el mes.</td></tr>
                                                    @endforelse
                                                    </tbody>
                                                </table>
                                            </div>
                                        </section>
                                    </article>
                                @endforeach
                            </section>
                        </div>
                        @endif
                    </div>

                    @if ($canViewCallContactDetails ?? false)
                    <div @class(['is-hidden' => $activeCommissionTab !== 'call-center']) data-commission-tab-panel="call-center">
                        <section class="card panel">
                            <div class="panel-title compact">
                                <div>
                                    <h2>Comisiones Call Center</h2>
                                    <div class="small">Compras, ventas, cambios, negociaciones German y Facilitea auditables desde la misma pantalla mensual.</div>
                                </div>
                            </div>

                            @foreach ($callCenterDashboard['issues'] ?? [] as $issue)
                                <div class="notice">{{ $issue }}</div>
                            @endforeach

                            @foreach ($callCenterDashboard['warnings'] ?? [] as $warning)
                                <div class="notice commission-warning">{{ $warning }}</div>
                            @endforeach

                            @include('reports.commercial-commissions.partials.call-center-tab')
                        </section>
                    </div>

                    <div @class(['is-hidden' => $activeCommissionTab !== 'contact-center']) data-commission-tab-panel="contact-center">
                        <section class="card panel">
                            <div class="panel-title compact">
                                <div>
                                    <h2>Comisiones Contact Center</h2>
                                    <div class="small">Citas, oportunidades, reservas y ventas imputadas por captador de cita en el mes cerrado.</div>
                                </div>
                            </div>

                            @foreach ($contactCenterDashboard['issues'] ?? [] as $issue)
                                <div class="notice">{{ $issue }}</div>
                            @endforeach

                            @foreach ($contactCenterDashboard['warnings'] ?? [] as $warning)
                                <div class="notice commission-warning">{{ $warning }}</div>
                            @endforeach

                            @include('reports.commercial-commissions.partials.contact-center-tab')
                        </section>
                    </div>
                    @endif

                    <div @class(['is-hidden' => $activeCommissionTab !== 'area-manager']) data-commission-tab-panel="area-manager">
                        <section class="card panel">
                            <div class="panel-title compact">
                                <div>
                                    <h2>Comisiones Area Manager</h2>
                                    <div class="small">KPIs por delegacion, llave de zona y detalle auditable por manager.</div>
                                </div>
                            </div>

                            @foreach ($areaManagerDashboard['issues'] ?? [] as $issue)
                                <div class="notice">{{ $issue }}</div>
                            @endforeach

                            @foreach ($areaManagerDashboard['warnings'] ?? [] as $warning)
                                <div class="notice commission-warning">{{ $warning }}</div>
                            @endforeach

                            @include('reports.commercial-commissions.partials.area-manager-tab')
                        </section>
                    </div>

                    <div @class(['is-hidden' => $activeCommissionTab !== 'financials']) data-commission-tab-panel="financials">
                        <section class="card panel">
                            <div class="panel-title compact">
                                <div>
                                    <h2>Comisiones Financieros</h2>
                                    <div class="small">Responsables resueltos por `zona_financiera__c` y detalle auditable por delegacion.</div>
                                </div>
                            </div>

                            @foreach ($financialDashboard['issues'] ?? [] as $issue)
                                <div class="notice">{{ $issue }}</div>
                            @endforeach

                            @foreach ($financialDashboard['warnings'] ?? [] as $warning)
                                <div class="notice commission-warning">{{ $warning }}</div>
                            @endforeach

                            @include('reports.commercial-commissions.partials.financial-tab')
                        </section>
                    </div>
            </section>
        </section>
    </main>
</div>
</x-reports.app-shell>
