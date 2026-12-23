import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { advertisingEligibility, advertisingDetailRows, commercialResultDetailRows, hasConfirmedCommercialResult, detailMoneyPresentation, currentStatusPresentation, historicalStatusPresentation, activityMetrics, hasDetailActivity, costDisplay, costDenominators, costPresentation, contiguousChartSegments } from '../../resources/js/reports/campaign-presentation.js';

const money = (value) => new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR' }).format(value);

test('only quantitative activity keeps a detail row; null is never coerced to confirmed zero', () => {
    const empty = Object.fromEntries(activityMetrics.map((key) => [key, 0]));
    assert.equal(hasDetailActivity(empty), false);
    assert.equal(hasDetailActivity({ campaign_status: 'ACTIVE', spend: null }), false);
    for (const key of activityMetrics) {
        assert.equal(hasDetailActivity({ ...empty, [key]: 1 }), true, key);
    }
    assert.equal(hasDetailActivity({ campaign_status: 'PAUSED', spend: 100 }), true);
    assert.equal(hasDetailActivity({ spend: 0, leads_salesforce: 1 }), true);
    assert.equal(hasDetailActivity({ spend: -1 }), true);
    assert.equal(hasDetailActivity({ spend: 'invalid' }), false);
});

test('commercial result detail keeps only confirmed positive result metrics', () => {
    const rows = [
        { campaign_name: 'Interest', leads_salesforce: 1 },
        { campaign_name: 'Opportunity', opportunities: '2' },
        { campaign_name: 'Reservation', reservations: 1 },
        { campaign_name: 'Sale', sales: 1 },
        { campaign_name: 'Purchase', purchases: 1 },
        { campaign_name: 'Zero', sales: 0, purchases: null },
        { campaign_name: 'Unknown', sales: 'pending', purchases: undefined },
    ];

    assert.equal(hasConfirmedCommercialResult(rows[0]), true);
    assert.equal(hasConfirmedCommercialResult(rows.at(-2)), false);
    assert.deepEqual(commercialResultDetailRows(rows).map((row) => row.campaign_name), [
        'Interest', 'Opportunity', 'Reservation', 'Sale', 'Purchase',
    ]);
});

test('platform-only recovery never renders Interest-dependent columns or platform comparison values', () => {
    vm.runInContext("platformOnlyMode = true; visibleColumns = columnDefinitions.map((column) => column.key);", sandbox);
    const columns = Array.from(vm.runInContext("activeColumns('all').map((column) => column.key)", sandbox));
    for (const dependent of ['leads_salesforce', 'opportunities', 'reservations', 'sales', 'cost_per_lead', 'roas']) {
        assert.ok(!columns.includes(dependent), dependent);
    }
    const card = vm.runInContext("platformComparisonCardHtml({platform: 'meta', spend: 10, impressions: 20, clicks: 2, ctr: 0.1, cpc: 5}, 10, 0, 0, 0)", sandbox);
    assert.ok(card.includes('Impresiones'));
    assert.ok(!card.includes('Intereses Salesforce'));
    vm.runInContext('platformOnlyMode = false;', sandbox);
});

test('costs distinguish zero, positive, zero denominator, unknown source and not applicable', () => {
    for (const [key, denominator] of Object.entries(costDenominators)) {
        assert.equal(costDisplay(0, { spend: 0, [denominator]: 1 }, key, money), money(0));
        assert.equal(costDisplay(100, { spend: 100, [denominator]: 1 }, key, money), money(100));
        assert.equal(costDisplay(null, { spend: 100, [denominator]: 0 }, key, money), 'No calculable');
        assert.equal(costDisplay(null, { spend: 100 }, key, money), 'No calculable');
        assert.equal(costDisplay(null, { spend: null, [denominator]: 1 }, key, money), 'Sin datos');
        assert.equal(costDisplay(null, { campaign_source_type: 'salesforce_campaign_without_spend' }, key, money), 'No aplica');
    }
});

// Execute the real dashboard rendering and sorting functions without a browser or network.
const source = fs.readFileSync(new URL('../../resources/js/reports/campaigns-dashboard.js', import.meta.url), 'utf8');
const root = { innerHTML: '' };
const sandbox = {
    Intl, URLSearchParams, advertisingEligibility, advertisingDetailRows, commercialResultDetailRows, detailMoneyPresentation, currentStatusPresentation, historicalStatusPresentation, hasDetailActivity, costDisplay, costDenominators, costPresentation, contiguousChartSegments,
    localStorage: { getItem: () => null },
    document: { addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] },
    window: { reportUserCanExport: true, reportUserCanAudit: true, reportUserIsAdmin: true, reportUserIsDirector: false, clearTimeout() {}, setTimeout: () => 0 },
};
vm.createContext(sandbox);
vm.runInContext(source.replace(/^import .*;\r?\n/, ''), sandbox);

const createDashboardSandbox = (document) => {
    const isolated = { ...sandbox, document, window: { ...sandbox.window } };
    vm.createContext(isolated);
    vm.runInContext(source.replace(/^import .*;\r?\n/, ''), isolated);
    return isolated;
};

// Existing presentation fixtures exercise the HR Motor commercial contract;
// the page-level default is covered separately as Consolidado below.
vm.runInContext("currentBusinessScope = 'hr_motor';", sandbox);

test('October deep link applies explicit period once and removes it from the page URL', () => {
    const select = { value: 'last_30_days', options: [{ value: 'month_2026_10', dataset: { start: '2026-10-01', end: '2026-10-31' } }] };
    const start = { value: '' };
    const end = { value: '' };
    const elements = { periodPreset: select, startDate: start, endDate: end };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => elements[id] || null,
        querySelectorAll: (selector) => selector === '#periodPreset option' ? select.options : [],
    });
    const urls = [];
    isolated.URL = URL;
    isolated.window.campaignOperationalPeriodAliases = { october_2026: '2026-10' };
    isolated.window.location = { href: 'https://example.test/informes/campanas?period=october_2026', search: '?period=october_2026' };
    isolated.window.history = { replaceState: (_state, _title, url) => urls.push(url) };

    vm.runInContext('applyInitialCampaignPeriod()', isolated);
    assert.equal(select.value, 'month_2026_10');
    assert.equal(start.value, '2026-10-01');
    assert.equal(end.value, '2026-10-31');
    assert.match(vm.runInContext('currentFilters()', isolated), /start_date=2026-10-01&end_date=2026-10-31/);
    assert.equal(urls.at(-1), '/informes/campanas');
});

test('November operational deep link retains its source in memory and returns to official outside the month', () => {
    const select = { value: 'last_30_days', options: [{ value: 'month_2026_11', dataset: { start: '2026-11-01', end: '2026-11-12' } }] };
    const sourceSelect = { value: 'official' };
    const sourceGroup = { hidden: true };
    const elements = { periodPreset: select, startDate: { value: '' }, endDate: { value: '' },
        campaignDataSource: sourceSelect, campaignDataSourceGroup: sourceGroup };
    const isolated = createDashboardSandbox({ addEventListener() {},
        getElementById: (id) => elements[id] || null,
        querySelectorAll: (selector) => selector === '#periodPreset option' ? select.options : [],
    });
    isolated.URL = URL;
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-11'];
    isolated.window.campaignOperationalPeriodAliases = { november_2026: '2026-11' };
    isolated.window.location = { href: 'https://example.test/informes/campanas?period=november_2026&source=operational',
        search: '?period=november_2026&source=operational' };
    const urls = [];
    isolated.window.history = { replaceState: (_state, _title, url) => urls.push(url) };

    vm.runInContext('applyInitialCampaignPeriod()', isolated);
    assert.equal(select.value, 'month_2026_11');
    assert.equal(sourceSelect.value, 'operational');
    assert.equal(sourceGroup.hidden, false);
    assert.match(vm.runInContext('currentFilters()', isolated), /source=operational&start_date=2026-11-01&end_date=2026-11-12/);
    elements.startDate.value = '2026-09-01';
    elements.endDate.value = '2026-09-30';
    vm.runInContext('syncCampaignOperationalSelector()', isolated);
    assert.equal(sourceSelect.value, 'official');
    assert.equal(urls.at(-1), '/informes/campanas');
});

test('recovery mode remains technical state without a permanent public alert, while unavailable platforms stay visible', () => {
    const warnings = {innerHTML: '', insertAdjacentHTML(_position, html) { this.innerHTML += html; }};
    sandbox.document.getElementById = (id) => id === 'warnings' ? warnings : null;
    vm.runInContext("renderWarnings(['Modo de recuperación: se muestran exclusivamente métricas nativas de plataforma con cobertura verificada. Interests, Opportunities, atribución y conversiones atribuidas permanecen bloqueados hasta publicar una generación certificada.'], {platforms: {meta: {status: 'available'}, google_ads: {status: 'available'}}})", sandbox);
    assert.equal(warnings.innerHTML, '');

    vm.runInContext("renderWarnings([], {platforms: {meta: {status: 'blocked', reason: 'Sin cobertura verificable.'}, google_ads: {status: 'available'}}})", sandbox);
    assert.match(warnings.innerHTML, /Meta Ads: Sin cobertura verificable\./);
    assert.match(warnings.innerHTML, /campaign-availability-notice/);
    assert.ok(!warnings.innerHTML.includes('is-error'));
});

test('generic operational notices are omitted while actionable availability warnings remain visible', () => {
    const warnings = {innerHTML: '', insertAdjacentHTML(_position, html) { this.innerHTML += html; }};
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => id === 'warnings' ? warnings : null });
    const genericWarnings = [
        'Atribución operativa provisional de 2026-11; no constituye certificación histórica ni sustituye el informe publicado.',
        'Datos operativos provisionales de 2026-11; no constituyen una certificación histórica.',
        'La cobertura de resultados comerciales puede estar incompleta.',
    ];
    vm.runInContext(`renderWarnings(${JSON.stringify(genericWarnings)}, {mode:'operational_provisional'})`, isolated);
    assert.doesNotMatch(warnings.innerHTML, /provisionales/);
    assert.match(warnings.innerHTML, /cobertura de resultados comerciales/);
});

test('real detail rendering preserves valid advertising rows, including zero spend, and escapes campaign names', () => {
    sandbox.document.getElementById = (id) => id === 'campaignTables' ? root : null;
    vm.runInContext('renderColumnsPopover = () => {}; applyColumnVisibility = () => {};', sandbox);
    sandbox.rows = [
        { platform: 'meta', campaign_name: 'EMPTY', spend: 0 },
        { platform: 'meta', campaign_name: '<script>paused</script>', campaign_status_label: 'Inactiva', spend: 100, leads_salesforce: 1, cost_per_result: null, result_count: 0 },
        { platform: 'google_ads', campaign_name: 'ZERO-COST', spend: 0.001, purchases: 100, cost_per_purchase: 0 },
    ];
    const before = JSON.stringify(sandbox.rows);
    vm.runInContext('renderCampaignTables(rows)', sandbox);
    assert.ok(root.innerHTML.includes('EMPTY'));
    assert.ok(root.innerHTML.includes('&lt;script&gt;paused&lt;/script&gt;'));
    assert.ok(!root.innerHTML.includes('Estado actual'));
    assert.ok(root.innerHTML.includes('>—</td>'));
    assert.ok(root.innerHTML.includes(money(0)));
    assert.ok(!root.innerHTML.includes('Export CSV'));
    assert.ok(!root.innerHTML.includes('Auditar atribuciones'));
    assert.match(root.innerHTML, /data-column="business_scope"/);
    assert.match(root.innerHTML, /data-column="business_scope"[\s\S]*?Negocio/);
    assert.doesNotMatch(root.innerHTML, /data-column="platform"/);
    assert.match(root.innerHTML, /campaign-row--meta/);
    assert.equal(JSON.stringify(sandbox.rows), before);
});

