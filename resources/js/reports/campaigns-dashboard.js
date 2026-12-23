import { advertisingEligibility, advertisingDetailRows, commercialResultDetailRows, detailMoneyPresentation, currentStatusPresentation, costDisplay, costDenominators, costPresentation, contiguousChartSegments } from './campaign-presentation.js';

const numberFormatter = new Intl.NumberFormat('es-ES', { useGrouping: true });
const moneyFormatter = new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR', useGrouping: true });
const percentFormatter = new Intl.NumberFormat('es-ES', { useGrouping: true, minimumFractionDigits: 2, maximumFractionDigits: 2 });
const multiplierFormatter = new Intl.NumberFormat('es-ES', { useGrouping: true, minimumFractionDigits: 2, maximumFractionDigits: 2 });
const legacyCampaignPreferenceKeys = [
    'hrmotor_campaign_columns_v7',
    'hrmotor_campaign_columns_v6',
    'hrmotor_campaign_columns_v5',
    'campaigns.visibleRankings.v7',
    'campaigns.selectedContext.v1',
    'campaigns.dailyChart.visibleSeries',
    'campaigns.dailyChart.chartType',
    'campaigns.monthlyChart.months',
    'campaigns.monthlyChart.metrics.v2',
    'campaigns.monthlyChart.compare',
    'campaigns.campaignNames.selected',
    'campaigns.metricCharts.visible.v1',
    'campaigns.detailFilter.v1',
];
const campaignPointIcon = '/brand/campaign-point.svg';
const campaignPeriodMinDate = '2026-01-01';
const campaignPeriodMaxDate = '2099-12-31';
const platformVisuals = {
    google_ads: { label: 'Google Ads', logo: '/brand/google-ads-logo.png', className: 'google' },
    meta: { label: 'Meta Ads', logo: '/brand/meta-logo.webp', className: 'meta' },
    chatgpt: { label: 'ChatGPT', logo: '/brand/chatgpt-logo.png', className: 'chatgpt' },
};
const platformColumns = new Set(['campaign', 'business_scope', 'current_status', 'spend', 'impressions', 'clicks', 'ctr', 'cpc', 'account_id', 'campaign_id', 'campaign_start_date', 'last_spend_date']);
const interestColumns = new Set(['leads_salesforce', 'cost_per_lead']);
const officialOnlyColumns = new Set(['source_acquired', 'medium_acquired', 'acquired_id', 'content_acquired']);
const mandatoryColumnKeys = ['cost_per_lead', 'cost_per_opportunity'];

let campaignRows = [];
let currentStatusExpiryTimer = null;
let tableSort = {
    all: { key: 'spend', direction: 'desc' },
    venta: { key: 'sales', direction: 'desc' },
    tasacion: { key: 'purchases', direction: 'desc' },
    exposicion: { key: 'opportunities', direction: 'desc' },
    branding: { key: 'leads_salesforce', direction: 'desc' },
    otros: { key: 'spend', direction: 'desc' },
};
let searchTimer = null;
let dailyVisibleSeries = [];
let dailyChartType = 'lines';
let currentCharts = {};
let currentRankings = {};
let currentContext = 'all';
let currentBusinessScope = 'consolidated';
let campaignNameSelections = [];
let monthlySelectedMonths = [];
let monthlyVisibleMetrics = [];
let monthlyCompareMode = 'none';
let currentDiagnostics = {};
let currentDiagnosticsKey = '';
let diagnosticsLoadingPromise = null;
let metricChartsVisible = true;
let summaryLoadingController = null;
let diagnosticsLoadingController = null;
let latestReloadRequestId = 0;
let defaultPeriodRecoveryApplied = false;
let periodPresetExplicitlySelected = false;
let campaignSourceExplicitlySelected = false;
let lastRenderedFilterOptionsKey = '';
let lastRenderedCampaignNamesKey = '';
let platformOnlyMode = false;
let opportunityMetricsAvailable = false;
let interestMetricsAvailable = false;
let operationalMetricsMode = false;
const ventaSubcontexts = ['ventas', 'exposicion', 'branding', 'otros'];
const ventaContexts = ['venta', ...ventaSubcontexts];

const dailySeriesDefinitions = [
    { key: 'spend', label: 'Inversión', formatter: formatMoney, className: 'spend' },
    { key: 'leads_salesforce', label: 'Intereses SF', formatter: formatNumber, className: 'leads' },
];

const conversionSeriesDefinitions = [
    { key: 'reservations', label: 'Reservas', formatter: formatNumber, className: 'reservations' },
    { key: 'sales', label: 'Ventas', formatter: formatNumber, className: 'sales' },
];

const monthlySeriesDefinitions = [
    { key: 'spend', label: 'Inversión', formatter: formatMoney, className: 'spend' },
    { key: 'impressions', label: 'Impresiones', formatter: formatNumber, className: 'impressions' },
    { key: 'clicks', label: 'Clicks', formatter: formatNumber, className: 'clicks' },
    { key: 'leads_salesforce', label: 'Intereses', formatter: formatNumber, className: 'leads' },
    { key: 'opportunities', label: 'Oportunidades', formatter: formatNumber, className: 'opportunities' },
    { key: 'reservations', label: 'Reservas', formatter: formatNumber, className: 'reservations' },
    { key: 'sales', label: 'Ventas', formatter: formatNumber, className: 'sales' },
    { key: 'purchases', label: 'Compras', formatter: formatNumber, className: 'purchases' },
    { key: 'cost_per_result', label: 'Coste por resultado', formatter: formatMoney, className: 'results' },
];

const monthlyTasacionSeriesDefinitions = [
    { key: 'spend', label: 'Inversión', formatter: formatMoney, className: 'spend' },
    { key: 'leads_salesforce', label: 'Intereses', formatter: formatNumber, className: 'leads' },
    { key: 'opportunities', label: 'Oportunidades', formatter: formatNumber, className: 'opportunities' },
    { key: 'purchases', label: 'Compras', formatter: formatNumber, className: 'purchases' },
];

const rankingDefinitions = [
    { key: 'top_spend', title: 'Campañas con más inversión', metric: 'spend', formatter: formatMoney, visible: true },
    { key: 'top_impressions', title: 'Campañas con más impresiones', metric: 'impressions', formatter: formatNumber, visible: true },
    { key: 'top_leads_salesforce', title: 'Más intereses', metric: 'leads_salesforce', formatter: formatNumber, visible: true },
    { key: 'top_opportunities', title: 'Más oportunidades', metric: 'opportunities', formatter: formatNumber, visible: true },
    { key: 'top_reservations', title: 'Más reservas', metric: 'reservations', formatter: formatNumber, visible: true },
    { key: 'top_sales', title: 'Más ventas', metric: 'sales', formatter: formatNumber, visible: true },
    { key: 'top_purchases', title: 'Más compras', metric: 'purchases', formatter: formatNumber, visible: true },
    { key: 'top_sale_amount', title: 'Mayor importe vendido', metric: 'sale_amount', formatter: formatMoney, visible: false },
    { key: 'best_roas', title: 'Mejor ROAS', metric: 'roas', formatter: formatMultiplier, visible: false },
    { key: 'best_ctr', title: 'Mejor CTR', metric: 'ctr', formatter: formatPercentRatio, visible: true },
    { key: 'worst_ctr', title: 'Peor CTR', metric: 'ctr', formatter: formatPercentRatio, visible: false },
    { key: 'best_cpc', title: 'Mejor CPC', metric: 'cpc', formatter: formatMoney, visible: true },
    { key: 'worst_cpc', title: 'Peor CPC', metric: 'cpc', formatter: formatMoney, visible: false },
    { key: 'best_lead_to_opportunity', title: 'Mayor porcentaje de oportunidades', metric: 'lead_to_opportunity', formatter: formatPercentRatio, visible: false },
    { key: 'worst_lead_to_opportunity', title: 'Menor porcentaje de oportunidades', metric: 'lead_to_opportunity', formatter: formatPercentRatio, visible: false },
    { key: 'best_cost_per_sale', title: 'Mejor coste por venta', metric: 'cost_per_sale', formatter: formatMoney, visible: false },
    { key: 'best_cost_per_purchase', title: 'Mejor coste por compra', metric: 'cost_per_purchase', formatter: formatMoney, visible: false },
    { key: 'best_cost_per_lead', title: 'Mejor coste por interés', metric: 'cost_per_lead', formatter: formatMoney, visible: false },
    { key: 'best_cost_per_opportunity', title: 'Mejor coste por oportunidad', metric: 'cost_per_opportunity', formatter: formatMoney, visible: false },
    { key: 'best_cost_per_result', title: 'Mejor coste por resultado', metric: 'cost_per_result', formatter: formatMoney, visible: false },
    { key: 'best_lead_to_purchase', title: 'Mejor conversión interés → compra', metric: 'lead_to_purchase', formatter: formatPercentRatio, visible: false },
    { key: 'worst_cost_per_sale', title: 'Peor coste por venta', metric: 'cost_per_sale', formatter: formatMoney, visible: false },
    { key: 'high_spend_low_conversion', title: 'Mucho gasto y poca conversión', metric: 'spend', formatter: formatMoney, visible: false },
    { key: 'many_leads_few_sales', title: 'Muchos intereses y pocas ventas', metric: 'leads_salesforce', formatter: formatNumber, visible: false },
    { key: 'many_leads_few_purchases', title: 'Muchos intereses y pocas compras', metric: 'leads_salesforce', formatter: formatNumber, visible: false },
    { key: 'review_campaigns', title: 'Campañas a revisar', metric: 'value', formatter: formatNumber, visible: false },
    { key: 'review_tracking', title: 'Revisar tracking', metric: 'spend', formatter: formatMoney, visible: false },
    { key: 'boost', title: 'Potenciar', metric: 'spend', formatter: formatMoney, visible: false },
    { key: 'review', title: 'Revisar', metric: 'spend', formatter: formatMoney, visible: false },
    { key: 'stop', title: 'Parar', metric: 'spend', formatter: formatMoney, visible: false },
];

const hiddenRankingKeys = new Set([
    'top_sale_amount',
    'best_roas',
    'worst_ctr',
    'worst_cpc',
    'best_lead_to_opportunity',
    'worst_lead_to_opportunity',
    'best_cost_per_sale',
    'best_cost_per_purchase',
    'best_cost_per_result',
    'best_lead_to_purchase',
    'worst_cost_per_sale',
    'many_leads_few_sales',
    'many_leads_few_purchases',
    'review_campaigns',
    'boost',
    'review',
    'stop',
]);

const columnDefinitions = [
    { key: 'campaign', label: 'Campaña', visible: true, formatter: (_value, row) => campaignLabel(row) },
    { key: 'business_scope', label: 'Negocio', visible: true, formatter: (_value, row) => row.business_scope_label || formatBusinessScope(row.business_scope) },
    { key: 'spend', label: 'Inversión', visible: true, numeric: true, formatter: formatMoney },
    { key: 'impressions', label: 'Impresiones', visible: true, numeric: true, formatter: formatNumber },
    { key: 'clicks', label: 'Clicks', visible: true, numeric: true, formatter: formatNumber },
    { key: 'ctr', label: 'CTR', visible: true, numeric: true, formatter: formatPercentRatio },
    { key: 'cpc', label: 'CPC', visible: true, numeric: true, formatter: formatMoney },
    { key: 'leads_salesforce', label: 'Intereses Salesforce', visible: true, numeric: true, formatter: formatNumber },
    { key: 'opportunities', label: 'Oportunidades', visible: true, numeric: true, formatter: formatNumber },
    { key: 'reservations', label: 'Reservas', visible: true, numeric: true, formatter: formatNumber },
    { key: 'sales', label: 'Ventas', visible: true, numeric: true, formatter: formatNumber },
    { key: 'sale_amount', label: 'Importe vendido', visible: true, numeric: true, formatter: formatMoney },
    { key: 'purchases', label: 'Compras', visible: true, numeric: true, formatter: formatNumber },
    { key: 'cost_per_lead', label: 'Coste por interés', visible: true, numeric: true, formatter: formatMoney },
    { key: 'cost_per_opportunity', label: 'Coste por oportunidad', visible: true, numeric: true, formatter: formatMoney },
    { key: 'cost_per_reservation', label: 'Coste por reserva', visible: true, numeric: true, formatter: formatMoney },
    { key: 'cost_per_sale', label: 'Coste por venta', visible: true, numeric: true, formatter: formatMoney },
    { key: 'cost_per_purchase', label: 'Coste por compra', visible: true, numeric: true, formatter: formatMoney },
    { key: 'roas', label: 'ROAS', visible: true, numeric: true, formatter: formatMultiplier },
    { key: 'estimated_roi', label: 'ROI estimado', visible: true, numeric: true, formatter: formatPercentRatio },
    { key: 'account_id', label: 'Cuenta', visible: false },
    { key: 'campaign_id', label: 'Campaign ID', visible: false },
    { key: 'source_acquired', label: 'Fuente adquirida', visible: false },
    { key: 'medium_acquired', label: 'Medio adquirido', visible: false },
    { key: 'acquired_id', label: 'ID adquirido', visible: false },
    { key: 'content_acquired', label: 'Contenido adquirido', visible: false },
    { key: 'classification', label: 'Clasificación', visible: false },
    { key: 'campaign_start_date', label: 'Fecha inicio de campaña', visible: false, formatter: formatDate },
    { key: 'last_spend_date', label: 'Última fecha con inversión', visible: false, formatter: formatDate },
    { key: 'appraisals_generated', label: 'Tasaciones generadas', visible: false, numeric: true, formatter: formatNumber },
    { key: 'cost_per_appraisal', label: 'Coste por tasación', visible: false, numeric: true, formatter: formatMoney },
    { key: 'lead_to_opportunity', label: 'Interés → oportunidad', visible: false, numeric: true, formatter: formatPercentRatio },
    { key: 'opportunity_to_reservation', label: 'Oportunidad → reserva', visible: false, numeric: true, formatter: formatPercentRatio },
    { key: 'reservation_to_sale', label: 'Reserva → venta', visible: false, numeric: true, formatter: formatPercentRatio },
    { key: 'lead_to_sale', label: 'Interés → venta', visible: false, numeric: true, formatter: formatPercentRatio },
    { key: 'lead_to_purchase', label: 'Interés → compra', visible: false, numeric: true, formatter: formatPercentRatio },
    { key: 'opportunity_to_purchase', label: 'Oportunidad → compra', visible: false, numeric: true, formatter: formatPercentRatio },
];

clearCampaignPreferenceStorage();
currentContext = 'all';
dailyVisibleSeries = loadDailyVisibleSeries();
dailyChartType = loadDailyChartType();
monthlyVisibleMetrics = loadMonthlyVisibleMetrics();
monthlyCompareMode = loadMonthlyCompareMode();

let visibleColumns = defaultVisibleColumnKeys();
let visibleRankings = defaultRankingKeys(currentContext);

document.addEventListener('DOMContentLoaded', async () => {
    clearCampaignPreferenceStorage();
    document.addEventListener('visibilitychange', scheduleCurrentStatusExpiry);
    populatePeriodPreset();
    applyCampaignDateBounds();
    setDefaultDates();
    applyInitialCampaignPeriod();
    bindPlatformSelector();
    populatePlatformSelect([]);
    bindFilters();
    bindResetFilters();
    bindSorting();
    bindDiagnosticsModal();
    bindColumns();
    bindRankingSettings();
    bindMonthlyChartControls();
    bindMetricChartsToggle();
    syncCampaignTypeSelect();
    applyColumnVisibility();
    await reloadAllData();
});

function bindDiagnosticsModal() {
    const drawer = document.getElementById('campaignDiagnosticsModal');
    const openButton = document.getElementById('diagnosticsOpen');
    const closeButton = document.getElementById('campaignDiagnosticsClose');
    const backdrop = document.getElementById('campaignDiagnosticsCloseBackdrop');

    if (!drawer || !openButton) {
        return;
    }

    const open = async () => {
        drawer.classList.add('is-open');
        drawer.setAttribute('aria-hidden', 'false');
        try {
            await loadDiagnostics();
        } catch (_) {
            // El modal permanece abierto para mostrar el mensaje de error renderizado.
        }
    };
    const close = () => {
        drawer.classList.remove('is-open');
        drawer.setAttribute('aria-hidden', 'true');
    };

    openButton.addEventListener('click', open);
    closeButton?.addEventListener('click', close);
    backdrop?.addEventListener('click', close);
}

function bindResetFilters() {
    document.getElementById('resetFilters')?.addEventListener('click', async () => {
        const periodPreset = document.getElementById('periodPreset');
        const campaignDataSource = document.getElementById('campaignDataSource');
        const businessScope = document.getElementById('businessScope');
        const selectedBusinessScope = 'consolidated';

        [
            'campaignType',
            'leadType',
            'platform',
            'campaignSearch',
            'campaignStatus',
        ].forEach((id) => {
            const element = document.getElementById(id);

            if (element) {
                element.value = '';
            }
        });

        const saleSubcategory = document.getElementById('saleSubcategory');
        if (saleSubcategory) {
            saleSubcategory.value = 'venta';
        }
        currentContext = 'all';
        dailyVisibleSeries = loadDailyVisibleSeries();
        dailyChartType = loadDailyChartType();
        monthlySelectedMonths = [];
        monthlyVisibleMetrics = defaultMonthlyMetricKeys(currentContext);
        monthlyCompareMode = 'none';
        metricChartsVisible = true;
        campaignNameSelections = [];
        visibleColumns = defaultVisibleColumnKeys();
        visibleRankings = defaultRankingKeys(currentContext);
        defaultPeriodRecoveryApplied = false;
        periodPresetExplicitlySelected = true;
        campaignSourceExplicitlySelected = false;
        clearCampaignPreferenceStorage();
        if (businessScope) {
            businessScope.value = selectedBusinessScope;
            currentBusinessScope = selectedBusinessScope;
        }

        if (periodPreset) {
            periodPreset.value = 'current_month';
            applyPeriodPreset('current_month');
        }
        if (campaignDataSource) {
            campaignDataSource.value = defaultCampaignSourceForCurrentSelection();
            if (campaignDataSource.value === 'operational') {
                document.getElementById('campaignStatus').value = '';
            }
        }
        syncCampaignTypeSelect();
        syncCampaignOperationalSelector();
        renderRankingsPopover();
        renderCampaignNameChecklist(campaignRows);
        renderColumnsPopover();
        applyColumnVisibility();
        consumeCampaignFilterQuery();
        await reloadAllData();
    });
}

