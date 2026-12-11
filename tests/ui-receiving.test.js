import test from 'node:test';
import assert from 'node:assert/strict';
import { handleAdminClick, updateProcurementCost } from '../resources/js/staff/admin.js';

function setup(storage = new Map(), userId = '1') {
    const button = { disabled: false, closest: (selector) => selector === '[data-confirm-procurement]' ? button : null };
    const modal = { dataset: {}, setAttribute() {}, removeAttribute() {} };
    const error = { hidden: true, textContent: '' };
    const values = {
        '[data-po-item]': { value: '1' }, '[data-po-invoiced-qty]': { value: '2' },
        '[data-po-qty]': { value: '2' }, '[data-po-confirm-line]': { checked: true },
    };
    const line = { querySelector: (selector) => values[selector] || null };
    const retry = { hidden: true, disabled: false };
    const fields = { '[data-po-error]': error, '[data-procurement-modal]': modal, '[data-confirm-procurement]': button, '[data-retry-pending-receipt]': retry };
    globalThis.localStorage = { getItem: (key) => storage.get(key) ?? null, setItem: (key, value) => storage.set(key, value), removeItem: (key) => storage.delete(key) };
    globalThis.document = {
        querySelector: (selector) => fields[selector] || null,
        querySelectorAll: (selector) => selector === '[data-po-line]' ? [line] : [],
    };
    let confirm;
    const ctx = { app: { dataset: { userId } }, showModal() {}, hideModal() {}, openConfirm: (_title, _body, callback) => { confirm = callback; } };
    return { button, modal, retry, error, values, ctx, storage, getConfirm: () => confirm, event: { preventDefault() {} } };
}

test('stock receiving submits only once and preserves the form after validation failure', async () => {
    const { button, modal, error, ctx, getConfirm, event } = setup();
    let resolveRequest;
    let requests = 0;
    globalThis.fetch = () => { requests++; return new Promise((resolve) => { resolveRequest = resolve; }); };
    handleAdminClick(button, event, ctx);
    getConfirm()();
    getConfirm()();
    assert.equal(requests, 1);
    assert.equal(button.disabled, true);
    assert.equal(modal.dataset.requestPending, 'true');
    resolveRequest({ ok: false, status: 422, json: async () => ({ message: 'Check the receipt.' }) });
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(button.disabled, false);
    assert.equal(modal.dataset.requestPending, undefined);
    assert.equal(error.textContent, 'Check the receipt.');
});

test('an uncertain stock receipt remains open and cannot be resubmitted', async () => {
    const { button, modal, error, ctx, getConfirm, event } = setup();
    let requests = 0;
    globalThis.fetch = async () => { requests++; throw new Error('offline'); };
    handleAdminClick(button, event, ctx);
    getConfirm()();
    await new Promise((resolve) => setImmediate(resolve));
    getConfirm()();
    assert.equal(requests, 1);
    assert.equal(button.disabled, true);
    assert.equal(modal.dataset.requestPending, 'true');
    assert.match(error.textContent, /Could not confirm this stock receiving record/);
});

test('refresh recovery retries the original receipt payload for the same user', async () => {
    const storage = new Map();
    const first = setup(storage);
    let original;
    globalThis.fetch = async (_url, options) => { original = options.body; throw new Error('offline'); };
    handleAdminClick(first.button, first.event, first.ctx);
    first.getConfirm()();
    await new Promise((resolve) => setImmediate(resolve));
    const refreshed = setup(storage);
    const open = { closest: (selector) => selector === '[data-open-procurement]' ? open : null };
    handleAdminClick(open, refreshed.event, refreshed.ctx);
    assert.equal(refreshed.button.disabled, true);
    assert.equal(refreshed.retry.hidden, false);
    let retried;
    globalThis.fetch = async (_url, options) => { retried = options.body; return { ok: false, status: 422, json: async () => ({ message: 'Review required' }) }; };
    const retryClick = { closest: (selector) => selector === '[data-retry-pending-receipt]' ? refreshed.retry : null };
    handleAdminClick(retryClick, refreshed.event, refreshed.ctx);
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(retried, original);
    assert.equal(refreshed.button.disabled, true);
    assert.equal(storage.has('ssk_pending_receipt_v1_1'), true);
});

test('receiving refuses to submit if recovery storage fails', () => {
    const state = setup();
    globalThis.localStorage.setItem = () => { throw new Error('quota'); };
    let requests = 0;
    globalThis.fetch = () => { requests++; };
    handleAdminClick(state.button, state.event, state.ctx);
    state.getConfirm()();
    assert.equal(requests, 0);
    assert.match(state.error.textContent, /Cannot securely save/);
});

test('pending receipts are scoped to the signed-in user', () => {
    const storage = new Map([['ssk_pending_receipt_v1_1', JSON.stringify({ operation_id: 'operation-12345678', items: [] })]]);
    const state = setup(storage, '2');
    const open = { closest: (selector) => selector === '[data-open-procurement]' ? open : null };
    handleAdminClick(open, state.event, state.ctx);
    assert.equal(state.retry.hidden, true);
    assert.equal(state.button.disabled, false);
    assert.equal(state.storage.has('ssk_pending_receipt_v1_2'), false);
});

test('stock receiving shows only an entered purchase cost, never an invented zero', () => {
    const total = { textContent: '' };
    const modal = { querySelector: () => total };
    updateProcurementCost(modal, '');
    assert.equal(total.textContent, 'Not entered');
    updateProcurementCost(modal, '1250');
    assert.match(total.textContent, /1,250\.00/);
    updateProcurementCost(modal, '-1');
    assert.equal(total.textContent, 'Enter a valid cost');
});

test('stock receiving submits a missing invoice quantity as unknown', async () => {
    const { button, values, ctx, getConfirm, event } = setup();
    values['[data-po-invoiced-qty]'].value = '';
    let sent;
    globalThis.fetch = async (_url, options) => {
        sent = JSON.parse(options.body);
        return { ok: false, status: 422, json: async () => ({ message: 'Synthetic rejection.' }) };
    };
    handleAdminClick(button, event, ctx);
    getConfirm()();
    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(sent.items[0].quantity_invoiced, null);
    assert.equal(sent.items[0].quantity_received, 2);
});