test('activating a column rerenders its header and cells from the in-memory rows', () => {
    const isolatedRoot = { innerHTML: '' };
    const isolated = createDashboardSandbox({ getElementById: (id) => id === 'campaignTables' ? isolatedRoot : null, addEventListener() {}, querySelectorAll: () => [] });
    isolated.detailRows = [{ platform: 'meta', campaign_name: 'VISIBLE', spend: 20, sales: 1, impressions: 4 }];

    vm.runInContext("visibleColumns = ['campaign']; renderCampaignTables(detailRows);", isolated);
    assert.equal((isolatedRoot.innerHTML.match(/data-column=\"spend\"/g) || []).length, 0);

    vm.runInContext("visibleColumns = ['campaign', 'spend']; renderCampaignTables(detailRows);", isolated);
    assert.ok(isolatedRoot.innerHTML.includes('<th data-column="spend"'));
    assert.equal((isolatedRoot.innerHTML.match(/data-column=\"spend\"/g) || []).length, 2);
});

test('column selector excludes unavailable context columns and keeps available selection states', () => {
    const popover = { innerHTML: '' };
    const isolated = createDashboardSandbox({ getElementById: (id) => id === 'columnsPopover' ? popover : null, addEventListener() {}, querySelectorAll: () => [] });
    vm.runInContext("currentContext = 'all'; platformOnlyMode = false; opportunityMetricsAvailable = true; visibleColumns = ['campaign', 'spend']; renderColumnsPopover();", isolated);

    assert.equal((popover.innerHTML.match(/data-column-toggle=\"appraisals_generated\"/g) || []).length, 0);
    const available = popover.innerHTML.match(/<input[^>]+data-column-toggle=\"campaign\"[^>]*>/)?.[0] || '';
    assert.match(available, /checked/);
    assert.match(popover.innerHTML, /data-column-toggle=\"spend\"[^>]*checked/);

    vm.runInContext("visibleColumns = ['campaign']; renderColumnsPopover();", isolated);
    assert.match(popover.innerHTML, /data-column-toggle=\"spend\"/);
    assert.doesNotMatch(popover.innerHTML.match(/<input[^>]+data-column-toggle=\"spend\"[^>]*>/)?.[0] || '', /checked/);
});

test('column selector restores columns when availability returns and rejects manipulated unavailable events', () => {
    const listeners = {};
    const popover = { innerHTML: '' };
    const isolated = createDashboardSandbox({
        getElementById: (id) => id === 'columnsPopover' ? popover : null,
        addEventListener: (type, handler) => { listeners[type] = handler; },
        querySelectorAll: () => [],
    });
    vm.runInContext("currentBusinessScope = 'hr_motor'; currentContext = 'all'; visibleColumns = ['campaign']; opportunityMetricsAvailable = false; renderColumnsPopover();", isolated);
    assert.doesNotMatch(popover.innerHTML, /data-column-toggle=\"opportunities\"/);

    vm.runInContext("opportunityMetricsAvailable = true; renderColumnsPopover();", isolated);
    assert.match(popover.innerHTML, /data-column-toggle=\"opportunities\"/);

    class FakeHTMLInputElement {}
    isolated.HTMLInputElement = FakeHTMLInputElement;
    const manipulated = new FakeHTMLInputElement();
    manipulated.dataset = { columnToggle: 'opportunities' };
    manipulated.checked = true;
    manipulated.matches = (selector) => selector === '[data-column-toggle]';
    vm.runInContext("opportunityMetricsAvailable = false; visibleColumns = ['campaign']; bindColumns();", isolated);
    listeners.change({ target: manipulated });
    assert.equal(manipulated.checked, false);
    assert.deepEqual(Array.from(vm.runInContext('visibleColumns', isolated)), ['campaign']);
    assert.doesNotMatch(popover.innerHTML, /data-column-toggle=\"opportunities\"/);
});

test('a real checkbox change rerenders the table and retains its natural scroll', () => {
    class FakeHTMLElement {}
    class FakeHTMLInputElement extends FakeHTMLElement {}
    const listeners = {};
    const wrap = { dataset: { tableWrap: 'all' }, scrollLeft: 37 };
    const isolatedRoot = {
        innerHTML: '',
        querySelectorAll: (selector) => selector === '[data-table-wrap]' ? [wrap] : [],
    };
    const popover = { innerHTML: '', classList: { contains: () => false, remove() {} } };
    const isolated = createDashboardSandbox({
        getElementById: (id) => id === 'campaignTables' ? isolatedRoot : id === 'columnsPopover' ? popover : null,
        addEventListener: (type, handler) => { listeners[type] = handler; },
        querySelectorAll: () => [],
    });
    isolated.HTMLElement = FakeHTMLElement;
    isolated.HTMLInputElement = FakeHTMLInputElement;
    isolated.localStorage = { getItem: () => null, setItem() {} };
    vm.runInContext('campaignRows = [{ platform: "meta", campaign_name: "VISIBLE", spend: 20, sales: 1 }, { platform: "meta", campaign_name: "HIDDEN", spend: 20, sales: 0 }]; currentContext = "all"; visibleColumns = ["campaign"]; renderCampaignTables(campaignRows); bindColumns();', isolated);
    assert.ok(isolatedRoot.innerHTML.includes('VISIBLE'));
    assert.ok(isolatedRoot.innerHTML.includes('HIDDEN'));

    const enable = new FakeHTMLInputElement();
    enable.dataset = { columnToggle: 'spend' };
    enable.matches = (selector) => selector === '[data-column-toggle]';
    enable.checked = true;
    listeners.change({ target: enable });
    assert.ok(isolatedRoot.innerHTML.includes('<th data-column="spend"'));
    assert.ok(isolatedRoot.innerHTML.includes('HIDDEN'));
    assert.ok(!isolatedRoot.innerHTML.includes('data-table-scroll-proxy'));
    assert.equal(wrap.scrollLeft, 37);

    const disable = new FakeHTMLInputElement();
    disable.dataset = { columnToggle: 'spend' };
    disable.matches = (selector) => selector === '[data-column-toggle]';
    disable.checked = false;
    listeners.change({ target: disable });
    assert.ok(!isolatedRoot.innerHTML.includes('<th data-column="spend"'));
    assert.ok(isolatedRoot.innerHTML.includes('HIDDEN'));
    assert.equal(wrap.scrollLeft, 37);
});

test('sorting, context columns and incomplete monthly costs retain their contracts', () => {
    assert.equal(vm.runInContext('numericChartValue(null)', sandbox), null);
    assert.equal(vm.runInContext('numericChartValue(0)', sandbox), 0);
    const chart = vm.runInContext("grafanaMetricChartHtml([{spend: 100, result_count: 0, cost_per_result: null}], {key: 'cost_per_result', label: 'Coste', formatter: formatMoney})", sandbox);
    assert.ok(chart.includes('No calculable'));
    assert.ok(!chart.includes('<polyline'));
    const originChart = vm.runInContext("grafanaMetricChartHtml([{campaign_source_type: 'salesforce_origin', spend: 0, result_count: 1, cost_per_result: 0}], {key: 'cost_per_result', label: 'Coste', formatter: formatMoney})", sandbox);
    assert.ok(originChart.includes('Sin datos'));
    assert.ok(!originChart.includes('<polyline'));
    assert.ok(!originChart.includes('class="grafana-point-dot '));
    assert.equal(vm.runInContext("columnAllowedInContext('cost_per_result', 'venta')", sandbox), false);
    assert.equal(vm.runInContext("columnAllowedInContext('cost_per_result', 'tasacion')", sandbox), false);
    assert.equal(vm.runInContext("columnAllowedInContext('cost_per_result', 'all')", sandbox), false);
    assert.equal(vm.runInContext('monthlyCostPerResultForRow({ spend: 100, sales: 0, purchases: 0 })', sandbox), null);
    assert.equal(vm.runInContext('monthlyCostPerResultForRow({ spend: 0, sales: 1, purchases: 0 })', sandbox), 0);
    assert.equal(vm.runInContext("sortedCampaignRows([{spend: 1}, {spend: 2}], 'all')[0].spend", sandbox), 2);
});

test('historical labels are presented only with platform evidence, without inferring from interests', () => {
    for (const [platform, field, state, label, expected] of [
        ['meta', 'campaign_effective_status', 'ACTIVE', 'Activa', 'Activa (histórico)'],
        ['meta', 'campaign_effective_status', 'PAUSED', 'Inactiva', 'Inactiva (histórico)'],
        ['meta', 'campaign_effective_status', 'DELETED', 'Inactiva', 'Inactiva (histórico)'],
        ['google_ads', 'campaign_status', 'ENABLED', 'Activa', 'Activa (histórico)'],
        ['google_ads', 'campaign_status', 'PAUSED', 'Inactiva', 'Inactiva (histórico)'],
        ['google_ads', 'campaign_status', 'REMOVED', 'Inactiva', 'Inactiva (histórico)'],
    ]) {
        sandbox.statusRow = { campaign_name: 'SYNTHETIC', platform, [field]: state, campaign_status_label: label };
        const before = JSON.stringify(sandbox.statusRow);
        const html = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [statusRow])", sandbox);
        assert.equal(historicalStatusPresentation(sandbox.statusRow).text, expected);
        assert.ok(!html.includes('Estado actual'));
        assert.ok(!html.includes('(histórico)</td>'));
        assert.equal(JSON.stringify(sandbox.statusRow), before);
    }
    for (const row of [
        { platform: 'meta', campaign_status_label: 'Inactiva', leads_salesforce: 3 },
        { platform: 'meta', campaign_status_label: null, leads_salesforce: 3 },
        { platform: 'google_ads', campaign_status: 'UNKNOWN', campaign_status_label: 'Inactiva' },
        { platform: 'google_ads', campaign_status: 'ENABLED', campaign_status_label: null },
        { platform: 'salesforce', campaign_status_label: 'Activa', leads_salesforce: 1 },
        { platform: 'meta', campaign_source_type: 'salesforce_origin', campaign_effective_status: 'ACTIVE', campaign_status_label: 'Activa' },
        { platform: 'salesforce', campaign_source_type: 'salesforce_campaign_without_spend', leads_salesforce: 1 },
        {},
    ]) {
        assert.equal(historicalStatusPresentation(row).text, 'Estado no disponible');
    }
});

test('only explicit provider campaign states admit the backend historical label', () => {
    const platforms = [
        ['meta', 'campaign_effective_status', ['ACTIVE', 'PAUSED', 'DELETED', 'ARCHIVED', 'IN_PROCESS', 'WITH_ISSUES']],
        ['google_ads', 'campaign_status', ['ENABLED', 'PAUSED', 'REMOVED']],
    ];
    for (const [platform, field, recognized] of platforms) {
        for (const state of recognized) {
            for (const label of ['Activa', 'Inactiva']) {
                const row = { platform, [field]: state, campaign_status_label: label };
                const before = JSON.stringify(row);
                assert.equal(historicalStatusPresentation(row).text, `${label} (histórico)`);
                assert.equal(JSON.stringify(row), before);
            }
        }
        const otherPlatformStates = platform === 'meta' ? ['ENABLED', 'REMOVED'] : ['ACTIVE', 'DELETED', 'ARCHIVED', 'WITH_ISSUES'];
        for (const state of [null, undefined, '', 'UNKNOWN', 'UNSPECIFIED', 'FUTURE_STATE', 'not-a-state',
            '<script>alert(1)</script>', 'paused', ' PAUSED ', 'PAUSED\n', 0, 1, true, {}, ['PAUSED'], ...otherPlatformStates]) {
            for (const label of ['Activa', 'Inactiva']) {
                sandbox.invalidStatusRow = { platform, [field]: state, campaign_status_label: label };
                assert.equal(historicalStatusPresentation(sandbox.invalidStatusRow).text, 'Estado no disponible');
                const html = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [invalidStatusRow])", sandbox);
                assert.ok(!html.includes('Estado actual'));
                assert.ok(!html.includes('>Inactiva (histórico)<'));
                assert.ok(!html.includes('>Activa (histórico)<'));
                assert.ok(!html.includes('<script>'));
            }
        }
        for (const source of ['salesforce_campaign_without_spend', 'salesforce_origin']) {
            assert.equal(historicalStatusPresentation({ platform, [field]: recognized[0], campaign_status_label: 'Activa', campaign_source_type: source }).text, 'Estado no disponible');
        }
    }
});

test('Salesforce origin zeros and incomplete investment never become verified zero costs', () => {
    for (const key of Object.keys(costDenominators)) {
        const denominator = costDenominators[key];
        for (const value of [null, 0, 25]) {
            assert.equal(costDisplay(value, { campaign_source_type: 'salesforce_origin', spend: 0, [denominator]: 2 }, key, money), 'Sin datos');
            assert.equal(costDisplay(value, { campaign_source_type: 'salesforce_campaign_without_spend', spend: 0, [denominator]: 2 }, key, money), 'No aplica');
        }
        assert.equal(costDisplay(0, { spend: null, [denominator]: 1 }, key, money), 'Sin datos');
        assert.equal(costDisplay(0, { spend: 0, [denominator]: 0 }, key, money), 'No calculable');
        assert.equal(costDisplay(-5, { spend: -10, [denominator]: 2 }, key, money), money(-5));
    }
});

test('cost explanations match zero divisors, unavailable investment and inapplicable metrics', () => {
    vm.runInContext('interestMetricsAvailable = true; opportunityMetricsAvailable = true;', sandbox);
    assert.match(costPresentation(null, { spend: 20, sales: 0 }, 'cost_per_sale', money).tooltip, /Divisor cero/);
    assert.match(costPresentation(0, { spend: null, sales: 1 }, 'cost_per_sale', money).tooltip, /Inversión desconocida/);
    assert.match(costPresentation(0, { campaign_source_type: 'salesforce_origin' }, 'cost_per_sale', money).tooltip, /sin inversión publicitaria verificable/);
    assert.match(costPresentation(null, { campaign_source_type: 'salesforce_campaign_without_spend' }, 'cost_per_sale', money).tooltip, /Métrica no aplicable/);
    sandbox.tooltipRow = { spend: 10, sales: 0, cost_per_sale: null };
    const html = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [tooltipRow])", sandbox);
    assert.ok(html.includes('title="Divisor cero:'));
});

test('real charts split at gaps while preserving zero, negatives and terminal null', () => {
    const render = (values) => {
        sandbox.chartRows = values.map((value, index) => ({ date: '2026-0' + (index + 1) + '-01', spend: value }));
        return vm.runInContext("grafanaMetricChartHtml(chartRows, {key: 'spend', label: 'Inversión', className: 'spend', formatter: formatMoney})", sandbox);
    };
    const gap = render([10, null, 20]);
    const lines = [...gap.matchAll(/<polyline[^>]*points="([^"]*)"/g)].map((match) => match[1]);
    assert.equal(lines.length, 2);
    assert.ok(lines.every((points) => !points.includes(' ')), 'isolated months must not be connected');
    assert.equal((gap.match(/class="grafana-point-dot /g) || []).length, 2);
    assert.ok(!render([null, null, null]).includes('<polyline'));
    assert.match(render([10, null]), /grafana-panel-value">Sin datos/);
    const signed = render([-10, 0, 20]);
    assert.equal((signed.match(/<polyline/g) || []).length, 1);
    assert.equal((signed.match(/class="grafana-point-dot /g) || []).length, 3);
    const coordinates = [{value: -1}, {value: 0}, {value: null}, {value: 2}];
    assert.deepEqual(contiguousChartSegments(coordinates).map((segment) => segment.map((p) => p.value)), [[-1, 0], [2]]);
});

test('state selector has compact label while retaining historical option values', () => {
    const blade = fs.readFileSync(new URL('../../resources/views/reports/campaigns/index.blade.php', import.meta.url), 'utf8');
    assert.ok(blade.includes('<label for="campaignStatus">Estado</label>'));
    assert.ok(blade.includes('value="" selected>Todas'));
    assert.ok(blade.includes('value="active">Activas según criterio histórico'));
    assert.ok(blade.includes('value="inactive">Inactivas según criterio histórico'));
    assert.ok(!blade.includes('id="campaignStatusHelp"'));
});


test('advertising eligibility requires verified numeric spend and never infers it from commerce', () => {
    for (const platform of ['meta', 'google_ads']) {
        for (const spend of [1, 0.01, '2.50', '1e2']) assert.equal(advertisingEligibility({platform, spend}).eligible, true);
        assert.equal(advertisingEligibility({platform, spend: 0}).eligible, true);
        for (const spend of [-1, null, undefined, '', ' ', 'bad', '0x10', NaN, Infinity, true, {}, []]) {
            assert.equal(advertisingEligibility({platform, spend, sales: 4, leads_salesforce: 20}).eligible, false);
        }
    }
    assert.equal(advertisingEligibility({platform: 'salesforce', spend: 100}).eligible, false);
    assert.equal(advertisingEligibility({platform: 'meta', campaign_source_type: 'salesforce_origin', spend: 100}).eligible, false);
    const source = [{platform: 'meta', spend: 10}, {platform: 'meta', spend: 0}, {platform: 'google_ads', spend: -1}, {platform: 'salesforce', spend: 100}];
    const before = JSON.stringify(source);
    const detail = advertisingDetailRows(source);
    assert.equal(detail.rows.length, 2);
    assert.equal(detail.excludedTotal, 2);
    assert.deepEqual(detail.excludedByReason, {negative_spend: 1, other_platform: 1});
    assert.equal(JSON.stringify(source), before);
});

test('detail columns ignore legacy campaign preferences while preserving the in-memory defaults', () => {
    vm.runInContext('interestMetricsAvailable = true; opportunityMetricsAvailable = true;', sandbox);
    const memory = new Map([['hrmotor_campaign_columns_v5', JSON.stringify(['campaign', 'result_count', 'cost_per_result', 'sales'])], ['unrelated', 'keep']]);
    sandbox.localStorage = {getItem: (key) => memory.get(key) ?? null, setItem: (key, value) => memory.set(key, value)};
    const migrated = Array.from(vm.runInContext('loadVisibleColumns()', sandbox));
    assert.ok(migrated.includes('campaign'));
    assert.ok(migrated.includes('spend'));
    assert.ok(migrated.includes('cost_per_lead'));
    assert.ok(migrated.includes('cost_per_opportunity'));
    assert.ok(!migrated.includes('result_count'));
    assert.equal(memory.get('unrelated'), 'keep');
    assert.ok(memory.has('hrmotor_campaign_columns_v5'));
    memory.set('hrmotor_campaign_columns_v7', JSON.stringify(['campaign']));
    assert.deepEqual(Array.from(vm.runInContext('loadVisibleColumns()', sandbox)), migrated);
    for (const context of ['all', 'tasacion', 'otros']) {
        assert.equal(vm.runInContext(`columnAllowedInContext('cost_per_purchase', '${context}')`, sandbox), true);
    }
    const html = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [{spend: 10, purchases: 2, cost_per_purchase: 5}])", sandbox);
    assert.ok(!html.includes('data-column="result_count"'));
    assert.ok(!html.includes('data-column="cost_per_result"'));
    assert.equal((html.match(/Coste por compra/g) || []).length, 1);
});

test('campaign end date is never a visual column, including legacy preferences', () => {
    const memory = new Map([['hrmotor_campaign_columns_v7', JSON.stringify(['campaign', 'campaign_end_date', 'spend'])]]);
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => id === 'campaignTables' ? { innerHTML: '' } : null,
        querySelectorAll: () => [],
    });
    isolated.localStorage = { getItem: (key) => memory.get(key) ?? null, setItem: (key, value) => memory.set(key, value) };
    vm.runInContext("visibleColumns = loadVisibleColumns(); currentContext = 'all';", isolated);
    assert.ok(!Array.from(vm.runInContext('visibleColumns', isolated)).includes('campaign_end_date'));
    const html = vm.runInContext("renderCampaignTable('all', 'Detalle de campañas', '', [{campaign_name:'A', campaign_end_date:'2026-11-20', spend:10}])", isolated);
    assert.ok(!html.includes('campaign_end_date'));
    assert.ok(!html.includes('Fecha fin de campaña'));
    assert.equal((html.match(/Detalle de campañas/g) || []).length, 1);
});

test('economic closure status is no longer rendered in the campaigns view', () => {
    const blade = fs.readFileSync(new URL('../../resources/views/reports/campaigns/index.blade.php', import.meta.url), 'utf8');
    assert.ok(!blade.includes('investmentClosureStatus'));
    assert.ok(!source.includes('function renderInvestmentClosure'));
});

test('only detail monetary cells use a dash while preserving reasons, valid zeros and negatives', () => {
    assert.equal(detailMoneyPresentation(0, {spend: 0, purchases: 1}, 'cost_per_purchase', money).text, money(0));
    assert.equal(detailMoneyPresentation(-5, {spend: -10, purchases: 2}, 'cost_per_purchase', money).text, money(-5));
    for (const row of [{spend: 10, purchases: 0}, {spend: 10}, {spend: null}, {campaign_source_type: 'salesforce_origin'}, {campaign_source_type: 'salesforce_campaign_without_spend'}]) {
        const display = detailMoneyPresentation(null, row, 'cost_per_purchase', money);
        assert.equal(display.text, '—');
        assert.ok(display.tooltip.length > 0);
    }
    assert.equal(detailMoneyPresentation(null, {}, 'sale_amount', money).text, '—');
    assert.equal(costDisplay(null, {spend: 10, purchases: 0}, 'cost_per_purchase', money), 'No calculable');
});

test('review cards exclude Salesforce but preserve valid zero-spend campaigns', () => {
    const reviewRoot = {innerHTML: ''};
    sandbox.document.getElementById = (id) => id === 'reviewCampaigns' ? reviewRoot : null;
    sandbox.reviewRows = [
        ...Array.from({length: 8}, () => ({platform: 'salesforce', campaign: 'SF-EXCLUDED', spend: 1000})),
        {platform: 'meta', campaign: '<b>paid</b>', spend: 100},
        {platform: 'google_ads', campaign: 'NO-SPEND', spend: 0},
    ];
    const before = JSON.stringify(sandbox.reviewRows);
    vm.runInContext('renderReviewCampaigns(reviewRows)', sandbox);
    assert.ok(!reviewRoot.innerHTML.includes('SF-EXCLUDED'));
    assert.ok(reviewRoot.innerHTML.includes('NO-SPEND'));
    assert.ok(reviewRoot.innerHTML.includes('&lt;b&gt;paid&lt;/b&gt;'));
    assert.equal((reviewRoot.innerHTML.match(/class="review-card"/g) || []).length, 2);
    assert.equal(JSON.stringify(sandbox.reviewRows), before);
});


test('real advertising detail keeps valid advertising rows without displaying exclusion counters', () => {
    const detailRoot = {innerHTML: ''};
    sandbox.document.getElementById = (id) => id === 'campaignTables' ? detailRoot : null;
    sandbox.detailRows = [
        {platform: 'meta', campaign_name: 'SPEND-NO-CONVERSIONS', spend: 20, sales: 0, purchases: 0},
        {platform: 'google_ads', campaign_name: 'PARTIAL', spend: 10, sales: 1, cost_per_purchase: null},
        {platform: 'salesforce', campaign_name: 'SF-HIDDEN', spend: 30},
        {platform: 'meta', campaign_name: 'COMMERCIAL-WITHOUT-SPEND', spend: 0, sales: 4, leads_salesforce: 9},
        {platform: 'meta', campaign_name: 'NEGATIVE', spend: -2},
        {platform: 'google_ads', campaign_name: 'UNKNOWN', spend: null},
    ];
    const before = JSON.stringify(sandbox.detailRows);
    vm.runInContext('renderCampaignTables(detailRows)', sandbox);
    for (const name of ['SPEND-NO-CONVERSIONS', 'PARTIAL', 'COMMERCIAL-WITHOUT-SPEND']) assert.ok(detailRoot.innerHTML.includes(name));
    for (const name of ['SF-HIDDEN', 'NEGATIVE', 'UNKNOWN']) assert.ok(!detailRoot.innerHTML.includes(name));
    assert.ok(!detailRoot.innerHTML.includes('Filas excluidas del detalle publicitario'));
    assert.ok(!detailRoot.innerHTML.includes('inversión negativa:'));
    assert.equal(advertisingDetailRows(sandbox.detailRows).excludedTotal, 3);
    assert.equal(JSON.stringify(sandbox.detailRows), before);
    for (const value of [true, '0x10', [], {}]) {
        assert.equal(detailMoneyPresentation(value, {spend: 10, purchases: 2}, 'cost_per_purchase', money).text, '—');
    }
});

test('campaign detail preserves campaigns without commercial results without changing the dataset', () => {
    const detailRoot = {innerHTML: ''};
    const isolated = createDashboardSandbox({
        getElementById: (id) => id === 'campaignTables' ? detailRoot : null,
        addEventListener() {},
        querySelectorAll: () => [],
    });
    isolated.detailRows = [
        {platform: 'meta', campaign_name: 'RESULT', spend: 10, sales: 1},
        {platform: 'meta', campaign_name: 'NO-RESULT', spend: 10, sales: 0},
    ];
    const before = JSON.stringify(isolated.detailRows);
    vm.runInContext('renderCampaignTables(detailRows)', isolated);
    assert.ok(detailRoot.innerHTML.includes('RESULT'));
    assert.ok(detailRoot.innerHTML.includes('NO-RESULT'));
    assert.equal(JSON.stringify(isolated.detailRows), before);
});

test('campaign detail removes the obsolete selector and keeps the column Filter button', () => {
    const detailRoot = { innerHTML: '' };
    const isolated = createDashboardSandbox({
        getElementById: (id) => id === 'campaignTables' ? detailRoot : null,
        addEventListener() {},
        querySelectorAll: () => [],
    });

    vm.runInContext("renderCampaignTables([{platform: 'meta', campaign_name: 'RESULT', spend: 10, sales: 1}])", isolated);
    assert.doesNotMatch(detailRoot.innerHTML, /campaignDetailFilter|campaign-detail-filter|Con resultados comerciales|Todas las campañas/);
    assert.match(detailRoot.innerHTML, /id="columnsToggle">Filtro<\/button>/);
});

test('campaign presentation keeps conversion arrows and scopes the requested CSS refinements', () => {
    const css = fs.readFileSync(new URL('../../resources/css/reports/leads-dashboard.css', import.meta.url), 'utf8');
    const conversionLabels = Array.from(vm.runInContext("columnDefinitions.filter((column) => column.key.includes('_to_')).map((column) => column.label)", sandbox));

    assert.deepEqual(conversionLabels, [
        'Interés → oportunidad',
        'Oportunidad → reserva',
        'Reserva → venta',
        'Interés → venta',
        'Interés → compra',
        'Oportunidad → compra',
    ]);
    assert.match(css, /\.campaigns-report \.campaign-table-card \.panel-title\s*\{[\s\S]*?margin-bottom:\s*20px;/);
    assert.match(css, /\.campaigns-report \.campaign-table-card table\s*\{[\s\S]*?border-collapse:\s*separate;[\s\S]*?border-spacing:\s*0;/);
    assert.match(css, /\.campaigns-report \.platform-comparison-brand--google img\s*\{[\s\S]*?width:\s*170px;[\s\S]*?height:\s*60px;/);
    assert.match(css, /\.campaigns-report \.platform-comparison-brand--google img\s*\{[\s\S]*?height:\s*60px;/);
    assert.match(css, /\.campaigns-report \.platform-comparison-brand img\s*\{[\s\S]*?height:\s*34px;/);
    assert.match(css, /\.campaigns-report \.filter-group select\s*\{[\s\S]*?border-radius:\s*18px;/);
    assert.doesNotMatch(css, /\.campaigns-report #campaignTables\s*\{[\s\S]*?margin-top:\s*24px;/);
    assert.doesNotMatch(css, /\.campaigns-report \.campaign-detail-filter/);
});

test('Google Ads uses the larger scoped logo while fallback and other logos stay intact', () => {
    const google = vm.runInContext("platformComparisonCardHtml({platform: 'google_ads', spend: 10}, 10, 0, 0, 0)", sandbox);
    const meta = vm.runInContext("platformComparisonCardHtml({platform: 'meta', spend: 10}, 10, 0, 0, 0)", sandbox);
    const chatgpt = vm.runInContext("platformComparisonCardHtml({platform: 'chatgpt', spend: 10}, 10, 0, 0, 0)", sandbox);
    assert.match(google, /\/brand\/google-ads-logo\.png/);
    assert.match(google, /alt="Google Ads"/);
    assert.doesNotMatch(google, /<img[^>]*\bwidth="/);
    assert.doesNotMatch(google, /<img[^>]*\bheight="/);
    assert.match(meta, /\/brand\/meta-logo\.webp/);
    assert.match(meta, /width="126" height="34"/);
    assert.match(meta, /height="34"/);
    assert.match(chatgpt, /\/brand\/chatgpt-logo\.png/);
    assert.match(chatgpt, /width="126" height="34"/);

    const logo = {
        hidden: false,
        complete: true,
        naturalWidth: 0,
        nextElementSibling: { hidden: true },
        addEventListener(_event, handler) { this.errorHandler = handler; },
    };
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [] });
    isolated.logo = logo;
    vm.runInContext('bindPlatformLogoFallbacks({ querySelectorAll: () => [logo] })', isolated, { filename: 'campaigns-dashboard.js' });
    assert.equal(logo.hidden, true);
    assert.equal(logo.nextElementSibling.hidden, false);
});

test('ranking catalog exposes thirteen allowed definitions and blocks hidden ranking events', () => {
    vm.runInContext("currentBusinessScope = 'hr_motor';", sandbox);
    const expectedExposed = [
        'top_spend', 'top_impressions', 'top_leads_salesforce', 'top_opportunities',
        'top_reservations', 'top_sales', 'top_purchases', 'best_ctr', 'best_cpc',
        'best_cost_per_lead', 'best_cost_per_opportunity', 'high_spend_low_conversion',
        'review_tracking',
    ];
    const hidden = [
        'top_sale_amount', 'best_roas', 'worst_ctr', 'worst_cpc',
        'best_lead_to_opportunity', 'worst_lead_to_opportunity', 'best_cost_per_sale',
        'best_cost_per_purchase', 'best_cost_per_result', 'best_lead_to_purchase',
        'worst_cost_per_sale', 'many_leads_few_sales', 'many_leads_few_purchases',
        'review_campaigns', 'boost', 'review', 'stop',
    ];
    assert.deepEqual(Array.from(vm.runInContext('exposedRankingDefinitions().map((ranking) => ranking.key)', sandbox)), expectedExposed);
    assert.deepEqual(Array.from(vm.runInContext('defaultRankingKeys()', sandbox)), expectedExposed.slice(0, 9));

    const popover = { innerHTML: '' };
    const isolated = createDashboardSandbox({
        getElementById: (id) => id === 'rankingsPopover' ? popover : null,
        addEventListener() {},
        querySelectorAll: () => [],
    });
    vm.runInContext("currentBusinessScope = 'hr_motor';", isolated);
    vm.runInContext('renderRankingsPopover()', isolated);
    assert.equal((popover.innerHTML.match(/data-ranking-toggle=/g) || []).length, 13);
    for (const key of hidden) assert.doesNotMatch(popover.innerHTML, new RegExp(`data-ranking-toggle="${key}"`));
    assert.match(popover.innerHTML, /Mejor coste por interés/);
    assert.match(popover.innerHTML, /Revisar tracking/);

    const listeners = {};
    const guarded = createDashboardSandbox({
        getElementById: (id) => id === 'rankingsPopover' ? popover : null,
        addEventListener: (type, handler) => { listeners[type] = handler; },
        querySelectorAll: () => [],
    });
    class FakeHTMLInputElement {}
    guarded.HTMLInputElement = FakeHTMLInputElement;
    const manipulated = new FakeHTMLInputElement();
    manipulated.dataset = { rankingToggle: 'stop' };
    manipulated.checked = true;
    manipulated.matches = (selector) => selector === '[data-ranking-toggle]';
    vm.runInContext("visibleRankings = ['top_spend']; bindRankingSettings();", guarded);
    listeners.change({ target: manipulated });
    assert.equal(manipulated.checked, false);
    assert.deepEqual(Array.from(vm.runInContext('visibleRankings', guarded)), ['top_spend']);
    assert.doesNotMatch(popover.innerHTML, /data-ranking-toggle="stop"/);
});


test('current status uses independent metadata, expires at 24 hours and never falls back to history', () => {
    const now = Date.parse('2026-10-25T12:00:00Z');
    const row = { platform: 'meta', campaign_status_label: 'Activa', current_status: {
        availability: 'fresh', label: 'Pausada', raw_status: 'PAUSED', verified_at: '2026-10-24T12:00:01Z',
    }};
    assert.equal(currentStatusPresentation(row, now).text, 'Pausada');
    assert.match(currentStatusPresentation(row, now).tooltip, /Europe\/Madrid/);
    assert.match(currentStatusPresentation(row, now).tooltip, /filtro conserva/);
    assert.equal(currentStatusPresentation(row, now + 1000).text, 'Estado no actualizado');
    row.current_status.availability = 'unavailable';
    assert.equal(currentStatusPresentation(row, now).text, 'Estado no disponible');
    row.current_status.availability = 'stale';
    assert.equal(currentStatusPresentation(row, now).text, 'Estado no actualizado');
    assert.equal(currentStatusPresentation({platform: 'meta', campaign_status_label: 'Activa'}, now).text, 'Estado no disponible');
    assert.equal(currentStatusPresentation({platform: 'salesforce'}, now).text, 'Estado no disponible');
    row.current_status.availability = 'fresh';
    row.current_status.verified_at = '2026-10-26T12:00:00Z';
    assert.equal(currentStatusPresentation(row, now).text, 'Estado no disponible');
});

test('real dashboard formatters group four digits, preserve precision, negatives and numeric sorting', () => {
    for (const [value, expected] of [[0, '0'], [9, '9'], [22, '22'], [999, '999'], [1000, '1.000'], [1234, '1.234'], [4959, '4.959'], [5040, '5.040'], [9999, '9.999'], [10000, '10.000'], [301331, '301.331'], [1234567, '1.234.567'], [-1234.5, '-1.234,5']]) {
        assert.equal(vm.runInContext(`formatNumber(${value})`, sandbox), expected);
        assert.equal(vm.runInContext(`formatAxisValue(${value})`, sandbox), expected);
    }
    for (const [value, expected] of [[0.14, '0,14'], [0, '0,00'], [1000, '1.000,00'], [1234.56, '1.234,56'], [43286.42, '43.286,42'], [-1234.5, '-1.234,50'], [1000000, '1.000.000,00']]) {
        const formatted = vm.runInContext(`formatMoney(${value})`, sandbox);
        assert.equal(formatted.replace(/\s/g, ' '), expected + ' €');
        assert.equal(vm.runInContext(`formatCompactAxisValue(${value}, true)`, sandbox), formatted);
    }
    assert.equal(vm.runInContext('formatPercentRatio(12.345)', sandbox), '1.234,50%');
    assert.equal(vm.runInContext('formatMultiplier(1234.5)', sandbox), '1.234,50');
    assert.equal(vm.runInContext('formatMoney(null)', sandbox), 'Sin datos');
    assert.equal(vm.runInContext('formatReviewValue({value: "1234 / 9999"})', sandbox), '1.234 / 9.999');
    sandbox.numericRows = [{spend: 9999}, {spend: 1000}, {spend: -1234}];
    vm.runInContext("tableSort.all = {key: 'spend', direction: 'asc'}", sandbox);
    assert.deepEqual(Array.from(vm.runInContext("sortedCampaignRows(numericRows, 'all').map(row => row.spend)", sandbox)), [-1234, 1000, 9999]);
    assert.equal(sandbox.numericRows[0].spend, 9999);
});

test('KPI audit action stays in the heading and grouped values reach real cards', () => {
    const css = fs.readFileSync(new URL('../../resources/css/reports/leads-dashboard.css', import.meta.url), 'utf8');
    assert.match(css, /\.campaigns-report \.campaign-kpi-heading \.kpi-audit-link\s*\{[^}]*min-height:\s*10px;[^}]*padding:\s*0 9px;[^}]*line-height:\s*22px;/);
    const kpis = {innerHTML: '', insertAdjacentHTML(_position, html) { this.innerHTML += html; }};
    sandbox.document.getElementById = (id) => id === 'summaryKpis' ? kpis : null;
    sandbox.window.reportUserCanAudit = true;
    vm.runInContext('renderKpis({spend: 43286.42, impressions: 4959, clicks: 5040, leads_salesforce: 301331})', sandbox);
    assert.match(kpis.innerHTML, /43\.286,42/);
    assert.match(kpis.innerHTML, /4\.959/);
    assert.match(kpis.innerHTML, /5\.040/);
    assert.match(kpis.innerHTML, /301\.331/);
    assert.match(kpis.innerHTML, /campaign-kpi-heading[\s\S]*kpi-actions[\s\S]*kpi-value/);
    sandbox.window.reportUserCanAudit = false;
    vm.runInContext('renderKpis({spend: 4959})', sandbox);
    assert.ok(!kpis.innerHTML.includes('kpi-audit-link'));
    assert.ok(kpis.innerHTML.includes('4.959'));
    sandbox.window.reportUserCanAudit = true;
});

test('platform comparison uses restrained identities and never fabricates an absent provider', () => {
    const panel = {classList: {remove() {}}};
    const root = {innerHTML: ''};
    sandbox.document.getElementById = (id) => id === 'platformComparisonPanel' ? panel : id === 'platformComparison' ? root : null;
    vm.runInContext("currentContext = 'all'; renderPlatformComparison([{platform:'meta',spend:43286.42,leads_salesforce:4959,opportunities:5040,result_count:22}])", sandbox);
    assert.equal((root.innerHTML.match(/platform-comparison-card--meta/g) || []).length, 1);
    assert.ok(!root.innerHTML.includes('platform-comparison-card--google'));
    assert.ok(root.innerHTML.includes('43.286,42'));
    assert.ok(root.innerHTML.includes('4.959'));
    vm.runInContext("renderPlatformComparison([{platform:'google_ads',spend:4959,result_count:0}])", sandbox);
    assert.ok(root.innerHTML.includes('platform-comparison-card--google'));
    assert.ok(!root.innerHTML.includes('platform-comparison-card--meta'));
    assert.ok(!root.innerHTML.includes('Google Ads y Meta Ads con'));
});

test('sync diagnostic distinguishes operational success from old metrics and failed attempts', () => {
    const root = {innerHTML: ''};
    sandbox.document.getElementById = (id) => id === 'campaignDiagnostics' ? root : null;
    const checked = vm.runInContext("syncOperationPresentation({verified_at:'2026-10-26T10:00:00+00:00',last_attempt_status:'success'}, '2026-05-10 09:00:00', Date.parse('2026-10-26T12:00:00Z'))", sandbox);
    assert.ok(checked.value.includes('11:00'));
    assert.ok(checked.detail.includes('11:00'));
    assert.ok(checked.detail.includes('correcto'));
    const failed = vm.runInContext("syncOperationPresentation({verified_at:'2026-10-20T10:00:00+00:00',last_attempt_status:'failed'}, null, Date.parse('2026-10-26T12:00:00Z'))", sandbox);
    assert.ok(failed.value.includes('Antigua'));
    assert.ok(failed.detail.includes('fallido'));
    const unknown = vm.runInContext("syncOperationPresentation({last_attempt_status:'unknown'}, null)", sandbox);
    assert.equal(unknown.value, 'Sin ejecución verificada');
    assert.ok(unknown.detail.includes('no concluyente'));
    sandbox.diagnostics = {meta_sync_operation:{verified_at:null,last_attempt_status:null},google_sync_operation:{verified_at:'2026-10-26T10:00:00+00:00',last_attempt_status:'failed'},last_google_sync:'2026-05-10 09:00:00',meta_metric_rows:0,google_metric_rows:4959};
    vm.runInContext('renderDiagnostics(diagnostics)', sandbox);
    assert.ok(root.innerHTML.includes('Sin ejecución verificada'));
    assert.ok(root.innerHTML.includes('4.959'));
    assert.ok(root.innerHTML.includes('fallido'));
    assert.ok(root.innerHTML.includes('Último dato de métricas'));
});

test('current status is excluded while legacy identifiers remain safe', () => {
    const memory = new Map([['hrmotor_campaign_columns_v6', JSON.stringify(['campaign', 'campaign_status_label', 'spend'])]]);
    sandbox.localStorage = {getItem: key => memory.get(key) ?? null, setItem: (key, value) => memory.set(key, value)};
    const visibleColumns = Array.from(vm.runInContext('loadVisibleColumns()', sandbox));
    assert.ok(visibleColumns.includes('campaign'));
    assert.ok(visibleColumns.includes('spend'));
    assert.ok(!visibleColumns.includes('current_status'));
    sandbox.currentRow = {platform: 'meta', campaign_id: '9007199254740993', spend: 1234.56, campaign_name: '<b>name</b>', current_status: {availability: 'fresh', verified_at: new Date().toISOString(), raw_status: 'PAUSED', label: '<img src=x>'}};
    const before = JSON.stringify(sandbox.currentRow);
    const html = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [currentRow])", sandbox);
    assert.ok(!html.includes('Estado actual'));
    assert.ok(html.includes('1.234,56'));
    assert.equal(sandbox.currentRow.campaign_id, '9007199254740993');
    assert.ok(!html.includes('<img src=x>'));
    assert.equal(JSON.stringify(sandbox.currentRow), before);
});


test('open page expires only state cells without fetching or rebuilding the table', () => {
    const cell = { dataset: {statusExpiresAt: String(Date.now() - 1)}, textContent: 'Activa', title: 'Verificación previa.' };
    sandbox.document.querySelectorAll = () => [cell];
    const before = root.innerHTML;
    vm.runInContext('scheduleCurrentStatusExpiry()', sandbox);
    assert.equal(cell.textContent, 'Estado no actualizado');
    assert.match(cell.title, /24 horas/);
    assert.equal(cell.dataset.statusExpiresAt, undefined);
    assert.equal(root.innerHTML, before);
    sandbox.document.querySelectorAll = () => [];
});


test('real numeric table tooltips use the same grouped text without losing cost explanations', () => {
    vm.runInContext('interestMetricsAvailable = true; opportunityMetricsAvailable = true;', sandbox);
    sandbox.tooltipRow = {platform: 'meta', campaign_name: 'Synthetic', spend: 1234.56, clicks: 1234, purchases: 0, cost_per_purchase: null};
    const before = JSON.stringify(sandbox.tooltipRow);
    const html = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [tooltipRow])", sandbox);
    assert.ok(html.includes('data-column="clicks" title="1.234">1.234</td>'));
    assert.ok(!html.includes('title="1234"'));
    assert.ok(html.includes('Divisor cero: no hay resultados para calcular el coste.'));
    assert.equal(JSON.stringify(sandbox.tooltipRow), before);
});

test('ambiguous economic identity never confirms an individual account status', () => {
    const result = currentStatusPresentation({ platform: 'meta', current_status: { identity_ambiguous: true, availability: 'fresh', label: 'Activa', verified_at: new Date().toISOString() } });
    assert.equal(result.text, 'Estado no disponible');
    assert.match(result.tooltip, /Identidad de cuenta ambigua/);
});

test('opening diagnostics again fetches fresh operational evidence for unchanged filters', async () => {
    const diagnosticRoot = {innerHTML: ''};
    sandbox.document.getElementById = (id) => id === 'campaignDiagnostics' ? diagnosticRoot : null;
    sandbox.AbortController = AbortController;
    sandbox.currentFilters = () => 'period=2026-10';
    const calls = [];
    sandbox.fetchJson = async (url, message, options) => {
        calls.push({url, options});
        return {diagnostics: {meta_sync_operation: {verified_at: null, last_attempt_status: 'failed'}}};
    };
    await vm.runInContext('loadDiagnostics()', sandbox);
    await vm.runInContext('loadDiagnostics()', sandbox);
    assert.equal(calls.length, 2);
    assert.ok(calls.every(({options}) => options.cache === 'no-store'));
    assert.ok(calls.every(({url}) => url.includes('include_diagnostics=1')));
});

test('operational availability unlocks only metrics supported by the current response', () => {
    const popover = { innerHTML: '' };
    const controls = Object.fromEntries(['leadType', 'hasOpportunity', 'hasReservation', 'hasSale', 'classification']
        .map((id) => [id, { disabled: false }]));
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => ({ columnsPopover: popover, ...controls })[id] || null });
    vm.runInContext("currentBusinessScope = 'hr_motor'; currentFilters = () => 'source=operational'; currentContext = 'all'; visibleColumns = ['campaign', 'leads_salesforce', 'opportunities', 'sales'];", isolated);
    const available = { mode: 'operational_provisional', interest_dependent: { status: 'available' },
        attribution: { status: 'available' }, opportunity_dependent: { status: 'available' } };
    isolated.availability = available;
    vm.runInContext('applyCampaignAvailability(availability); applyAvailabilityControls(); renderColumnsPopover();', isolated);
    assert.equal(controls.leadType.disabled, false);
    assert.equal(controls.hasOpportunity.disabled, false);
    assert.doesNotMatch(popover.innerHTML.match(/<input[^>]+data-column-toggle="sales"[^>]*>/)?.[0] || '', /disabled/);
    assert.equal(vm.runInContext("columnAllowedByAvailability('source_acquired')", isolated), false);
    const fullTable = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [{platform:'meta', campaign_name:'Synthetic', spend:10, leads_salesforce:2, opportunities:1, sales:1}])", isolated);
    assert.ok(fullTable.includes('<th data-column="leads_salesforce"'));
    assert.ok(fullTable.includes('<th data-column="sales"'));

    isolated.availability = { ...available, opportunity_dependent: { status: 'blocked' } };
    vm.runInContext('applyCampaignAvailability(availability); applyAvailabilityControls(); renderColumnsPopover();', isolated);
    assert.equal(controls.leadType.disabled, false);
    assert.match(popover.innerHTML, /data-column-toggle="leads_salesforce"/);
    assert.doesNotMatch(popover.innerHTML, /data-column-toggle="sales"/);
    const partialTable = vm.runInContext("renderCampaignTable('all', 'Detalle', '', [{platform:'meta', campaign_name:'Synthetic', spend:10, leads_salesforce:2, opportunities:null, sales:null}])", isolated);
    assert.ok(partialTable.includes('<th data-column="leads_salesforce"'));
    assert.ok(!partialTable.includes('<th data-column="sales"'));
    assert.equal(vm.runInContext("platformResultValueForContext({sales:null,purchases:null}, 'all')", isolated), null);

    isolated.availability = { mode: 'platform_independent_only' };
    vm.runInContext('applyCampaignAvailability(availability); applyAvailabilityControls(); renderColumnsPopover();', isolated);
    assert.equal(controls.leadType.disabled, true);
    assert.doesNotMatch(popover.innerHTML, /data-column-toggle="leads_salesforce"/);

    isolated.availability = { mode: 'official_complete' };
    vm.runInContext('applyCampaignAvailability(availability); applyAvailabilityControls(); renderColumnsPopover();', isolated);
    assert.equal(controls.leadType.disabled, false);
    assert.doesNotMatch(popover.innerHTML.match(/<input[^>]+data-column-toggle="sales"[^>]*>/)?.[0] || '', /disabled/);

    isolated.availability = {};
    vm.runInContext('applyCampaignAvailability(availability); applyAvailabilityControls();', isolated);
    assert.equal(vm.runInContext("columnAllowedByAvailability('source_acquired')", isolated), false);
    isolated.availability = { mode: 'unsupported_mode' };
    vm.runInContext('applyCampaignAvailability(availability); applyAvailabilityControls();', isolated);
    assert.equal(vm.runInContext("columnAllowedByAvailability('sales')", isolated), false);
    vm.runInContext('applyCampaignAvailability({}, \'interest_pivot\'); applyAvailabilityControls();', isolated);
    assert.equal(controls.leadType.disabled, false);
    assert.equal(controls.hasOpportunity.disabled, false);
});

test('monthly charts preserve real zeroes and do not manufacture results from unavailable metrics', () => {
    const isolated = createDashboardSandbox({ addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] });
    vm.runInContext("currentContext = 'all';", isolated);
    assert.equal(vm.runInContext("monthlyResultCountForRow({sales: 0, purchases: 0})", isolated), 0);
    assert.equal(vm.runInContext("monthlyResultCountForRow({sales: null, purchases: 0})", isolated), null);
    assert.equal(vm.runInContext("monthlyResultCountForRow({sales: 0, purchases: null})", isolated), null);
    assert.equal(vm.runInContext("monthlyResultCountForRow({sales: null, purchases: null})", isolated), null);
    assert.equal(vm.runInContext("metricChartRows([{result_count: null, sales: 4, purchases: 5, spend: 90}])[0].result_count", isolated), null);
    assert.equal(vm.runInContext("metricChartRows([{sales: 0, purchases: 0, spend: 0}])[0].result_count", isolated), 0);
    assert.equal(vm.runInContext("metricChartRows([{result_count: 0, spend: 0}])[0].cost_per_result", isolated), null);
});

test('monthly evolution is omitted for every role when no numeric historical value exists', () => {
    const charts = { innerHTML: '' };
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => id === 'campaignCharts' ? charts : null });
    isolated.window.reportUserIsDirector = true;

    vm.runInContext('renderCharts({monthly_evolution: []})', isolated);
    assert.equal(charts.innerHTML, '');
    vm.runInContext("renderCharts({monthly_evolution: [{date: '2026-11-01'}]})", isolated);
    assert.equal(charts.innerHTML, '');
    vm.runInContext("renderCharts({monthly_evolution: [{date: '2026-11-01', spend: 0, sales: 0, purchases: 0}]})", isolated);
    assert.match(charts.innerHTML, /Evolución mensual/);

    isolated.window.reportUserIsDirector = false;
    vm.runInContext('renderCharts({monthly_evolution: []})', isolated);
    assert.equal(charts.innerHTML, '');
});

test('a definitive load failure fails closed without inventing column persistence', () => {
    const popover = { innerHTML: '' };
    const controls = Object.fromEntries(['leadType', 'hasOpportunity', 'hasReservation', 'hasSale', 'classification']
        .map((id) => [id, { disabled: false }]));
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => ({ columnsPopover: popover, ...controls })[id] || null,
        querySelectorAll: () => [],
    });
    vm.runInContext("currentContext = 'all'; visibleColumns = ['campaign', 'leads_salesforce', 'sales'];", isolated);
    vm.runInContext("applyCampaignAvailability({mode: 'operational_provisional', interest_dependent: {status: 'available'}, attribution: {status: 'available'}, opportunity_dependent: {status: 'available'}});", isolated);
    vm.runInContext('renderWarnings = () => {}; renderKpisState = () => {}; renderCharts = () => {}; renderPlatformComparison = () => {}; renderReviewCampaigns = () => {}; renderDiagnostics = () => {}; renderRankings = () => {}; renderCampaignTables = () => {}; showStatusMessage = () => {};', isolated);
    vm.runInContext("renderLoadFailure(new Error('network unavailable'));", isolated);
    assert.equal(controls.leadType.disabled, true);
    assert.doesNotMatch(popover.innerHTML, /data-column-toggle="sales"/);
    assert.equal(vm.runInContext('JSON.stringify(visibleColumns)', isolated), '["campaign","leads_salesforce","sales"]');
});

test('provisional Interest KPI uses attributed count while unavailable source shows a dash', () => {
    const kpis = { innerHTML: '', insertAdjacentHTML(_position, html) { this.innerHTML += html; } };
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => id === 'summaryKpis' ? kpis : null });
    vm.runInContext("currentFilters = () => 'source=operational';", isolated);
    isolated.availability = { mode: 'operational_provisional', interest_dependent: { status: 'available' },
        attribution: { status: 'available' }, opportunity_dependent: { status: 'blocked' } };
    vm.runInContext("applyCampaignAvailability(availability); renderKpis({spend:20, leads_salesforce:2, opportunities:null})", isolated);
    assert.match(kpis.innerHTML, /Intereses generados[\s\S]*kpi-value">2/);
    assert.match(kpis.innerHTML, /Operativo provisional, no certificado/);
    assert.ok(!kpis.innerHTML.includes('Leads de plataforma'));
    isolated.availability = { mode: 'platform_independent_only' };
    vm.runInContext('applyCampaignAvailability(availability); renderKpis({spend:20, leads_salesforce:null})', isolated);
    assert.match(kpis.innerHTML, /Intereses generados[\s\S]*kpi-value">—/);
    assert.match(kpis.innerHTML, /Sin atribución de Interests disponible/);
});

test('interest availability requires the certified mode and preserves attributed KPI values', () => {
    const kpis = { innerHTML: '', insertAdjacentHTML(_position, html) { this.innerHTML += html; } };
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => id === 'summaryKpis' ? kpis : null });
    vm.runInContext('applyCampaignAvailability({}, null); renderKpis({spend:20, leads_salesforce:7})', isolated);
    assert.match(kpis.innerHTML, /Intereses generados[\s\S]*kpi-value">—/);
    kpis.innerHTML = '';
    vm.runInContext("currentContext = 'venta'; applyCampaignAvailability({}, 'interest_pivot'); renderKpis({spend:20, leads_salesforce:7, opportunities:3, cost_per_lead:2.8571, cost_per_opportunity:6.6667}, 'venta')", isolated);
    assert.match(kpis.innerHTML, /Intereses generados[\s\S]*kpi-value">7/);
    assert.match(kpis.innerHTML, /Coste por interés[\s\S]*2,86/);
});

test('selected rankings are optional and empty rankings are hidden without invented rows', () => {
    const rankings = { innerHTML: '' };
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => id === 'rankingsGrid' ? rankings : null });
    vm.runInContext("currentBusinessScope = 'hr_motor'; visibleRankings = ['best_ctr', 'best_cpc', 'best_cost_per_lead', 'review_tracking']; opportunityMetricsAvailable = true; interestMetricsAvailable = true; currentContext = 'all';", isolated);
    vm.runInContext(`renderRankings({
        best_ctr: [{campaign_name:'A', ctr:0.2}, {campaign_name:'N', ctr:null}],
        best_cpc: [{campaign_name:'C', cpc:2}],
        best_cost_per_lead: [{campaign_name:'E', cost_per_lead:5}],
        review_tracking: [{campaign_name:'F', spend:100}]
    })`, isolated);
    for (const title of ['Mejor CTR', 'Mejor CPC', 'Mejor coste por interés', 'Revisar tracking']) {
        assert.ok(rankings.innerHTML.includes(title), title);
    }
    assert.equal((rankings.innerHTML.match(/>N<\/span>/g) || []).length, 0);
});

test('authorized empty URL defaults to the current natural month without restoring operational state', () => {
    const select = { value: 'last_30_days', options: [{ value: 'month_2026_11', dataset: { start: '2026-11-01', end: '2026-11-30' } }] };
    const startDate = { value: '' };
    const endDate = { value: '' };
    const sourceSelect = { value: 'official' };
    const isolated = createDashboardSandbox({ addEventListener() {},
        getElementById: (id) => ({ periodPreset: select, startDate, endDate, campaignDataSource: sourceSelect })[id] || null,
        querySelectorAll: (selector) => selector === '#periodPreset option' ? select.options : [],
    });
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-11'];
    isolated.window.location = { href: 'https://example.test/informes/campanas', search: '' };
    isolated.Date = class extends Date {
        constructor(...args) {
            super(...(args.length ? args : ['2026-12-15T12:00:00Z']));
        }
    };

    vm.runInContext('applyInitialCampaignPeriod()', isolated);

    assert.equal(select.value, 'current_month');
    assert.equal(startDate.value, '2026-12-01');
    assert.equal(endDate.value, '2026-12-14');
    assert.equal(sourceSelect.value, 'official');
});

test('dashboard defaults to Consolidado while an explicit business deep link remains authoritative', () => {
    const businessScope = { value: 'hr_motor' };
    const select = { value: 'last_30_days', options: [] };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => ({ businessScope, periodPreset: select, startDate: { value: '' }, endDate: { value: '' } })[id] || null,
        querySelectorAll: () => [],
    });
    isolated.window.location = { href: 'https://example.test/informes/campanas', search: '' };
    vm.runInContext('applyInitialCampaignPeriod()', isolated);
    assert.equal(businessScope.value, 'consolidated');
    assert.match(vm.runInContext('currentFilters()', isolated), /business_scope=consolidated/);

    isolated.window.location.search = '?business_scope=hr_motor';
    vm.runInContext('applyInitialCampaignPeriod()', isolated);
    assert.equal(businessScope.value, 'hr_motor');
    assert.match(vm.runInContext('currentFilters()', isolated), /business_scope=hr_motor/);
});

test('current month uses only complete days and day one reports no complete day', () => {
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [], getElementById: () => null });
    const complete = vm.runInContext("currentMonthPeriod('2026-12-23T12:00:00')", isolated);
    assert.deepEqual({ start: complete.start, end: complete.end, hasCompleteDay: complete.hasCompleteDay }, {
        start: '2026-12-01', end: '2026-12-22', hasCompleteDay: true,
    });
    const firstDay = vm.runInContext("currentMonthPeriod('2026-12-01T12:00:00')", isolated);
    assert.equal(firstDay.start, '2026-12-01');
    assert.equal(firstDay.end, '2026-12-01');
    assert.equal(firstDay.hasCompleteDay, false);
});

test('platform selector renders only verified selectable providers with local logos', () => {
    const options = { innerHTML: '', querySelectorAll: () => [] };
    const button = { innerHTML: '', setAttribute() {} };
    const select = { value: '', selectedIndex: 0, options: [{ value: '', textContent: 'Todas' }] };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => ({ platformSelectOptions: options, platformSelectButton: button, platform: select })[id] || null,
        querySelectorAll: () => [],
    });
    vm.runInContext("renderPlatformSelectorOptions([{value:'google_ads',label:'Google Ads'},{value:'meta',label:'Meta Ads'}])", isolated);
    assert.equal((options.innerHTML.match(/role="option"/g) || []).length, 3);
    assert.match(options.innerHTML, /\/brand\/google-ads-logo\.png/);
    assert.match(options.innerHTML, /\/brand\/meta-logo\.webp/);
    assert.doesNotMatch(options.innerHTML, /ChatGPT/);
});

test('the current natural month keeps an authorized operational default available', () => {
    const select = { value: 'last_30_days', options: [{ value: 'current_month' }] };
    const startDate = { value: '' };
    const endDate = { value: '' };
    const sourceSelect = { value: 'official' };
    const sourceGroup = { hidden: true };
    const isolated = createDashboardSandbox({ addEventListener() {},
        getElementById: (id) => ({ periodPreset: select, startDate, endDate,
            campaignDataSource: sourceSelect, campaignDataSourceGroup: sourceGroup })[id] || null,
        querySelectorAll: () => [],
    });
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-12'];
    isolated.window.campaignOperationalDefaultMonth = '2026-12';
    isolated.window.location = { href: 'https://example.test/informes/campanas', search: '' };
    isolated.Date = class extends Date {
        constructor(...args) {
            super(...(args.length ? args : ['2026-12-15T12:00:00Z']));
        }
    };

    vm.runInContext('applyInitialCampaignPeriod()', isolated);

    assert.equal(select.value, 'current_month');
    assert.equal(startDate.value, '2026-12-01');
    assert.equal(endDate.value, '2026-12-14');
    assert.equal(sourceSelect.value, 'operational');
    assert.equal(sourceGroup.hidden, false);
    assert.equal(vm.runInContext("operationalMonthForSelection()", isolated), '2026-12');
});

test('an enabled current month without a completed operational default stays official', () => {
    const select = { value: 'current_month', options: [{ value: 'current_month' }] };
    const elements = {
        periodPreset: select,
        startDate: { value: '2026-12-01' },
        endDate: { value: '2026-12-31' },
        campaignDataSource: { value: 'official' },
        campaignDataSourceGroup: { hidden: true },
    };
    const isolated = createDashboardSandbox({ addEventListener() {},
        getElementById: (id) => elements[id] || null, querySelectorAll: () => [],
    });
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-12'];
    isolated.window.location = { href: 'https://example.test/informes/campanas', search: '' };
    isolated.window.history = { replaceState() {} };

    vm.runInContext('syncCampaignOperationalSelector()', isolated);

    assert.equal(elements.campaignDataSourceGroup.hidden, false);
    assert.equal(elements.campaignDataSource.value, 'official');
    assert.equal(vm.runInContext("operationalMonthForSelection()", isolated), '2026-12');

    isolated.window.reportUserCanViewOperationalCampaigns = false;
    vm.runInContext('syncCampaignOperationalSelector()', isolated);
    assert.equal(elements.campaignDataSourceGroup.hidden, true);
    assert.equal(elements.campaignDataSource.value, 'official');
});

test('manual source changes are explicit and cannot survive an unavailable month', async () => {
    const listeners = {};
    const elements = {
        campaignDataSource: { value: 'official', addEventListener: (_event, handler) => { listeners.source = handler; } },
        campaignDataSourceGroup: { hidden: false },
        periodPreset: { value: 'month_2026_12', addEventListener() {} },
        startDate: { value: '2026-12-01', addEventListener() {} },
        endDate: { value: '2026-12-31', addEventListener() {} },
    };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => elements[id] || null,
        querySelectorAll: () => [],
    });
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-12'];
    isolated.reloadAllData = async () => {};

    vm.runInContext('bindFilters()', isolated);
    elements.campaignDataSource.value = 'operational';
    await listeners.source({ target: elements.campaignDataSource });
    assert.equal(vm.runInContext('campaignSourceExplicitlySelected', isolated), true);
    assert.equal(elements.campaignDataSource.value, 'operational');

    elements.campaignDataSource.value = 'official';
    await listeners.source({ target: elements.campaignDataSource });
    assert.equal(vm.runInContext('campaignSourceExplicitlySelected', isolated), true);
    assert.equal(elements.campaignDataSource.value, 'official');

    elements.periodPreset.value = 'month_2026_11';
    elements.startDate.value = '2026-11-01';
    elements.endDate.value = '2026-11-30';
    vm.runInContext('syncCampaignOperationalSelector()', isolated);
    assert.equal(elements.campaignDataSourceGroup.hidden, true);
    assert.equal(elements.campaignDataSource.value, 'official');
});

test('configured future operational months are visible without adding month-specific branches', () => {
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [], getElementById: () => null });
    isolated.window.campaignOperationalEnabledMonths = ['2026-12', '2027-01'];

    const options = vm.runInContext('monthPresetOptions()', isolated);

    assert.ok(options.some((option) => option.value === 'month_2026_12'));
    assert.ok(options.some((option) => option.value === 'month_2027_01'));
});

test('platform comparison adds only a visual ChatGPT card after available providers', () => {
    const comparison = { innerHTML: '' };
    const panel = { classList: { remove() {} } };
    const isolated = createDashboardSandbox({ addEventListener() {}, querySelectorAll: () => [],
        getElementById: (id) => ({ platformComparison: comparison, platformComparisonPanel: panel })[id] || null });
    vm.runInContext("platformOnlyMode = true; renderPlatformComparison([{platform:'meta',spend:10,impressions:20,clicks:2,ctr:0.1,cpc:5},{platform:'google_ads',spend:30,impressions:40,clicks:4,ctr:0.1,cpc:7.5}])", isolated);
    assert.ok(comparison.innerHTML.indexOf('platform-comparison-card--google') < comparison.innerHTML.indexOf('platform-comparison-card--meta'));
    assert.ok(comparison.innerHTML.indexOf('platform-comparison-card--meta') < comparison.innerHTML.indexOf('platform-comparison-card--chatgpt'));
    const chatgpt = comparison.innerHTML.slice(comparison.innerHTML.indexOf('platform-comparison-card--chatgpt'));
    assert.equal((chatgpt.match(/<strong>—<\/strong>/g) || []).length, 5);
    assert.match(chatgpt, /Pendiente de integración/);
    assert.match(chatgpt, /alt="ChatGPT"/);
    assert.match(comparison.innerHTML, /alt="Google Ads"/);
    assert.match(comparison.innerHTML, /alt="Meta Ads"/);
    for (const asset of ['google-ads-logo.png', 'meta-logo.webp', 'chatgpt-logo.png']) {
        assert.match(comparison.innerHTML, new RegExp(`/brand/${asset.replace('.', '\\.')}`));
        assert.ok(fs.statSync(new URL(`../../public/brand/${asset}`, import.meta.url)).size > 0);
    }
    vm.runInContext("renderPlatformComparison([{platform:'meta',spend:10}])", isolated);
    assert.ok(!comparison.innerHTML.includes('platform-comparison-card--google'));
    assert.ok(comparison.innerHTML.includes('platform-comparison-card--chatgpt'));
});

test('ChatGPT preserves the five commercial rows as unavailable in every campaign context', () => {
    const isolated = createDashboardSandbox({ addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] });
    for (const context of ['all', 'venta', 'tasacion', 'exposicion', 'branding', 'otros']) {
        vm.runInContext(`currentContext = '${context}'; platformOnlyMode = false;`, isolated);
        const card = vm.runInContext("platformComparisonCardHtml({platform:'chatgpt'}, 0, 0, 0, 0)", isolated);
        assert.equal((card.match(/class="platform-metric-item"/g) || []).length, 5, context);
        assert.equal((card.match(/<strong>—<\/strong>/g) || []).length, 5, context);
        assert.ok(!card.includes('0 €'), context);
    }
    assert.match(vm.runInContext("platformMetricItemHtml('Intereses', 0, formatNumber)", isolated), />0<\/strong>/);
    assert.match(vm.runInContext("platformMetricItemHtml('Intereses', null, formatNumber)", isolated), />—<\/strong>/);
});

