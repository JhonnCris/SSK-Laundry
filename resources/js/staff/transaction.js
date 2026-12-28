    /**
 * Transaction module: load details, pricing, payment, receipt
 */
import { api, esc, isUncertainWrite, money, shopInfo } from './core.js';
import { getSelectedCustomer, customerFullName } from './customers.js';

export function createTransaction(app, { showModal, hideModal, openNotice, loadStaffBootstrap }) {
    const setOutputValue = (output, value) => {
        const quantity = Math.min(99, Math.max(0, Math.floor(Number(value) || 0)));
        output.value = String(quantity);
        output.textContent = String(quantity);
    };

    const activeWorkflow = () => {
        const open = app.querySelector('[data-workflow]:not([hidden])');
        return open || app.querySelector('[data-workflow="drop_off"]') || app.querySelector('[data-workflow]');
    };

    const getAddOns = () => {
        const items = [];
        const workflow = activeWorkflow();
        const canAddDetergent = workflow?.dataset.workflow !== 'self_service' || pickedLines().some((line) => line.type === 'washer');
        app.querySelectorAll('.add-on').forEach((item) => {
            if (item.hasAttribute('data-detergent-item') && (item.closest('[data-workflow]') !== workflow || !canAddDetergent)) {
                return;
            }
            const out = item.querySelector('output');
            const qty = Number(out?.value || out?.textContent || 0);
            if (qty > 0) {
                items.push({
                    name: item.querySelector('strong')?.textContent?.trim() || 'Item',
                    qty,
                    price: Number(item.dataset.price || 0),
                    id: Number(item.dataset.itemId || 0),
                });
            }
        });
        return items;
    };

    const isSelfService = () =>
        app.querySelector('[data-service].is-selected')?.dataset?.service === 'self_service';

    const WASH_MINUTES = 38;
    const SIZE_LABEL = { giant: 'Giant', titan: 'Titan' };
    const rates = () => app._bootstrap?.machine_rates || [];
    const machines = () => app._bootstrap?.machines || [];
    const rateFor = (size, kind, minutes = 0) =>
        rates().find((r) => r.size === size && r.kind === kind && Number(r.minutes) === Number(minutes));
    const dryMinutesFor = (size) =>
        rates()
            .filter((r) => r.size === size && r.kind === 'dry')
            .map((r) => Number(r.minutes))
            .sort((a, b) => a - b);
    const picked = () => (app._picked = app._picked || new Map());
    const planned = () => (app._plannedMachines = app._plannedMachines || new Map());

    /** Selected machines that are still free, each with its time and price. */
    const pickedLines = () => {
        const lines = [];
        picked().forEach((minutes, id) => {
            const m = machines().find((x) => x.id === id && x.status === 'available');
            if (!m) return;
            if (m.type === 'washer') {
                const r = rateFor(m.size, 'wash');
                lines.push({ id, name: m.name, type: 'washer', size: m.size, minutes: WASH_MINUTES, price: Number(r?.price || 0), capacity: Number(r?.capacity_kg || 0) });
            } else {
                const mins = dryMinutesFor(m.size).includes(minutes) ? minutes : dryMinutesFor(m.size)[0];
                lines.push({ id, name: m.name, type: 'dryer', size: m.size, minutes: mins, price: Number(rateFor(m.size, 'dry', mins)?.price || 0), capacity: 0 });
            }
        });
        return lines;
    };

    const machineSummaryText = (lines) => {
        const w = lines.filter((l) => l.type === 'washer').length;
        const d = lines.length - w;
        return [w ? `${w} washer${w > 1 ? 's' : ''}` : '', d ? `${d} dryer${d > 1 ? 's' : ''}` : ''].filter(Boolean).join(' · ');
    };

    const renderMachinePicker = () => {
        const box = app.querySelector('[data-machine-picker]');
        if (!box) return;
        app._pickerFor = app._bootstrap;
        const list = machines();
        const free = new Set(list.filter((m) => m.status === 'available').map((m) => m.id));
        picked().forEach((_, id) => {
            if (!free.has(id)) picked().delete(id);
        });
        if (!list.length) {
            box.innerHTML = '<p class="dash-empty">No machines set up yet. Ask the admin to add machines.</p>';
            return;
        }
        const machineInfoLabel = (m) => {
            const r = m.type === 'washer' ? rateFor(m.size, 'wash') : null;
            return `${SIZE_LABEL[m.size] || m.size}${r?.capacity_kg ? ` · up to ${Number(r.capacity_kg)} kg` : ' dryer'}`;
        };
        const tile = (m) => {
            const isFree = m.status === 'available';
            const on = isFree && picked().has(m.id);
            const r = m.type === 'washer' ? rateFor(m.size, 'wash') : null;
            const info = machineInfoLabel(m);
            const price = m.type === 'washer' ? `${money(r?.price)} per use` : on ? 'Choose billing option below' : 'Price by billing option';
            const state = isFree ? (on ? 'Selected ✓' : 'Tap to add') : m.status.replace(/_/g, ' ');
            const minutes = on && m.type === 'dryer'
                ? `<select data-pick-minutes="${m.id}" aria-label="Dryer billing option for ${esc(m.name)}">${dryMinutesFor(m.size)
                      .map((min) => `<option value="${min}"${min === (pickedLines().find((l) => l.id === m.id)?.minutes) ? ' selected' : ''}>${money(rateFor(m.size, 'dry', min)?.price)} billing tier</option>`)
                      .join('')}</select>`
                : '';
            return `<div class="machine-tile${on ? ' is-selected' : ''}${isFree ? '' : ' is-busy'}"><button type="button" data-pick-machine="${m.id}" aria-pressed="${on}" ${isFree ? '' : 'disabled'}><strong>${esc(m.name)}</strong><small>${esc(info)}</small><span class="tile-price">${esc(price)}</span><em>${esc(state)}</em></button>${minutes}</div>`;
        };
        box.innerHTML = [['washer', 'Washers'], ['dryer', 'Dryers']]
            .map(([type, label]) => {
                const tiles = list.filter((m) => m.type === type).map(tile).join('');
                return `<div class="machine-group"><h3>${label}</h3><div class="machine-tiles">${tiles || '<p class="dash-empty">None set up.</p>'}</div></div>`;
            })
            .join('');
    };

    const plannedMachineLines = () => {
        const lines = [];
        planned().forEach((uses, id) => {
            const machine = machines().find((entry) => entry.id === id && entry.status === 'available');
            if (machine) lines.push({ id, name: machine.name, type: machine.type, size: machine.size, uses: uses === '' ? null : Number(uses) });
        });
        return lines;
    };

    const renderDropOffMachinePicker = () => {
        const box = app.querySelector('[data-dropoff-machine-picker]');
        const card = box?.closest('.machine-plan-card');
        if (!box) return;
        const opt = app.querySelector('[data-workflow="drop_off"] [data-service-price]')?.selectedOptions?.[0];
        const hasService = opt && !opt.dataset.none && opt.dataset.requiresWasher !== undefined;
        const reqWasher = !hasService || opt.dataset.requiresWasher === '1';
        const reqDryer = !hasService || opt.dataset.requiresDryer === '1';

        planned().forEach((_, id) => {
            const m = machines().find((entry) => entry.id === id);
            if (!m || (m.type === 'washer' && !reqWasher) || (m.type === 'dryer' && !reqDryer)) {
                planned().delete(id);
            }
        });

        if (hasService && !reqWasher && !reqDryer) {
            if (card) card.hidden = true;
            box.innerHTML = '';
            return;
        }
        if (card) card.hidden = false;

        const list = machines();
        if (!list.length) {
            box.innerHTML = '<p class="dash-empty">No machines are set up yet. Add the actual machines before the order is ready.</p>';
            return;
        }
        const groups = [];
        if (reqWasher) groups.push(['washer', 'Washers']);
        if (reqDryer) groups.push(['dryer', 'Dryers']);
        box.innerHTML = groups
            .map(([type, label]) => {
                const rows = list.filter((machine) => machine.type === type).map((machine) => {
                    const selected = planned().has(machine.id);
                    const enabled = machine.status === 'available';
                    const uses = planned().get(machine.id) ?? 1;
                    const r = machine.type === 'washer' ? rateFor(machine.size, 'wash') : null;
                    const info = `${SIZE_LABEL[machine.size] || machine.size}${r?.capacity_kg ? ` · up to ${Number(r.capacity_kg)} kg` : ' dryer'}`;
                    return `<label class="machine-plan-row${selected ? ' is-selected' : ''}${enabled ? '' : ' is-busy'}"><input type="checkbox" data-plan-machine="${machine.id}" ${selected ? 'checked' : ''} ${enabled ? '' : 'disabled'}><span><strong>${esc(machine.name)}</strong><small>${esc(info)}</small></span><input type="number" data-plan-uses="${machine.id}" min="1" max="12" value="${uses}" aria-label="Uses for ${esc(machine.name)}" ${selected && enabled ? '' : 'disabled'}></label>`;
                }).join('');
                return `<div class="machine-plan-group"><h3>${label}</h3>${rows || '<p class="dash-empty">None set up.</p>'}</div>`;
            }).join('');
    };

    const getLoadKg = (workflow) => {
        const input = workflow?.querySelector('[data-load-kg]');
        const raw = Number(input?.value);
        if (!input || input.value === '' || Number.isNaN(raw) || raw < 0) return 0;
        return raw;
    };

    const getServiceCharge = (workflow, selfService) => {
        if (!workflow) return { amount: 0, label: '—', duration: null };
        if (selfService) {
            const lines = pickedLines();
            const selected = workflow.querySelector('[data-service-price]')?.selectedOptions?.[0];
            const serviceId = Number(selected?.dataset?.serviceId || 0) || null;
            return {
                amount: lines.length ? lines.reduce((sum, l) => sum + l.price, 0) : Number(selected?.value || 0),
                label: machineSummaryText(lines) || selected?.textContent?.trim() || '—',
                serviceId,
                duration: lines.length ? Math.max(...lines.map((l) => l.minutes)) : null,
                kg: getLoadKg(workflow),
                machines: lines,
            };
        }
        const priceSelect = workflow.querySelector('[data-service-price]');
        const rate = Number(priceSelect?.value || 0);
        const label = priceSelect?.selectedOptions?.[0]?.textContent?.trim() || '—';
        const serviceId = Number(priceSelect?.selectedOptions?.[0]?.dataset?.serviceId || 0) || null;
        return { amount: rate, label, duration: null, kg: getLoadKg(workflow), rate, serviceId };
    };

    const buildSummary = () => {
        const workflow = activeWorkflow();
        const selfService = isSelfService();
        const addOns = getAddOns();
        const addOnTotal = addOns.reduce((s, i) => s + i.qty * i.price, 0);
        const service = getServiceCharge(workflow, selfService);
        const hasLaundry = Boolean(service.serviceId);
        const hasAddOns = addOnTotal > 0;
        const subtotalCents = Math.round((service.amount + addOnTotal) * 100);
        const markupPercent = Number(app._bootstrap?.markup_percent ?? 0);
        const markupCents = Math.round(subtotalCents * Math.round(markupPercent * 100) / 10000);
        const total = (subtotalCents + markupCents) / 100;
        return {
            selfService,
            hasLaundry,
            hasAddOns,
            addOns,
            addOnTotal,
            subtotal: subtotalCents / 100,
            markupPercent,
            markup: markupCents / 100,
            service,
            serviceAmount: service.amount,
            kg: service.kg || 0,
            duration: service.duration,
            machines: service.machines || [],
            plannedMachines: selfService ? [] : plannedMachineLines(),
            payLater: app.querySelector('[data-inline-payment-mode]:checked')?.value === 'later',
            total,
            customer: customerFullName(app),
        };
    };

    const update = (preserveMachinePicker = false) => {
        if (app._pickerFor !== app._bootstrap) renderMachinePicker();
        if (!preserveMachinePicker) renderDropOffMachinePicker();
        const workflow = activeWorkflow();
        const showDetergent = workflow?.dataset.workflow !== 'self_service' || pickedLines().some((line) => line.type === 'washer');
        app.querySelectorAll('[data-self-service-detergent]').forEach((field) => {
            field.hidden = !showDetergent;
        });
        const s = buildSummary();
        app._lastSummary = s;

        const title = app.querySelector('[data-summary-title]');
        if (title) {
            title.textContent = s.hasLaundry ? 'Review laundry order' : s.hasAddOns ? 'Review counter purchase' : 'Order review';
        }

        const show = s.hasLaundry || s.hasAddOns;
        const toggle = (sel, visible) => {
            const el = app.querySelector(sel);
            if (el) el.hidden = !visible;
        };
        const set = (sel, val) => {
            app.querySelectorAll(sel).forEach((el) => {
                el.textContent = val;
            });
        };

        toggle('[data-summary-empty]', !show);
        toggle('[data-summary-service-block]', s.hasLaundry);
        toggle('[data-summary-items-block]', s.hasAddOns);
        toggle('[data-summary-total-block]', show);

        toggle('[data-row-basket]', !s.selfService);
        toggle('[data-row-kg]', s.kg > 0);
        toggle('[data-row-duration]', (s.selfService && s.machines.length > 0) || (!s.selfService && s.plannedMachines.length > 0));
        toggle('[data-row-service-type]', !s.selfService && s.service.amount > 0);

        const basketTag = app.querySelector('[data-basket-tag]');
        const hasBasket = !!basketTag?.value;
        set('[data-summary-tag]', basketTag?.value || '—');
        const basketSelected = app.querySelector('[data-basket-selected]');
        const basketAdd = app.querySelector('[data-basket-add]');
        if (basketSelected) basketSelected.hidden = !hasBasket;
        if (basketAdd) basketAdd.hidden = hasBasket;
        set('[data-summary-service]', s.selfService ? 'Self Service' : 'Drop Off');
        set('[data-summary-kg]', s.kg ? `${s.kg} kg` : '—');
        set('[data-summary-duration]', s.selfService ? (s.machines.length ? machineSummaryText(s.machines) : '—') : (s.plannedMachines.length ? s.plannedMachines.map((machine) => `${machine.name} × ${machine.uses ?? '—'}`).join(', ') : '—'));
        set('[data-summary-service-type]', s.service.label || '—');
        toggle('[data-summary-markup]', show && s.markupPercent > 0);
        set('[data-summary-subtotal]', money(s.subtotal));
        set('[data-markup-rate]', s.markupPercent);
        set('[data-markup-amount]', money(s.markup));
        set('[data-total]', money(s.total));

        const itemsEl = app.querySelector('[data-summary-items]');
        if (itemsEl) {
            itemsEl.innerHTML = s.addOns
                .map((i) => `<div><dt>${esc(i.name)} × ${i.qty}</dt><dd>${money(i.qty * i.price)}</dd></div>`)
                .join('');
        }

        const preview = app.querySelector('[data-kg-preview]');
        if (preview) {
            preview.hidden = !(s.selfService && s.machines.length);
            const strong = preview.querySelector('strong');
            if (strong) {
                strong.textContent = `${money(s.service.amount)} (${s.machines.map((l) => `${l.name} ${money(l.price)}`).join(' + ')})`;
            }
        }
        const bar = app.querySelector('[data-machine-total]');
        if (bar) {
            bar.hidden = !(s.selfService && s.machines.length);
            bar.innerHTML = `<span>${esc(machineSummaryText(s.machines))}</span><strong>${money(s.service.amount)}</strong>`;
        }
        const hint = app.querySelector('[data-capacity-hint]');
        if (hint) {
            const cap = s.machines.reduce((sum, l) => sum + l.capacity, 0);
            hint.classList.toggle('is-error', cap > 0 && s.kg > cap);
            hint.textContent = cap > 0 && s.kg > cap
                ? `Heavier than the selected washers hold (${cap} kg). Add another washer or lighten the load.`
                : cap > 0 ? `Selected washers hold up to ${cap} kg.` : 'Price is per machine, not per kg.';
        }

        const saveBtn = app.querySelector('[data-save]');
        if (saveBtn) {
            saveBtn.disabled = !(s.hasLaundry || s.hasAddOns);
            saveBtn.textContent = 'Save transaction';
        }

        const inlinePayment = app.querySelector('[data-inline-payment]');
        if (inlinePayment) inlinePayment.hidden = !show;
        const laterOption = app.querySelector('[data-inline-pay-later]');
        const canPayLater = !s.selfService && s.hasLaundry;
        if (laterOption) laterOption.hidden = !canPayLater;
        const laterInput = app.querySelector('[data-inline-payment-mode][value="later"]');
        if (!canPayLater && laterInput?.checked) {
            const nowInput = app.querySelector('[data-inline-payment-mode][value="now"]');
            if (nowInput) nowInput.checked = true;
            s.payLater = false;
        }
        const cashField = app.querySelector('[data-inline-cash-field]');
        if (cashField) cashField.hidden = s.payLater;
        const cash = Number(app.querySelector('[data-inline-payment-cash]')?.value);
        const change = s.payLater || Number.isNaN(cash) || cash < s.total ? null : cash - s.total;
        const changeRow = app.querySelector('[data-inline-change]');
        if (changeRow) {
            changeRow.hidden = change === null;
            const amount = changeRow.querySelector('strong');
            if (amount) amount.textContent = money(change || 0);
        }
    };

    const resetTransactionForm = () => {
        app.querySelectorAll('.add-on output').forEach((el) => {
            el.value = '0';
            el.textContent = '0';
        });
        app.querySelectorAll('[data-load-kg]').forEach((el) => {
            el.value = '';
        });
        const notes = app.querySelector('.notes-card textarea');
        if (notes) notes.value = '';
        picked().clear();
        planned().clear();
        renderMachinePicker();
        const basketTag = app.querySelector('[data-basket-tag]');
        if (basketTag) {
            basketTag.value = '';
        }
        const basketPicker = app.querySelector('[data-basket-picker]');
        if (basketPicker) basketPicker.hidden = true;
        app._pendingBasket = null;
        update();
    };

    const buildSavePayload = (s, cash) => {
        const workflow = activeWorkflow();
        const selfService = isSelfService();
        const canAddDetergent = workflow?.dataset.workflow !== 'self_service' || pickedLines().some((line) => line.type === 'washer');
        const items = [];
        app.querySelectorAll('.add-on').forEach((el) => {
            const qty = Number(el.querySelector('output')?.textContent || 0);
            const id = Number(el.dataset.itemId || 0);
            const isDetergent = el.hasAttribute('data-detergent-item');
            const fromActiveWorkflow = !isDetergent || el.closest('[data-workflow]') === workflow;
            if (qty > 0 && id && fromActiveWorkflow && (!isDetergent || canAddDetergent)) {
                items.push({ inventory_item_id: id, quantity: qty });
            }
        });
        const serviceSelect = workflow?.querySelector('[data-service-price]');
        const serviceId = Number(serviceSelect?.selectedOptions?.[0]?.dataset?.serviceId || 0) || null;
        const customer = getSelectedCustomer(app);
        const quickName = (app.querySelector('[data-quick-customer-name]')?.value || '').trim();
        return {
            customer_id: customer?.id || null,
            customer_name: customer?.id ? null : quickName || null,
            transaction_type: selfService ? 'self_service' : 'drop_off',
            basket_code: selfService ? null : app.querySelector('[data-basket-tag]')?.value || null,
            service_id: serviceId,
            service_amount: s.serviceAmount || 0,
            machines: selfService ? s.machines.map((l) => ({ machine_id: l.id, minutes: l.minutes })) : s.plannedMachines.map((l) => ({ machine_id: l.id, uses: l.uses })),
            pay_later: !!s.payLater,
            load_weight_kg: s.kg || null,
            detergent_item_id: null,
            detergent_quantity: 0,
            items,
            notes: (app.querySelector('.notes-card textarea')?.value || '').trim(),
            cash_tendered: s.payLater ? null : cash,
            total_amount: s.total,
            operation_id: app._payToken || null,
        };
    };

    const buildReceiptHtml = (s) => {
        const shop = shopInfo(app);
        const plain = (t) => String(t || '').split('·')[0].trim();
        const createdAt = new Date(s.createdAt || Date.now());
        const when = createdAt.toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });
        const servedBy = app._bootstrap?.user?.name || '—';
        const readyAt = new Date(createdAt);
        readyAt.setDate(readyAt.getDate() + 1);
        readyAt.setHours(17, 0, 0, 0);
        const rows = [];
        const line = (label, amount) => rows.push(`<tr><td>${esc(label)}</td><td>${amount == null ? '' : money(amount)}</td></tr>`);
        const detail = (text) => rows.push(`<tr class="receipt-detail"><td colspan="2">${esc(text)}</td></tr>`);

        if (s.hasLaundry) {
            if (s.selfService) {
                s.machines.forEach((l) => line(`${l.name} (${SIZE_LABEL[l.size] || l.size})`, l.price));
                if (s.machines.length) detail(`Machines used: ${machineSummaryText(s.machines)}`);
                else line(plain(s.service.label), s.serviceAmount);
            } else {
                line(`Drop Off – ${plain(s.service.label)}`, s.serviceAmount);
            }
            if (s.kg) detail(`Load: ${s.kg} kg`);
        }
        s.addOns.forEach((i) => line(`${i.name} × ${i.qty}`, i.qty * i.price));
        if (s.markupPercent > 0) line('Markup (' + s.markupPercent + '%)', s.markup);

        return `<div class="receipt">
            <div class="receipt-brand"><strong>${esc(shop.name)}</strong><small>${esc(shop.address || shop.tagline)}</small></div>
            <hr>
            <div class="receipt-order"><strong>Order #${s.receiptId ? esc(s.receiptId) : '—'}</strong><span>${esc(when)}</span></div>
            <div class="receipt-meta-grid"><span>Customer</span><strong>${esc(s.customer || '—')}</strong><span>Staff</span><strong>${esc(servedBy)}</strong></div>
            <hr>
            <table class="receipt-lines">${rows.join('')}</table>
            <hr>
            <table class="receipt-totals">
                <tr class="receipt-grand"><td>Total</td><td>${money(s.total)}</td></tr>
                ${s.payLater ? '' : `<tr><td>Cash tendered</td><td>${money(s.cashReceived)}</td></tr><tr><td>Change</td><td>${money(s.change)}</td></tr>`}
            </table>
            <div class="receipt-paid">${s.payLater ? 'UNPAID – pay on release' : 'PAID'}</div>
            ${s.hasLaundry && !s.selfService ? `<div class="receipt-ready"><strong>Ready: ${esc(readyAt.toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' }))}</strong><span>Please bring this receipt at pickup and claim within ${shop.claimDays} days.</span></div>` : ''}
            <p class="receipt-footer">Thank you for choosing ${esc(shop.name)}!</p>
            ${s.notifyUrl && s.hasLaundry && !s.selfService ? `<div class="receipt-notify"><img alt="QR code" width="110" height="110" loading="lazy" decoding="async" src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=0&data=${encodeURIComponent(s.notifyUrl)}"><small>Scan for a pickup notification.</small></div>` : ''}
        </div>`;
    };

    const payDue = () => (app._payMode === 'claim' ? Number(app._claim?.total || 0) : Number(app._lastSummary?.total || 0));

    const recalcPaymentChange = () => {
        const cashInput = document.querySelector('[data-payment-cash]');
        const changeEl = document.querySelector('[data-payment-change]');
        const err = document.querySelector('[data-payment-error]');
        const btn = document.querySelector('[data-confirm-payment]');
        if (!cashInput) return;
        if (app._payMode === 'later') {
            if (btn) btn.disabled = false;
            return;
        }
        const cash = Number(cashInput.value);
        const due = payDue();
        const ok = !Number.isNaN(cash) && cashInput.value !== '' && cash + 1e-9 >= due;
        if (changeEl) changeEl.textContent = ok ? money(cash - due) : '—';
        const changeRow = document.querySelector('[data-payment-change-row]');
        if (changeRow) changeRow.hidden = !ok;
        if (err) {
            err.hidden = ok || cashInput.value === '';
            err.textContent = ok || cashInput.value === '' ? '' : 'Cash is less than total due.';
        }
        if (btn) btn.disabled = !ok;
    };

    const setPaymentMode = (mode) => {
        const previousMode = app._payMode;
        app._payMode = mode;
        const s = app._lastSummary;
        if (s && mode !== 'claim') s.payLater = mode === 'later';
        const cashInput = document.querySelector('[data-payment-cash]');
        if (previousMode !== mode && cashInput) cashInput.value = '';
        const text = (sel, value) => {
            const el = document.querySelector(sel);
            if (el) el.textContent = value;
        };
        text('[data-payment-title]', { new: 'Record payment', later: 'Save without payment', claim: 'Collect payment' }[mode]);
        text('[data-payment-hint]', {
            new: 'Collect cash from the customer, then confirm to issue a receipt.',
            later: 'No cash is taken now. The customer pays when the laundry is released, and it cannot be released until it is paid.',
            claim: 'This laundry is unpaid. Collect the cash now, then it will be released to the customer.',
        }[mode]);
        const confirmBtn = document.querySelector('[data-confirm-payment]');
        if (confirmBtn) confirmBtn.textContent = { new: 'Confirm payment', later: 'Save order', claim: 'Collect & release' }[mode];
        const cashField = document.querySelector('[data-payment-cash-field]');
        if (cashField) cashField.hidden = mode === 'later';
        const changeRow = document.querySelector('[data-payment-change-row]');
        if (changeRow && mode === 'later') changeRow.hidden = true;
        const error = document.querySelector('[data-payment-error]');
        if (error) error.hidden = true;
        if (mode === 'later') {
            if (confirmBtn) confirmBtn.disabled = false;
        } else {
            recalcPaymentChange();
        }
    };

    /** mode: 'new' (cash now) | 'later' (save unpaid) | 'claim' (collect when releasing). */
    const openPaymentModal = (mode = 'new') => {
        const s = app._lastSummary;
        if (mode !== 'claim' && !s) return;
        app._payMode = mode;
        const canPayLater = mode !== 'claim' && !s.selfService && s.hasLaundry;
        const paymentMethods = document.querySelector('[data-payment-methods]');
        if (paymentMethods) paymentMethods.hidden = !canPayLater;
        document.querySelectorAll('[data-payment-mode]').forEach((input) => {
            input.checked = input.dataset.paymentMode === mode;
        });
        const due = document.querySelector('[data-payment-due]');
        if (due) due.value = money(payDue());
        const summaryEl = document.querySelector('[data-payment-summary]');
        if (summaryEl) {
            const rows = [];
            if (mode === 'claim') {
                rows.push(`<div><strong>Order #${esc(app._claim.id)}</strong><span>${money(app._claim.total)}</span></div>`);
            } else {
                if (s.customer) rows.push(`<div><strong>Customer</strong><span>${esc(s.customer)}</span></div>`);
                if (s.hasLaundry) {
                    rows.push(`<div><strong>Service</strong><span>${s.selfService ? 'Self Service' : 'Drop Off'} · ${esc(s.service.label)}</span></div>`);
                }
                s.addOns.forEach((i) => {
                    rows.push(`<div><strong>${esc(i.name)} × ${i.qty}</strong><span>${money(i.qty * i.price)}</span></div>`);
                });
            }
            summaryEl.innerHTML = rows.join('');
        }
        const changeRow = document.querySelector('[data-payment-change-row]');
        if (changeRow) changeRow.hidden = true;
        const cash = document.querySelector('[data-payment-cash]');
        if (cash) cash.value = '';
        const err = document.querySelector('[data-payment-error]');
        if (err) err.hidden = true;
        setPaymentMode(mode);
        if (!app._pendingTxPayload) app._payToken = crypto.randomUUID ? crypto.randomUUID() : `op-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;
        const changeEl = document.querySelector('[data-payment-change]');
        if (changeEl) changeEl.textContent = '—';
        showModal('[data-payment-modal]');
    };

    const showPayError = (message) => {
        const payErr = document.querySelector('[data-payment-error]');
        if (payErr) {
            payErr.hidden = false;
            payErr.textContent = message;
        }
    };

    const pendingStorageKey = () => {
        const uid = app._bootstrap?.user?.id;
        return uid ? `ssk_pending_tx_v1_${uid}` : null;
    };

    const savePendingTx = (opId, payload, summary) => {
        const key = pendingStorageKey();
        if (!key || !opId || !payload) return false;
        try {
            const previous = localStorage.getItem(key);
            if (previous && JSON.parse(previous)?.opId !== opId) return false;
            const value = JSON.stringify({ opId, payload, summary });
            localStorage.setItem(key, value);
            return localStorage.getItem(key) === value;
        } catch {
            return false;
        }
    };

    const loadPendingTx = () => {
        const key = pendingStorageKey();
        if (!key) return null;
        try {
            const raw = localStorage.getItem(key);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed?.opId || !parsed?.payload) return null;
            return parsed;
        } catch {
            return null;
        }
    };

    const clearPendingTx = () => {
        const key = pendingStorageKey();
        if (key) {
            try {
                localStorage.removeItem(key);
            } catch {
                // Ignore storage errors safely.
            }
        }
        const box = app.querySelector('[data-pending-tx-recovery]');
        if (box) box.remove();
    };

    const renderPendingRecovery = () => {
        const pending = loadPendingTx();
        if (!pending) return;
        app._payToken = pending.opId;
        app._pendingTxOpId = pending.opId;
        app._pendingTxPayload = pending.payload;
        app._pendingTxSummary = pending.summary || { total: pending.payload.total_amount || 0, payLater: !!pending.payload.pay_later };

        let box = app.querySelector('[data-pending-tx-recovery]');
        if (!box) {
            box = document.createElement('div');
            box.setAttribute('data-pending-tx-recovery', '');
            box.className = 'notice is-error';
            box.style.marginBottom = '0.75rem';
            const target = app.querySelector('[data-transaction-notice]') || app.querySelector('[data-save]')?.parentElement;
            if (target?.parentElement) {
                target.parentElement.insertBefore(box, target);
            } else {
                app.prepend(box);
            }
        }
        box.innerHTML = `
            <span>Unresolved transaction submission detected. Retry with the original ID. If it cannot be resolved, ask an administrator for help.</span>
            <span style="display:inline-flex;gap:0.5rem;margin-left:0.5rem;">
                <button type="button" class="btn btn-primary btn-sm" data-retry-pending-tx>Retry Pending</button>
            </span>
        `;
        box.querySelector('[data-retry-pending-tx]')?.addEventListener('click', (e) => {
            const btn = e.currentTarget;
            submitNewTransaction(
                app._pendingTxSummary,
                Number(app._pendingTxPayload?.cash_tendered || 0),
                !!app._pendingTxPayload?.pay_later,
                btn,
                (msg) => {
                    const notice = app.querySelector('[data-transaction-notice]');
                    if (notice) {
                        notice.textContent = msg;
                        notice.classList.add('is-error');
                    }
                },
            );
        });
    };

    document.addEventListener('staff:bootstrap-loaded', renderPendingRecovery);
    if (app._bootstrap?.user?.id) {
        renderPendingRecovery();
    }

    const ensureOperationId = () => {
        if (!app._payToken) {
            app._payToken = crypto.randomUUID ? crypto.randomUUID() : `op-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;
        }
        return app._payToken;
    };

    const submitNewTransaction = async (s, cash, later, control, onError) => {
        if (control) control.disabled = true;
        try {
            s.payLater = later;
            ensureOperationId();
            const retrying = app._pendingTxPayload && app._pendingTxOpId === app._payToken;
            const payload = retrying ? app._pendingTxPayload : buildSavePayload(s, cash);
            if (retrying) {
                s = app._pendingTxSummary;
                cash = Number(payload.cash_tendered || 0);
                later = !!payload.pay_later;
            } else {
                app._pendingTxSummary = JSON.parse(JSON.stringify(s));
            }
            app._pendingTxOpId = app._payToken;
            app._pendingTxPayload = payload;
            if (!savePendingTx(app._payToken, payload, app._pendingTxSummary)) {
                onError('Cannot securely save retry information on this device. Check browser storage and try again.');
                return;
            }
            const result = await api('/ajax/staff/transactions', { method: 'POST', body: JSON.stringify(payload) });
            app._payToken = null;
            app._pendingTxOpId = null;
            app._pendingTxPayload = null;
            app._pendingTxSummary = null;
            clearPendingTx();
            s.cashReceived = cash;
            s.change = later ? 0 : result.change_given ?? cash - Number(s.total);
            s.receiptId = result.transaction?.id || s.receiptId;
            s.customer = result.transaction?.customer?.name || result.transaction?.customer?.first_name || s.customer || '';
            s.createdAt = result.transaction?.created_at || new Date().toISOString();
            app._receiptTransactionId = s.receiptId;
            app._receiptTotal = s.total;
            app._receiptCustomerEmail = result.transaction?.customer?.email || '';
            s.notifyUrl = result.notify_url || null;
            const body = document.querySelector('[data-receipt-body]');
            if (body) body.innerHTML = buildReceiptHtml(s);
            const newTransactionButton = app.querySelector('[data-new-tx-same-customer]');
            if (newTransactionButton) newTransactionButton.hidden = false;
            const emailButton = app.querySelector('[data-send-receipt-email]');
            if (emailButton) emailButton.hidden = !app._receiptCustomerEmail;
            const emailNotice = app.querySelector('[data-receipt-email-notice]');
            if (emailNotice) {
                emailNotice.textContent = '';
                emailNotice.classList.remove('is-error');
            }
            const banner = app.querySelector('[data-post-save-banner]');
            const bannerText = app.querySelector('[data-post-save-text]');
            if (bannerText) {
                bannerText.textContent = `Order #${s.receiptId || '—'} · ${s.customer || 'Walk-in'} · ${money(s.total)}`;
            }
            if (app._saveToastTimer) {
                clearTimeout(app._saveToastTimer);
                app._saveToastTimer = null;
            }
            if (banner) {
                banner.hidden = false;
                app._saveToastTimer = setTimeout(() => {
                    banner.hidden = true;
                    app._saveToastTimer = null;
                }, 10000);
            }
            resetTransactionForm();
            if (typeof loadStaffBootstrap === 'function') loadStaffBootstrap();
        } catch (err) {
            if (err?.status === 409) {
                onError(err.message || 'This transaction conflicts with an earlier submission. Ask an administrator to review it.');
            } else if (err?.status === 422) {
                app._pendingTxPayload = null;
                app._pendingTxSummary = null;
                clearPendingTx();
                onError(err.message || 'Could not save transaction.');
            } else {
                renderPendingRecovery();
                onError(err.message || 'Network or server error. Your submission was preserved; click Save to retry safely.');
            }
        } finally {
            if (control) control.disabled = false;
        }
    };

    /** Collect payment for an unpaid order as it is released to the customer. */
    const confirmClaim = async () => {
        const cashInput = document.querySelector('[data-payment-cash]');
        const cash = Number(cashInput?.value);
        const due = payDue();
        if (Number.isNaN(cash) || cash + 1e-9 < due) return recalcPaymentChange();
        const confirmBtn = document.querySelector('[data-confirm-payment]');
        if (confirmBtn?.disabled) return;
        const paymentModal = document.querySelector('[data-payment-modal]');
        const closeButtons = paymentModal?.querySelectorAll('[data-close-payment]') || [];
        let uncertain = false;
        if (confirmBtn) confirmBtn.disabled = true;
        if (paymentModal) {
            paymentModal.dataset.requestPending = 'true';
            paymentModal.setAttribute('aria-busy', 'true');
            closeButtons.forEach((button) => { button.disabled = true; });
        }
        try {
            const r = await api(`/ajax/staff/transactions/${app._claim.id}/status`, { method: 'PATCH', body: JSON.stringify({ status: 'claimed', cash_tendered: cash }) });
            if (paymentModal) delete paymentModal.dataset.requestPending;
            hideModal('[data-payment-modal]');
            openNotice('Paid and released', `Order #${app._claim.id} is paid. Change ${money(r.change_given ?? cash - due)}.`, 'success');
            if (typeof loadStaffBootstrap === 'function') loadStaffBootstrap();
        } catch (err) {
            uncertain = isUncertainWrite(err);
            showPayError(uncertain ? 'Could not confirm this payment. Check the order in another tab or ask an administrator before trying again.' : (err.message || 'Could not release this order.'));
        } finally {
            if (paymentModal) {
                if (!uncertain) delete paymentModal.dataset.requestPending;
                paymentModal.removeAttribute('aria-busy');
                closeButtons.forEach((button) => { button.disabled = uncertain; });
            }
            if (confirmBtn) confirmBtn.disabled = uncertain;
        }
    };

    const collectOnRelease = (id, total) => {
        app._claim = { id, total: Number(total) };
        openPaymentModal('claim');
    };

    const confirmPayment = async () => {
        if (app._payMode === 'claim') return confirmClaim();
        const s = app._lastSummary;
        const cashInput = document.querySelector('[data-payment-cash]');
        if (!s || !cashInput) return;
        const later = app._payMode === 'later';
        const cash = later ? 0 : Number(cashInput.value);
        const due = Number(s.total);
        if (!later && (Number.isNaN(cash) || cash + 1e-9 < due)) {
            recalcPaymentChange();
            return;
        }
        const confirmBtn = document.querySelector('[data-confirm-payment]');
        await submitNewTransaction(s, cash, later, confirmBtn, showPayError);
    };

    const handleSaveClick = () => {
        const notice = app.querySelector('[data-save-notice]');
        const customer = getSelectedCustomer(app);
        const quickName = (app.querySelector('[data-quick-customer-name]')?.value || '').trim();
        const s = app._lastSummary;
        if (!s?.selfService && s?.plannedMachines.some((machine) => !Number.isInteger(machine.uses) || machine.uses < 1 || machine.uses > 12)) {
            if (notice) notice.textContent = 'Enter a whole number from 1 to 12 for each selected machine.';
            notice?.classList.add('is-error');
            return;
        }
        const selectedService = activeWorkflow()?.querySelector('[data-service-price]')?.selectedOptions?.[0];
        const selectedTypes = new Set((s?.selfService ? s.machines : s?.plannedMachines || []).map((machine) => machine.type));
        if ((s?.selfService && !selectedService?.dataset?.serviceId) || (selectedService?.dataset?.requiresWasher === '1' && !selectedTypes.has('washer')) || (selectedService?.dataset?.requiresDryer === '1' && !selectedTypes.has('dryer'))) {
            if (notice) notice.textContent = 'Choose a configured service and select its required washer or dryer.';
            notice?.classList.add('is-error');
            return;
        }
        if ((!customer || !customer.id) && !quickName) {
            if (notice) {
                notice.textContent = 'Enter a customer name or select a customer first.';
                notice.classList.add('is-error');
            }
            return;
        }
        if (!s || (!s.hasLaundry && !s.hasAddOns)) {
            if (notice) {
                notice.textContent = isSelfService()
                    ? 'Pick a machine or add snacks before saving.'
                    : 'Choose a service or add snacks before saving.';
                notice.classList.add('is-error');
            }
            return;
        }
        if (notice) {
            notice.textContent = '';
            notice.classList.remove('is-error');
        }
        const later = s.payLater;
        const cash = later ? 0 : Number(app.querySelector('[data-inline-payment-cash]')?.value);
        if (!later && (Number.isNaN(cash) || cash < s.total)) {
            if (notice) {
                notice.textContent = 'Enter cash received equal to or greater than the total.';
                notice.classList.add('is-error');
            }
            return;
        }
        ensureOperationId();
        submitNewTransaction(s, cash, later, app.querySelector('[data-save]'), (message) => {
            if (notice) {
                notice.textContent = message;
                notice.classList.add('is-error');
            }
        });
    };

    /** Transaction UI clicks (service toggle, basket, payment, etc.) */
    const handleTransactionClick = (t, e) => {
        const serviceBtn = t.closest('[data-service]');
        if (serviceBtn) {
            e.preventDefault();
            app.querySelectorAll('[data-service]').forEach((item) => {
                item.classList.toggle('is-selected', item === serviceBtn);
                item.setAttribute('aria-pressed', item === serviceBtn ? 'true' : 'false');
            });
            const mode = serviceBtn.dataset.service;
            app.querySelectorAll('[data-workflow]').forEach((w) => {
                w.hidden = w.dataset.workflow !== mode;
            });
            update();
            return true;
        }

        const pick = t.closest('[data-pick-machine]');
        if (pick) {
            e.preventDefault();
            const id = Number(pick.dataset.pickMachine);
            if (picked().has(id)) {
                picked().delete(id);
            } else {
                const m = machines().find((x) => x.id === id);
                picked().set(id, m?.type === 'dryer' ? dryMinutesFor(m.size)[0] : WASH_MINUTES);
            }
            renderMachinePicker();
            update();
            return true;
        }

        const plan = t.closest('[data-plan-machine]');
        if (plan) {
            const id = Number(plan.dataset.planMachine);
            if (plan.checked) planned().set(id, Number(planned().get(id) || 1));
            else planned().delete(id);
            update();
            return true;
        }

        if (t.closest('[data-reassign-basket]')) {
            e.preventDefault();
            const picker = app.querySelector('[data-basket-picker]');
            if (picker) picker.hidden = false;
            return true;
        }
        if (t.closest('[data-basket-cancel]')) {
            e.preventDefault();
            const picker = app.querySelector('[data-basket-picker]');
            if (picker) picker.hidden = true;
            app._pendingBasket = null;
            return true;
        }
        const basketOpt = t.closest('[data-basket-option]');
        if (basketOpt) {
            e.preventDefault();
            app._pendingBasket = basketOpt.dataset.basketOption;
            app.querySelectorAll('[data-basket-option]').forEach((b) => b.classList.remove('is-selected'));
            basketOpt.classList.add('is-selected');
            const conf = app.querySelector('[data-basket-confirm]');
            if (conf) conf.disabled = false;
            return true;
        }
        if (t.closest('[data-basket-confirm]')) {
            e.preventDefault();
            if (app._pendingBasket) {
                const tag = app.querySelector('[data-basket-tag]');
                if (tag) tag.value = app._pendingBasket;
            }
            const picker = app.querySelector('[data-basket-picker]');
            if (picker) picker.hidden = true;
            update();
            return true;
        }
        if (t.closest('[data-clear-basket]')) {
            e.preventDefault();
            const tag = app.querySelector('[data-basket-tag]');
            if (tag) tag.value = '';
            app._pendingBasket = null;
            update();
            return true;
        }

        // add-on qty
        if (t.closest('.add-on') && (t.matches('button') || t.closest('button'))) {
            const row = t.closest('.add-on');
            const out = row?.querySelector('output');
            if (out && (t.textContent.includes('+') || t.textContent.includes('−') || t.textContent.includes('-'))) {
                e.preventDefault();
                const delta = t.textContent.includes('+') ? 1 : -1;
                setOutputValue(out, Number(out.textContent || 0) + delta);
                update();
                return true;
            }
        }

        if (t.closest('[data-clear-items]')) {
            e.preventDefault();
            app.querySelectorAll('.add-on output').forEach((o) => setOutputValue(o, 0));
            update();
            return true;
        }

        if (t.closest('[data-save]')) {
            e.preventDefault();
            handleSaveClick();
            return true;
        }
        if (t.closest('[data-close-payment]')) {
            e.preventDefault();
            hideModal('[data-payment-modal]');
            return true;
        }
        if (t.closest('[data-confirm-payment]')) {
            e.preventDefault();
            confirmPayment();
            return true;
        }
        if (t.closest('[data-send-receipt-email]')) {
            e.preventDefault();
            const emailNotice = app.querySelector('[data-receipt-email-notice]');
            if (!app._receiptCustomerEmail || !app._receiptTransactionId) {
                if (emailNotice) emailNotice.textContent = 'No customer email address is available.';
                return true;
            }
            const sendBtn = t.closest('[data-send-receipt-email]');
            sendBtn.disabled = true;
            if (emailNotice) {
                emailNotice.textContent = 'Sending receipt…';
                emailNotice.classList.remove('is-error');
            }
            api(`/ajax/staff/transactions/${app._receiptTransactionId}/receipt-email`, { method: 'POST', body: '{}' })
                .then((r) => {
                    const words = {
                        sent: `Receipt emailed to ${app._receiptCustomerEmail}.`,
                        logged: 'Email delivery is not configured, so the receipt was logged but not sent.',
                    };
                    if (emailNotice) emailNotice.textContent = words[r.result] || 'Receipt email processed.';
                })
                .catch((err) => {
                    if (emailNotice) {
                        emailNotice.textContent = err.message;
                        emailNotice.classList.add('is-error');
                    }
                })
                .finally(() => {
                    sendBtn.disabled = false;
                });
            return true;
        }

        if (t.closest('[data-open-saved-receipt]')) {
            showModal('[data-receipt-modal]');
            return true;
        }
        if (t.closest('[data-dismiss-saved-banner]')) {
            const banner = app.querySelector('[data-post-save-banner]');
            if (banner) banner.hidden = true;
            if (app._saveToastTimer) {
                clearTimeout(app._saveToastTimer);
                app._saveToastTimer = null;
            }
            return true;
        }
        if (t.closest('[data-close-receipt]')) {
            e.preventDefault();
            hideModal('[data-receipt-modal]');
            return true;
        }
        if (t.closest('[data-print-receipt]')) {
            e.preventDefault();
            window.print();
            return true;
        }
        return false;
    };

    const handleTransactionInput = (t) => {
        if (t.matches('[data-payment-mode]')) {
            if (t.checked && t.dataset.paymentMode !== 'claim') {
                setPaymentMode(t.dataset.paymentMode);
            }
            return true;
        }
        if (t.matches('[data-pick-minutes]')) {
            picked().set(Number(t.dataset.pickMinutes), Number(t.value));
            update();
            return true;
        }
        if (t.matches('[data-inline-payment-mode], [data-inline-payment-cash], [data-load-kg]')) {
            update(true);
            return true;
        }
        if (t.matches('[data-plan-uses]')) {
            const id = Number(t.dataset.planUses);
            if (planned().has(id)) planned().set(id, t.value);
            update(true);
            return true;
        }
        if (t.matches('[data-service-price]')) {
            update();
            return true;
        }
        if (t.matches('[data-payment-cash]')) {
            recalcPaymentChange();
            return true;
        }
        return false;
    };

    return {
        update,
        resetTransactionForm,
        handleTransactionClick,
        handleTransactionInput,
        activeWorkflow,
        collectOnRelease,
    };
}
