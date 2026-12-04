import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const dashboardScript = readFileSync(new URL('../../resources/js/reports/reservations-sales-dashboard.js', import.meta.url), 'utf8');

test('an obsolete commercial performance failure cannot overwrite the latest request state', async () => {
    const pending = [];
    const { context, element } = createDashboardContext((url, options) => new Promise((resolve, reject) => {
        pending.push({ url, options, resolve, reject });
    }));

    const firstRequest = vm.runInContext('reloadCommercialPerformance()', context);
    const secondRequest = vm.runInContext('reloadCommercialPerformance()', context);

    assert.equal(pending.length, 2);
    pending[0].reject(new Error('old request failed'));
    await firstRequest;

    assert.equal(element('performanceLoadError').classList.contains('is-hidden'), true);
    assert.equal(element('performanceLoadErrorMessage').textContent, '');

    const abortError = new Error('latest request aborted');
    abortError.name = 'AbortError';
    pending[1].reject(abortError);
    await secondRequest;

    assert.equal(element('performanceLoadError').classList.contains('is-hidden'), true);
});

test('partial universe absence indicators render as N/D', () => {
    const { context, element } = createDashboardContext(() => Promise.resolve({ ok: true, json: async () => ({}) }));

    vm.runInContext(`renderPerformanceUniverse({
        evaluable_commercials: 0,
        active_not_evaluable_commercials: 0,
        excluded_no_activity_commercials: null,
        individual_target: 18,
        global_target: null,
        global_fulfillment_pct: null,
        complete: false,
    }, false)`, context);

    assert.match(element('performanceUniverse').textContent, /N\/D excluidos sin actividad/);
    assert.doesNotMatch(element('performanceUniverse').textContent, /undefined/);
});

function createDashboardContext(fetch) {
    const elements = new Map();

    const element = (id) => {
        if (!elements.has(id)) {
            elements.set(id, {
                value: id === 'performanceMonth' ? '2026-08' : '',
                innerHTML: '',
                textContent: '',
                disabled: false,
                readOnly: false,
                classList: createClassList(),
                querySelector: (selector) => selector === '[data-performance-load-error-message]'
                    ? element('performanceLoadErrorMessage')
                    : null,
                addEventListener: () => {},
                insertAdjacentHTML: () => {},
                options: [],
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
            addEventListener: () => {},
            location: { href: 'https://informes.example.test/informes/reservas-ventas' },
            history: { replaceState: () => {} },
            localStorage: { getItem: () => null, setItem: () => {} },
            reportUserCanViewCommercialPerformance: true,
            reportUserCanManageCommercialPerformanceTarget: false,
            reportUserCanAudit: false,
        },
        localStorage: { getItem: () => null, setItem: () => {} },
        fetch,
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

    return { context, element };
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