test('campaign layout retains natural scroll and places rankings after detail', () => {
    const blade = fs.readFileSync(new URL('../../resources/views/reports/campaigns/index.blade.php', import.meta.url), 'utf8');
    const css = fs.readFileSync(new URL('../../resources/css/reports/leads-dashboard.css', import.meta.url), 'utf8');
    assert.ok(blade.indexOf('id="campaignTables"') < blade.indexOf('id="rankingsGrid"'));
    assert.match(blade, /<select id="campaignType">[\s\S]*<option value="all" selected>Todos<\/option>[\s\S]*<option value="venta">Venta<\/option>[\s\S]*<option value="tasacion">Tasación<\/option>/);
    assert.doesNotMatch(blade, /campaign-context-tabs|data-context="(?:all|venta|tasacion)"/);
    assert.match(blade, /class="filter-actions campaign-filter-actions"[\s\S]*id="resetFilters"/);
    assert.ok(!source.includes('data-table-scroll-proxy'));
    assert.ok(!source.includes('bindTableScroll()'));
    assert.ok(!source.includes('bindTabs()'));
    assert.ok(!source.includes('syncContextTabs()'));
    assert.ok(!css.includes('.table-scroll-proxy'));
    assert.ok(!blade.includes('campaignOperationalNotice'));
    assert.ok(!source.includes('Export CSV'));
    assert.ok(!source.includes('Auditar atribuciones'));
    assert.match(css, /#campaignDataSourceGroup\[hidden\][\s\S]*?display: none/);
    assert.match(css, /max-width: 1100px[\s\S]*?platform-comparison-grid[\s\S]*?repeat\(2/);
    assert.match(css, /\.campaigns-report \.campaign-filter-actions[\s\S]*?justify-content: flex-end;/);
    assert.match(css, /\.campaign-filter-actions\s*\{\r?\n    grid-column: 5 \/ -1;/);
    assert.match(css, /\.campaign-filter-actions \.filter-reset[\s\S]*?flex: 0 0 auto;[\s\S]*?width: auto;/);
    assert.match(css, /@media \(max-width: 650px\)[\s\S]*?\.campaign-filter-actions\s*\{[\s\S]*?align-items: flex-end;[\s\S]*?justify-self: end;[\s\S]*?width: 100%;/);
    assert.match(css, /\.campaigns-report \.priority-grid \{\r?\n    align-items: stretch;\r?\n    gap: 14px;\r?\n    row-gap: 14px;\r?\n\}/);
    assert.match(css, /\.campaigns-report \.dashboard-kpis \{\r?\n    gap: 14px;\r?\n    column-gap: 14px;\r?\n    row-gap: 14px;/);
    assert.match(css, /\.campaigns-report \.panel\s*\{\s*border-radius: 32px;\s*\}/);
    const campaignMarginRule = css.match(/\.campaigns-report \.app-header,\r?\n\.campaigns-report \.report-switch,\r?\n\.campaigns-report \.filters\.card,\r?\n(?:\.campaigns-report \.panel,\r?\n)?\.campaigns-report \.campaign-table-card,\r?\n\.campaigns-report \.campaign-drawer-panel \{\r?\n    border-radius: 32px;\r?\n    margin-bottom: 24px;\r?\n\}/)?.[0] || '';
    assert.ok(campaignMarginRule);
    assert.doesNotMatch(campaignMarginRule, /\.campaigns-report \.panel,/);
});

test('campaign type select remains the sole context control and preserves sale subcontexts', async () => {
    const listeners = {};
    const persisted = [];
    const elements = {
        campaignType: {
            value: 'all',
            addEventListener: (_event, handler) => { listeners.campaignType = handler; },
        },
        saleSubcategory: {
            value: 'venta',
            addEventListener: (_event, handler) => { listeners.saleSubcategory = handler; },
        },
    };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => elements[id] || null,
        querySelectorAll: (selector) => {
            assert.notEqual(selector, '.main-tab[data-context]');
            return [];
        },
    });
    isolated.localStorage = {
        getItem: () => null,
        setItem: (key, value) => persisted.push([key, value]),
    };
    isolated.reloadAllData = async () => {};

    vm.runInContext('bindFilters()', isolated);

    elements.campaignType.value = 'venta';
    await listeners.campaignType({ target: elements.campaignType });
    assert.equal(vm.runInContext('currentContext', isolated), 'venta');
    assert.equal(elements.saleSubcategory.value, 'venta');

    elements.saleSubcategory.value = 'exposicion';
    await listeners.saleSubcategory({ target: elements.saleSubcategory });
    assert.equal(vm.runInContext('currentContext', isolated), 'exposicion');

    elements.campaignType.value = 'tasacion';
    await listeners.campaignType({ target: elements.campaignType });
    assert.equal(vm.runInContext('currentContext', isolated), 'tasacion');
    assert.equal(elements.saleSubcategory.value, 'venta');
    assert.deepEqual(persisted, []);
});

test('custom operational URL restores source and dates only for an authorized month', () => {
    const period = { value: 'last_30_days', options: [] };
    const sourceSelect = { value: 'official' };
    const sourceGroup = { hidden: true };
    const elements = { periodPreset: period, startDate: { value: '' }, endDate: { value: '' },
        campaignDataSource: sourceSelect, campaignDataSourceGroup: sourceGroup };
    const isolated = createDashboardSandbox({ addEventListener() {},
        getElementById: (id) => elements[id] || null, querySelectorAll: () => [] });
    isolated.URL = URL;
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-10'];
    isolated.window.location = { search: '?start_date=2026-10-01&end_date=2026-10-20&source=operational',
        href: 'https://example.test/informes/campanas?start_date=2026-10-01&end_date=2026-10-20&source=operational' };
    vm.runInContext('applyInitialCampaignPeriod()', isolated);
    assert.equal(period.value, 'custom');
    assert.equal(sourceSelect.value, 'operational');
    assert.equal(sourceGroup.hidden, false);
    assert.match(vm.runInContext('currentFilters()', isolated), /source=operational/);
    isolated.window.reportUserCanViewOperationalCampaigns = false;
    vm.runInContext('applyInitialCampaignPeriod()', isolated);
    assert.equal(sourceSelect.value, 'official');
    assert.equal(sourceGroup.hidden, true);
    assert.ok(!vm.runInContext('currentFilters()', isolated).includes('source=operational'));
});

test('closed-period guidance normalizes backend months and offers both verified alternatives', () => {
    const guidance = {
        innerHTML: '',
        classList: { add() {}, remove() {} },
        querySelectorAll: () => [
            { dataset: { periodGuidance: 'current' }, addEventListener: (_event, handler) => { guidance.current = handler; } },
            { dataset: { periodGuidance: 'closed' }, addEventListener: (_event, handler) => { guidance.closed = handler; } },
        ],
    };
    const preset = { value: 'custom' };
    const options = [
        { value: 'month_2026_10', dataset: { start: '2026-10-01', end: '2026-10-31' } },
    ];
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => id === 'periodGuidance' ? guidance : (id === 'periodPreset' ? preset : null),
        querySelectorAll: (selector) => selector === '#periodPreset option' ? options : [],
    });
    const RealDate = Date;
    isolated.Date = class extends RealDate {
        constructor(...args) {
            super(...(args.length ? args : ['2026-12-15T12:00:00Z']));
        }

        static now() {
            return new RealDate('2026-12-15T12:00:00Z').getTime();
        }
    };
    isolated.window.location = { search: '?start_date=2026-10-18&end_date=2026-11-17' };
    isolated.window.history = { replaceState() {} };
    isolated.applyPeriodPreset = (value) => { isolated.appliedPeriod = value; };
    isolated.syncCampaignPeriodUrl = () => {};
    isolated.reloadAllData = () => { isolated.reloaded = true; };

    vm.runInContext("renderPeriodGuidance({ type: 'partial_closed_month', closed_months: ['2026-10-01', '2026-99', 'invalid', '2026-10'] })", isolated);
    assert.match(guidance.innerHTML, /Ver mes actual/);
    assert.match(guidance.innerHTML, /Ver mes cerrado completo/);
    assert.equal(vm.runInContext("JSON.stringify(normalizePeriodAdviceMonths({closed_months: ['2026-10-01', '2026-10', '2026-13']}))", isolated), '["2026-10"]');

    guidance.closed();
    assert.equal(preset.value, 'month_2026_10');
    assert.equal(isolated.appliedPeriod, 'month_2026_10');
    assert.equal(isolated.reloaded, true);
});

test('explicit last-30-days selection does not trigger initial automatic recovery', () => {
    const preset = { value: 'last_30_days' };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => id === 'periodPreset' ? preset : null,
        querySelectorAll: () => [],
    });
    isolated.window.location = { search: '' };
    vm.runInContext('periodPresetExplicitlySelected = true', isolated);
    assert.equal(vm.runInContext("shouldRecoverDefaultPeriod({type: 'partial_closed_month'})", isolated), false);
});