function bindFilters() {
    [
        'startDate',
        'endDate',
        'platform',
        'campaignStatus',
        'leadType',
    ].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', reloadAllData);
    });
    document.getElementById('businessScope')?.addEventListener('change', async (event) => {
        currentBusinessScope = event.target.value || 'consolidated';
        ['platform', 'campaignType', 'leadType', 'campaignStatus', 'campaignSearch'].forEach((id) => {
            const element = document.getElementById(id);
            if (element) element.value = id === 'campaignType' ? 'all' : '';
        });
        const saleSubcategory = document.getElementById('saleSubcategory');
        if (saleSubcategory) saleSubcategory.value = 'venta';
        const campaignDataSource = document.getElementById('campaignDataSource');
        if (campaignDataSource) campaignDataSource.value = 'official';
        currentContext = 'all';
        campaignSourceExplicitlySelected = false;
        monthlyVisibleMetrics = defaultMonthlyMetricKeys(currentContext);
        visibleColumns = defaultVisibleColumnKeys();
        visibleRankings = defaultRankingKeys(currentContext);
        syncCampaignTypeSelect();
        syncSaleSubcategorySelect();
        syncCampaignOperationalSelector();
        renderRankingsPopover();
        applyColumnVisibility();
        await reloadAllData();
    });

    document.getElementById('periodPreset')?.addEventListener('change', async (event) => {
        periodPresetExplicitlySelected = true;
        applyPeriodPreset(event.target.value);
        syncCampaignOperationalSelector();
        await reloadAllData();
    });
    ['startDate', 'endDate'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', () => {
            const preset = document.getElementById('periodPreset');
            if (preset) {
                preset.value = 'custom';
            }
            syncCampaignOperationalSelector();
        });
    });

    document.getElementById('campaignDataSource')?.addEventListener('change', async () => {
        campaignSourceExplicitlySelected = true;
        syncCampaignOperationalSelector();
        await reloadAllData();
    });

    document.getElementById('campaignSearch')?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(reloadAllData, 350);
    });

    document.getElementById('campaignType')?.addEventListener('change', async (event) => {
        currentContext = event.target.value === 'venta'
            ? currentVentaSubcontext()
            : (event.target.value || 'all');
        visibleRankings = defaultRankingKeys(currentContext);
        monthlyVisibleMetrics = defaultMonthlyMetricKeys(currentContext);
        renderRankingsPopover();
        syncSaleSubcategorySelect();
        await reloadAllData();
    });

    document.getElementById('saleSubcategory')?.addEventListener('change', async (event) => {
        if (document.getElementById('campaignType')?.value !== 'venta') {
            return;
        }

        currentContext = normalizeCampaignContext(event.target.value || 'venta');
        visibleRankings = defaultRankingKeys(currentContext);
        monthlyVisibleMetrics = defaultMonthlyMetricKeys(currentContext);
        renderRankingsPopover();
        syncSaleSubcategorySelect();
        await reloadAllData();
    });
}

function bindSorting() {
    const root = document.getElementById('campaignTables');

    root?.addEventListener('click', (event) => {
        const header = event.target.closest('th[data-sortable="true"]');
        if (!header) {
            return;
        }

        const tableType = header.closest('table')?.dataset.tableType;
        const key = header.dataset.key;

        if (!tableType || !key) {
            return;
        }

        const current = tableSort[tableType] || { key: 'spend', direction: 'desc' };
        tableSort = {
            ...tableSort,
            [tableType]: {
                key,
                direction: current.key === key && current.direction === 'desc' ? 'asc' : 'desc',
            },
        };

        renderCampaignTables(campaignRows);
    });
}

function bindDrawer() {
    const drawer = document.getElementById('advancedFiltersDrawer');
    const open = () => {
        drawer?.classList.add('is-open');
        drawer?.setAttribute('aria-hidden', 'false');
    };
    const close = () => {
        drawer?.classList.remove('is-open');
        drawer?.setAttribute('aria-hidden', 'true');
    };

    document.getElementById('advancedFiltersOpen')?.addEventListener('click', open);
    document.getElementById('advancedFiltersClose')?.addEventListener('click', close);
    document.getElementById('advancedFiltersCloseBackdrop')?.addEventListener('click', close);
}

function bindCampaignNameActions() {
    document.getElementById('campaignNamesSelectAll')?.addEventListener('click', () => {
        campaignNameSelections = [...new Set(campaignRows.map((row) => row.campaign_name).filter(Boolean))];
        renderCampaignNameChecklist(campaignRows);
    });

    document.getElementById('campaignNamesClear')?.addEventListener('click', () => {
        campaignNameSelections = [];
        renderCampaignNameChecklist(campaignRows);
    });

    document.getElementById('advancedFiltersApply')?.addEventListener('click', async () => {
        const drawer = document.getElementById('advancedFiltersDrawer');
        drawer?.classList.remove('is-open');
        drawer?.setAttribute('aria-hidden', 'true');
        await reloadAllData();
    });
}

function bindColumns() {
    renderColumnsPopover();
    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }

        const toggle = target.closest('#columnsToggle');
        const popover = document.getElementById('columnsPopover');

        if (toggle && popover) {
            popover.classList.toggle('is-hidden');
            return;
        }

        if (popover && !target.closest('.columns-menu')) {
            popover.classList.add('is-hidden');
        }
    });

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement)) {
            return;
        }

        if (!target.matches('[data-column-toggle]')) {
            return;
        }

        const column = target.dataset.columnToggle;
        if (!column) {
            return;
        }

        if (!columnAllowedInCurrentView(column)) {
            target.checked = false;
            renderColumnsPopover();
            return;
        }

        const currentPopover = document.getElementById('columnsPopover');
        const popoverWasOpen = currentPopover && !currentPopover.classList.contains('is-hidden');
        const scrollPositions = captureCampaignTableScrollPositions();

        if (target.checked) {
            if (!visibleColumns.includes(column)) {
                visibleColumns = [...visibleColumns, column];
            }
        } else if (visibleColumns.length > 1) {
            visibleColumns = visibleColumns.filter((item) => item !== column);
        } else {
            target.checked = true;
            return;
        }

        persistVisibleColumns();
        renderCampaignTables(campaignRows);
        restoreCampaignTableScrollPositions(scrollPositions);

        const refreshedPopover = document.getElementById('columnsPopover');
        if (popoverWasOpen && refreshedPopover) {
            refreshedPopover.classList.remove('is-hidden');
        }
    });
}

function bindRankingSettings() {
    renderRankingsPopover();
    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }

        const toggle = target.closest('#rankingsToggle');
        const popover = document.getElementById('rankingsPopover');

        if (toggle && popover) {
            popover.classList.toggle('is-hidden');
            return;
        }

        if (popover && !target.closest('.ranking-settings')) {
            popover.classList.add('is-hidden');
        }
    });

    document.addEventListener('change', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement) || !target.matches('[data-ranking-toggle]')) {
            return;
        }

        const ranking = target.dataset.rankingToggle;
        if (!ranking) {
            return;
        }

        if (!rankingExposedInInterface(ranking)) {
            target.checked = false;
            renderRankingsPopover();
            return;
        }

        if (target.checked) {
            if (!visibleRankings.includes(ranking)) {
                visibleRankings = [...visibleRankings, ranking];
            }
        } else {
            visibleRankings = visibleRankings.filter((item) => item !== ranking);
        }

        renderRankings(currentRankings || {});
    });
}

function bindDailyChartControls() {
    document.querySelectorAll('[data-series]').forEach((button) => {
        button.addEventListener('click', () => {
            const series = button.dataset.series;

            if (!series) {
                return;
            }

            if (dailyVisibleSeries.includes(series)) {
                if (dailyVisibleSeries.length === 1) {
                    return;
                }

                dailyVisibleSeries = dailyVisibleSeries.filter((item) => item !== series);
            } else {
                dailyVisibleSeries = [...dailyVisibleSeries, series];
            }

            renderCharts(currentCharts);
        });
    });

    document.querySelectorAll('[data-chart-type]').forEach((button) => {
        button.addEventListener('click', () => {
            const type = button.dataset.chartType === 'lines' ? 'lines' : 'bars';
            dailyChartType = type;
            renderCharts(currentCharts);
        });
    });
}

function bindMonthlyChartControls() {
    const root = document.getElementById('campaignCharts');

    root?.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) {
            return;
        }

        const monthButton = target.closest('[data-month-key]');
        const rangeButton = target.closest('[data-month-range]');
        const metricButton = target.closest('[data-month-metric]');
        const compareButton = target.closest('[data-compare-mode]');

        if (monthButton) {
            const monthKey = monthButton.dataset.monthKey;
            if (!monthKey) {
                return;
            }

            if (monthlySelectedMonths.includes(monthKey)) {
                if (monthlySelectedMonths.length === 1) {
                    return;
                }
                monthlySelectedMonths = monthlySelectedMonths.filter((item) => item !== monthKey);
            } else {
                monthlySelectedMonths = [...monthlySelectedMonths, monthKey];
            }

            renderCharts(currentCharts);
            return;
        }

        if (rangeButton) {
            const value = rangeButton.dataset.monthRange;
            if (!value) {
                return;
            }

            applyMonthlyRange(value, currentCharts.monthly_evolution || []);
            renderCharts(currentCharts);
            return;
        }

        if (metricButton) {
            const metric = metricButton.dataset.monthMetric;
            if (!metric) {
                return;
            }

            if (monthlyVisibleMetrics.includes(metric)) {
                if (monthlyVisibleMetrics.length === 1) {
                    return;
                }
                monthlyVisibleMetrics = monthlyVisibleMetrics.filter((item) => item !== metric);
            } else {
                monthlyVisibleMetrics = [...monthlyVisibleMetrics, metric];
            }

            renderCharts(currentCharts);
            return;
        }

        if (compareButton) {
            const mode = compareButton.dataset.compareMode || 'none';
            monthlyCompareMode = mode === 'prev_year' ? 'prev_year' : 'none';
            renderCharts(currentCharts);
        }
    });
}

async function reloadAllData() {
    latestReloadRequestId += 1;
    const requestId = latestReloadRequestId;
    summaryLoadingController?.abort();
    summaryLoadingController = new AbortController();

    if (document.getElementById('periodPreset')?.value === 'current_month' && !currentMonthPeriod().hasCompleteDay) {
        setLoadingState(false);
        renderNoCompleteCurrentMonth();
        return;
    }

    setLoadingState(true);

    try {
        const query = currentFilters();
        const params = new URLSearchParams(query);
        params.set('include_diagnostics', '0');
        const summary = await fetchJson(
            `/informes/campanas/data/summary?${params.toString()}`,
            'Error al cargar datos de campañas.',
            { signal: summaryLoadingController.signal },
        );

        if (requestId !== latestReloadRequestId) {
            return;
        }

        const campaignItems = Array.isArray(summary?.campaigns) ? summary.campaigns : [];
        if (!defaultPeriodRecoveryApplied && shouldRecoverDefaultPeriod(summary?.availability?.period_advice)) {
            defaultPeriodRecoveryApplied = true;
            document.getElementById('periodPreset').value = 'current_month';
            applyPeriodPreset('current_month');
            await reloadAllData();
            return;
        }
        setUpdatedBadge(summary?.datos_actualizados, false, summary);
        renderSummary(summary || {});
        if (summary?.operational_fallback && document.getElementById('campaignDataSource')?.value === 'operational'
            && !campaignSourceExplicitlySelected) {
            document.getElementById('campaignDataSource').value = 'official';
            await reloadAllData();
            return;
        }
        renderFilterOptions(summary.filters || {}, campaignItems);
        campaignRows = campaignItems;
        renderCampaignTables(campaignRows);
        currentRankings = (summary && summary.rankings) || {};
        renderRankings((summary && summary.rankings) || {});
        currentDiagnostics = {};
        currentDiagnosticsKey = '';
        renderDiagnostics({});
    } catch (error) {
        if (isAbortError(error) || requestId !== latestReloadRequestId) {
            return;
        }
        renderLoadFailure(error);
    } finally {
        if (requestId === latestReloadRequestId) {
            setLoadingState(false);
        }
    }
}

async function loadDiagnostics() {
    const root = document.getElementById('campaignDiagnostics');
    const query = currentFilters();

    if (root) {
        root.innerHTML = '<div class="empty-state">Cargando diagnóstico...</div>';
    }

    if (diagnosticsLoadingPromise && currentDiagnosticsKey === query) {
        return diagnosticsLoadingPromise;
    }

    const params = new URLSearchParams(query);
    params.set('include_diagnostics', '1');
    params.set('include_filters', '0');

    currentDiagnosticsKey = query;
    diagnosticsLoadingController?.abort();
    diagnosticsLoadingController = new AbortController();
    diagnosticsLoadingPromise = fetchJson(
        `/informes/campanas/data/summary?${params.toString()}`,
        'Error al cargar diagnóstico de campañas.',
        { signal: diagnosticsLoadingController.signal, cache: 'no-store' },
    )
        .then((summary) => {
            currentDiagnostics = (summary && summary.diagnostics) || {};
            renderDiagnostics(currentDiagnostics);

            return currentDiagnostics;
        })
        .catch((error) => {
            if (isAbortError(error)) {
                return currentDiagnostics;
            }

            currentDiagnostics = {};
            currentDiagnosticsKey = '';

            if (root) {
                root.innerHTML = `<div class="empty-state">${escapeHtml(error?.message || 'Error cargando diagnóstico')}</div>`;
            }

            throw error;
        })
        .finally(() => {
            diagnosticsLoadingPromise = null;
            diagnosticsLoadingController = null;
        });

    return diagnosticsLoadingPromise;
}

function renderSummary(data) {
    applyCampaignAvailability(data?.availability || {}, data?.period_mode);
    applyAvailabilityControls();
    renderPeriodGuidance(data?.availability?.period_advice || null);
    renderWarnings(data.warnings || [], data.availability || {});
    currentContext = data.selected_context || currentContext;
    currentBusinessScope = data.business_scope || document.getElementById('businessScope')?.value || 'consolidated';
    if (document.getElementById('businessScope')) {
        document.getElementById('businessScope').value = currentBusinessScope;
    }
    syncCampaignTypeSelect();

    if (!data.ok) {
        showStatusMessage(data?.availability?.period_advice?.type === 'partial_closed_month'
            ? 'El periodo está bloqueado por integridad económica. Consulta una alternativa verificable.'
            : 'No hay campañas con estos filtros.', 'empty');
        renderKpisState('No hay campañas con estos filtros.');
        renderCharts({});
        renderPlatformComparison([], 'No hay campañas con estos filtros.');
        renderReviewCampaigns([], 'No hay campañas con estos filtros.');
        renderDiagnostics({});
        renderRankings({}, 'No hay campañas con estos filtros.');
        renderCampaignTables([], 'No hay campañas con estos filtros.');
        return;
    }

    hideStatusMessage();
    renderKpis(data.kpis || {}, currentContext);
    renderCharts(data.charts || {});
    renderPlatformComparison(data.platform_comparison || []);
    renderReviewCampaigns(data.review_campaigns || []);
    renderDiagnostics(data.diagnostics || {});
}

function shouldRecoverDefaultPeriod(advice) {
    const query = new URLSearchParams(window.location?.search || '');
    return document.getElementById('periodPreset')?.value === 'last_30_days'
        && advice?.type === 'partial_closed_month'
        && !periodPresetExplicitlySelected
        && !query.has('period') && !query.has('start_date') && !query.has('end_date');
}

function renderPeriodGuidance(advice) {
    const root = document.getElementById('periodGuidance');
    if (!root) return;

    root.classList.add('is-hidden');
    root.innerHTML = '';
    const closedMonths = normalizePeriodAdviceMonths(advice);
    if (advice?.type !== 'partial_closed_month' || closedMonths.length === 0) return;

    const monthOptions = [...document.querySelectorAll('#periodPreset option')]
        .filter((option) => closedMonths.some((month) => option.value === `month_${month.replace('-', '_')}`));
    const currentMonth = currentMonthPeriod();
    const actions = [];
    if (currentMonth) actions.push(`<button type="button" class="main-tab" data-period-guidance="current">Ver mes actual</button>`);
    if (monthOptions.some((option) => option.dataset.start && option.dataset.end)) {
        actions.push(`<button type="button" class="main-tab" data-period-guidance="closed">Ver mes cerrado completo</button>`);
    }
    root.innerHTML = `<strong>Periodo bloqueado por integridad económica.</strong> El rango cruza parcialmente un mes cerrado y no puede prorratearse. ${actions.join(' ')}`;
    root.classList.remove('is-hidden');
    root.querySelectorAll('[data-period-guidance]').forEach((button) => button.addEventListener('click', () => {
        if (button.dataset.periodGuidance === 'current') {
            document.getElementById('periodPreset').value = 'current_month';
            applyPeriodPreset('current_month');
        } else {
            const monthOption = monthOptions.find((option) => option.dataset.start && option.dataset.end);
            if (!monthOption) return;
            document.getElementById('periodPreset').value = monthOption.value;
            applyPeriodPreset(monthOption.value);
        }
        reloadAllData();
    }));
}

function normalizePeriodAdviceMonths(advice) {
    if (!Array.isArray(advice?.closed_months)) return [];

    return [...new Set(advice.closed_months
        .filter((month) => typeof month === 'string')
        .map((month) => month.match(/^(2026)-(0[1-9]|1[0-2])(?:-01)?$/)?.[0])
        .filter(Boolean)
        .map((month) => month.slice(0, 7)))];
}

function currentMonthPeriod(referenceDate = reportTodayDate()) {
    const today = new Date(referenceDate);
    const start = new Date(today.getFullYear(), today.getMonth(), 1);
    const end = lastCompleteDay(today);

    if (end < start) {
        return { start: clampCampaignDate(start), end: clampCampaignDate(start), hasCompleteDay: false };
    }

    return { start: clampCampaignDate(start), end: clampCampaignDate(end), hasCompleteDay: true };
}

function applyCampaignAvailability(availability = {}, periodMode = null) {
    const mode = typeof availability?.mode === 'string' ? availability.mode : null;
    // The certified payload predates availability.mode, but explicitly identifies
    // its complete Interest pivot with period_mode. Do not treat an absent mode on
    // any other response as permission to render commercial metrics.
    const officialComplete = mode === 'official_complete' || periodMode === 'interest_pivot';
    const operational = mode === 'operational_provisional';
    operationalMetricsMode = operational;
    const usable = (state) => ['available', 'partial'].includes(state?.status);
    interestMetricsAvailable = operational
        ? usable(availability.interest_dependent) && usable(availability.attribution)
        : officialComplete;
    opportunityMetricsAvailable = operational
        ? interestMetricsAvailable && usable(availability.opportunity_dependent)
        : officialComplete;
    platformOnlyMode = !interestMetricsAvailable;
}

