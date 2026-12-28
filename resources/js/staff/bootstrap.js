/**
 * Staff bootstrap: load DB data + render module tables
 */
import { api, errorText, esc, fmtDate, fmtTime, paginate, qtyUnit } from './core.js';
import { showScreen } from './navigation.js';
import { statusLabel, statusClass } from './queue.js';

/** Staff can use Manage Customer and Transactions only while clocked in (and not yet clocked out). */
function applyDutyState(app, onDuty) {
    if (app.dataset.role === 'admin') return;
    app.dataset.onDuty = onDuty ? '1' : '0';
    app.querySelectorAll('[data-needs-duty]').forEach((btn) => btn.classList.toggle('is-locked', !onDuty));
    const lock = app.querySelector('[data-duty-lock]');
    const guide = app.querySelector('[data-duty-guide]');
    if (lock) lock.hidden = onDuty;
    if (guide) guide.hidden = !onDuty;
    const open = app.querySelector('.prototype-panel.is-visible');
    if (!onDuty && open && ['customers', 'transactions'].includes(open.dataset.panel)) showScreen(app, 'attendance');
}

export function renderAttendance(app, data) {
    const today = data.attendance_today;
    const recent = data.attendance_recent || [];
    const onDuty = !!(today && today.clock_in && !today.clock_out);
    const st = app.querySelector('[data-att-status]');
    const sub = app.querySelector('[data-att-status-sub]');
    const hours = app.querySelector('[data-att-hours]');
    const count = app.querySelector('[data-att-count]');
    if (count) count.textContent = String(recent.length);
    if (onDuty) {
        if (st) st.textContent = 'On duty';
        if (sub) sub.textContent = 'Clocked in ' + fmtTime(today.clock_in);
        if (hours) hours.textContent = '—';
    } else if (today && today.clock_out) {
        if (st) st.textContent = 'Complete';
        if (sub) sub.textContent = fmtTime(today.clock_in) + ' – ' + fmtTime(today.clock_out);
        try {
            const h = (new Date(today.clock_out) - new Date(today.clock_in)) / 3600000;
            if (hours) hours.textContent = h.toFixed(1) + ' h';
        } catch (e) {
            if (hours) hours.textContent = '—';
        }
    } else {
        if (st) st.textContent = 'Off duty';
        if (sub) sub.textContent = 'Not clocked in';
        if (hours) hours.textContent = '—';
    }
    const inBtn = app.querySelector('[data-clock-in]');
    const outBtn = app.querySelector('[data-clock-out]');
    if (inBtn) {
        inBtn.disabled = onDuty;
        inBtn.title = onDuty ? 'Already clocked in' : 'Start your shift';
    }
    if (outBtn) {
        outBtn.disabled = !onDuty;
        outBtn.title = onDuty ? 'End your shift' : 'Clock in first';
    }
    applyDutyState(app, onDuty);
    const rows = app.querySelector('[data-attendance-rows]');
    if (rows) {
        if (!recent.length) {
            rows.innerHTML = '<div class="order-row"><span style="grid-column:1/-1">No attendance records yet.</span></div>';
        } else {
            rows.innerHTML = recent
                .map((r) => {
                    const done = !!r.clock_out;
                    return `<div class="order-row"><strong>${fmtDate(r.work_date || r.clock_in)}</strong><span>${fmtTime(r.clock_in)}</span><span>${fmtTime(r.clock_out)}</span><em class="status ${done ? 'ready' : 'processing'}">${done ? 'Complete' : 'On duty'}</em></div>`;
                })
                .join('');
        }
    }
}