test('reset filters restores the current natural month and clears campaign state', async () => {
    const listeners = {};
    const elements = {
        resetFilters: { addEventListener: (_event, handler) => { listeners.click = handler; } },
        periodPreset: { value: 'month_2026_10', options: [{ value: 'current_month' }, { value: 'month_2026_10' }] },
        startDate: { value: '2026-10-01' },
        endDate: { value: '2026-10-31' },
        campaignDataSource: { value: 'operational' },
        businessScope: { value: 'hr_new_cars' },
        campaignType: { value: 'venta' },
        leadType: { value: 'venta' },
        platform: { value: 'meta' },
        campaignSearch: { value: 'october' },
        campaignStatus: { value: 'ACTIVE' },
        saleSubcategory: { value: 'tasacion' },
    };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => elements[id] || null,
        querySelectorAll: () => [],
    });
    isolated.listeners = listeners;
    isolated.window.reportUserCanViewOperationalCampaigns = true;
    isolated.window.campaignOperationalEnabledMonths = ['2026-10', '2026-12'];
    isolated.window.campaignOperationalDefaultMonth = '2026-12';
    isolated.localStorage = { getItem: () => null, setItem() {} };
    isolated.Date = class extends Date {
        constructor(...args) {
            super(...(args.length ? args : ['2026-12-15T12:00:00Z']));
        }
    };
    vm.runInContext("currentBusinessScope = 'hr_new_cars'; syncCampaignTypeSelect = () => {}; renderRankingsPopover = () => {}; renderCampaignNameChecklist = () => {}; renderColumnsPopover = () => {}; applyColumnVisibility = () => {}; reloadAllData = async () => {};", isolated);
    vm.runInContext('bindResetFilters()', isolated);

    await vm.runInContext('listeners.click()', isolated);

    assert.equal(elements.periodPreset.value, 'current_month');
    assert.equal(elements.startDate.value, '2026-12-01');
    assert.equal(elements.endDate.value, '2026-12-14');
    assert.equal(elements.campaignDataSource.value, 'operational');
    assert.equal(elements.businessScope.value, 'consolidated');
    assert.equal(elements.campaignStatus.value, '');
    assert.equal(elements.campaignType.value, '');
    assert.equal(elements.leadType.value, '');
    assert.equal(elements.platform.value, '');
    assert.equal(elements.campaignSearch.value, '');
    assert.equal(elements.campaignStatus.value, '');
    assert.equal(elements.saleSubcategory.value, 'venta');
    assert.equal(vm.runInContext('currentContext', isolated), 'all');
    assert.deepEqual(Array.from(vm.runInContext('visibleRankings', isolated)), [
        'top_spend', 'top_impressions', 'top_leads_salesforce', 'best_ctr', 'best_cpc',
    ]);
});

