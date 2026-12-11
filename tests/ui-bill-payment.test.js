import test from 'node:test';
import assert from 'node:assert/strict';
import { handleBillsClick } from '../resources/js/staff/bills.js';

function setup() {
    const button = { disabled: false, closest: (selector) => selector === '[data-confirm-pay]' ? button : null };
    const modal = { dataset: {}, setAttribute() {}, removeAttribute() {} };
    const error = { hidden: true, textContent: '' };
    const fields = {
        '[data-pay-modal]': modal,
        '[data-pay-error]': error,
        '[data-pay-amount]': { value: '50' },
        '[data-pay-billed]': { value: '100' },
        '[data-pay-statement-id]': { value: '1' },
        '[data-pay-date]': { value: '2026-12-11' },
        '[data-pay-reference]': { value: '' },
        '[data-pay-notes]': { value: '' },
    };
    globalThis.document = { querySelector: (selector) => fields[selector] || null };
    const app = { querySelector: () => null };
    return { button, modal, error, ctx: { app }, event: { preventDefault() {} } };
}

test('bill payment sends one request while pending and stays open on validation failure', async () => {
    const { button, modal, error, ctx, event } = setup();
    let resolveRequest;
    let requests = 0;
    globalThis.fetch = () => { requests++; return new Promise((resolve) => { resolveRequest = resolve; }); };
    handleBillsClick(button, event, ctx);
    handleBillsClick(button, event, ctx);
    assert.equal(requests, 1);
    assert.equal(button.disabled, true);
    assert.equal(modal.dataset.requestPending, 'true');
    resolveRequest({ ok: false, status: 422, json: async () => ({ message: 'Check the amount.' }) });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(button.disabled, false);
    assert.equal(modal.dataset.requestPending, undefined);
    assert.equal(error.textContent, 'Check the amount.');
});

test('an uncertain bill payment response blocks accidental retry', async () => {
    const { button, modal, error, ctx, event } = setup();
    globalThis.fetch = async () => { throw new Error('offline'); };
    handleBillsClick(button, event, ctx);
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(button.disabled, true);
    assert.equal(modal.dataset.requestPending, 'true');
    assert.match(error.textContent, /Could not confirm this payment/);
});
