import test from 'node:test';
import assert from 'node:assert/strict';
import { handleStaffExpenseClick } from '../resources/js/staff/expenses.js';
import { isUncertainWrite } from '../resources/js/staff/core.js';

function setup() {
    const button = { disabled: false, closest: (selector) => selector === '[data-save-staff-expense]' ? button : null };
    const error = { hidden: true, textContent: '' };
    const fields = {
        '[data-staff-expense-mode]': { value: 'standalone' },
        '[data-staff-expense-description]': { value: 'Synthetic supplies' },
        '[data-staff-expense-category]': { value: 'supplies' },
        '[data-staff-expense-amount]': { value: '50' },
        '[data-staff-expense-date]': { value: '2026-12-11' },
        '[data-staff-expense-reference]': { value: '' },
        '[data-staff-expense-error]': error,
    };
    globalThis.document = { querySelector: () => null };
    if (!globalThis.crypto) globalThis.crypto = { randomUUID: () => 'synthetic-operation-id' };
    const app = { querySelector: (selector) => fields[selector] || null };
    return { button, error, app, event: { preventDefault() {} } };
}

test('staff expense ignores a second click while saving and preserves input on rejection', async () => {
    const { button, error, app, event } = setup();
    let resolveRequest;
    let requests = 0;
    globalThis.fetch = () => { requests++; return new Promise((resolve) => { resolveRequest = resolve; }); };
    handleStaffExpenseClick(button, event, { app });
    handleStaffExpenseClick(button, event, { app });
    assert.equal(requests, 1);
    assert.equal(button.disabled, true);
    resolveRequest({ ok: false, status: 422, json: async () => ({ message: 'Check the amount.' }) });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(button.disabled, false);
    assert.equal(error.textContent, 'Check the amount.');
    assert.equal(app.querySelector('[data-staff-expense-description]').value, 'Synthetic supplies');
});

test('an uncertain expense response blocks retry and shows an actionable error', async () => {
    const { button, error, app, event } = setup();
    globalThis.fetch = async () => { throw new Error('offline'); };
    handleStaffExpenseClick(button, event, { app });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(button.disabled, true);
    assert.match(error.textContent, /Could not confirm this expense/);
    assert.equal(isUncertainWrite({ status: 200 }), true);
    assert.equal(isUncertainWrite({ status: 500 }), true);
    assert.equal(isUncertainWrite({ status: 422 }), false);
});

test('a confirmed staff expense resets the form and shows a ten-second success toast', async () => {
    const { button, error, app, event } = setup();
    const nodes = [];
    const stack = { appendChild: (node) => nodes.push(node) };
    globalThis.document.querySelector = (selector) => selector === '[data-toast-stack]' ? stack : null;
    globalThis.document.createElement = () => ({ setAttribute() {}, addEventListener() {}, append() {}, remove() {} });
    const originalTimeout = globalThis.setTimeout;
    let delay;
    globalThis.setTimeout = (_callback, milliseconds) => { delay = milliseconds; };
    try {
        globalThis.fetch = async () => ({ ok: true, status: 200, json: async () => ({ message: 'Saved.' }) });
        handleStaffExpenseClick(button, event, { app });
        await new Promise((resolve) => setImmediate(resolve));
        assert.equal(button.disabled, false);
        assert.equal(error.hidden, true);
        assert.equal(app.querySelector('[data-staff-expense-description]').value, '');
        assert.equal(nodes.length, 1);
        assert.equal(delay, 10000);
    } finally {
        globalThis.setTimeout = originalTimeout;
    }
});