test('changing business scope clears incompatible filters before reloading', async () => {
    const listeners = {};
    const elements = {
        businessScope: { value: 'hr_new_cars' },
        startDate: { value: '2026-11-01' },
        endDate: { value: '2026-11-30' },
        platform: { value: 'meta' },
        campaignStatus: { value: 'active' },
        leadType: { value: 'venta' },
        campaignSearch: { value: 'incompatible' },
        campaignType: { value: 'venta' },
        saleSubcategory: { value: 'ventas' },
        campaignDataSource: { value: 'operational' },
    };
    Object.entries(elements).forEach(([id, element]) => {
        element.addEventListener = (event, handler) => { listeners[id] = handler; };
    });
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => elements[id] || null,
        querySelectorAll: () => [],
    });
    isolated.listeners = listeners;
    vm.runInContext("reloads = 0; currentContext = 'venta'; currentBusinessScope = 'hr_new_cars'; syncCampaignTypeSelect = () => {}; syncSaleSubcategorySelect = () => {}; syncCampaignOperationalSelector = () => {}; renderRankingsPopover = () => {}; applyColumnVisibility = () => {}; reloadAllData = async () => { reloads += 1; };", isolated);
    vm.runInContext('bindFilters()', isolated);

    elements.businessScope.value = 'hr_renting';
    await vm.runInContext("listeners.businessScope({ target: { value: 'hr_renting' } })", isolated);

    assert.equal(elements.businessScope.value, 'hr_renting');
    for (const id of ['platform', 'campaignStatus', 'leadType', 'campaignSearch']) assert.equal(elements[id].value, '');
    assert.equal(elements.campaignType.value, 'all');
    assert.equal(elements.saleSubcategory.value, 'venta');
    assert.equal(elements.campaignDataSource.value, 'official');
    assert.equal(vm.runInContext('currentContext', isolated), 'all');
    assert.equal(vm.runInContext('reloads', isolated), 1);
});