/** Baskets table, narrowed by the In use / Available filter. */
export function renderBaskets(app, data) {
    const br = app.querySelector('[data-basket-rows]');
    if (!br) return;
    const filter = app._basketFilter || '';
    const all = data.baskets || [];
    const list = all.filter((b) => {
        const inUse = !!b.assigned || b.status !== 'available';
        return !filter || (filter === 'in_use' ? inUse : !inUse);
    });
    br.innerHTML = list.length
        ? list
              .map((b) => {
                  const inUse = !!b.assigned || b.status !== 'available';
                  const cls = inUse ? 'processing' : 'ready';
                  const a = b.assigned;
                  const who = a
                      ? `<span><strong>${esc(a.customer || 'Customer')}</strong></span>`
                      : b.status === 'in_use'
                        ? '<span style="color:var(--staff-muted)">In use · no open order</span>'
                        : '<span style="color:var(--staff-muted)">—</span>';
                  const orderCell = a
                      ? `<span>#${esc(a.order_id)} · <em class="status ${statusClass(a.order_status)}">${esc(statusLabel(a.order_status))}</em></span>`
                      : '<span></span>';
                  return `<div class="order-row"><strong>${esc(b.code)}</strong><span><em class="status ${cls}">${inUse ? 'in use' : 'available'}</em></span>${who}${orderCell}</div>`;
              })
              .join('')
        : `<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">${all.length ? `No ${filter === 'in_use' ? 'baskets in use' : 'available baskets'}.` : 'No baskets yet. Click Add basket to register one.'}</span></div>`;
    paginate(br);
}

function renderInventoryRows(app, data) {
    const ir = app.querySelector('[data-inventory-rows]');
    if (ir) {
        const catSel = app.querySelector('[data-staff-inv-category]');
        if (catSel) {
            if (!catSel._bound) {
                catSel._bound = true;
                catSel.addEventListener('change', () => renderInventoryRows(app, app._bootstrap || data));
            }
            const names = [...new Set((data.inventory || []).map((i) => i.category?.name).filter(Boolean))].sort();
            const chosen = names.includes(catSel.value) ? catSel.value : '';
            catSel.innerHTML = '<option value="">All categories</option>' + names.map((n) => `<option value="${esc(n)}">${esc(n)}</option>`).join('');
            catSel.value = chosen;
        }
        const wanted = catSel?.value || '';
        const list = (data.inventory || []).filter((i) => !wanted || i.category?.name === wanted);
        const reportedIds = new Set((data.reported_low_stock_ids || []).map(Number));
        ir.innerHTML = list.length
            ? list
                  .map((i) => {
                      const low = i.quantity_on_hand <= i.low_stock_threshold;
                      const report = low ? (reportedIds.has(Number(i.id)) ? '<small>Admin notified</small>' : `<button type="button" class="text-button" data-report-low-stock="${i.id}" aria-label="Report low stock for ${esc(i.name)}">Report to admin</button>`) : '';
                      return `<div class="order-row inv4${low ? ' is-low' : ''}"><strong>${low ? '<i class="low-dot" title="Low stock"></i>' : ''}${esc(i.name)}</strong><span>${esc(i.category?.name || '—')}</span><span>${esc(qtyUnit(i.quantity_on_hand, i.unit))}</span><span><em class="status ${low ? 'pending' : 'ready'}">${low ? 'Low stock' : 'In stock'}</em> ${report}</span></div>`;
                  })
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1">No items.</span></div>';
        paginate(ir);
    }
}

export function renderCustomerRows(app, data) {
    const cr = app.querySelector('[data-customer-rows]');
    const quickList = app.querySelector('[data-quick-customer-list]');
    if (quickList) {
        quickList.innerHTML = (data.customers || [])
            .map((c) => `<option value="${esc(c.name)}"></option>`)
            .join('');
    }
    if (cr) {
        const list = data.customers || [];
        cr.innerHTML = list.length
            ? list
                  .map((c) => {
                      const name = c.name || '—';
                      const phone = c.contact_number || '—';
                      const email = c.email || '—';
                      const orders = c.orders_count ?? 0;
                      const last = c.last_service ? fmtDate(c.last_service) : '—';
                      return `<div class="order-row" data-customer-row data-name="${esc(name.toLowerCase())}" data-contact="${esc((c.contact_number || '').toLowerCase())}" data-email="${esc((c.email || '').toLowerCase())}">
                        <strong>${esc(name)}</strong>
                        <span>${esc(phone)}</span>
                        <span>${esc(email)}</span>
                        <span>${orders}</span>
                        <span>${last}</span>
                        <span class="customer-actions">
                          <button type="button" class="action-btn-primary" data-do-laundry="${c.id}" data-customer-name="${esc(name)}" data-customer-phone="${esc(c.contact_number || '')}" title="Start a laundry order">Do Laundry →</button>
                          <button type="button" class="action-btn-secondary" data-edit-customer="${c.id}" data-customer-name="${esc(name)}" data-customer-phone="${esc(c.contact_number || '')}" data-customer-email="${esc(c.email || '')}" title="Edit phone or email">Edit</button>
                        </span>
                      </div>`;
                  })
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1">No customers yet. Click Add New Customer to begin.</span></div>';
    }
    paginate(cr);
}