function applyAvailabilityControls() {
    ['leadType'].forEach((id) => {
        const control = document.getElementById(id);
        if (control) control.disabled = !interestMetricsAvailable;
    });
}

function isDirectorUser() {
    return window.reportUserIsDirector === true;
}

function isGenericOperationalProvisionalWarning(warning) {
    const normalized = String(warning || '')
        .trim()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase();

    return /^(?:atribucion operativa provisional de \d{4}-\d{2}; no constituye certificacion historica(?: ni sustituye el informe publicado)?|(?:campanas )?\d{4}-\d{2}: datos operativos provisionales; no constituyen una? certificacion historica|datos operativos provisionales de \d{4}-\d{2}; no constituyen una? certificacion historica)\.?$/.test(normalized);
}

function renderWarnings(warnings, availability = {}) {
    const root = document.getElementById('warnings');
    if (!root) return;

    root.innerHTML = '';

    const candidateWarnings = Array.isArray(warnings) ? warnings : [];
    const filteredWarnings = candidateWarnings.filter((warning) => !isGenericOperationalProvisionalWarning(warning));

    const platformWarnings = Object.entries(availability?.platforms || {})
        .filter(([, state]) => ['blocked', 'partial'].includes(state?.status) && state?.reason)
        .map(([platform, state]) => `${platform === 'google_ads' ? 'Google Ads' : 'Meta Ads'}: ${state.reason}`);
    const visibleWarnings = platformWarnings.length
        ? platformWarnings
        : filteredWarnings.filter((warning) => !String(warning).startsWith('Modo de recuperación:'));

    visibleWarnings.forEach((warning) => {
        root.insertAdjacentHTML('beforeend', `<div class="notice campaign-availability-notice">${escapeHtml(warning)}</div>`);
    });
}

function renderKpis(kpis, context = 'all') {
    const root = document.getElementById('summaryKpis');

    if (!root) {
        return;
    }

    root.innerHTML = '';
    const cards = platformOnlyMode ? platformOnlyKpiCards(kpis) : kpiCardsForContext(context, kpis);
    cards.forEach((card) => {
        const provisionalInterest = interestMetricsAvailable && card.metric === 'leads_salesforce'
            && new URLSearchParams(currentFilters()).get('source') === 'operational';
        root.insertAdjacentHTML('beforeend', `
            <div class="card kpi campaign-kpi">
                <div class="kpi-copy">
                    <div class="campaign-kpi-heading">
                        <div class="kpi-label">${escapeHtml(card.label)}</div>
                        ${campaignKpiAuditLinkHtml(card.metric, card.label)}
                    </div>
                    <div class="kpi-value">${escapeHtml(card.value)}</div>
                    <div class="kpi-hint">${escapeHtml((card.hint || '') + (provisionalInterest ? ' · Operativo provisional, no certificado' : ''))}</div>
                </div>
            </div>
        `);
    });
}

function renderKpisState(message) {
    const root = document.getElementById('summaryKpis');

    if (!root) {
        return;
    }

    root.innerHTML = `<div class="empty-state">${escapeHtml(message)}</div>`;
}

function dailyEvolutionHtml(rows) {
    const chartClass = dailyChartType === 'lines' ? 'campaign-evolution-lines' : 'campaign-evolution-bars';
    const content = rows.length ? (
        dailyChartType === 'lines'
            ? dailyLineChartHtml(rows)
            : dailyBarsChartHtml(rows)
    ) : '<div class="empty-state">Sin datos</div>';

    return `
        <article class="card panel campaign-chart-card campaign-chart-wide">
            <div class="panel-title compact">
                <div>
                    <h2>Evolución diaria</h2>
                    <div class="small">Inversión diaria e intereses creados</div>
                </div>
            </div>
            <div class="daily-chart-toolbar">
                <div class="daily-series-toggles">
                    ${dailySeriesDefinitions.map((series) => `
                        <button type="button" class="daily-chip ${dailyVisibleSeries.includes(series.key) ? 'is-active' : ''}" data-series="${escapeHtml(series.key)}">
                            ${dailyVisibleSeries.includes(series.key) ? '✓ ' : ''}${escapeHtml(series.label)}
                        </button>
                    `).join('')}
                </div>
                <div class="daily-type-toggle">
                    <button type="button" class="${dailyChartType === 'bars' ? 'is-active' : ''}" data-chart-type="bars">Barras</button>
                    <button type="button" class="${dailyChartType === 'lines' ? 'is-active' : ''}" data-chart-type="lines">Lineas</button>
                </div>
            </div>
            <div class="campaign-evolution ${chartClass}" style="--chart-days:${Math.max(rows.length, 1)}">${content}</div>
        </article>
    `;
}

function dailyBarsChartHtml(rows) {
    return groupedBarsChartHtml(rows, activeDailySeries(), dailyTooltip);
}

function groupedBarsChartHtml(rows, seriesDefinitions, tooltipFactory) {
    const labelEvery = axisLabelEvery(rows.length);

    return rows.map((row, index) => {
        const tooltip = tooltipFactory(row);
        const edgeClass = index === 0 ? ' is-first' : (index === rows.length - 1 ? ' is-last' : '');

        return `
            <div class="evolution-day${edgeClass}" title="${escapeHtml(tooltip)}" data-tooltip="${escapeHtml(tooltip)}">
                <div class="evolution-bars-group">
                    ${seriesDefinitions
                        .map((series) => `
                            <span class="evolution-bar ${escapeHtml(series.className)}" style="height:${barHeight(row[series.key], dailyMax(rows, series.key))}%"></span>
                        `).join('')}
                </div>
                <small>${showDateLabel(index, rows.length, labelEvery) ? escapeHtml(formatShortDate(row.date)) : ''}</small>
            </div>
        `;
    }).join('');
}

function dailyLineChartHtml(rows) {
    return genericLineChartHtml(rows, activeDailySeries(), dailyTooltip);
}

function reservationsSalesHtml(rows) {
    const content = rows.length
        ? groupedBarsChartHtml(rows, conversionSeriesDefinitions, conversionTooltip)
        : '<div class="empty-state">Sin datos</div>';
    const title = currentContext === 'tasacion' ? 'Evolución de tasaciones y compras' : 'Evolución de reservas y ventas';
    const subtitle = currentContext === 'tasacion'
        ? 'Tasaciones/citas y compras de intereses del periodo'
        : 'Reservas y ventas de intereses del periodo';

    return `
        <article class="card panel campaign-chart-card campaign-chart-wide">
            <div class="panel-title compact">
                <div>
                    <h2>${escapeHtml(title)}</h2>
                    <div class="small">${escapeHtml(subtitle)}</div>
                </div>
            </div>
            <div class="campaign-evolution campaign-evolution-bars campaign-evolution-results" style="--chart-days:${Math.max(rows.length, 1)}">${content}</div>
        </article>
    `;
}

function genericLineChartHtml(rows, seriesDefinitions, tooltipFactory, showPoints = false, options = {}) {
    const width = 100;
    const chartHeight = 96;
    const showYAxis = options.showYAxis === true;
    const sharedScale = options.sharedScale === true;
    const labelEvery = axisLabelEvery(rows.length);
    const sharedMax = sharedScale ? maxAcrossSeries(rows, seriesDefinitions) : null;
    const axisMax = showYAxis ? (sharedMax ?? maxAcrossSeries(rows, seriesDefinitions)) : null;
    const axisFormatter = options.yAxisFormatter || formatAxisValue;
    const gridLines = showYAxis ? lineGridHtml(chartHeight) : '';
    const axisFrame = showYAxis ? lineAxisFrameHtml(chartHeight) : '';
    const yAxis = showYAxis ? lineYAxisHtml(chartHeight, axisMax, axisFormatter) : '';
    const seriesSvg = seriesDefinitions
        .map((series) => {
            const max = sharedScale ? sharedMax : dailyMax(rows, series.key);
            const coordinates = rows.map((row, index) => ({
                x: lineX(index, rows.length),
                y: lineY(row[series.key], max, chartHeight),
            }));
            const points = coordinates.map((point) => `${point.x.toFixed(2)},${point.y.toFixed(2)}`).join(' ');

            return `<polyline class="line-series ${escapeHtml(series.className)}" points="${points}" />`;
        }).join('');
    const hoverPoints = rows.map((row, index) => {
        const x = lineX(index, rows.length);
        const tooltip = tooltipFactory(row);

        return `<span class="line-hover-point" style="left:${x.toFixed(2)}%" title="${escapeHtml(tooltip)}" data-tooltip="${escapeHtml(tooltip)}"></span>`;
    }).join('');
    const labels = rows.map((row, index) => `
        ${showDateLabel(index, rows.length, labelEvery)
            ? `<span class="line-axis-label ${index === 0 ? 'is-first' : (index === rows.length - 1 ? 'is-last' : '')}" style="left:${lineX(index, rows.length).toFixed(2)}%">${escapeHtml(formatShortDate(row.date))}</span>`
            : ''}
    `).join('');

    return `
        <div class="campaign-line-chart ${showYAxis ? 'has-y-axis' : ''}">
            ${yAxis}
            <svg viewBox="-0.75 0 ${width + 1.5} ${chartHeight}" preserveAspectRatio="none" aria-hidden="true">
                ${axisFrame}
                ${gridLines}
                ${seriesSvg}
            </svg>
            <div class="line-point-layer">${pointLayerHtml(rows, seriesDefinitions, tooltipFactory, showPoints, chartHeight, sharedMax)}</div>
            <div class="line-hover-layer">${hoverPoints}</div>
            <div class="line-label-layer">${labels}</div>
        </div>
    `;
}

function pointLayerHtml(rows, seriesDefinitions, tooltipFactory, showPoints, chartHeight, sharedMax = null) {
    if (!showPoints) {
        return '';
    }

    return seriesDefinitions
        .filter((series) => !series.isCompare)
        .flatMap((series) => {
            const max = sharedMax ?? dailyMax(rows, series.key);
            return rows.map((row, index) => {
                const x = lineX(index, rows.length);
                const y = lineY(row[series.key], max, chartHeight);
                const yPercent = (y / chartHeight) * 100;
                const tooltip = tooltipFactory(row);

                return `<span class="line-point-dot ${escapeHtml(series.className)}" style="left:${x.toFixed(2)}%;top:${yPercent.toFixed(2)}%" title="${escapeHtml(tooltip)}" data-tooltip="${escapeHtml(tooltip)}" aria-hidden="true"></span>`;
            });
        })
        .join('');
}

function platformBarsHtml(rows) {
    const maxSpend = Math.max(...rows.map((row) => Number(row.spend || 0)), 0);
    const maxLeads = Math.max(...rows.map((row) => Number(row.leads_salesforce || 0)), 0);
    const maxSales = Math.max(...rows.map((row) => Number(row.sales || 0)), 0);
    const content = rows.length
        ? rows.map((row) => `
            <div class="platform-chart-group" title="${escapeHtml(platformTooltip(row))}" data-tooltip="${escapeHtml(platformTooltip(row))}">
                <strong>${escapeHtml(formatPlatform(row.platform))}</strong>
                ${metricBarHtml('Inversión', row.spend, maxSpend, formatMoney)}
                ${metricBarHtml('Intereses SF', row.leads_salesforce, maxLeads, formatNumber)}
                ${metricBarHtml('Ventas', row.sales, maxSales, formatNumber)}
            </div>
        `).join('')
        : '<div class="empty-state">Sin datos</div>';

    return `
        <article class="card panel campaign-chart-card">
            <div class="panel-title compact">
                <div>
                    <h2>Por plataforma</h2>
                    <div class="small">Inversión, intereses y ventas</div>
                </div>
            </div>
            <div class="campaign-bar-list">${content}</div>
        </article>
    `;
}

function normalizeCampaignContext(value) {
    const key = String(value || '').toLowerCase();
    return ['all', 'venta', 'ventas', 'tasacion', 'exposicion', 'branding', 'otros'].includes(key) ? key : 'all';
}

function presentationCampaignContext(value = currentContext) {
    const normalized = normalizeCampaignContext(value);

    return normalized === 'ventas' ? 'venta' : normalized;
}

function isVentaContext(value = currentContext) {
    return ventaContexts.includes(normalizeCampaignContext(value));
}

function isVentaGroupedContext(value = currentContext) {
    return isVentaContext(value);
}

function currentVentaSubcontext() {
    const selected = normalizeCampaignContext(document.getElementById('saleSubcategory')?.value || currentContext);
    return isVentaContext(selected) ? selected : 'venta';
}

function clearCampaignPreferenceStorage() {
    if (typeof localStorage === 'undefined' || typeof localStorage.removeItem !== 'function') {
        return;
    }

    legacyCampaignPreferenceKeys.forEach((key) => {
        try {
            localStorage.removeItem(key);
        } catch {
            // Storage may be unavailable or restricted.
        }
    });
}

function syncCampaignTypeSelect() {
    const select = document.getElementById('campaignType');
    if (!select) {
        return;
    }

    select.value = isVentaContext(currentContext) ? 'venta' : normalizeCampaignContext(currentContext);
    syncSaleSubcategorySelect();
}

function syncSaleSubcategorySelect() {
    const group = document.getElementById('saleSubcategoryGroup');
    const select = document.getElementById('saleSubcategory');
    const shouldShow = document.getElementById('campaignType')?.value === 'venta' || isVentaContext(currentContext);

    if (group) {
        group.style.display = shouldShow ? '' : 'none';
    }

    if (select) {
        select.value = isVentaContext(currentContext) ? normalizeCampaignContext(currentContext) : 'venta';
    }
}

function loadVisibleRankings(context = currentContext) {
    return defaultRankingKeys(context);
}

function rankingExposedInInterface(key) {
    return rankingDefinitions.some((ranking) => ranking.key === key)
        && !hiddenRankingKeys.has(key);
}

function exposedRankingDefinitions() {
    return rankingDefinitions.filter((ranking) => rankingExposedInInterface(ranking.key));
}

function defaultRankingKeys(context = currentContext) {
    return exposedRankingDefinitions().filter((ranking) => ranking.visible)
        .map((ranking) => ranking.key)
        .filter((key) => rankingAllowedInContext(key, context));
}

function rankingAllowedInContext(key, context = currentContext) {
    const normalized = presentationCampaignContext(context);

    if (currentBusinessScope !== 'hr_motor'
        && !['top_spend', 'top_impressions', 'top_leads_salesforce', 'best_ctr', 'best_cpc', 'best_cost_per_lead'].includes(key)) {
        return false;
    }

    const hidden = {
        venta: ['top_purchases', 'best_cost_per_purchase', 'best_lead_to_purchase', 'top_impressions', 'best_cost_per_result'],
        tasacion: ['top_sales', 'best_cost_per_sale', 'best_roas', 'worst_cost_per_sale', 'top_impressions', 'best_cost_per_result'],
        exposicion: ['top_sales', 'top_purchases', 'best_cost_per_sale', 'best_cost_per_purchase', 'best_roas', 'worst_cost_per_sale'],
        branding: ['top_sales', 'top_purchases', 'best_cost_per_sale', 'best_cost_per_purchase', 'best_cost_per_opportunity', 'best_lead_to_purchase', 'worst_cost_per_sale'],
        all: ['best_roas', 'worst_cost_per_sale', 'many_leads_few_sales', 'many_leads_few_purchases'],
        otros: ['top_sales', 'top_purchases', 'best_cost_per_sale', 'best_cost_per_purchase', 'best_lead_to_purchase', 'worst_cost_per_sale'],
    };

    return !(hidden[normalized] || []).includes(key);
}

function renderCharts(charts) {
    const root = document.getElementById('campaignCharts');

    if (!root) {
        return;
    }

    currentCharts = charts || {};
    if (platformOnlyMode) {
        root.innerHTML = '';
        return;
    }
    const monthlyRows = Array.isArray(charts?.monthly_evolution) ? charts.monthly_evolution : [];
    if (!monthlyRows.length || !hasUsableMonthlyEvolution(monthlyRows)) {
        root.innerHTML = '';
        return;
    }
    root.innerHTML = metricChartsShellHtml(monthlyRows);
}

function bindMetricChartsToggle() {
    document.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof HTMLElement) || !target.closest('#metricChartsToggle')) {
            return;
        }

        metricChartsVisible = !metricChartsVisible;
        renderCharts(currentCharts || {});
    });
}

function loadMetricChartsVisible() {
    return true;
}

function metricChartsShellHtml(rows) {
    const visibleRows = metricChartRows(rows);
    const charts = metricChartsVisible
        ? `<div class="grafana-metric-grid">${metricChartDefinitions(currentContext).map((definition) => grafanaMetricChartHtml(visibleRows, definition)).join('')}</div>`
        : '';

    return `
        <section class="card panel grafana-charts-shell">
            <div class="panel-title">
                <div>
                    <h2>Evolución mensual</h2>
                    <div class="small">Últimos seis meses por métrica principal</div>
                </div>
                <button type="button" class="main-tab" id="metricChartsToggle" aria-expanded="${metricChartsVisible ? 'true' : 'false'}">
                    ${metricChartsVisible ? 'Ocultar gráficas' : 'Mostrar gráficas'}
                </button>
            </div>
            ${charts}
        </section>
    `;
}

function metricChartRows(rows) {
    return (rows || [])
        .slice(-6)
        .map((row) => {
            const hasResultCount = Object.prototype.hasOwnProperty.call(row, 'result_count');
            const results = hasResultCount
                ? numericChartValue(row.result_count)
                : monthlyResultCountForRow(row);
            const spend = numericChartValue(row.spend);
            const costPerResult = numericChartValue(row.cost_per_result);

            return {
                ...row,
                result_count: results,
                cost_per_result: costPerResult ?? (results > 0 && spend !== null ? spend / results : null),
            };
        });
}

function hasUsableMonthlyEvolution(rows) {
    const definitions = metricChartDefinitions(currentContext);

    return metricChartRows(rows).some((row) => definitions.some((definition) => {
        if (costDenominators[definition.key]) {
            return numericChartValue(costPresentation(row[definition.key], row, definition.key, formatMoney).value) !== null;
        }

        return numericChartValue(row[definition.key]) !== null;
    }));
}