test('noncommercial business scopes expose acquisition-only funnel and rankings', () => {
    const isolated = createDashboardSandbox({ addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] });
    vm.runInContext("currentBusinessScope = 'hr_new_cars'; currentContext = 'all';", isolated);
    assert.deepEqual(
        Array.from(vm.runInContext("funnelStepsForContext('all', [{label:'Impresiones', value: 10}, {label:'Clicks', value: 5}, {label:'Intereses Salesforce', value: 2}, {label:'Oportunidades', value: 1}, {label:'Ventas', value: 1}])", isolated)).map((row) => row.label),
        ['Impresiones', 'Clicks', 'Intereses Salesforce'],
    );
    assert.deepEqual(Array.from(vm.runInContext('defaultRankingKeys()', isolated)), [
        'top_spend', 'top_impressions', 'top_leads_salesforce', 'best_ctr', 'best_cpc',
    ]);
    assert.equal(vm.runInContext("rankingAllowedInContext('top_sales', 'all')", isolated), false);
});

test('noncommercial business scopes omit commercial result chart definitions', () => {
    const isolated = createDashboardSandbox({ addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] });

    for (const scope of ['hr_new_cars', 'hr_renting', 'consolidated']) {
        vm.runInContext(`currentBusinessScope = '${scope}'; currentContext = 'all';`, isolated);
        assert.deepEqual(
            Array.from(vm.runInContext('metricChartDefinitions().map((definition) => definition.key)', isolated)),
            ['spend', 'leads_salesforce'],
            scope,
        );
    }

    vm.runInContext("currentBusinessScope = 'hr_motor'; currentContext = 'all';", isolated);
    assert.deepEqual(
        Array.from(vm.runInContext('metricChartDefinitions().map((definition) => definition.key)', isolated)),
        ['spend', 'result_count', 'cost_per_result', 'leads_salesforce'],
    );
});