export function renderStaffLists(app, data) {
    const q = app.querySelector('[data-queue-rows]');
    if (q) {
        const list = data.active_laundry || [];
        app._activeLaundry = list;
        q.innerHTML = list.length
            ? list
                  .map((tx) => {
                      const basket = tx.basket_tag?.code || '#' + tx.id;
                      const cust = tx.customer?.name || '—';
                      const svc = tx.service?.name || tx.transaction_type || '—';
                      const machine = tx.machine_summary ? `<br><small>${esc(tx.machine_summary)}</small>` : '';
                      const unpaid = tx.payment_status === 'unpaid';
                      const unpaidBadge = unpaid ? ' <em class="status pending">Unpaid</em>' : '';
                      const next =
                          tx.status === 'pending'
                              ? 'processing'
                              : tx.status === 'processing'
                                ? 'ready_for_pickup'
                                : tx.status === 'ready_for_pickup'
                                  ? 'claimed'
                                  : null;
                      const prev =
                          tx.status === 'processing'
                              ? 'pending'
                              : tx.status === 'ready_for_pickup'
                                ? 'processing'
                                : null;
                      const forwardBtn = next
                          ? `<button type="button" class="queue-action-btn${next === 'claimed' ? ' is-danger' : ''}" data-set-status="${tx.id}" data-next-status="${next}" data-transaction-type="${esc(tx.transaction_type)}" data-machine-usage-count="${tx.machine_usages?.length || 0}"${next === 'claimed' && unpaid ? ` data-unpaid-total="${esc(tx.total_amount)}"` : ''} title="Move to next status">Mark ${statusLabel(next)} →</button>`
                          : '';
                      const undoBtn = prev
                          ? `<button type="button" class="queue-undo-btn" data-set-status="${tx.id}" data-next-status="${prev}" data-undo="1" title="Undo last status change">Undo → ${statusLabel(prev)}</button>`
                          : '';
                      const cancelBtn = `<button type="button" class="queue-cancel-btn" data-cancel-order="${tx.id}" title="Cancel this order and return its stock">Cancel order</button>`;
                      const requiredTypes = [...(tx.requires_washer_snapshot ? ['washer'] : []), ...(tx.requires_dryer_snapshot ? ['dryer'] : [])];
                      const plannedTypes = (tx.machine_usages || []).filter((usage) => Number(usage.planned_usage_count || 0) > 0 || Number(usage.usage_count || 0) > 0).map((usage) => usage.machine?.type || data.machines?.find((machine) => Number(machine.id) === Number(usage.machine_id))?.type);
                      const missingMachinePlan = tx.transaction_type === 'drop_off' && ['pending', 'processing'].includes(tx.status) && requiredTypes.some((type) => !plannedTypes.includes(type));
                      const canCorrectMachinePlan = tx.transaction_type === 'drop_off' && ['pending', 'processing'].includes(tx.status) && requiredTypes.length > 0 && !(tx.machine_usages || []).some((usage) => Number(usage.usage_count) > 0);
                      const recoveryBtn = canCorrectMachinePlan ? `<button type="button" class="queue-undo-btn" data-correct-machine-plan="${tx.id}">${missingMachinePlan ? 'Select missing machine' : 'Add or correct machines'}</button>` : '';
                      const actions = `${forwardBtn}${recoveryBtn}${undoBtn}${cancelBtn}`;
                      return `<div class="order-row"><strong>${esc(basket)}</strong><span>${esc(cust)}${unpaidBadge}</span><span>${esc(svc)}${machine}</span><span><em class="status ${statusClass(tx.status)}">${statusLabel(tx.status)}</em></span><span class="queue-action-cell">${actions}</span></div>`;
                  })
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1">No active laundry orders.</span></div>';
    }

    renderCustomerRows(app, data);
    renderInventoryRows(app, data);
    const ar = app.querySelector('[data-archived-rows]');
    if (ar) {
        const list = data.archive_records || [];
        ar.innerHTML = list.length
            ? list
                  .map((r) => `<div class="order-row"><span>${esc(fmtDate(r.date))}</span><strong>${esc(r.item || '—')}</strong><span>${esc(r.category || '—')}</span><span>${esc(r.reason)}</span><span>${r.quantity == null ? 'not recorded' : esc(qtyUnit(r.quantity, r.unit))}</span></div>`)
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No archived items.</span></div>';
    }

    renderBaskets(app, data);

    ['[data-queue-rows]', '[data-archived-rows]', '[data-attendance-rows]'].forEach((sel) => paginate(app.querySelector(sel)));

    const fillSelect = (sel, items) => {
        if (!sel) return;
        sel.innerHTML = (items || [])
            .map((i) => `<option value="${esc(i.id)}">${esc(i.name)} (${esc(qtyUnit(i.quantity_on_hand, i.unit))})</option>`)
            .join('');
    };
    fillSelect(document.querySelector('[data-archive-item]'), (data.inventory || []).filter((i) => Number(i.quantity_on_hand) > 0));

    renderAttendance(app, data);
}