function metricChartDefinitions(context = currentContext) {
    const normalized = presentationCampaignContext(context);
    if (currentBusinessScope !== 'hr_motor') {
        return [
            { key: 'spend', label: 'Inversión', formatter: formatMoney, className: 'spend' },
            { key: 'leads_salesforce', label: 'Intereses', formatter: formatNumber, className: 'leads' },
        ];
    }
    const resultLabel = ({
        venta: 'Ventas',
        tasacion: 'Compras',
        exposicion: 'Oportunidades',
        branding: 'Intereses',
        otros: 'Resultados',
        all: 'Ventas / Compras',
    })[normalized] || 'Resultados';

    return [
        { key: 'spend', label: 'Inversión', formatter: formatMoney, className: 'spend' },
        { key: 'result_count', label: resultLabel, formatter: formatNumber, className: 'sales' },
        { key: 'cost_per_result', label: 'Coste por resultado', formatter: formatMoney, className: 'results' },
        { key: 'leads_salesforce', label: 'Intereses', formatter: formatNumber, className: 'leads' },
    ];
}

function grafanaMetricChartHtml(rows, definition) {
    if (!rows.length) {
        return `
            <article class="grafana-panel">
                <div class="grafana-panel-title">${escapeHtml(definition.label)}</div>
                <div class="empty-state">Sin datos</div>
            </article>
        `;
    }

    const values = rows.map((row) => costDenominators[definition.key]
        ? costPresentation(row[definition.key], row, definition.key, formatMoney).value ?? null
        : numericChartValue(row[definition.key]));
    const finiteValues = values.filter((value) => value !== null);
    const max = Math.max(...finiteValues, 0);
    const min = Math.min(...finiteValues, 0);
    const range = max - min || 1;
    const width = 100;
    const height = 72;
    const plotTop = 6;
    const plotBottom = 66;
    const gridRatios = [0.75, 0.5, 0.25];
    const coordinates = rows.map((row, index) => {
        const value = values[index];
        const x = rows.length === 1 ? 50 : (index / (rows.length - 1)) * width;
        const y = plotBottom - (((value - min) / range) * (plotBottom - plotTop));

        return { x, y, value };
    });
    const segments = contiguousChartSegments(coordinates);
    const lastValue = values.at(-1) ?? null;
    const previousValue = values.at(-2) ?? null;
    const delta = previousValue !== null && previousValue !== 0 && lastValue !== null
        ? (lastValue - previousValue) / previousValue
        : null;
    const deltaClass = grafanaDeltaClass(definition, delta);
    const yAxisTicks = gridRatios.map((ratio) => {
        const y = plotBottom - (ratio * (plotBottom - plotTop));
        const value = min + (range * ratio);

        return {
            top: (y / height) * 100,
            label: formatGrafanaAxisValue(value, definition),
            y,
        };
    });

    return `
        <article class="grafana-panel">
            <div class="grafana-panel-head">
                <div>
                    <div class="grafana-panel-title">${escapeHtml(definition.label)}</div>
                    <div class="grafana-panel-value">${escapeHtml(definition.key === 'cost_per_result' ? costDisplay(lastValue, rows.at(-1), 'cost_per_result', formatMoney) : definition.formatter(lastValue))}</div>
                </div>
                <div class="grafana-delta-block">
                    <span class="grafana-delta ${deltaClass}">${delta === null ? 'Sin datos' : escapeHtml(formatPercentRatio(delta))}</span>
                    <span class="grafana-delta-note">Comparación con mes anterior.</span>
                </div>
            </div>
            <div class="grafana-chart">
                <div class="grafana-chart-inner">
                    <div class="grafana-y-axis" aria-hidden="true">
                        ${yAxisTicks.map((tick) => `<span class="grafana-y-axis-tick" style="top:${tick.top.toFixed(4)}%">${escapeHtml(tick.label)}</span>`).join('')}
                    </div>
                    <div class="grafana-chart-body">
                        <div class="grafana-plot">
                            <svg viewBox="0 0 100 72" preserveAspectRatio="none" aria-hidden="true">
                                ${yAxisTicks.map((tick) => `<line class="grafana-grid-line" x1="0" x2="100" y1="${tick.y.toFixed(2)}" y2="${tick.y.toFixed(2)}" />`).join('')}
                                ${segments.map((segment) => `<polyline class="grafana-line ${escapeHtml(definition.className)}" points="${segment.map((point) => `${point.x.toFixed(2)},${point.y.toFixed(2)}`).join(' ')}" />`).join('')}
                            </svg>
                            <div class="grafana-point-layer">
                                ${coordinates.filter((point) => point.value !== null).map((point) => `<span class="grafana-point-dot ${escapeHtml(definition.className)}" style="left:${point.x.toFixed(4)}%;top:${(point.y / height * 100).toFixed(4)}%"></span>`).join('')}
                            </div>
                            <div class="grafana-hover-layer">
                                ${rows.map((row, index) => grafanaHoverZoneHtml(row, coordinates, index, definition)).join('')}
                            </div>
                        </div>
                        <div class="grafana-axis-labels">
                            ${rows.map((row, index) => {
                                const edgeClass = index === 0 ? 'is-first' : (index === rows.length - 1 ? 'is-last' : '');
                                return `<span class="${edgeClass}" style="left:${coordinates[index].x.toFixed(2)}%">${escapeHtml(formatMonthLabel(row))}</span>`;
                            }).join('')}
                        </div>
                    </div>
                </div>
            </div>
        </article>
    `;
}

function grafanaHoverZoneHtml(row, coordinates, index, definition) {
    const total = coordinates.length;
    const point = coordinates[index];
    const leftBoundary = total <= 1
        ? 0
        : (index === 0 ? 0 : (coordinates[index - 1].x + point.x) / 2);
    const rightBoundary = total <= 1
        ? 100
        : (index === total - 1 ? 100 : (point.x + coordinates[index + 1].x) / 2);
    const width = Math.max(rightBoundary - leftBoundary, total === 1 ? 100 : 0);
    const anchor = width > 0 ? ((point.x - leftBoundary) / width) * 100 : 50;
    const cost = definition.key === 'cost_per_result'
        ? costPresentation(row.cost_per_result, row, 'cost_per_result', formatMoney) : null;
    const displayValue = cost
        ? `${cost.text} · ${cost.tooltip}`
        : definition.formatter(numericChartValue(row[definition.key]));
    const tooltip = `${formatGrafanaTooltipMonthLabel(row)}\n${definition.label}: ${displayValue}`;
    const edgeClass = index === 0 ? 'is-first' : (index === total - 1 ? 'is-last' : '');

    return `
        <span
            class="grafana-hover-zone ${edgeClass}"
            style="left:${leftBoundary.toFixed(2)}%;width:${width.toFixed(2)}%;--guide-x:${anchor.toFixed(2)}%;--tooltip-x:${anchor.toFixed(2)}%;--tooltip-y:${(point.y / 72 * 100).toFixed(2)}%"
            data-tooltip="${escapeHtml(tooltip)}"
            aria-hidden="true"
        ></span>
    `;
}

function numericChartValue(value) {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    const number = Number(value);

    return Number.isFinite(number) ? number : null;
}

function formatMonthLabel(row) {
    const date = String(row.date || '');
    const match = date.match(/^(\d{4})-(\d{2})/);

    if (!match) {
        return date;
    }

    return shortMonthName(Number(match[2]));
}

function formatGrafanaTooltipMonthLabel(row) {
    const date = String(row.date || '');
    const match = date.match(/^(\d{4})-(\d{2})/);

    if (!match) {
        return formatMonthLabel(row);
    }

    return `${shortMonthName(Number(match[2]))} ${match[1]}`;
}

function shortMonthName(month) {
    return ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'][month - 1] || String(month || '');
}

function formatGrafanaAxisValue(value, definition) {
    return formatCompactAxisValue(value, definition.key === 'spend' || definition.key === 'cost_per_result');
}

function formatCompactAxisValue(value, useCurrency = false) {
    return useCurrency ? formatMoney(value) : formatNumber(value);
}

function trimTrailingZero(value) {
    return String(value).replace(/\.0$/, '').replace('.', ',');
}

function grafanaDeltaClass(definition, delta) {
    if (delta === null || Number(delta) === 0) {
        return 'is-neutral';
    }

    if (definition.key === 'cost_per_result') {
        return delta > 0 ? 'is-negative' : 'is-positive';
    }

    return delta > 0 ? 'is-positive' : 'is-negative';
}

function monthlyEvolutionHtml(rows) {
    const visibleRows = visibleMonthlyRows(rows);
    const selectedRows = selectedMonthlyRows(visibleRows);
    const definitions = selectedMonthlySeries();
    const content = selectedRows.length
        ? genericLineChartHtml(
            buildMonthlyChartRows(rows, selectedRows),
            buildMonthlySeriesDefinitions(definitions),
            monthlyTooltip,
            true,
            {
                sharedScale: true,
                showYAxis: true,
                yAxisFormatter: monthlyAxisFormatter(definitions),
            },
        )
        : '<div class="empty-state">Sin datos</div>';

    return `
        <article class="card panel campaign-chart-card campaign-chart-wide monthly-chart-card">
            <div class="panel-title compact">
                <div>
                    <h2>Evolución mensual</h2>
                    <div class="small">Últimos meses seleccionados. La comparación con el año anterior está desactivada por defecto.</div>
                </div>
            </div>
            <div class="monthly-chart-toolbar">
                <div class="monthly-chart-ranges">
                    <button type="button" class="monthly-pill" data-month-range="3">Últimos 3 meses</button>
                    <button type="button" class="monthly-pill" data-month-range="6">Últimos 6 meses</button>
                    <button type="button" class="monthly-pill" data-month-range="12">Últimos 12 meses</button>
                    <button type="button" class="monthly-pill" data-month-range="all">Todo</button>
                </div>
                <div class="monthly-chart-compare">
                    <button type="button" class="monthly-pill ${monthlyCompareMode === 'none' ? 'is-active' : ''}" data-compare-mode="none">Sin comparación</button>
                    <button type="button" class="monthly-pill ${monthlyCompareMode === 'prev_year' ? 'is-active' : ''}" data-compare-mode="prev_year">Año anterior</button>
                </div>
            </div>
            <div class="monthly-chart-filters">
                <div>
                    <div class="monthly-filter-label">Métricas</div>
                    <div class="monthly-pill-group" id="monthlyMetricPills">
                        ${monthlyDefinitionsForScope().map((series) => `
                            <button type="button" class="monthly-pill ${monthlyVisibleMetrics.includes(series.key) ? 'is-active' : ''}" data-month-metric="${escapeHtml(series.key)}">
                                ${escapeHtml(series.label)}
                            </button>
                        `).join('')}
                    </div>
                </div>
            </div>
            <div class="monthly-chart-legend">
                ${monthlyLegendHtml(definitions)}
            </div>
            <div class="campaign-evolution campaign-evolution-lines monthly-chart-figure">${content}</div>
        </article>
    `;
}

function monthlyLegendHtml(definitions) {
    const series = buildMonthlySeriesDefinitions(definitions).filter((definition) => !definition.isCompare);

    return series.map((definition) => `
        <span class="chart-legend-item">
            <i class="chart-legend-swatch ${escapeHtml(definition.className)}"></i>
            <span>${escapeHtml(definition.label)}</span>
        </span>
    `).join('');
}

function visibleMonthlyRows(rows) {
    return rows || [];
}

function funnelHtml(rows) {
    const context = presentationCampaignContext(currentContext);
    const steps = funnelStepsForContext(context, rows || []);
    const max = Math.max(...steps.map((row) => Number(row.value || 0)), 0);
    const content = steps.length
        ? steps.map((row, index) => {
            const previous = index > 0 ? Number(steps[index - 1].value || 0) : null;
            const rate = previous ? Number(row.value || 0) / previous : null;
            const tooltip = `${row.label}: ${formatNumber(Number(row.value || 0))}${rate === null ? '' : `\nConversion etapa anterior: ${formatPercentRatio(rate)}`}`;

            return metricBarHtml(row.label, row.value, max, formatNumber, tooltip, true);
        }).join('')
        : '<div class="empty-state">Sin datos</div>';

    return `
        <article class="card panel campaign-chart-card">
            <div class="panel-title compact">
                <div>
                    <h2>Embudo simple</h2>
                    <div class="small">${escapeHtml(funnelSubtitleForContext(context))}</div>
                </div>
            </div>
            <div class="campaign-bar-list campaign-funnel-list">${content}</div>
        </article>
    `;
}

function funnelStepsForContext(context, rows) {
    const acquisitionOnly = currentBusinessScope !== 'hr_motor';

    if ((rows || []).every((row) => row && typeof row === 'object' && Object.hasOwn(row, 'label') && Object.hasOwn(row, 'value'))) {
        const labelsByContext = {
            venta: ['Clicks', 'Intereses Salesforce', 'Oportunidades', 'Reservas', 'Ventas'],
            tasacion: ['Clicks', 'Intereses Salesforce', 'Oportunidades', 'Compras'],
            exposicion: ['Clicks', 'Intereses Salesforce', 'Oportunidades'],
            branding: ['Clicks', 'Intereses Salesforce', 'Oportunidades'],
            otros: ['Clicks', 'Intereses Salesforce', 'Oportunidades', 'Resultados'],
            all: ['Clicks', 'Intereses Salesforce', 'Oportunidades', 'Resultados'],
        };

        const allowedLabels = acquisitionOnly
            ? ['Impresiones', 'Clicks', 'Intereses Salesforce']
            : (labelsByContext[context] || labelsByContext.all);

        return rows.filter((row) => allowedLabels.includes(row.label));
    }

    const totals = {
        impressions: rows.reduce((sum, row) => sum + Number(row.impressions || 0), 0),
        clicks: rows.reduce((sum, row) => sum + Number(row.clicks || 0), 0),
        leads_salesforce: rows.reduce((sum, row) => sum + Number(row.leads_salesforce || 0), 0),
        opportunities: rows.reduce((sum, row) => sum + Number(row.opportunities || 0), 0),
        reservations: rows.reduce((sum, row) => sum + Number(row.reservations || 0), 0),
        sales: rows.reduce((sum, row) => sum + Number(row.sales || 0), 0),
        purchases: rows.reduce((sum, row) => sum + Number(row.purchases || 0), 0),
    };

    if (acquisitionOnly) {
        return [
            { label: 'Impresiones', value: totals.impressions },
            { label: 'Clicks', value: totals.clicks },
            { label: 'Intereses Salesforce', value: totals.leads_salesforce },
        ];
    }

    switch (context) {
        case 'tasacion':
            return [
                { label: 'Clicks', value: totals.clicks },
                { label: 'Intereses Salesforce', value: totals.leads_salesforce },
                { label: 'Oportunidades', value: totals.opportunities },
                { label: 'Compras', value: totals.purchases },
            ];
        case 'exposicion':
            return [
                { label: 'Clicks', value: totals.clicks },
                { label: 'Intereses Salesforce', value: totals.leads_salesforce },
                { label: 'Oportunidades', value: totals.opportunities },
            ];
        case 'branding':
            return [
                { label: 'Clicks', value: totals.clicks },
                { label: 'Intereses Salesforce', value: totals.leads_salesforce },
                { label: 'Oportunidades', value: totals.opportunities },
            ];
        case 'otros':
        case 'all':
        default:
            return [
                { label: 'Clicks', value: totals.clicks },
                { label: 'Intereses Salesforce', value: totals.leads_salesforce },
                { label: 'Oportunidades', value: totals.opportunities },
                { label: 'Resultados', value: totals.sales + totals.purchases + totals.opportunities + totals.leads_salesforce },
            ];
    }
}

function funnelSubtitleForContext(context) {
    if (currentBusinessScope !== 'hr_motor') {
        return 'Impresiones, clicks e intereses Salesforce';
    }

    switch (context) {
        case 'tasacion':
            return 'Clicks, intereses Salesforce, oportunidades y compras';
        case 'exposicion':
            return 'Clicks, intereses Salesforce y oportunidades';
        case 'branding':
            return 'Clicks, intereses Salesforce y oportunidades';
        case 'otros':
        case 'all':
        default:
            return 'Clicks, intereses Salesforce, oportunidades y resultado agregado';
    }
}

function renderPlatformComparison(rows, emptyMessage = '') {
    const panel = document.getElementById('platformComparisonPanel');
    const root = document.getElementById('platformComparison');

    if (!panel || !root) {
        return;
    }

    if (!Array.isArray(rows) || rows.length === 0) {
        panel.classList.remove('is-hidden');
        root.innerHTML = `<div class="empty-state">${escapeHtml(emptyMessage || 'No hay campañas con estos filtros.')}</div>`
            + platformComparisonCardHtml({ platform: 'chatgpt' }, 0, 0, 0, 0);
        bindPlatformLogoFallbacks(root);
        return;
    }

    const ordered = ['google_ads', 'meta']
        .map((platform) => rows.find((row) => row.platform === platform))
        .filter(Boolean);

    const maxSpend = Math.max(...ordered.map((row) => Number(row.spend || 0)), 0);
    const maxLeads = Math.max(...ordered.map((row) => Number(row.leads_salesforce || 0)), 0);
    const maxOpportunities = Math.max(...ordered.map((row) => Number(row.opportunities || 0)), 0);
    const maxResult = Math.max(...ordered.map((row) => Number(row.result_count || 0)), 0);

    panel.classList.remove('is-hidden');
    root.innerHTML = [...ordered, { platform: 'chatgpt' }]
        .map((row) => platformComparisonCardHtml(row, maxSpend, maxLeads, maxOpportunities, maxResult)).join('');
    bindPlatformLogoFallbacks(root);
}