test('an older summary response cannot restore stale availability or campaign rows', async () => {
    const pending = [];
    const rendered = [];
    const isolated = createDashboardSandbox({ addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] });
    isolated.AbortController = AbortController;
    isolated.fetchJson = (url) => new Promise((resolve) => pending.push({ url, resolve }));
    isolated.recordSummary = (summary) => rendered.push(summary.marker);
    vm.runInContext("currentFilters = () => 'source=operational&start_date=2026-11-01'; setLoadingState = () => {}; setUpdatedBadge = () => {}; renderSummary = recordSummary; renderFilterOptions = () => {}; renderCampaignTables = () => {}; renderRankings = () => {}; renderDiagnostics = () => {};", isolated);
    const first = vm.runInContext('reloadAllData()', isolated);
    const second = vm.runInContext('reloadAllData()', isolated);
    assert.equal(pending.length, 2);
    pending[1].resolve({ marker: 'new', campaigns: [{ campaign_name: 'New' }], rankings: {} });
    await second;
    pending[0].resolve({ marker: 'old', campaigns: [{ campaign_name: 'Old' }], rankings: {} });
    await first;
    assert.deepEqual(rendered, ['new']);
    assert.equal(vm.runInContext('campaignRows[0].campaign_name', isolated), 'New');
});

