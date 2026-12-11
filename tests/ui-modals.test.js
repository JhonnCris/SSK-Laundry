import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createModals } from '../resources/js/staff/modals.js';

class ElementStub {
    constructor({ visible = true } = {}) {
        this.hidden = false;
        this.visible = visible;
        this.dataset = {};
        this.style = {};
        this.isConnected = true;
        this.children = [];
        this.attributes = new Set();
    }

    querySelectorAll() { return this.children; }
    closest() { return null; }
    getClientRects() { return this.visible ? [{}] : []; }
    hasAttribute(name) { return this.attributes.has(name); }
    setAttribute(name) { this.attributes.add(name); }
    removeAttribute(name) { this.attributes.delete(name); }
    focus() { globalThis.document.activeElement = this; }
}

function setup() {
    const handlers = {};
    const origin = new ElementStub();
    const modal = new ElementStub();
    const first = new ElementStub();
    const hidden = new ElementStub({ visible: false });
    const last = new ElementStub();
    modal.hidden = true;
    modal.children = [first, hidden, last];
    globalThis.HTMLElement = ElementStub;
    globalThis.requestAnimationFrame = (callback) => callback();
    globalThis.document = {
        activeElement: origin,
        addEventListener: (name, handler) => { handlers[name] = handler; },
        querySelector: () => modal,
    };
    return { modal, origin, first, last, handlers, dialogs: createModals() };
}

test('an in-flight modal cannot close until the request finishes', () => {
    const { modal, origin, dialogs } = setup();
    dialogs.showModal('[data-test]');
    modal.dataset.requestPending = 'true';
    assert.equal(dialogs.hideModal('[data-test]'), false);
    assert.equal(modal.hidden, false);
    delete modal.dataset.requestPending;
    assert.equal(dialogs.hideModal('[data-test]'), true);
    assert.equal(modal.hidden, true);
    assert.equal(document.activeElement, origin);
});

test('keyboard focus wraps around visible modal controls', () => {
    const { modal, first, last, handlers, dialogs } = setup();
    dialogs.showModal('[data-test]');
    assert.equal(document.activeElement, first);
    last.focus();
    let prevented = false;
    handlers.keydown({ key: 'Tab', shiftKey: false, preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(document.activeElement, first);
    assert.equal(modal.hidden, false);
});

test('admin action dialogs have unique title references and named close controls', () => {
    const template = readFileSync(new URL('../resources/views/admin.blade.php', import.meta.url), 'utf8');
    const dialogs = [...template.matchAll(/<section class="profile-modal[^>]*role="dialog"[^>]*>/g)];
    assert.ok(dialogs.length > 0);
    for (const dialog of dialogs) {
        const labelled = dialog[0].match(/aria-labelledby="([^"]+)"/);
        const labelledDirectly = /aria-label="[^"]+"/.test(dialog[0]);
        assert.ok(labelled || labelledDirectly, 'dialog requires an accessible name');
        if (labelled) {
            assert.equal([...template.matchAll(new RegExp(`\\bid="${labelled[1]}"`, 'g'))].length, 1);
        }
        const content = template.slice(dialog.index + dialog[0].length, template.indexOf('</section>', dialog.index));
        const close = content.match(/<button\b[^>]*class="modal-close"[^>]*>/);
        if (close) assert.match(close[0], /aria-label="[^"]+"/);
    }
});

test('on-duty staff get a direct action to the transaction form', () => {
    const template = readFileSync(new URL('../resources/views/dashboard.blade.php', import.meta.url), 'utf8');
    const banner = template.match(/<section[^>]*data-duty-guide[^>]*>[\s\S]*?<\/section>/)?.[0] || '';
    assert.match(banner, /data-screen="transactions"/);
    assert.match(banner, /find or add the customer on the same form/);
});