function platformComparisonCardHtml(row, maxSpend, maxLeads, maxOpportunities, maxResult) {
    const platform = row.platform;
    const logo = platformComparisonLogoHtml(platform);
    if (platform === 'chatgpt') {
        const context = presentationCampaignContext(currentContext);
        const labels = platformOnlyMode ? ['Inversión', 'Impresiones', 'Clicks', 'CTR', 'CPC']
            : ['Inversión', 'Intereses Salesforce', 'Oportunidades', platformResultLabelForContext(context), {
                venta: 'Coste por venta', tasacion: 'Coste por compra', exposicion: 'Coste por oportunidad',
                branding: 'Coste por interés', otros: 'Coste por resultado', all: 'Coste por venta / compra',
            }[context]];
        return `<article class="card platform-comparison-card platform-comparison-card--chatgpt">
            <div class="platform-comparison-head">${logo}<span class="platform-comparison-pending">Pendiente de integración</span></div>
            <div class="platform-comparison-metrics">${labels.map((label) => platformMetricItemHtml(label, null, () => '—')).join('')}</div>
        </article>`;
    }
    if (platformOnlyMode) {
        return `
            <article class="card platform-comparison-card platform-comparison-card--${row.platform === 'meta' ? 'meta' : 'google'}">
                <div class="platform-comparison-head">${logo}</div>
                <div class="platform-comparison-metrics">
                    ${platformMetricItemHtml('Inversión', row.spend, formatMoney)}
                    ${platformMetricItemHtml('Impresiones', row.impressions, formatNumber)}
                    ${platformMetricItemHtml('Clicks', row.clicks, formatNumber)}
                    ${platformMetricItemHtml('CTR', row.ctr, formatPercentRatio)}
                    ${platformMetricItemHtml('CPC', row.cpc, formatMoney)}
                </div>
            </article>
        `;
    }

    if (currentBusinessScope !== 'hr_motor') {
        return `
            <article class="card platform-comparison-card platform-comparison-card--${row.platform === 'meta' ? 'meta' : 'google'}">
                <div class="platform-comparison-head">${logo}</div>
                <div class="platform-comparison-metrics">
                    ${platformMetricItemHtml('Inversión', row.spend, formatMoney)}
                    ${platformMetricItemHtml('Impresiones', row.impressions, formatNumber)}
                    ${platformMetricItemHtml('Clicks', row.clicks, formatNumber)}
                    ${platformMetricItemHtml('CTR', row.ctr, formatPercentRatio)}
                    ${platformMetricItemHtml('CPC', row.cpc, formatMoney)}
                    ${platformMetricItemHtml('Intereses Salesforce', interestMetricsAvailable ? row.leads_salesforce : null, formatNumber)}
                    ${platformMetricItemHtml('Coste por interés', interestMetricsAvailable ? row.cost_per_lead : null, formatMoney)}
                </div>
            </article>
        `;
    }

    const context = presentationCampaignContext(currentContext);
    const resultLabel = platformResultLabelForContext(context);
    const resultValue = platformResultValueForContext(row, context);
    const resultCost = platformResultCostForContext(row, context);
    const costLabel = {
        venta: 'Coste por venta',
        tasacion: 'Coste por compra',
        exposicion: 'Coste por oportunidad',
        branding: 'Coste por interés',
        otros: 'Coste por resultado',
        all: 'Coste por venta / compra',
    }[context] || 'Coste por resultado';

    return `
        <article class="card platform-comparison-card platform-comparison-card--${row.platform === 'meta' ? 'meta' : 'google'}">
            <div class="platform-comparison-head">
                ${logo}
            </div>
            <div class="platform-comparison-metrics">
                ${platformMetricItemHtml('Inversión', row.spend, formatMoney)}
                ${platformMetricItemHtml('Intereses Salesforce', interestMetricsAvailable ? row.leads_salesforce : null, formatNumber)}
                ${platformMetricItemHtml('Oportunidades', opportunityMetricsAvailable ? row.opportunities : null, formatNumber)}
                ${platformMetricItemHtml(resultLabel, resultValue, formatNumber)}
                ${platformMetricItemHtml(costLabel, resultCost, (value) => costDisplay(value, { ...row, result_count: resultValue }, 'cost_per_result', formatMoney))}
            </div>
        </article>
    `;
}

function platformComparisonLogoHtml(platform) {
    const visual = platformVisuals[platform];
    const path = visual?.logo || '';
    const label = visual?.label || formatPlatform(platform);
    const isGoogle = platform === 'google_ads';
    const brandClass = isGoogle ? ' platform-comparison-brand--google' : '';
    const logoDimensions = isGoogle ? '' : ' width="126" height="34"';
    return `<span class="platform-comparison-brand${brandClass}"><img data-brand-logo src="${escapeHtml(path)}" alt="${escapeHtml(label)}"${logoDimensions}><strong hidden>${escapeHtml(label)}</strong></span>`;
}

function bindPlatformLogoFallbacks(root) {
    root.querySelectorAll?.('[data-brand-logo]').forEach((logo) => {
        const showFallback = () => {
            logo.hidden = true;
            if (logo.nextElementSibling) logo.nextElementSibling.hidden = false;
        };
        logo.addEventListener('error', showFallback, { once: true });
        if (logo.complete && logo.naturalWidth === 0) showFallback();
    });
}

function platformMetricItemHtml(label, value, formatter) {
    return `
        <div class="platform-metric-item">
            <span>${escapeHtml(label)}</span>
            <strong>${escapeHtml(value === null || value === undefined ? '—' : formatter(value))}</strong>
        </div>
    `;
}

function platformResultLabelForContext(context) {
    switch (presentationCampaignContext(context)) {
        case 'venta':
            return 'Ventas';
        case 'tasacion':
            return 'Compras';
        case 'exposicion':
            return 'Oportunidades';
        case 'branding':
            return 'Intereses Salesforce';
        case 'all':
            return 'Ventas / Compras';
        case 'otros':
        default:
            return 'Resultados';
    }
}

function platformResultValueForContext(row, context) {
    if (!opportunityMetricsAvailable && presentationCampaignContext(context) !== 'branding') return null;
    if (!interestMetricsAvailable && presentationCampaignContext(context) === 'branding') return null;
    switch (presentationCampaignContext(context)) {
        case 'venta':
            return row.sales === null || row.sales === undefined ? null : Number(row.sales);
        case 'tasacion':
            return row.purchases === null || row.purchases === undefined ? null : Number(row.purchases);
        case 'exposicion':
            return row.opportunities === null || row.opportunities === undefined ? null : Number(row.opportunities);
        case 'branding':
            return row.leads_salesforce === null || row.leads_salesforce === undefined ? null : Number(row.leads_salesforce);
        case 'otros':
            return row.result_count === null || row.result_count === undefined ? null : Number(row.result_count);
        case 'all':
        default:
            return row.sales === null || row.sales === undefined || row.purchases === null || row.purchases === undefined
                ? null : Number(row.sales) + Number(row.purchases);
    }
}

function platformResultCostForContext(row, context) {
    if (!opportunityMetricsAvailable && presentationCampaignContext(context) !== 'branding') return null;
    if (!interestMetricsAvailable && presentationCampaignContext(context) === 'branding') return null;
    if (presentationCampaignContext(context) === 'all') {
        if (row.sales === null || row.sales === undefined || row.purchases === null || row.purchases === undefined) return null;
        const results = Number(row.sales) + Number(row.purchases);
        return results > 0 && row.spend !== null && row.spend !== undefined ? Number(row.spend) / results : null;
    }

    switch (presentationCampaignContext(context)) {
        case 'venta':
            return row.cost_per_sale;
        case 'tasacion':
            return row.cost_per_purchase;
        case 'exposicion':
            return row.cost_per_opportunity;
        case 'branding':
            return row.cost_per_lead;
        case 'otros':
        default:
            return row.cost_per_result;
    }
}

function renderReviewCampaigns(rows, emptyMessage = 'Sin campañas a revisar') {
    const root = document.getElementById('reviewCampaigns');

    if (!root) {
        return;
    }

    const eligibleRows = rows.filter((row) => advertisingEligibility(row).eligible);
    root.innerHTML = eligibleRows.length
        ? eligibleRows.slice(0, 8).map((row) => `
            <article class="review-card">
                <div class="review-card-copy">
                    <strong>${escapeHtml(row.campaign || row.campaign_name || '-')}</strong>
                    <small>${escapeHtml(formatPlatform(row.platform))} · ${escapeHtml(row.detail || row.reason || '')}</small>
                </div>
                <div class="review-card-metric">
                    <span>${escapeHtml(row.metric || 'Resultado')}</span>
                    <strong>${escapeHtml(formatReviewValue(row))}</strong>
                </div>
            </article>
        `).join('')
        : `<div class="empty-state">${escapeHtml(emptyMessage)}</div>`;
}

function loadCampaignContext() {
    return 'all';
}

function monthlyResultCountForRow(row) {
    const context = presentationCampaignContext(currentContext);

    const value = (key) => numericChartValue(row[key]);

    switch (context) {
        case 'venta':
            return value('sales');
        case 'tasacion':
            return value('purchases');
        case 'exposicion':
            return value('opportunities');
        case 'branding':
            return value('leads_salesforce');
        case 'otros': {
            const values = ['sales', 'purchases', 'opportunities', 'leads_salesforce'].map(value);

            return values.some((item) => item === null) ? null : Math.max(...values);
        }
        case 'all':
        default:
            const sales = value('sales');
            const purchases = value('purchases');

            return sales === null || purchases === null ? null : sales + purchases;
    }
}

function monthlyCostPerResultForRow(row) {
    const resultCount = monthlyResultCountForRow(row);
    const spend = numericChartValue(row.spend);

    return resultCount !== null && resultCount > 0 && spend !== null ? spend / resultCount : null;
}