test('a cancelled request and its late response cannot clear the latest valid availability', async () => {
    const pending = [];
    const rendered = [];
    const loadFailures = [];
    const isolated = createDashboardSandbox({ addEventListener() {}, getElementById: () => null, querySelectorAll: () => [] });
    isolated.AbortController = AbortController;
    isolated.fetchJson = (url) => new Promise((resolve, reject) => pending.push({ url, resolve, reject }));
    isolated.recordSummary = (summary) => rendered.push(summary.marker);
    isolated.recordLoadFailure = (error) => loadFailures.push(error);
    vm.runInContext("currentFilters = () => 'source=operational&start_date=2026-11-01'; setLoadingState = () => {}; setUpdatedBadge = () => {}; renderSummary = recordSummary; renderLoadFailure = recordLoadFailure; renderFilterOptions = () => {}; renderCampaignTables = () => {}; renderRankings = () => {}; renderDiagnostics = () => {};", isolated);
    const first = vm.runInContext('reloadAllData()', isolated);
    const second = vm.runInContext('reloadAllData()', isolated);
    assert.equal(pending.length, 2);
    pending[0].reject({ name: 'AbortError' });
    pending[1].resolve({ marker: 'latest', campaigns: [{ campaign_name: 'Latest' }], rankings: {} });
    await Promise.all([first, second]);
    assert.deepEqual(rendered, ['latest']);
    assert.deepEqual(loadFailures, []);
    assert.equal(vm.runInContext('campaignRows[0].campaign_name', isolated), 'Latest');
});

test('rankings can be hidden and null percentage values are excluded', () => {
    const ranking = vm.runInContext("rankingRowsForDisplay([{lead_to_opportunity:null},{lead_to_opportunity:0.25}], {key:'best_lead_to_opportunity', metric:'lead_to_opportunity'})", sandbox);
    assert.deepEqual(Array.from(ranking).map((row) => row.lead_to_opportunity), [0.25]);
    const target = { checked: false, dataset: { rankingToggle: 'best_ctr' }, matches: (selector) => selector === '[data-ranking-toggle]' };
    const listeners = [];
    const isolated = createDashboardSandbox({
        addEventListener: (type, handler) => type === 'change' && listeners.push(handler),
        getElementById: () => null,
        querySelectorAll: () => [],
    });
    vm.runInContext("visibleRankings = ['best_ctr'];", isolated);
    vm.runInContext('bindRankingSettings()', isolated);
    isolated.HTMLInputElement = function HTMLInputElement() {};
    Object.setPrototypeOf(target, isolated.HTMLInputElement.prototype);
    listeners.find(Boolean)({ target });
    assert.equal(target.checked, false);
    assert.deepEqual(Array.from(vm.runInContext('visibleRankings', isolated)), []);
});

test('legacy ranking preferences are ignored and the nine defaults keep their order', () => {
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: () => null,
        querySelectorAll: () => [],
    });
    isolated.localStorage = { getItem: () => '[]' };
    vm.runInContext("currentBusinessScope = 'hr_motor';", isolated);
    assert.deepEqual(Array.from(vm.runInContext('loadVisibleRankings()', isolated)), [
        'top_spend', 'top_impressions', 'top_leads_salesforce', 'top_opportunities',
        'top_reservations', 'top_sales', 'top_purchases', 'best_ctr', 'best_cpc',
    ]);
});

test('formatDate does not turn null into the Unix epoch', () => {
    assert.equal(vm.runInContext('formatDate(null)', sandbox), '-');
    assert.equal(vm.runInContext('formatDate(undefined)', sandbox), '-');
    assert.equal(vm.runInContext("formatDate('')", sandbox), '-');
    assert.equal(vm.runInContext('formatDate(0)', sandbox), '-');
    assert.equal(vm.runInContext("formatDate('0')", sandbox), '-');
    assert.match(vm.runInContext("formatDate('2026-11-19')", sandbox), /19\/11\/2026/);
});

test('empty diagnostics remove the diagnostics control', () => {
    const root = { innerHTML: '' };
    const button = { classList: { added: false, add() { this.added = true; }, remove() {} } };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => id === 'campaignDiagnostics' ? root : (id === 'diagnosticsOpen' ? button : null),
        querySelectorAll: () => [],
    });
    vm.runInContext('renderDiagnostics({})', isolated);
    assert.equal(button.classList.added, true);
});

test('diagnostics with only null properties remain hidden while real evidence is rendered', () => {
    const root = { innerHTML: '' };
    const button = { classList: { added: false, removed: false, add() { this.added = true; }, remove() { this.removed = true; } } };
    const isolated = createDashboardSandbox({
        addEventListener() {},
        getElementById: (id) => id === 'campaignDiagnostics' ? root : (id === 'diagnosticsOpen' ? button : null),
        querySelectorAll: () => [],
    });
    vm.runInContext('renderDiagnostics({meta_sync_operation:{verified_at:null,last_attempt_status:null}, google_sync_operation:{verified_at:null,last_attempt_status:null}, meta_metric_rows:0, google_metric_rows:0})', isolated);
    assert.match(root.innerHTML, /Sin diagnóstico disponible/);
    root.innerHTML = '';
    vm.runInContext("renderDiagnostics({meta_metric_rows:2, last_meta_sync:'2026-11-19 10:00:00'})", isolated);
    assert.match(root.innerHTML, /Filas Meta/);
});
