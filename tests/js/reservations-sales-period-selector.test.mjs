import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const dashboardScript = readFileSync(new URL('../../resources/js/reports/reservations-sales-dashboard.js', import.meta.url), 'utf8');
const dashboardTemplate = readFileSync(new URL('../../resources/views/reports/reservations-sales/index.blade.php', import.meta.url), 'utf8');

test('the Blade selector renders dynamic monthly periods and keeps the fixed presets', () => {
    assert.match(dashboardTemplate, /@foreach \(\(\$monthlyPeriods \?\? \[\]\) as \$monthlyPeriod\)/);
    assert.match(dashboardTemplate, /Últimos 30 días/);
    assert.match(dashboardTemplate, /value="current_month"/);
    assert.match(dashboardTemplate, /value="previous_month"/);
    assert.match(dashboardTemplate, /value="custom"/);
    assert.doesNotMatch(dashboardTemplate, /value="october_2026"[^\n]*Octubre 2026/);
});

test('monthly periods and the October alias are propagated to the URL', () => {
    const { context, element, history } = createDashboardContext({
        href: 'https://informes.example.test/informes/reservas-ventas?source=selector',
    });

    element('period').value = '2026-03';
    vm.runInContext('syncPeriodUrl()', context);
    assert.equal(new URL(history.at(-1), 'https://informes.example.test').searchParams.get('period'), '2026-03');

    element('period').value = 'october_2026';
    vm.runInContext('syncPeriodUrl()', context);
    assert.equal(new URL(history.at(-1), 'https://informes.example.test').searchParams.get('period'), 'october_2026');
});

test('fixed presets are removed from the URL while custom dates remain request filters', () => {
    const { context, element, history } = createDashboardContext({
        href: 'https://informes.example.test/informes/reservas-ventas?period=2026-03&source=selector',
    });

    element('period').value = 'custom';
    element('currentStart').value = '2026-04-01';
    element('currentEnd').value = '2026-04-30';
    element('comparisonStart').value = '2026-03-01';
    element('comparisonEnd').value = '2026-03-31';

    const query = new URLSearchParams(vm.runInContext('currentFilters()', context));
    assert.equal(query.get('period'), 'custom');
    assert.equal(query.get('current_start'), '2026-04-01');
    assert.equal(query.get('current_end'), '2026-04-30');
    assert.equal(query.get('comparison_start'), '2026-03-01');
    assert.equal(query.get('comparison_end'), '2026-03-31');

    vm.runInContext('syncPeriodUrl()', context);
    assert.equal(new URL(history.at(-1), 'https://informes.example.test').searchParams.get('period'), null);
});

test('clearing filters resets the monthly selector and removes its deep-link period', async () => {
    const { context, element, history } = createDashboardContext({
        href: 'https://informes.example.test/informes/reservas-ventas?period=2026-11',
    });
    vm.runInContext('reloadAllData = async () => {}; bindResetFilters()', context);

    element('period').value = '2026-11';
    element('currentStart').value = '2026-04-01';
    element('currentEnd').value = '2026-04-30';
    await element('resetFilters').listener('click')();

    assert.equal(element('period').value, 'last_30_days');
    assert.equal(element('currentStart').value, '');
    assert.equal(element('currentEnd').value, '');
    assert.equal(new URL(history.at(-1), 'https://informes.example.test').searchParams.get('period'), null);
});

test('changing to a dynamic month reloads the selector request and preserves the month in the URL', async () => {
    const { context, element, history } = createDashboardContext();
    vm.runInContext('reloadAllData = async () => {}; bindFilters()', context);

    element('period').value = '2026-12';
    await element('period').listener('change')({ currentTarget: element('period') });

    assert.equal(new URL(history.at(-1), 'https://informes.example.test').searchParams.get('period'), '2026-12');
});

function createDashboardContext({
    href = 'https://informes.example.test/informes/reservas-ventas',
    periodOptions = ['last_30_days', 'current_month', 'previous_month', '2026-12', '2026-11', 'october_2026', 'custom'],
} = {}) {
    const elements = new Map();
    const history = [];

    const element = (id) => {
        if (!elements.has(id)) {
            const listeners = new Map();
            elements.set(id, {
                value: '',
                options: id === 'period' ? periodOptions.map((value) => ({ value })) : [],
                dataset: id === 'reportFilters' ? { filterMode: 'standard' } : {},
                classList: createClassList(),
                addEventListener: (name, listener) => listeners.set(name, listener),
                listener: (name) => listeners.get(name),
            });
        }

        return elements.get(id);
    };

    const context = vm.createContext({
        document: {
            addEventListener: () => {},
            getElementById: element,
            querySelectorAll: () => [],
        },
        window: {
            location: { href },
            history: { replaceState: (_state, _title, url) => history.push(url) },
            localStorage: { getItem: () => null, setItem: () => {} },
            reportUserCanViewCommercialPerformance: false,
            reportUserCanManageCommercialPerformanceTarget: false,
            reportUserCanAudit: false,
        },
        localStorage: { getItem: () => null, setItem: () => {} },
        fetch: async () => ({ ok: true, json: async () => ({}) }),
        AbortController,
        URL,
        URLSearchParams,
        Intl,
        Map,
        Set,
        Array,
        console,
    });

    vm.runInContext(dashboardScript, context);

    return { context, element, history };
}

function createClassList() {
    const classes = new Set();

    return {
        add: (...items) => items.forEach((item) => classes.add(item)),
        remove: (...items) => items.forEach((item) => classes.delete(item)),
        toggle: (item, force) => {
            const shouldAdd = force === undefined ? !classes.has(item) : force;
            classes[shouldAdd ? 'add' : 'delete'](item);
            return shouldAdd;
        },
        contains: (item) => classes.has(item),
    };
}