function kpiCardsForContext(context, kpis) {
    if (currentBusinessScope !== 'hr_motor') {
        return [
            { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
            { label: 'Impresiones', value: formatNumber(kpis.impressions), hint: `CTR ${formatPercentRatio(kpis.ctr)}` },
            { label: 'Clicks', value: formatNumber(kpis.clicks), hint: `CTR ${formatPercentRatio(kpis.ctr)}` },
            { label: 'Intereses generados', value: formatNumber(kpis.leads_salesforce), hint: `CPL ${costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney)}`, metric: 'leads_salesforce' },
            { label: 'Coste por interés', value: costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney), hint: `Intereses ${formatNumber(kpis.leads_salesforce)}`, metric: 'leads_salesforce' },
        ];
    }

    const normalized = presentationCampaignContext(context);
    const totalResults = formatNumber(kpis.result_count);

    switch (normalized) {
        case 'venta':
            return [
                { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
                { label: 'Intereses generados', value: formatNumber(kpis.leads_salesforce), hint: `CPL ${costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney)}`, metric: 'leads_salesforce' },
                { label: 'Oportunidades', value: formatNumber(kpis.opportunities), hint: `CPO ${costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney)}`, metric: 'opportunities' },
                { label: 'Coste por interés', value: costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney), hint: `Intereses ${formatNumber(kpis.leads_salesforce)}`, metric: 'leads_salesforce' },
                { label: 'Coste por oportunidad', value: costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney), hint: `Oportunidades ${formatNumber(kpis.opportunities)}`, metric: 'opportunities' },
                { label: 'Reservas', value: formatNumber(kpis.reservations), hint: `CPR ${costDisplay(kpis.cost_per_reservation, kpis, 'cost_per_reservation', formatMoney)}`, metric: 'reservations' },
                { label: 'Ventas', value: formatNumber(kpis.sales), hint: `CPV ${costDisplay(kpis.cost_per_sale, kpis, 'cost_per_sale', formatMoney)}`, metric: 'sales' },
                { label: 'Importe vendido', value: formatMoney(kpis.sale_amount), hint: `ROAS ${formatMultiplier(kpis.roas)} · ROI ${formatPercentRatio(kpis.estimated_roi)}`, metric: 'sales' },
                { label: 'Coste por venta', value: costDisplay(kpis.cost_per_sale, kpis, 'cost_per_sale', formatMoney), hint: `Resultados ${formatNumber(kpis.sales)}`, metric: 'sales' },
                { label: 'ROAS / ROI', value: formatMultiplier(kpis.roas), hint: `ROI ${formatPercentRatio(kpis.estimated_roi)}` },
            ];
        case 'tasacion':
            return [
                { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
                { label: 'Intereses generados', value: formatNumber(kpis.leads_salesforce), hint: `CPL ${costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney)}`, metric: 'leads_salesforce' },
                { label: 'Oportunidades', value: formatNumber(kpis.opportunities), hint: `CPO ${costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney)}`, metric: 'opportunities' },
                { label: 'Compras', value: formatNumber(kpis.purchases), hint: `CP compra ${costDisplay(kpis.cost_per_purchase, kpis, 'cost_per_purchase', formatMoney)}`, metric: 'purchases' },
                { label: 'Coste por interés', value: costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney), hint: `Intereses ${formatNumber(kpis.leads_salesforce)}`, metric: 'leads_salesforce' },
                { label: 'Coste por oportunidad', value: costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney), hint: `Oportunidades ${formatNumber(kpis.opportunities)}`, metric: 'opportunities' },
                { label: 'Coste por compra', value: costDisplay(kpis.cost_per_purchase, kpis, 'cost_per_purchase', formatMoney), hint: `Compras ${formatNumber(kpis.purchases)}`, metric: 'purchases' },
                { label: 'Conversión interés → compra', value: formatPercentRatio(kpis.lead_to_purchase), hint: `Oportunidad → compra ${formatPercentRatio(kpis.opportunity_to_purchase)}`, metric: 'purchases' },
            ];
        case 'exposicion':
            return [
                { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
                { label: 'Impresiones', value: formatNumber(kpis.impressions), hint: `CTR ${formatPercentRatio(kpis.ctr)}` },
                { label: 'Clicks', value: formatNumber(kpis.clicks), hint: `Intereses SF ${formatNumber(kpis.leads_salesforce)}` },
                { label: 'Intereses generados', value: formatNumber(kpis.leads_salesforce), hint: `CPL ${costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney)}`, metric: 'leads_salesforce' },
                { label: 'Oportunidades', value: formatNumber(kpis.opportunities), hint: `CPO ${costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney)}`, metric: 'opportunities' },
                { label: 'Coste por interés', value: costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney), hint: `Intereses ${formatNumber(kpis.leads_salesforce)}`, metric: 'leads_salesforce' },
                { label: 'Coste por oportunidad', value: costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney), hint: `Oportunidades ${formatNumber(kpis.opportunities)}`, metric: 'opportunities' },
                { label: 'CTR / CPC', value: formatPercentRatio(kpis.ctr), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
            ];
        case 'branding':
            return [
                { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
                { label: 'Impresiones', value: formatNumber(kpis.impressions), hint: `CTR ${formatPercentRatio(kpis.ctr)}` },
                { label: 'Clicks', value: formatNumber(kpis.clicks), hint: `Intereses SF ${formatNumber(kpis.leads_salesforce)}` },
                { label: 'CTR', value: formatPercentRatio(kpis.ctr), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
                { label: 'CPC', value: costDisplay(kpis.cpc, kpis, 'cpc', formatMoney), hint: `Clicks ${formatNumber(kpis.clicks)}` },
                { label: 'Intereses generados', value: formatNumber(kpis.leads_salesforce), hint: `CPL ${costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney)}`, metric: 'leads_salesforce' },
                { label: 'Coste por interés', value: costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney), hint: `Intereses ${formatNumber(kpis.leads_salesforce)}`, metric: 'leads_salesforce' },
                { label: 'Oportunidades', value: formatNumber(kpis.opportunities), hint: `Total ${totalResults}`, metric: 'opportunities' },
            ];
        case 'otros':
        case 'all':
        default:
            return [
                { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${costDisplay(kpis.cpc, kpis, 'cpc', formatMoney)}` },
                { label: 'Impresiones', value: formatNumber(kpis.impressions), hint: `CTR ${formatPercentRatio(kpis.ctr)}` },
                { label: 'Clicks', value: formatNumber(kpis.clicks), hint: `Intereses SF ${formatNumber(kpis.leads_salesforce)}` },
                { label: 'Intereses generados', value: formatNumber(kpis.leads_salesforce), hint: `CPL ${costDisplay(kpis.cost_per_lead, kpis, 'cost_per_lead', formatMoney)}`, metric: 'leads_salesforce' },
                { label: 'Oportunidades', value: formatNumber(kpis.opportunities), hint: `CPO ${costDisplay(kpis.cost_per_opportunity, kpis, 'cost_per_opportunity', formatMoney)}`, metric: 'opportunities' },
                { label: 'Reservas', value: formatNumber(kpis.reservations), hint: `CPR ${costDisplay(kpis.cost_per_reservation, kpis, 'cost_per_reservation', formatMoney)}`, metric: 'reservations' },
                { label: 'Ventas / Compras', value: totalResults, hint: `Ventas ${formatNumber(kpis.sales)} · Compras ${formatNumber(kpis.purchases)}`, metric: 'result_count' },
                {
                    label: normalized === 'all' ? 'Coste por venta / compra' : 'Coste por resultado',
                    value: costDisplay(kpis.cost_per_result, kpis, 'cost_per_result', formatMoney),
                    hint: normalized === 'all' ? `Ventas / Compras ${totalResults}` : `Resultados ${totalResults}`,
                    metric: 'result_count',
                },
            ];
    }
}

function platformOnlyKpiCards(kpis) {
    return [
        { label: 'Inversión', value: formatMoney(kpis.spend), hint: `CPC ${formatMoney(kpis.cpc)}` },
        { label: 'Impresiones', value: formatNumber(kpis.impressions), hint: `CTR ${formatPercentRatio(kpis.ctr)}` },
        { label: 'Clicks', value: formatNumber(kpis.clicks), hint: 'Métrica nativa de plataforma' },
        { label: 'Intereses generados', value: '—', hint: 'Sin atribución de Interests disponible para este período' },
    ];
}

function renderFilterOptions(filters, rows = []) {
    const filtersKey = JSON.stringify({
        business_scopes: filters.business_scopes || [],
        selected_business_scope: filters.selected_business_scope || 'consolidated',
        campaign_types: filters.campaign_types || [],
        lead_types: filters.lead_types || [],
        platforms: filters.platforms || [],
        campaign_statuses: filters.campaign_statuses || [],
        classifications: filters.classifications || [],
    });

    if (filtersKey !== lastRenderedFilterOptionsKey) {
        const businessScope = document.getElementById('businessScope');
        if (businessScope && filters.selected_business_scope) {
            businessScope.value = filters.selected_business_scope;
            currentBusinessScope = businessScope.value;
        }
        populateCampaignTypeSelect(filters.campaign_types || []);
        populateSelect('leadType', filters.lead_types || [], 'Todos');
        populatePlatformSelect(filters.platforms || []);
        populateSelect('campaignStatus', filters.campaign_statuses || [], 'Todas');
        populateSelect('classification', filters.classifications || [], 'Todas');
        lastRenderedFilterOptionsKey = filtersKey;
    }

    renderCampaignNameChecklist(rows);
    syncCampaignTypeSelect();
}

function populateCampaignTypeSelect(options) {
    const select = document.getElementById('campaignType');
    if (!select) {
        return;
    }

    const current = isVentaContext(currentContext) ? 'venta' : normalizeCampaignContext(select.value || currentContext);
    const allowed = ['all', 'venta', 'tasacion'];

    select.innerHTML = (options || []).filter((option) => {
        const value = typeof option === 'object' ? option.value : option;
        return allowed.includes(normalizeCampaignContext(value));
    }).map((option) => {
        const value = typeof option === 'object' ? option.value : option;
        const label = typeof option === 'object' ? option.label : option;

        return `<option value="${escapeHtml(value || 'all')}">${escapeHtml(label || 'Todos')}</option>`;
    }).join('');

    select.value = [...select.options].some((option) => option.value === current) ? current : 'all';
    syncSaleSubcategorySelect();
}

function populatePlatformSelect(options) {
    const select = document.getElementById('platform');
    if (!select) {
        return;
    }

    const current = select.value || '';
    const filtered = (options || []).filter((option) => {
        const value = typeof option === 'object' ? option.value : option;
        return ['google_ads', 'meta'].includes(value);
    });

    select.innerHTML = '<option value="">Todas</option>';
    filtered.forEach((option) => {
        const value = typeof option === 'object' ? option.value : option;
        const label = typeof option === 'object' ? option.label : option;
        select.insertAdjacentHTML('beforeend', `<option value="${escapeHtml(value)}">${escapeHtml(label || formatPlatform(value))}</option>`);
    });

    select.value = [...select.options].some((option) => option.value === current) ? current : '';
    renderPlatformSelectorOptions(filtered);
    syncPlatformSelectorVisual();
}

function bindPlatformSelector() {
    const root = document.getElementById('platformSelectRoot');
    const select = document.getElementById('platform');
    if (!root || !select || root.dataset.bound === 'true') {
        return;
    }

    root.dataset.bound = 'true';
    const close = (restoreFocus = false) => {
        const button = document.getElementById('platformSelectButton');
        const options = document.getElementById('platformSelectOptions');
        if (options) options.hidden = true;
        button?.setAttribute('aria-expanded', 'false');
        if (restoreFocus) button?.focus();
    };
    const open = () => {
        const button = document.getElementById('platformSelectButton');
        const options = document.getElementById('platformSelectOptions');
        if (!options) return;
        options.hidden = false;
        button?.setAttribute('aria-expanded', 'true');
        options.querySelector('[role="option"]')?.focus();
    };

    root.addEventListener('click', (event) => {
        const option = event.target.closest?.('[role="option"]');
        if (option) {
            select.value = option.dataset.value || '';
            syncPlatformSelectorVisual();
            close(true);
            const changeEvent = typeof Event === 'function'
                ? new Event('change', { bubbles: true })
                : { type: 'change', bubbles: true };
            select.dispatchEvent?.(changeEvent);
            return;
        }

        if (event.target.closest?.('#platformSelectButton')) {
            const options = document.getElementById('platformSelectOptions');
            if (options?.hidden) open(); else close();
        }
    });

    root.addEventListener('keydown', (event) => {
        const option = event.target.closest?.('[role="option"]');
        const button = event.target.closest?.('#platformSelectButton');
        if (button && ['Enter', ' ', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            open();
            return;
        }
        if (button && event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (!option) return;
        const siblings = [...(document.getElementById('platformSelectOptions')?.querySelectorAll('[role="option"]') || [])];
        const index = siblings.indexOf(option);
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            siblings[(index + (event.key === 'ArrowDown' ? 1 : siblings.length - 1)) % siblings.length]?.focus();
        } else if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            option.click();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close(true);
        }
    });

    document.addEventListener('click', (event) => {
        if (!root.contains?.(event.target)) close();
    });
    select.addEventListener('change', syncPlatformSelectorVisual);
}

function renderPlatformSelectorOptions(options) {
    const root = document.getElementById('platformSelectOptions');
    if (!root) return;

    const items = [{ value: '', label: 'Todas' }, ...(options || []).map((option) => ({
        value: typeof option === 'object' ? option.value : option,
        label: typeof option === 'object' ? option.label : option,
    }))];
    root.innerHTML = items.map(({ value, label }) => {
        const visual = platformVisuals[value];
        const text = label || visual?.label || formatPlatform(value);
        const content = visual
            ? `<img data-brand-logo src="${escapeHtml(visual.logo)}" alt="${escapeHtml(text)}"><span hidden>${escapeHtml(text)}</span>`
            : `<span>${escapeHtml(text)}</span>`;
        return `<div role="option" tabindex="-1" data-value="${escapeHtml(value)}" aria-selected="false">${content}</div>`;
    }).join('');
    syncPlatformSelectorVisual();
    bindPlatformLogoFallbacks(root);
}

function syncPlatformSelectorVisual() {
    const select = document.getElementById('platform');
    const button = document.getElementById('platformSelectButton');
    const options = document.getElementById('platformSelectOptions');
    if (!select || !button || !options) return;

    const value = select.value || '';
    const visual = platformVisuals[value];
    const label = select.options?.[select.selectedIndex]?.textContent?.trim() || visual?.label || 'Todas';
    button.innerHTML = visual
        ? `<img data-brand-logo src="${escapeHtml(visual.logo)}" alt="${escapeHtml(label)}"><span hidden>${escapeHtml(label)}</span>`
        : `<span>${escapeHtml(label)}</span>`;
    button.setAttribute('aria-label', `Plataforma: ${label}`);
    options.querySelectorAll('[role="option"]').forEach((option) => {
        option.setAttribute('aria-selected', option.dataset.value === value ? 'true' : 'false');
    });
    bindPlatformLogoFallbacks(button);
}

function populateSelect(id, options, emptyLabel) {
    const select = document.getElementById(id);
    if (!select) {
        return;
    }

    const current = select.value || '';
    select.innerHTML = `<option value="">${escapeHtml(emptyLabel)}</option>`;

    (options || []).forEach((option) => {
        const value = typeof option === 'object' ? option.value : option;
        const label = typeof option === 'object' ? option.label : option;
        if (!value) {
            return;
        }

        select.insertAdjacentHTML('beforeend', `<option value="${escapeHtml(value)}">${escapeHtml(label || value)}</option>`);
    });

    select.value = [...select.options].some((option) => option.value === current) ? current : '';
}

function renderCampaignNameChecklist(rows) {
    const root = document.getElementById('campaignNameChecklist');
    if (!root) {
        return;
    }

    const options = [...new Map((rows || [])
        .filter((row) => row.campaign_name)
        .map((row) => [row.campaign_name, row]))
        .values()];
    const checklistKey = JSON.stringify({
        options: options.map((row) => [row.campaign_name, row.platform || '']),
        selected: [...campaignNameSelections].sort(),
    });

    if (checklistKey === lastRenderedCampaignNamesKey) {
        return;
    }

    root.innerHTML = options.length
        ? options.map((row) => {
            const name = row.campaign_name;
            const checked = campaignNameSelections.includes(name);

            return `
                <label class="campaign-name-option">
                    <input type="checkbox" value="${escapeHtml(name)}" ${checked ? 'checked' : ''}>
                    <span>
                        <strong>${escapeHtml(name)}</strong>
                        <small>${escapeHtml(formatPlatform(row.platform))}</small>
                    </span>
                </label>
            `;
        }).join('')
        : '<div class="empty-state">No hay campañas disponibles</div>';

    lastRenderedCampaignNamesKey = checklistKey;

    root.querySelectorAll('input[type="checkbox"]').forEach((input) => {
        input.addEventListener('change', () => {
            campaignNameSelections = [...root.querySelectorAll('input[type="checkbox"]:checked')].map((item) => item.value);
            lastRenderedCampaignNamesKey = '';
        });
    });
}

function loadCampaignNameSelections() {
    return [];
}

function loadDailyVisibleSeries() {
    return dailySeriesDefinitions.slice(0, 1).map((series) => series.key);
}

function loadDailyChartType() {
    return 'lines';
}

function loadMonthlyVisibleMetrics() {
    return defaultMonthlyMetricKeys();
}

function defaultMonthlyMetricKeys(context = currentContext) {
    if (currentBusinessScope !== 'hr_motor') {
        return ['spend', 'impressions', 'clicks', 'leads_salesforce'];
    }

    switch (presentationCampaignContext(context)) {
        case 'venta':
            return ['spend', 'leads_salesforce', 'sales'];
        case 'tasacion':
            return ['spend', 'leads_salesforce', 'purchases'];
        case 'exposicion':
            return ['spend', 'leads_salesforce', 'opportunities'];
        case 'branding':
            return ['spend', 'impressions', 'leads_salesforce'];
        case 'otros':
        case 'all':
        default:
            return ['spend', 'leads_salesforce', 'cost_per_result'];
    }
}

function loadMonthlyCompareMode() {
    return 'none';
}

function currentFilters() {
    const params = new URLSearchParams();

    if (window.reportUserCanViewOperationalCampaigns && document.getElementById('campaignDataSource')?.value === 'operational'
        && operationalMonthForSelection()) {
        params.set('source', 'operational');
    }

    setParam(params, 'start_date', document.getElementById('startDate')?.value);
    setParam(params, 'end_date', document.getElementById('endDate')?.value);
    setParam(params, 'business_scope', document.getElementById('businessScope')?.value || 'consolidated');
    setParam(params, 'platform', document.getElementById('platform')?.value);
    setParam(params, 'context', currentContext);
    setParam(params, 'lead_type', document.getElementById('leadType')?.value);
    setParam(params, 'campaign_status', document.getElementById('campaignStatus')?.value);
    setParam(params, 'search', document.getElementById('campaignSearch')?.value);

    return params.toString();
}

function currentCampaignFilters() {
    return currentFilters();
}

function buildCampaignKpiAuditUrl(metric) {
    const params = new URLSearchParams(currentFilters());
    params.set('metric', metric);

    return `/informes/campanas/export/kpi-audit.csv?${params.toString()}`;
}

function campaignKpiAuditLinkHtml(metric, label) {
    if (!window.reportUserCanAudit || !metric || new URLSearchParams(currentFilters()).get('source') === 'operational') {
        return '';
    }

    return `<div class="kpi-actions"><a class="kpi-audit-link" href="${escapeHtml(buildCampaignKpiAuditUrl(metric))}" title="Auditar ${escapeHtml(label)}" aria-label="Auditar KPI: ${escapeHtml(label)}">Auditar KPI</a></div>`;
}

function selectedMonthlyRows(rows) {
    if (!rows.length) {
        monthlySelectedMonths = [];
        return rows;
    }

    const availableMonths = rows.map((row) => monthKeyFromDate(row.date));
    if (!monthlySelectedMonths.length) {
        monthlySelectedMonths = availableMonths.slice(-6);
    } else {
        monthlySelectedMonths = monthlySelectedMonths.filter((month) => availableMonths.includes(month));
        if (!monthlySelectedMonths.length) {
            monthlySelectedMonths = availableMonths.slice(-6);
        }
    }

    const selectedRows = rows.filter((row) => monthlySelectedMonths.includes(monthKeyFromDate(row.date)));
    if (!selectedRows.length && availableMonths.length) {
        monthlySelectedMonths = availableMonths.slice(-6);
        return rows.filter((row) => monthlySelectedMonths.includes(monthKeyFromDate(row.date)));
    }

    return selectedRows;
}

function selectedMonthlySeries() {
    if (!monthlyVisibleMetrics.length) {
        monthlyVisibleMetrics = defaultMonthlyMetricKeys(currentContext);
    }

    return monthlyVisibleMetrics.filter((key) => monthlyDefinitionsForScope().some((series) => series.key === key));
}

function monthlyDefinitionsForScope() {
    if (currentBusinessScope === 'hr_motor') {
        return monthlySeriesDefinitions;
    }

    return monthlySeriesDefinitions.filter((series) => ['spend', 'impressions', 'clicks', 'leads_salesforce'].includes(series.key));
}

function buildMonthlyChartRows(allRows, selectedRows) {
    const monthMap = new Map((allRows || []).map((row) => [monthKeyFromDate(row.date), row]));
    const compareOffset = monthlyCompareMode === 'prev_year' ? 12 : 0;

    return (selectedRows || []).map((row) => {
        const monthKey = monthKeyFromDate(row.date);
        const compareKey = shiftMonthKey(monthKey, compareOffset);
        const compareRow = compareOffset ? monthMap.get(compareKey) : null;
        const chartRow = {
            date: row.date,
            month_key: monthKey,
            label: monthLabel(row),
            result_count: monthlyResultCountForRow(row),
        };

        selectedMonthlySeries().forEach((metric) => {
            if (metric === 'cost_per_result') {
                chartRow[metric] = monthlyCostPerResultForRow(row);
                chartRow[`${metric}_compare`] = compareRow ? monthlyCostPerResultForRow(compareRow) : 0;
                return;
            }

            chartRow[metric] = Number(row[metric] || 0);
            chartRow[`${metric}_compare`] = Number(compareRow?.[metric] || 0);
        });

        return chartRow;
    });
}

function buildMonthlySeriesDefinitions(metrics) {
    return (metrics || []).flatMap((metric) => {
        const definition = monthlyDefinitionsForScope().find((series) => series.key === metric);
        if (!definition) {
            return [];
        }

        return [
            definition,
            monthlyCompareMode === 'prev_year'
                ? {
                    ...definition,
                    key: `${definition.key}_compare`,
                    label: `${definition.label} año anterior`,
                    className: `${definition.className} is-compare`,
                    isCompare: true,
                }
                : null,
        ].filter(Boolean);
    });
}

function axisLabelEvery(length) {
    if (length <= 6) {
        return 1;
    }

    if (length <= 12) {
        return 2;
    }

    return Math.ceil(length / 6);
}

function showDateLabel(index, length, labelEvery) {
    if (index === 0 || index === length - 1) {
        return true;
    }

    return index % Math.max(labelEvery, 1) === 0;
}

function dailyMax(rows, key) {
    return Math.max(...(rows || []).map((row) => Number(row?.[key] || 0)), 0);
}

function maxAcrossSeries(rows, seriesDefinitions) {
    return Math.max(...(seriesDefinitions || []).map((series) => dailyMax(rows, series.key)), 0);
}

function barHeight(value, max) {
    if (max <= 0) {
        return 0;
    }

    return Math.max(4, (Number(value || 0) / max) * 100);
}

function lineX(index, length) {
    if (length <= 1) {
        return 50;
    }

    return (index / (length - 1)) * 100;
}

function lineY(value, max, chartHeight) {
    if (max <= 0) {
        return chartHeight / 2;
    }

    const ratio = Number(value || 0) / max;
    return chartHeight - (ratio * chartHeight);
}

function dailyTooltip(row) {
    return [
        formatDate(row.date),
        `Inversión: ${formatMoney(row.spend)}`,
        `Intereses Salesforce: ${formatNumber(row.leads_salesforce)}`,
    ].join('\n');
}

function conversionTooltip(row) {
    const context = presentationCampaignContext(currentContext);

    if (context === 'tasacion') {
        return [
            formatDate(row.date),
            `Oportunidades: ${formatNumber(row.opportunities)}`,
            `Compras: ${formatNumber(row.purchases)}`,
        ].join('\n');
    }

    return [
        formatDate(row.date),
        `Reservas: ${formatNumber(row.reservations)}`,
        `Ventas: ${formatNumber(row.sales)}`,
    ].join('\n');
}

function platformTooltip(row) {
    return [
        formatPlatform(row.platform),
        `Inversión: ${formatMoney(row.spend)}`,
        `Intereses Salesforce: ${formatNumber(row.leads_salesforce)}`,
        `Oportunidades: ${formatNumber(row.opportunities)}`,
        `Resultados: ${formatNumber(platformResultValueForContext(row, presentationCampaignContext(currentContext)))}`,
    ].join('\n');
}

function monthlyTooltip(row) {
    const lines = [row.label || monthLabel(row)];

    selectedMonthlySeries().forEach((metric) => {
        const definition = monthlyDefinitionsForScope().find((series) => series.key === metric);

        if (!definition) {
            return;
        }

        lines.push(`${definition.label}: ${definition.formatter(row[metric])}`);

        if (monthlyCompareMode === 'prev_year') {
            lines.push(`${definition.label} año anterior: ${definition.formatter(row[`${metric}_compare`])}`);
        }
    });

    return lines.join('\n');
}

function monthlyAxisFormatter(definitions) {
    const selectedDefinitions = (definitions || [])
        .map((metric) => monthlyDefinitionsForScope().find((series) => series.key === metric))
        .filter(Boolean);

    if (selectedDefinitions.length === 1) {
        return selectedDefinitions[0].formatter;
    }

    const formatterNames = [...new Set(selectedDefinitions.map((definition) => definition.formatter?.name || ''))];

    if (formatterNames.length === 1 && selectedDefinitions[0]?.formatter) {
        return selectedDefinitions[0].formatter;
    }

    return formatAxisValue;
}

function formatAxisValue(value) {
    return formatNumber(value);
}

function lineGridHtml(chartHeight) {
    return [0.75, 0.5, 0.25].map((ratio) => {
        const y = (chartHeight - (ratio * chartHeight)).toFixed(2);
        return `<line class="line-grid" x1="0" x2="100" y1="${y}" y2="${y}" />`;
    }).join('');
}

function lineAxisFrameHtml(chartHeight) {
    return `
        <line class="line-axis-frame" x1="0" x2="0" y1="0" y2="${chartHeight}" />
        <line class="line-axis-frame is-bottom" x1="0" x2="100" y1="${chartHeight}" y2="${chartHeight}" />
    `;
}

function lineYAxisHtml(_chartHeight, max, formatter) {
    const safeMax = Number(max || 0);
    const ratios = [1, 0.75, 0.5, 0.25, 0];

    return `
        <div class="line-y-axis" aria-hidden="true">
            ${ratios.map((ratio) => {
                const value = safeMax * ratio;
                const top = (100 - (ratio * 100)).toFixed(2);

                return `
                    <span class="line-y-axis-tick" style="top:${top}%">
                        ${escapeHtml(formatter(value))}
                    </span>
                `;
            }).join('')}
        </div>
    `;
}

function applyMonthlyRange(value, rows) {
    const availableMonths = (rows || []).map((row) => monthKeyFromDate(row.date));

    if (value === 'all') {
        monthlySelectedMonths = availableMonths;
        return;
    }

    const months = Number(value);
    monthlySelectedMonths = availableMonths.slice(-months);
}

function activeColumns(context = currentContext) {
    return columnDefinitions.filter((column) => visibleColumns.includes(column.key)
        && columnAllowedInContext(column.key, context)
        && columnAllowedByAvailability(column.key));
}

function columnAllowedInCurrentView(key) {
    return columnDefinitions.some((column) => column.key === key)
        && columnAllowedInContext(key, currentContext)
        && columnAllowedByAvailability(key);
}

function columnAllowedByAvailability(key) {
    if (key === 'business_scope') return true;
    if (currentBusinessScope !== 'hr_motor' && new Set([
        'opportunities', 'reservations', 'sales', 'sale_amount', 'purchases',
        'cost_per_opportunity', 'cost_per_reservation', 'cost_per_sale', 'cost_per_purchase',
        'roas', 'estimated_roi', 'appraisals_generated', 'cost_per_appraisal',
        'lead_to_opportunity', 'opportunity_to_reservation', 'reservation_to_sale',
        'lead_to_sale', 'lead_to_purchase', 'opportunity_to_purchase',
    ]).has(key)) return false;
    if (platformColumns.has(key)) return true;
    if (interestColumns.has(key)) return interestMetricsAvailable;
    if (operationalMetricsMode && officialOnlyColumns.has(key)) return false;

    return opportunityMetricsAvailable;
}

function applyColumnVisibility() {
    document.querySelectorAll('#campaignTables table[data-table-type] [data-column]').forEach((cell) => {
        const tableType = cell.closest('table')?.dataset.tableType || currentContext;
        cell.classList.toggle('is-hidden', !visibleColumns.includes(cell.dataset.column)
            || !columnAllowedInContext(cell.dataset.column, tableType) || !columnAllowedByAvailability(cell.dataset.column));
    });
}

function columnAllowedInContext(key, context = currentContext) {
    if (['cost_per_result', 'result_count'].includes(key)) return false;
    const hiddenByContext = {
        venta: ['purchases', 'cost_per_lead', 'cost_per_opportunity', 'cost_per_purchase', 'cost_per_result', 'result_count', 'lead_to_purchase', 'opportunity_to_purchase', 'appraisals_generated', 'cost_per_appraisal', 'appraisal_amount'],
        tasacion: ['reservations', 'sales', 'sale_amount', 'cost_per_reservation', 'cost_per_sale', 'cost_per_result', 'result_count', 'roas', 'estimated_roi', 'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale'],
        exposicion: ['reservations', 'sales', 'sale_amount', 'purchases', 'cost_per_reservation', 'cost_per_sale', 'cost_per_purchase', 'cost_per_result', 'result_count', 'roas', 'estimated_roi', 'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale', 'lead_to_purchase', 'opportunity_to_purchase', 'appraisals_generated', 'cost_per_appraisal', 'appraisal_amount'],
        branding: ['reservations', 'sales', 'sale_amount', 'purchases', 'cost_per_reservation', 'cost_per_sale', 'cost_per_purchase', 'cost_per_opportunity', 'cost_per_result', 'result_count', 'roas', 'estimated_roi', 'opportunity_to_reservation', 'reservation_to_sale', 'lead_to_sale', 'lead_to_purchase', 'opportunity_to_purchase', 'appraisals_generated', 'cost_per_appraisal', 'appraisal_amount'],
        otros: ['appraisals_generated', 'cost_per_appraisal', 'appraisal_amount'],
        all: ['appraisals_generated', 'cost_per_appraisal', 'appraisal_amount'],
    };

    return !(hiddenByContext[presentationCampaignContext(context)] || []).includes(key);
}

function captureCampaignTableScrollPositions() {
    const root = document.getElementById('campaignTables');
    if (!root) {
        return new Map();
    }

    return new Map([...root.querySelectorAll('[data-table-wrap]')]
        .map((element) => [element.dataset.tableWrap, element.scrollLeft]));
}

function restoreCampaignTableScrollPositions(positions) {
    const root = document.getElementById('campaignTables');
    if (!root || !(positions instanceof Map)) {
        return;
    }

    root.querySelectorAll('[data-table-wrap]').forEach((element) => {
        const key = element.dataset.tableWrap;
        if (positions.has(key)) {
            element.scrollLeft = positions.get(key);
        }
    });
}

function setDefaultDates() {
    const period = currentMonthPeriod();
    document.getElementById('startDate').value = period.start;
    document.getElementById('endDate').value = period.end;
}

function populatePeriodPreset() {
    const select = document.getElementById('periodPreset');
    if (!select) {
        return;
    }

    const options = [
        { value: 'last_30_days', label: 'Últimos 30 días' },
        { value: 'current_month', label: 'Mes actual' },
        { value: 'current_year', label: 'Año actual' },
        ...monthPresetOptions(),
        { value: 'custom', label: 'Personalizado' },
    ];

    select.innerHTML = options.map((option) => `
        <option value="${escapeHtml(option.value)}" data-start="${escapeHtml(option.start || '')}" data-end="${escapeHtml(option.end || '')}">
            ${escapeHtml(option.label)}
        </option>
    `).join('');
    select.value = 'current_month';
}

function applyInitialCampaignPeriod() {
    const query = new URLSearchParams(window.location.search);
    const businessScope = document.getElementById('businessScope');
    const requestedScope = query.get('business_scope');
    if (businessScope && ['hr_motor', 'hr_new_cars', 'hr_renting', 'consolidated'].includes(requestedScope)) {
        businessScope.value = requestedScope;
        currentBusinessScope = businessScope.value;
    } else if (businessScope) {
        businessScope.value = 'consolidated';
        currentBusinessScope = 'consolidated';
    }
    const period = query.get('period');
    const periodMonth = campaignMonthKeyForIdentifier(period);
    let month = periodMonth ? `month_${periodMonth.replace('-', '_')}` : null;
    const explicitDates = /^\d{4}-\d{2}-\d{2}$/.test(query.get('start_date') || '')
        && /^\d{4}-\d{2}-\d{2}$/.test(query.get('end_date') || '');
    const select = document.getElementById('periodPreset');
    if (!select) {
        return;
    }
    if (month && [...select.options].some((option) => option.value === month)) {
        select.value = month;
        applyPeriodPreset(select.value);
    } else if (explicitDates) {
        select.value = 'custom';
        document.getElementById('startDate').value = query.get('start_date');
        document.getElementById('endDate').value = query.get('end_date');
    } else {
        select.value = 'current_month';
        applyPeriodPreset('current_month');
    }
    const source = document.getElementById('campaignDataSource');
    if (source) {
        const explicitSource = query.get('source');
        const hasExplicitSource = query.has('source');
        const hasExplicitPeriod = query.has('period') || query.has('start_date') || query.has('end_date');
        const requestedOperational = explicitSource === 'operational';
        campaignSourceExplicitlySelected = hasExplicitSource;
        source.value = requestedOperational && operationalMonthForSelection()
            ? 'operational'
            : (!hasExplicitSource && !hasExplicitPeriod ? defaultCampaignSourceForCurrentSelection() : 'official');
        if (source.value === 'operational' && document.getElementById('campaignStatus')) {
            document.getElementById('campaignStatus').value = '';
        }
    }
    syncCampaignOperationalSelector();
    consumeCampaignFilterQuery();
}

function consumeCampaignFilterQuery() {
    if (!window.location?.href || !window.history?.replaceState) {
        return;
    }

    const url = new URL(window.location.href);
    ['period', 'start_date', 'end_date', 'source'].forEach((key) => url.searchParams.delete(key));
    window.history.replaceState(null, '', `${url.pathname}${url.search}`);
}

function syncCampaignOperationalSelector() {
    const group = document.getElementById('campaignDataSourceGroup');
    const source = document.getElementById('campaignDataSource');
    const visible = window.reportUserCanViewOperationalCampaigns && Boolean(operationalMonthForSelection());
    if (group) group.hidden = !visible;
    if (source && !visible) source.value = 'official';
}

function defaultCampaignSourceForCurrentSelection() {
    const source = document.getElementById('campaignDataSource');
    if (!source || !window.reportUserCanViewOperationalCampaigns) {
        return 'official';
    }

    const selectedMonth = operationalMonthForSelection();
    const operationalDefaultMonth = campaignMonthKeyForIdentifier(window.campaignOperationalDefaultMonth);

    // The controller only exposes an operational default when a completed run
    // is available. Keep the current natural month as the default period and
    // auto-select operational data only when that same month is available.
    return selectedMonth && selectedMonth === operationalDefaultMonth ? 'operational' : 'official';
}

function operationalMonthForSelection() {
    const selected = document.getElementById('periodPreset')?.value;
    const start = document.getElementById('startDate')?.value || '';
    const end = document.getElementById('endDate')?.value || '';
    const month = start.slice(0, 7);
    const validDates = /^\d{4}-(0[1-9]|1[0-2])-01$/.test(start) && end.startsWith(month + '-')
        && /^\d{4}-\d{2}-\d{2}$/.test(end) && end >= start;
    if (!validDates || !['custom', 'current_month', `month_${month.replace('-', '_')}`].includes(selected)) return null;
    const enabledMonths = window.campaignOperationalEnabledMonths || [];

    return enabledMonths.includes(month) ? month : null;
}

function monthPresetOptions() {
    const formatter = new Intl.DateTimeFormat('es-ES', { month: 'long', year: 'numeric' });
    const lastVisibleMonth = campaignLastVisibleMonth();
    const monthKeys = new Set();

    const firstVisibleMonth = new Date(2026, 0, 1);
    for (let cursor = new Date(lastVisibleMonth); cursor >= firstVisibleMonth; cursor.setMonth(cursor.getMonth() - 1)) {
        monthKeys.add(`${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}`);
    }
    (window.campaignOperationalEnabledMonths || []).forEach((identifier) => {
        const month = campaignMonthKeyForIdentifier(identifier);
        if (month) {
            monthKeys.add(month);
        }
    });

    return [...monthKeys].sort().reverse().map((monthKey) => {
        const [year, monthNumber] = monthKey.split('-').map(Number);
        const month = new Date(year, monthNumber - 1, 1);
        const end = new Date(month.getFullYear(), month.getMonth() + 1, 0);
        const label = formatter.format(month).replace(/^./, (letter) => letter.toUpperCase());

        return {
            value: `month_${month.getFullYear()}_${String(month.getMonth() + 1).padStart(2, '0')}`,
            label,
            start: clampCampaignDate(month),
            end: clampCampaignDate(end),
        };
    });
}

function campaignMonthKeyForIdentifier(identifier) {
    if (typeof identifier !== 'string') {
        return null;
    }

    const aliases = window.campaignOperationalPeriodAliases || {};
    const canonical = aliases[identifier] || identifier.replace(/^(\d{4})_(0[1-9]|1[0-2])$/, '$1-$2');
    return /^\d{4}-(0[1-9]|1[0-2])$/.test(canonical) ? canonical : null;
}

function applyPeriodPreset(value) {
    const startDate = document.getElementById('startDate');
    const endDate = document.getElementById('endDate');

    if (!startDate || !endDate || value === 'custom') {
        return;
    }

    if (value === 'last_30_days') {
        setDefaultDates();
        return;
    }

    if (value === 'current_month') {
        const period = currentMonthPeriod();
        startDate.value = period.start;
        endDate.value = period.end;
        return;
    }

    if (value === 'current_year') {
        const today = reportTodayDate();
        const yearStart = new Date(today.getFullYear(), 0, 1);
        const end = lastCompleteDay();
        startDate.value = clampCampaignDate(yearStart);
        endDate.value = clampCampaignDate(end < yearStart ? yearStart : end);
        return;
    }

    const selected = [...document.querySelectorAll('#periodPreset option')].find((option) => option.value === value);
    if (selected?.dataset.start && selected?.dataset.end) {
        startDate.value = selected.dataset.start;
        endDate.value = selected.dataset.end;
    }
}

function applyCampaignDateBounds() {
    ['startDate', 'endDate'].forEach((id) => {
        const input = document.getElementById(id);

        if (!input) {
            return;
        }

        input.min = campaignPeriodMinDate;
        input.max = campaignPeriodMaxDate;
    });
}

function campaignLastVisibleMonth() {
    const today = lastCompleteDay();

    return today < new Date(2026, 0, 1) ? new Date(2026, 0, 1) : new Date(today.getFullYear(), today.getMonth(), 1);
}

function clampCampaignDate(date) {
    const min = new Date(`${campaignPeriodMinDate}T00:00:00`);
    const max = new Date(`${campaignPeriodMaxDate}T00:00:00`);
    const value = new Date(date);

    if (value < min) {
        return toInputDate(min);
    }

    if (value > max) {
        return toInputDate(max);
    }

    return toInputDate(value);
}

function setLoadingState(isLoading) {
    document.getElementById('loadingMessage')?.classList.toggle('is-hidden', !isLoading);

    if (isLoading) {
        setUpdatedBadge(null, true);
        hideStatusMessage();
    }
}

function setUpdatedBadge(updatedAt = null, isLoading = false, metadata = {}) {
    const badge = document.getElementById('updatedBadge');
    if (!badge) {
        return;
    }

    if (!updatedAt) {
        badge.textContent = isLoading
            ? 'Cargando datos de Salesforce...'
            : 'Actualización del informe no verificada';
        badge.title = isLoading ? '' : 'Falta una dependencia completada o la atribución es anterior a los datos de origen.';
        return;
    }

    const parsedDate = new Date(String(updatedAt).replace(' ', 'T'));
    const label = Number.isNaN(parsedDate.getTime())
        ? String(updatedAt)
        : new Intl.DateTimeFormat('es-ES', {
            dateStyle: 'short',
            timeStyle: 'short',
        }).format(parsedDate);

    badge.textContent = `Datos actualizados: ${label}`;
    badge.title = [
        metadata.salesforce_interests_synced_at ? `Salesforce Interests: ${metadata.salesforce_interests_synced_at}` : null,
        metadata.meta_synced_at ? `Meta Ads: ${metadata.meta_synced_at}` : null,
        metadata.google_synced_at ? `Google Ads: ${metadata.google_synced_at}` : null,
        metadata.attribution_built_at ? `Atribuciones: ${metadata.attribution_built_at}` : null,
        metadata.dataset_generated_at ? `Dataset generado: ${metadata.dataset_generated_at}` : null,
        metadata.dataset_timezone ? `Zona horaria: ${metadata.dataset_timezone}` : null,
    ].filter(Boolean).join('\n');
}

function renderLoadFailure(error) {
    const badge = document.getElementById('updatedBadge');
    if (badge) {
        badge.textContent = 'No se pudieron actualizar los datos de Salesforce';
    }

    campaignRows = [];
    currentRankings = {};
    currentDiagnostics = {};
    currentDiagnosticsKey = '';
    currentCharts = {};

    // A definitive error invalidates the presentation contract. Fail closed until
    // a complete response establishes availability again.
    applyCampaignAvailability({}, null);
    applyAvailabilityControls();
    renderColumnsPopover();
    applyColumnVisibility();

    renderWarnings([]);
    renderKpisState('No se han podido cargar los datos de campañas.');
    renderCharts({});
    renderPlatformComparison([], 'No se han podido cargar los datos de campañas.');
    renderReviewCampaigns([], 'No se han podido cargar los datos de campañas.');
    renderDiagnostics({});
    renderRankings({}, 'No se han podido cargar los datos de campañas.');
    renderCampaignTables([], 'No se han podido cargar los datos de campañas.');
    showStatusMessage(loadErrorMessage(error), 'error');
}

function renderNoCompleteCurrentMonth() {
    campaignRows = [];
    currentRankings = {};
    currentDiagnostics = {};
    currentDiagnosticsKey = '';
    currentCharts = {};
    applyCampaignAvailability({}, null);
    applyAvailabilityControls();
    renderWarnings([]);
    renderKpisState('Aún no existe un día completo del mes actual.');
    renderCharts({});
    renderPlatformComparison([], 'El mes actual todavía no tiene un día completo disponible.');
    renderDiagnostics({});
    renderRankings({}, 'El mes actual todavía no tiene un día completo disponible.');
    renderCampaignTables([], 'El mes actual todavía no tiene un día completo disponible.');
    showStatusMessage('El mes actual todavía no tiene un día completo disponible. Selecciona un periodo cerrado o personalizado.', 'empty');
}

function showStatusMessage(message, type = 'empty') {
    const empty = document.getElementById('emptyMessage');
    if (!empty) {
        return;
    }

    empty.classList.remove('is-error', 'is-empty');
    empty.classList.add(type === 'error' ? 'is-error' : 'is-empty');
    empty.classList.remove('is-hidden');
    empty.textContent = message;
}

function hideStatusMessage() {
    const empty = document.getElementById('emptyMessage');
    if (!empty) {
        return;
    }

    empty.classList.add('is-hidden');
    empty.classList.remove('is-error', 'is-empty');
}

function loadErrorMessage(error) {
    const message = String(error?.message || '').trim();

    if (!message || message.startsWith('Error cargando /informes/campanas/')) {
        return 'Error al cargar datos de campañas.';
    }

    return message;
}

function lastCompleteDay(referenceDate = reportTodayDate()) {
    const date = new Date(referenceDate);
    date.setHours(0, 0, 0, 0);
    date.setDate(date.getDate() - 1);

    return date;
}

function reportTodayDate() {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Europe/Madrid',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const values = Object.fromEntries(parts
        .filter(({ type }) => ['year', 'month', 'day'].includes(type))
        .map(({ type, value }) => [type, Number(value)]));

    return new Date(values.year, values.month - 1, values.day);
}

async function fetchJson(url, fallbackMessage = `Error cargando ${url}`, options = {}) {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal: options.signal,
        cache: options.cache,
    });
    const contentType = response.headers.get('content-type') || '';
    const isJson = contentType.includes('application/json');
    const payload = isJson
        ? await response.json().catch(() => null)
        : await response.text().catch(() => '');

    if (!response.ok) {
        throw new Error(extractApiErrorMessage(payload, fallbackMessage));
    }

    if (isJson) {
        return payload;
    }

    return payload ? JSON.parse(payload) : null;
}

function extractApiErrorMessage(payload, fallbackMessage) {
    if (payload && typeof payload === 'object' && typeof payload.message === 'string') {
        const message = payload.message.trim();

        if (message && message !== 'Server Error') {
            return message;
        }
    }

    if (typeof payload === 'string') {
        const message = payload.trim();

        if (message && message.length <= 180 && !message.startsWith('<')) {
            return message;
        }
    }

    return fallbackMessage;
}

function isAbortError(error) {
    return error?.name === 'AbortError';
}

function setParam(params, key, value) {
    if (value) {
        params.set(key, value);
    }
}

function appendArrayParam(params, key, values) {
    (values || []).forEach((value) => {
        if (value) {
            params.append(`${key}[]`, value);
        }
    });
}

function campaignLabel(row) {
    return row.display_campaign || row.campaign || row.campaign_name || row.campaign_acquired || row.campaign_id || '-';
}

function periodText(period) {
    if (!period) {
        return '-';
    }

    return `${formatDate(period.inicio)} a ${formatDate(period.fin)}`;
}

function toInputDate(date) {
    return [
        date.getFullYear(),
        String(date.getMonth() + 1).padStart(2, '0'),
        String(date.getDate()).padStart(2, '0'),
    ].join('-');
}

function monthKeyFromDate(value) {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function shiftMonthKey(monthKey, offset) {
    if (!monthKey || !offset) {
        return monthKey;
    }

    const [year, month] = monthKey.split('-').map(Number);
    const date = new Date(year, month - 1 + offset, 1);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function monthLabel(row) {
    const date = new Date(row.date || row.metric_date || row.month_key || row.metric_month || row.month || row.date_from || '');
    if (Number.isNaN(date.getTime())) {
        return row.label || '-';
    }

    return new Intl.DateTimeFormat('es-ES', { month: 'short', year: 'numeric' }).format(date);
}

function formatDate(value) {
    if (value === null || value === undefined || value === '' || value === 0 || value === '0') {
        return '-';
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value || '-';
    }

    return new Intl.DateTimeFormat('es-ES', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
}

function formatShortDate(value) {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return value || '-';
    }

    return new Intl.DateTimeFormat('es-ES', { day: '2-digit', month: '2-digit' }).format(date);
}

function formatDateTime(value) {
    // SQL DATETIME values in this diagnostic are stored in UTC without an offset.
    const timestamp = typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(value)
        ? `${value.replace(' ', 'T')}Z` : value;
    const date = timestamp ? new Date(timestamp) : null;
    if (!date || Number.isNaN(date.getTime())) {
        return 'Sin datos';
    }

    return new Intl.DateTimeFormat('es-ES', {
        timeZone: 'Europe/Madrid',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}

function formatNumber(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return 'Sin datos';
    }

    return numberFormatter.format(Number(value));
}

function formatMoney(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return 'Sin datos';
    }

    return moneyFormatter.format(Number(value));
}

function formatPercentRatio(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return 'Sin datos';
    }

    return `${percentFormatter.format(Number(value) * 100)}%`;
}

function formatMultiplier(value) {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return 'Sin datos';
    }

    return multiplierFormatter.format(Number(value));
}

function formatPlatform(value) {
    return platformVisuals[value]?.label || {
        salesforce: 'Salesforce',
    }[value] || value || '-';
}

function formatBusinessScope(value) {
    return {
        hr_motor: 'HR Motor',
        hr_new_cars: 'HR New Cars',
        hr_renting: 'HR Renting',
        consolidated: 'Consolidado',
    }[value] || value || '-';
}

function campaignRowClass(row) {
    const className = platformVisuals[row?.platform]?.className;

    return className ? ` campaign-row--${className}` : '';
}

function formatReviewValue(row) {
    if (typeof row.value === 'string' && /^\d+ \/ \d+$/.test(row.value)) return row.value.split(' / ').map(formatNumber).join(' / ');
    return row.value !== null && row.value !== undefined ? (Number.isFinite(Number(row.value)) ? formatNumber(row.value) : String(row.value)) : 'Sin datos';
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function cellHtml([value, numeric, rawValue, columnKey, expiresAt]) {
    const classes = ['table-cell'];
    if (numeric) {
        classes.push('num');
    }

    const expiry = Number.isFinite(expiresAt) ? ` data-status-expires-at="${expiresAt}"` : '';
    const tooltip = numeric && rawValue !== null && rawValue !== undefined && rawValue !== '' && Number.isFinite(Number(rawValue)) ? value : rawValue;
    return `<td class="${classes.join(' ')}" data-column="${escapeHtml(columnKey)}"${expiry} title="${escapeHtml(tooltip ?? '')}">${escapeHtml(value)}</td>`;
}

// Expire only status cells: no requests, economic work, table rebuild or scroll reset.
function scheduleCurrentStatusExpiry() {
    window.clearTimeout(currentStatusExpiryTimer);
    const now = Date.now();
    let next = Infinity;
    document.querySelectorAll('[data-status-expires-at]').forEach((cell) => {
        const expiry = Number(cell.dataset.statusExpiresAt);
        if (expiry <= now) {
            cell.textContent = 'Estado no actualizado';
            cell.title += ' Verificación caducada: han transcurrido al menos 24 horas.';
            delete cell.dataset.statusExpiresAt;
        } else if (Number.isFinite(expiry)) next = Math.min(next, expiry);
    });
    if (Number.isFinite(next)) currentStatusExpiryTimer = window.setTimeout(scheduleCurrentStatusExpiry, Math.max(1, next - now));
}

function sortedCampaignRows(rows, tableType) {
    const sortState = tableSort[tableType] || tableSort.all;
    const direction = sortState.direction === 'asc' ? 1 : -1;

    return [...(rows || [])].sort((a, b) => {
        if (tableType === 'all' && sortState.key === 'spend') {
            const hasConfirmedCommercialMetric = (row) => ['leads_salesforce', 'opportunities', 'reservations', 'sales', 'purchases']
                .some((key) => Number(row?.[key] || 0) > 0);
            const priority = Number(hasConfirmedCommercialMetric(b)) - Number(hasConfirmedCommercialMetric(a));
            if (priority !== 0) return priority;
        }

        const left = sortState.key === 'current_status' ? currentStatusPresentation(a).text : a[sortState.key];
        const right = sortState.key === 'current_status' ? currentStatusPresentation(b).text : b[sortState.key];

        if (left === null || left === undefined || left === '') {
            return 1;
        }

        if (right === null || right === undefined || right === '') {
            return -1;
        }

        if (typeof left === 'number' || typeof right === 'number') {
            return (Number(left) - Number(right)) * direction;
        }

        return String(left).localeCompare(String(right), 'es', { sensitivity: 'base' }) * direction;
    });
}

function metricBarHtml(label, value, max, formatter, tooltip = null, useLogScale = false) {
    const numericValue = Number(value);
    const hasNumericValue = Number.isFinite(numericValue) && numericValue > 0;
    const denominator = max > 0 ? max : 1;
    const width = useLogScale && hasNumericValue
        ? Math.max(4, (Math.log10(numericValue + 1) / Math.log10(denominator + 1)) * 100)
        : (hasNumericValue ? (numericValue / denominator) * 100 : 0);
    const displayValue = formatter(hasNumericValue || numericValue === 0 ? numericValue : null);

    return `
        <div class="campaign-metric-bar" ${tooltip ? `title="${escapeHtml(tooltip)}" data-tooltip="${escapeHtml(tooltip)}"` : ''}>
            <div>
                <span>${escapeHtml(label)}</span>
                <strong>${escapeHtml(displayValue)}</strong>
            </div>
            <i><b style="width:${Math.min(100, Math.max(0, width))}%"></b></i>
        </div>
    `;
}

function renderColumnsPopover() {
    const root = document.getElementById('columnsPopover');
    if (!root) {
        return;
    }

    root.innerHTML = columnDefinitions.filter((column) => columnAllowedInCurrentView(column.key)).map((column) => {
        const checked = visibleColumns.includes(column.key);
        return `
        <label class="column-option switch-option">
            <input type="checkbox" data-column-toggle="${escapeHtml(column.key)}" ${checked ? 'checked' : ''}>
            <span>${escapeHtml(column.label)}</span>
        </label>
        `;
    }).join('');
}

function renderRankingsPopover() {
    const root = document.getElementById('rankingsPopover');
    if (!root) {
        return;
    }

    root.innerHTML = exposedRankingDefinitions().filter((ranking) => rankingAllowedInContext(ranking.key)).map((ranking) => `
        <label class="column-option switch-option">
            <input type="checkbox" data-ranking-toggle="${escapeHtml(ranking.key)}" ${visibleRankings.includes(ranking.key) ? 'checked' : ''}>
            <span>${escapeHtml(ranking.title)}</span>
        </label>
    `).join('');
}

function renderRankings(rankings, emptyMessage = '') {
    const root = document.getElementById('rankingsGrid');
    if (!root) {
        return;
    }

    currentRankings = rankings || {};
    const context = presentationCampaignContext(currentContext);
    const platformOnlyRankings = ['top_spend', 'top_impressions', 'best_ctr', 'best_cpc'];
    const interestRankings = ['top_leads_salesforce', 'best_cost_per_lead'];
    const visible = exposedRankingDefinitions().filter((ranking) => visibleRankings.includes(ranking.key)
        && rankingAllowedInContext(ranking.key, context)
        && (opportunityMetricsAvailable || platformOnlyRankings.includes(ranking.key)
            || (interestMetricsAvailable && interestRankings.includes(ranking.key))))
        .map((ranking) => ({ ranking, rows: rankingRowsForDisplay(currentRankings[ranking.key] || [], ranking) }))
        .filter(({ rows }) => rows.length > 0);

    if (emptyMessage) {
        root.innerHTML = `<div class="empty-state">${escapeHtml(emptyMessage)}</div>`;
        return;
    }

    root.innerHTML = visible.length
        ? visible.map(({ ranking, rows }) => {
            const max = Math.max(...rows.map((row) => Number(row[ranking.metric] || 0)), 0);
            const body = rows.map((row) => metricBarHtml(
                campaignLabel(row),
                row[ranking.metric],
                max,
                ranking.formatter,
                rankingTooltip(row, ranking),
            )).join('');

            return `
                <article class="card panel">
                    <div class="panel-title compact">
                        <div>
                    <h3>${escapeHtml(ranking.title)}</h3>
                        </div>
                    </div>
                    <div class="campaign-bar-list">${body}</div>
                </article>
            `;
        }).join('')
        : '<div class="empty-state">Sin rankings visibles</div>';
}

function rankingRowsForDisplay(rows, ranking) {
    if (!Array.isArray(rows)) {
        return [];
    }

    if (['best_ctr', 'worst_ctr', 'best_lead_to_opportunity', 'worst_lead_to_opportunity'].includes(ranking.key)) {
        return rows.filter((row) => row[ranking.metric] !== null
            && row[ranking.metric] !== undefined
            && row[ranking.metric] !== ''
            && Number.isFinite(Number(row[ranking.metric])));
    }

    if (ranking.key === 'best_cost_per_sale') {
        return rows.filter((row) => Number(row.sales || 0) > 0 && Number(row.spend || 0) > 0 && Number(row.cost_per_sale || 0) > 0);
    }

    if (ranking.key === 'best_cost_per_purchase') {
        return rows.filter((row) => Number(row.purchases || 0) > 0 && Number(row.spend || 0) > 0 && Number(row.cost_per_purchase || 0) > 0);
    }

    return rows;
}

function rankingTooltip(row, ranking) {
    if (ranking.key !== 'review_campaigns') {
        return null;
    }

    return [row.reason, row.detail, row.metric ? `${row.metric}: ${formatReviewValue(row)}` : null]
        .filter(Boolean)
        .join('\n');
}

function renderDiagnostics(diagnostics) {
    const root = document.getElementById('campaignDiagnostics');
    if (!root) {
        return;
    }

    if (!hasUsefulDiagnostics(diagnostics)) {
        root.innerHTML = '<div class="empty-state">Sin diagnóstico disponible</div>';
        document.getElementById('diagnosticsOpen')?.classList.add('is-hidden');
        return;
    }

    document.getElementById('diagnosticsOpen')?.classList.remove('is-hidden');

    const meta = syncOperationPresentation(diagnostics.meta_sync_operation, diagnostics.last_meta_sync);
    const google = syncOperationPresentation(diagnostics.google_sync_operation, diagnostics.last_google_sync);
    const interest = syncOperationPresentation(diagnostics.interest_sync_operation, diagnostics.last_interest_monthly_sync);
    const entries = [
        ['Meta Ads · última ejecución correcta', meta.value, meta.detail],
        ['Google Ads · última ejecución correcta', google.value, google.detail],
        ['Interests mensuales · última ejecución correcta', interest.value, interest.detail],
        ['Atribución operativa', formatDateTime(diagnostics.last_attribution_build), diagnostics.attribution_month
            ? `Mes ${diagnostics.attribution_month}; cobertura de oportunidades: ${diagnostics.attribution_coverage?.opportunity_complete ? 'completa' : 'parcial'}.`
            : 'Sin run de atribución completado.'],
        ['Filas Meta', formatNumber(diagnostics.meta_metric_rows)],
        ['Filas Google Ads', formatNumber(diagnostics.google_metric_rows)],
    ];

    root.innerHTML = entries.map(([label, value, detail]) => `
        <div class="diagnostic-item">
            <span>${escapeHtml(label)}</span>
            <strong>${escapeHtml(value)}</strong>
            ${detail ? `<small>${escapeHtml(detail)}</small>` : ''}
        </div>
    `).join('');
}

function hasUsefulDiagnostics(diagnostics = {}) {
    if (!diagnostics || typeof diagnostics !== 'object') {
        return false;
    }

    const hasPositiveCount = ['meta_metric_rows', 'google_metric_rows', 'salesforce_leads_with_campaign_period',
        'valid_candidate_leads', 'built_attributions', 'platform_campaigns', 'crossed_campaigns']
        .some((key) => Number.isFinite(Number(diagnostics[key])) && Number(diagnostics[key]) > 0);
    const hasDate = ['last_meta_sync', 'last_google_sync', 'last_interest_monthly_sync', 'last_attribution_build']
        .some((key) => diagnostics[key] !== null && diagnostics[key] !== undefined && diagnostics[key] !== '' && diagnostics[key] !== 0 && diagnostics[key] !== '0');
    const hasOperationEvidence = ['meta_sync_operation', 'google_sync_operation', 'interest_sync_operation']
        .some((key) => ['verified_at', 'last_attempt_status'].some((field) => {
            const value = diagnostics[key]?.[field];
            return value !== null && value !== undefined && value !== '';
        }));

    return hasPositiveCount || hasDate || hasOperationEvidence;
}

function syncOperationPresentation(operation, metricSyncedAt, now = Date.now()) {
    const verifiedAt = operation?.verified_at;
    const verifiedTime = typeof verifiedAt === 'string' ? Date.parse(verifiedAt) : NaN;
    const verified = Number.isFinite(verifiedTime) && verifiedTime <= now;
    const old = verified && now - verifiedTime > 36 * 60 * 60 * 1000;
    const status = {
        success: 'correcto', failed: 'fallido', queued: 'en cola', running: 'en curso',
        skipped: 'omitido', unknown: 'no concluyente',
    }[operation?.last_attempt_status] || 'sin registro operacional';

    return {
        value: verified ? `${formatDateTime(verifiedAt)}${old ? ' · Antigua' : ''}` : 'Sin ejecución verificada',
        detail: `Último intento: ${status}. Último dato de métricas: ${formatDateTime(metricSyncedAt)}.`,
    };
}

function renderCampaignTables(rows, emptyMessage = null) {
    const root = document.getElementById('campaignTables');
    if (!root) {
        return;
    }

    const context = presentationCampaignContext(currentContext);
    const titleMap = {
        venta: ['Detalle de campañas', ''],
        tasacion: ['Detalle de campañas', ''],
        exposicion: ['Detalle de campañas', ''],
        branding: ['Detalle de campañas', ''],
        otros: ['Detalle de campañas', ''],
        all: ['Detalle de campañas', ''],
    };
    const [title, subtitle] = titleMap[context] || titleMap.all;

    const detail = advertisingDetailRows(rows || []);
    const visibleRows = detail.rows;
    root.innerHTML = renderCampaignTable(context, title, subtitle, visibleRows, emptyMessage);
    scheduleCurrentStatusExpiry();
    renderColumnsPopover();
    applyColumnVisibility();
    applyAvailabilityControls();
}

function renderCampaignTable(tableType, title, subtitle, rows, emptyMessage = null) {
    const columns = activeColumns(tableType);
    const sortedRows = sortedCampaignRows(rows, tableType);
    const emptyColspan = Math.max(columns.length, 1);
    const headers = columns.map((column) => `
        <th data-column="${escapeHtml(column.key)}" ${column.numeric ? 'class="num"' : ''} data-sortable="true" data-key="${escapeHtml(column.key)}">
            ${escapeHtml(column.label)}
        </th>
    `).join('');
    const body = sortedRows.length
        ? sortedRows.map((row) => `
            <tr class="campaign-row${campaignRowClass(row)}"${row.platform ? ` data-platform="${escapeHtml(row.platform)}"` : ''}>
                ${columns.map((column) => {
                    const formatter = column.formatter || ((value) => value);
                    const status = column.key === 'current_status' ? currentStatusPresentation(row) : null;
                    const cost = column.formatter === formatMoney
                        ? detailMoneyPresentation(row[column.key], row, column.key, formatMoney) : null;
                    return cellHtml([
                        status
                            ? status.text
                            : cost
                                ? cost.text
                                : formatter(row[column.key], row),
                        column.numeric,
                        status
                            ? status.tooltip
                            : cost
                                ? cost.tooltip
                                : row[column.key],
                        column.key,
                        status?.expiresAt,
                    ]);
                }).join('')}
            </tr>
        `).join('')
        : `<tr><td colspan="${emptyColspan}">${escapeHtml(emptyMessage || 'No hay campañas para los filtros seleccionados.')}</td></tr>`;

    return `
        <article class="card panel campaign-table-card">
            <div class="panel-title compact">
                <div>
                    <h2>${escapeHtml(title)}</h2>
                    ${subtitle ? `<div class="small">${escapeHtml(subtitle)}</div>` : ''}
                </div>
                <div class="campaign-table-actions">
                    <div class="columns-menu">
                        <button type="button" class="main-tab" id="columnsToggle">Filtro</button>
                        <div class="columns-popover card is-hidden" id="columnsPopover"></div>
                    </div>
                </div>
            </div>
            <div id="campaignDetailBody">
                <div class="table-wrap" data-table-wrap="${escapeHtml(tableType)}">
                    <table data-table-type="${escapeHtml(tableType)}">
                        <thead>
                            <tr>${headers}</tr>
                        </thead>
                        <tbody>
                            ${body}
                        </tbody>
                    </table>
                </div>
            </div>
        </article>
    `;
}

function defaultVisibleColumnKeys() {
    const defaults = columnDefinitions.filter((column) => column.visible).map((column) => column.key);

    return [...new Set([...defaults, ...mandatoryColumnKeys])];
}

function loadVisibleColumns() {
    return defaultVisibleColumnKeys();
}

function persistVisibleColumns() {
    // Column visibility lives only for the current page lifecycle.
}