export function loadStaffBootstrap(app, updateFn) {
    return api('/ajax/staff/bootstrap')
        .then((data) => {
            app._bootstrap = data;
            document.dispatchEvent(new CustomEvent('staff:bootstrap-loaded'));
            const snackList = app.querySelector('[data-snack-list]');
            if (snackList) {
                const snacks = data.snacks || [];
                snackList.innerHTML = snacks.length
                    ? snacks
                          .map(
                              (snack) =>
                                  `<div class="add-on" data-item-id="${snack.id}" data-price="${snack.unit_price}">
                                    <div><strong>${esc(snack.name)}</strong><small>₱${snack.unit_price} per ${esc(snack.unit)} · ${snack.quantity_on_hand} in stock</small></div>
                                    <div class="quantity-control"><button data-decrease type="button" aria-label="Decrease ${esc(snack.name)} quantity">−</button><output aria-label="${esc(snack.name)} quantity (VOL)">0</output><button data-increase type="button" aria-label="Increase ${esc(snack.name)} quantity">+</button></div>
                                  </div>`
                          )
                          .join('')
                    : '<p class="dash-empty" style="padding:8px 0;margin:0">No priced counter items in inventory yet.</p>';
            }
            app.querySelectorAll('[data-detergent-list]').forEach((list) => {
                const detergents = data.detergents || [];
                list.innerHTML = detergents.length
                    ? detergents
                          .map(
                              (item) =>
                                  `<div class="add-on" data-detergent-item data-item-id="${item.id}" data-price="${item.unit_price}">
                                    <div><strong>${esc(item.name)}</strong><small>₱${item.unit_price} · ${esc(item.unit)} · ${item.quantity_on_hand} stock</small></div>
                                    <div class="quantity-control"><button data-decrease type="button" aria-label="Decrease ${esc(item.name)} quantity">−</button><output>0</output><button data-increase type="button" aria-label="Increase ${esc(item.name)} quantity">+</button></div>
                                  </div>`
                          )
                          .join('')
                    : '<p class="dash-empty">No detergent or Downy items in inventory.</p>';
            });
            app.querySelectorAll('[data-service-price][data-pricing="flat"]').forEach((select) => {
                if (!(data.services || []).length) return;
                select.innerHTML = select.closest('[data-workflow="self_service"]') ? '<option value="0" data-none="1">Choose a service</option>' : '<option value="0" data-none="1">None (snacks &amp; drinks only)</option>';
                data.services.forEach((svc) => {
                    const o = document.createElement('option');
                    o.value = String(svc.base_price);
                    o.dataset.serviceId = String(svc.id);
                    o.dataset.requiresWasher = svc.requires_washer ? '1' : '0';
                    o.dataset.requiresDryer = svc.requires_dryer ? '1' : '0';
                    o.disabled = svc.requires_washer == null || svc.requires_dryer == null;
                    o.textContent = `${svc.name} · ₱${svc.base_price}${o.disabled ? ' — Service requires administrator configuration.' : ''}`;
                    select.appendChild(o);
                });
            });
            app.querySelectorAll('[data-service-price][data-pricing="per_kg"]').forEach((select) => {
                const metered = (data.services || []).filter((svc) => svc.rate_per_kg != null);
                if (!metered.length) return;
                select.innerHTML = '';
                metered.forEach((svc) => {
                    const o = document.createElement('option');
                    o.value = String(svc.rate_per_kg);
                    o.dataset.rate = String(svc.rate_per_kg);
                    o.dataset.serviceId = String(svc.id);
                    o.disabled = svc.requires_washer == null || svc.requires_dryer == null;
                    o.dataset.serviceName = svc.name;
                    o.textContent = `${svc.name} · ₱${Number(svc.rate_per_kg)} / kg`;
                    select.appendChild(o);
                });
            });
            const list = app.querySelector('[data-basket-list]');
            if (list) {
                const avail = data.available_baskets || [];
                list.innerHTML = avail.length
                    ? avail
                          .map(
                              (b) =>
                                  `<li><button type="button" data-basket-option="${esc(b.code)}">${esc(b.code)} <small>${esc(b.status)}</small></button></li>`
                          )
                          .join('')
                    : '<li><span style="padding:8px;color:var(--staff-muted);font-size:13px">No available baskets. Add one in Inventory.</span></li>';
            }

            // Nav badges from live counts (hide when zero)
            const setBadge = (key, count) => {
                const el = app.querySelector(`[data-nav-badge="${key}"]`);
                if (!el) return;
                const n = Number(count) || 0;
                el.textContent = String(n);
                if (n > 0) {
                    el.hidden = false;
                    el.removeAttribute('hidden');
                } else {
                    el.hidden = true;
                    el.setAttribute('hidden', '');
                }
            };
            setBadge('queue', data.active_laundry_count ?? (data.active_laundry || []).length);
            setBadge(
                'inventory',
                data.low_stock_count ??
                    (data.inventory || []).filter(
                        (i) =>
                            i.low_stock_threshold != null &&
                            Number(i.quantity_on_hand) <= Number(i.low_stock_threshold)
                    ).length
            );
            setBadge('archived', (data.archive_records || []).length);

            // Garment types from DB if grid supports rebuild
            const gGrid = app.querySelector('[data-garment-grid]');
            if (gGrid && (data.garment_types || []).length) {
                const addBtn = gGrid.querySelector('[data-add-garment]');
                const existing = new Set(
                    [...gGrid.querySelectorAll('.garment-counter span')].map((el) =>
                        el.textContent.trim().toLowerCase()
                    )
                );
                (data.garment_types || []).forEach((g) => {
                    if (existing.has(String(g.name).toLowerCase())) return;
                    const div = document.createElement('div');
                    div.className = 'garment-counter';
                    div.innerHTML = `<span>${esc(g.name)}</span><div><button data-garment-decrease type="button">−</button><output data-garment-count>0</output><button data-garment-increase type="button">+</button></div>`;
                    if (addBtn) gGrid.insertBefore(div, addBtn);
                    else gGrid.appendChild(div);
                });
            }

            renderStaffLists(app, data);
            if (typeof updateFn === 'function') updateFn();
        })
        .catch((err) => {
            console.warn('SSK bootstrap:', err.message);
            const notice = `<div class="order-row"><span style="grid-column:1/-1;color:#af3b2c">Could not load data: ${esc(errorText(err))}</span></div>`;
            ['[data-customer-rows]', '[data-queue-rows]', '[data-inventory-rows]', '[data-basket-rows]', '[data-archived-rows]', '[data-attendance-rows]'].forEach((sel) => {
                const el = app.querySelector(sel);
                if (el) el.innerHTML = notice;
            });
        });
}
