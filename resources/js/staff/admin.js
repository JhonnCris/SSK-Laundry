/**
 * Admin: dashboard KPIs, filters, export + stock receiving
 */
import { api, esc, isUncertainWrite, money, paginate, qtyUnit, toast } from './core.js';

function receiptStorageKey(app) {
    const id = app.dataset?.userId;
    return id ? `ssk_pending_receipt_v1_${id}` : null;
}

function readPendingReceipt(app) {
    const key = receiptStorageKey(app);
    if (!key) throw new Error('Your account could not be verified for receipt recovery.');
    const raw = localStorage.getItem(key);
    if (!raw) return null;
    const payload = JSON.parse(raw);
    if (!payload?.operation_id || !Array.isArray(payload.items)) throw new Error('The saved receiving operation requires administrator review.');
    return payload;
}

function savePendingReceipt(app, payload) {
    const key = receiptStorageKey(app);
    if (!key) throw new Error('Your account could not be verified for receipt recovery.');
    const previous = localStorage.getItem(key);
    if (previous && previous !== JSON.stringify(payload)) throw new Error('Resolve the previous stock receiving operation first.');
    const value = JSON.stringify(payload);
    localStorage.setItem(key, value);
    if (localStorage.getItem(key) !== value) throw new Error('Could not preserve receipt recovery information.');
}

function clearPendingReceipt(app) {
    const key = receiptStorageKey(app);
    if (!key) throw new Error('Your account could not be verified for receipt recovery.');
    localStorage.removeItem(key);
    if (localStorage.getItem(key)) throw new Error('Could not clear receipt recovery information.');
}

function sendPendingReceipt(app, payload, ctx, control, isRetry = false) {
    const modal = document.querySelector('[data-procurement-modal]');
    const error = document.querySelector('[data-po-error]');
    const retry = document.querySelector('[data-retry-pending-receipt]');
    const save = document.querySelector('[data-confirm-procurement]');
    if (control.disabled) return;
    try { savePendingReceipt(app, payload); } catch {
        if (error) { error.hidden = false; error.textContent = 'Cannot securely save receipt recovery information. Check browser storage and try again.'; }
        return;
    }
    control.disabled = true;
    if (save) save.disabled = true;
    if (modal) { modal.dataset.requestPending = 'true'; modal.setAttribute('aria-busy', 'true'); }
    api('/ajax/admin/procurement', { method: 'POST', body: JSON.stringify(payload) })
        .then((response) => {
            clearPendingReceipt(app);
            if (modal) delete modal.dataset.requestPending;
            if (retry) retry.hidden = true;
            ctx.hideModal('[data-procurement-modal]');
            toast(response.message || 'Stock receiving saved and inventory updated automatically.', 'success');
            loadAdminBootstrap(app);
        })
        .catch((ex) => {
            const definitiveValidation = ex?.status === 422 && !isRetry;
            if (definitiveValidation) {
                try { clearPendingReceipt(app); } catch { /* Keep the operation blocked if storage cannot be cleared. */ }
            }
            let pending = true;
            try { pending = Boolean(readPendingReceipt(app)); } catch { /* Fail closed. */ }
            if (error) {
                error.hidden = false;
                error.textContent = pending ? 'Could not confirm this stock receiving record. Retry the original operation or ask an administrator for help.' : ex.message;
            }
            if (retry) retry.hidden = !pending;
            if (modal && !pending) delete modal.dataset.requestPending;
            if (save) save.disabled = pending;
        })
        .finally(() => { if (control !== save) control.disabled = false; modal?.removeAttribute('aria-busy'); });
}

function statusLabel(st) {
    const map = {
        pending: 'Pending',
        processing: 'Processing',
        ready_for_pickup: 'Ready for pickup',
        claimed: 'Claimed',
        cancelled: 'Cancelled',
    };
    return map[st] || st || '—';
}

function statusClass(st) {
    if (st === 'processing') return 'processing';
    if (st === 'ready_for_pickup') return 'ready';
    if (st === 'pending') return 'pending';
    if (st === 'claimed') return 'ready';
    return 'pending';
}

const H = (cells) => Object.assign(cells, { isHeader: true });

function downloadCsv(filename, rows) {
    const csv = rows
        .map((r) =>
            r
                .map((c) => {
                    let s = String(c ?? '');
                    // Neutralise spreadsheet formulas (CSV injection)
                    if (/^[=+\-@\t\r]/.test(s) && Number.isNaN(Number(s))) s = "'" + s;
                    return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
                })
                .join(',')
        )
        .join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}


function renderBarChart(container, items, { valueKey = 'amount', labelKey = 'date', expense = false } = {}) {
    if (!container) return;
    if (!items || !items.length) {
        container.innerHTML = '<p class="chart-empty">No data in this range.</p>';
        return;
    }
    const max = Math.max(...items.map((i) => Number(i[valueKey]) || 0), 1);
    container.innerHTML = items
        .map((i) => {
            const val = Number(i[valueKey]) || 0;
            const h = Math.max(4, Math.round((val / max) * 120));
            const label = String(i[labelKey] || '').length > 10
                ? String(i[labelKey]).slice(5) // MM-DD
                : String(i[labelKey] || '');
            const cls = expense ? 'bar is-expense' : 'bar';
            return `<div class="chart-bar"><span class="bar-value">${val ? money(val) : '—'}</span><div class="${cls}" style="height:${h}px"></div><span class="bar-label" title="${esc(i[labelKey] || '')}">${esc(label)}</span></div>`;
        })
        .join('');
}

/** Horizontal ranking: best seller first, bar length = units sold. */
function renderRankBars(container, items) {
    if (!container) return;
    if (!items || !items.length) {
        container.innerHTML = '<p class="chart-empty">No product sales in this range.</p>';
        return;
    }
    const ranked = [...items].sort((a, b) => (Number(b.qty_sold) || 0) - (Number(a.qty_sold) || 0));
    const max = Math.max(Number(ranked[0].qty_sold) || 0, 1);
    container.innerHTML = ranked
        .map((p, i) => {
            const qty = Number(p.qty_sold) || 0;
            const w = Math.max(3, Math.round((qty / max) * 100));
            return `<div class="rank-row"><span class="rank-no">${i + 1}</span><span class="rank-name" title="${esc(p.name)}">${esc(p.name)}</span><div class="rank-track"><div class="rank-fill" style="width:${w}%"></div></div><span class="rank-qty">${qty} sold</span></div>`;
        })
        .join('');
}

// Light shades so the slices stay readable; each slice gets its own colour.
const PIE_COLORS = ['#8fd3b0', '#f6d77f', '#9ec8f0', '#f4b6a6', '#c9b6ec', '#b7dd8a', '#f2a9c4', '#8ee0dc', '#f0c28c', '#c5d1d9'];

/** Donut of units sold per product. Hover a slice (or its legend row) to see its numbers. */
function renderProductPie(container, items) {
    if (!container) return;
    const list = (items || []).filter((p) => Number(p.qty_sold) > 0);
    if (!list.length) {
        container.innerHTML = '<p class="chart-empty">No product sales in this range.</p>';
        return;
    }
    const total = list.reduce((sum, p) => sum + Number(p.qty_sold), 0);
    const radius = 54;
    const circ = 2 * Math.PI * radius;
    const gap = list.length > 1 ? 2 : 0;
    let acc = 0;
    const segs = list
        .map((p, i) => {
            const len = Math.max((Number(p.qty_sold) / total) * circ - gap, 0.5);
            const seg = `<circle class="pie-seg" data-pie-i="${i}" cx="80" cy="80" r="${radius}" stroke="${PIE_COLORS[i % PIE_COLORS.length]}" stroke-dasharray="${len} ${circ - len}" stroke-dashoffset="${-acc}"></circle>`;
            acc += (Number(p.qty_sold) / total) * circ;
            return seg;
        })
        .join('');
    const legend = list
        .map((p, i) => {
            const pct = Math.round((Number(p.qty_sold) / total) * 100);
            return `<li data-pie-i="${i}"><i style="background:${PIE_COLORS[i % PIE_COLORS.length]}"></i><span class="pie-name">${esc(p.name)}</span><span class="pie-val">${p.qty_sold} · ${pct}% · ${money(p.revenue)}</span></li>`;
        })
        .join('');
    container.innerHTML = `<div class="pie-wrap"><svg class="pie-svg" viewBox="0 0 160 160" role="img" aria-label="Units sold per product">${segs}</svg><div class="pie-center"><span>${total}</span><small>sold</small></div><ul class="pie-legend">${legend}</ul><div class="pie-tip" hidden></div></div>`;

    const wrap = container.querySelector('.pie-wrap');
    const tip = wrap.querySelector('.pie-tip');
    const light = (i) => {
        wrap.classList.toggle('is-hovering', i !== null);
        wrap.querySelectorAll('[data-pie-i]').forEach((el) => el.classList.toggle('is-on', i !== null && el.dataset.pieI === String(i)));
    };
    wrap.addEventListener('mousemove', (e) => {
        const el = e.target.closest('[data-pie-i]');
        if (!el) {
            light(null);
            tip.hidden = true;
            return;
        }
        const i = Number(el.dataset.pieI);
        const p = list[i];
        light(i);
        tip.innerHTML = `<strong>${esc(p.name)}</strong><br>${p.qty_sold} sold · ${Math.round((Number(p.qty_sold) / total) * 100)}% · ${money(p.revenue)}`;
        const box = wrap.getBoundingClientRect();
        tip.style.left = `${e.clientX - box.left}px`;
        tip.style.top = `${e.clientY - box.top - 6}px`;
        tip.hidden = false;
    });
    wrap.addEventListener('mouseleave', () => {
        light(null);
        tip.hidden = true;
    });
}

function rangeQuery(app) {
    const from =
        app.querySelector('[data-sum-from]')?.value ||
        app.querySelector('[data-dash-from]')?.value ||
        '';
    const to =
        app.querySelector('[data-sum-to]')?.value ||
        app.querySelector('[data-dash-to]')?.value ||
        '';
    const q = new URLSearchParams();
    if (from) q.set('from', from);
    if (to) q.set('to', to);
    const s = q.toString();
    return s ? `?${s}` : '';
}

function setDefaultDates(app, fromStr, toStr) {
    app.querySelectorAll('[data-dash-from], [data-sum-from]').forEach((el) => {
        if (fromStr) el.value = fromStr;
    });
    app.querySelectorAll('[data-dash-to], [data-sum-to]').forEach((el) => {
        if (toStr) el.value = toStr;
    });
}


function renderBusyHoursChart(app, data) {
    const hours = (data.analytics || {}).orders_by_hour || [];
    const busyEl = app.querySelector('[data-chart-busy-hours]');
    const note = app.querySelector('[data-busy-peak-note]');
    if (!busyEl) return;

    if (!hours.length) {
        busyEl.innerHTML = '<p class="chart-empty">No order data yet. Complete transactions to see peak hours.</p>';
        if (note) note.textContent = '';
        return;
    }

    const max = Math.max(...hours.map((h) => Number(h.count) || 0), 1);
    const peak = hours.reduce((a, b) => (Number(b.count) > Number(a.count) ? b : a), hours[0]);
    const quiet = hours.filter((h) => Number(h.count) > 0);
    const quietest = quiet.length
        ? quiet.reduce((a, b) => (Number(b.count) < Number(a.count) ? b : a), quiet[0])
        : null;

    // Prefer business hours 6–21 if data exists there, else full day
    let list = hours;
    const biz = hours.filter((h) => {
        const hr = parseInt(String(h.hour).slice(0, 2), 10);
        return hr >= 6 && hr <= 21;
    });
    if (biz.some((h) => h.count > 0)) list = biz;

    busyEl.innerHTML = list
        .map((h) => {
            const val = Number(h.count) || 0;
            const ht = val > 0 ? Math.max(6, Math.round((val / max) * 140)) : 4;
            const isPeak = h.hour === peak.hour && val > 0;
            const barCls = isPeak ? 'bar is-peak' : val > 0 ? 'bar' : 'bar is-muted';
            const label = String(h.hour).replace(':00', '');
            return `<div class="chart-bar"><span class="bar-value">${val > 0 ? val : ''}</span><div class="${barCls}" style="height:${ht}px" title="${h.hour}: ${val} order(s)"></div><span class="bar-label">${esc(label)}</span></div>`;
        })
        .join('');

    if (note) {
        if (max <= 0) {
            note.textContent = 'No orders in this range.';
        } else {
            const peakLabel = String(peak.hour);
            note.textContent = `Peak: ${peakLabel} with ${peak.count} order(s).${
                quietest ? ` Quietest among active hours: ${quietest.hour}.` : ''
            }`;
        }
    }
}

function renderServiceShare(container, mix, mode = 'orders') {
    if (!container) return;
    const list = mix || [];
    if (!list.length) {
        container.innerHTML = '<p class="dash-empty">No service data in this range.</p>';
        return;
    }
    const total = list.reduce((s, x) => s + Number(mode === 'revenue' ? x.revenue : x.orders) || 0, 0) || 1;
    container.innerHTML = list
        .map((x) => {
            const val = Number(mode === 'revenue' ? x.revenue : x.orders) || 0;
            const pct = Math.round((val / total) * 100);
            const right =
                mode === 'revenue' ? `${pct}% · ${money(x.revenue)}` : `${pct}%`;
            return `<div class="share-row"><span>${esc(x.service)}</span><span class="share-pct">${right}</span><div class="share-bar-track"><div class="share-bar-fill" style="width:${pct}%"></div></div></div>`;
        })
        .join('');
}

const MACHINE_STATUS = {
    available: ['Available', 'ready'],
    in_use: ['In use', 'processing'],
    reserved: ['Reserved', 'pending'],
    maintenance: ['Maintenance', 'is-bad'],
    out_of_service: ['Out of service', 'is-bad'],
};

const machineNeedsAttention = (machine) =>
    ['maintenance', 'out_of_service'].includes(machine.status) || Number(machine.remaining_maintenance_uses ?? 12) <= 1;

/** Manage Machines table: KPI cards, search + type/status filters, 8 per page. */
function renderMachines(app, data, { resetPage = false } = {}) {
    const all = data.machines || [];
    const set = (sel, v) => {
        const el = app.querySelector(sel);
        if (el) el.textContent = String(v);
    };
    set('[data-mach-total]', all.length);
    set('[data-mach-types]', `${all.filter((m) => m.type === 'washer').length} washers · ${all.filter((m) => m.type === 'dryer').length} dryers`);
    set('[data-mach-attention]', all.filter(machineNeedsAttention).length);

    const rows = app.querySelector('[data-admin-machine-rows]');
    if (!rows) return;
    if (!app._machFiltersBound) {
        app._machFiltersBound = true;
        app.querySelectorAll('[data-mach-search], [data-mach-type], [data-mach-status]').forEach((el) => {
            el.addEventListener(el.matches('input') ? 'input' : 'change', () => {
                app._machKpi = '';
                app.querySelectorAll('[data-mach-kpi]').forEach((card) => card.classList.remove('is-active'));
                renderMachines(app, app._adminBootstrap || {}, { resetPage: true });
            });
        });
    }
    const q = (app.querySelector('[data-mach-search]')?.value || '').trim().toLowerCase();
    const type = app.querySelector('[data-mach-type]')?.value || '';
    const status = app.querySelector('[data-mach-status]')?.value || '';
    const kpi = app._machKpi || '';
    const list = all.filter(
        (m) =>
            (!q || m.name.toLowerCase().includes(q)) &&
            (!type || m.type === type) &&
            (!status || m.status === status) &&
            (!kpi || kpi === 'all' || (kpi === 'attention' && machineNeedsAttention(m)))
    );

    rows.innerHTML = list.length
        ? list
              .map((m) => {
                  const [label, cls] = MACHINE_STATUS[m.status] || [m.status, 'pending'];
                  const remaining = Number(m.remaining_maintenance_uses ?? 12);
                  const maintenance = remaining === 0 ? 'Cleaning due' : remaining === 1 ? '1 use left' : `${remaining} uses left`;
                  const cycleUses = Math.max(0, Math.min(12, 12 - remaining));
                  return `<div class="order-row"><strong>${esc(m.name)}</strong><span>${m.type === 'dryer' ? 'Dryer' : 'Washer'}<br><small>${m.size === 'titan' ? 'Titan' : 'Giant'}</small></span><em class="status ${remaining <= 1 ? 'is-bad' : cls}">${esc(remaining <= 1 ? maintenance : label)}</em><span class="num">${cycleUses} / 12 recorded uses<br><small>${esc(maintenance)} · ${Number(m.lifetime_usage_count ?? 0)} lifetime</small></span><span class="user-actions"><button type="button" class="action-btn-secondary" data-edit-machine="${m.id}">Edit</button><button type="button" class="action-btn-danger" data-delete-machine="${m.id}">Delete</button></span></div>`;
              })
              .join('')
        : `<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">${all.length ? 'No machines match these filters.' : 'No machines yet. Click Add machine.'}</span></div>`;
    paginate(rows, { reset: resetPage });
}

function renderCleaningHistory(app, data) {
    const rows = app.querySelector('[data-admin-cleaning-rows]');
    if (!rows) return;
    const cleanings = data.machine_cleanings || [];
    rows.innerHTML = cleanings.length
        ? cleanings.map((cleaning) => `<div class="order-row"><span>${esc(String(cleaning.cleaned_at || '').replace('T', ' ').slice(0, 16) || '—')}</span><strong>${esc(cleaning.machine?.name || 'Removed machine')}</strong><span>${esc(cleaning.staff?.name || 'Unknown staff')}</span><span class="num">${Number(cleaning.remaining_uses_before ?? 0)}</span></div>`).join('')
        : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No cleaning completion has been recorded yet.</span></div>';
    paginate(rows, { reset: true });
}

/** Stock movement ledger with search, 8 per page. */
function renderMovements(app, data, { resetPage = false } = {}) {
    const rows = app.querySelector('[data-admin-movement-rows]');
    if (!rows) return;
    const input = app.querySelector('[data-move-search]');
    if (input && !input._bound) {
        input._bound = true;
        input.addEventListener('input', () => renderMovements(app, app._adminBootstrap || {}, { resetPage: true }));
    }
    const q = (input?.value || '').trim().toLowerCase();
    const list = (data.movements || []).filter((m) => !q || `${m.item?.name || ''} ${m.reason || ''}`.toLowerCase().includes(q));
    rows.innerHTML = list.length
        ? list
              .map((m) => {
                  const ch = Number(m.quantity_change);
                  return `<div class="order-row"><span>${esc(String(m.created_at || '').replace('T', ' ').slice(0, 16))}</span><strong>${esc(m.item?.name || '—')}</strong><span class="num ${ch < 0 ? 'neg' : 'pos'}">${ch > 0 ? '+' : ''}${ch}</span><span>${esc(m.reason || '')}</span><span>${esc(m.staff?.name || '—')}</span></div>`;
              })
              .join('')
        : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No stock movements match.</span></div>';
    paginate(rows, { reset: resetPage });
}

const ACTION_LABELS = {
    'coins.collected': 'Coins collected',
    'coins.sent_to_cashier': 'Coins sent to cashier',
    'inventory.receipt_recorded': 'Recorded receipt',
    'inventory.restocked': 'Added receipt to inventory',
    'inventory.receipt_voided': 'Voided receipt',
    'inventory.archived': 'Archived stock',
    'inventory.item_created': 'Added item',
    'inventory.item_updated': 'Edited item',
    'user.created': 'Created user',
    'user.updated': 'Updated user',
    'user.rejected': 'Rejected sign-up',
    'service.created': 'Added service',
    'pricing.markup_updated': 'Changed checkout markup',
    'service.updated': 'Changed service prices',
    'machine.created': 'Added machine',
    'machine_rate.saved': 'Changed machine rate',
    'machine_rate.deleted': 'Removed drying time',
    'inventory.category_created': 'Added category',
    'inventory.category_renamed': 'Renamed category',
    'inventory.category_deleted': 'Deleted category',
    'machine.updated': 'Edited machine',
    'machine.deleted': 'Deleted machine',
    'report.exported': 'Exported report',
    'bill.created': 'Added bill',
    'bill.updated': 'Edited bill',
    'bill.payment_recorded': 'Paid a bill',
    'expense.recorded': 'Added expense',
    'expense.voided': 'Removed expense',
};

export function loadAudit(app, page = 1) {
    const q = encodeURIComponent((app.querySelector('[data-audit-search]')?.value || '').trim());
    const rows = app.querySelector('[data-audit-rows]');
    const search = app.querySelector('[data-audit-search]');
    if (search && !search._bound) {
        search._bound = true;
        let timer;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => loadAudit(app, 1), 300);
        });
    }
    return api(`/ajax/admin/audit?page=${page}&q=${q}`)
        .then((r) => {
            rows.innerHTML = r.data.length
                ? r.data
                      .map((l) => {
                          const detail = Object.entries(l.context || {}).map(([k, v]) => `${k.replace(/_/g, ' ')}: ${v}`).join(' · ');
                          return `<div class="order-row"><span>${esc(String(l.created_at || '').replace('T', ' ').slice(0, 16))}</span><span>${esc(l.user_email || '—')}</span><strong>${esc(ACTION_LABELS[l.action] || l.action)}</strong><span title="${esc(detail)}">${esc(detail)}</span></div>`;
                      })
                      .join('')
                : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No activity found.</span></div>';
            app._auditPage = r.current_page;
            const pager = app.querySelector('[data-audit-pager]');
            pager.hidden = r.last_page <= 1;
            app.querySelector('[data-audit-info]').textContent = `Page ${r.current_page} of ${r.last_page} · ${r.total} entries`;
            pager.querySelector('[data-audit-prev]').disabled = r.current_page <= 1;
            pager.querySelector('[data-audit-next]').disabled = r.current_page >= r.last_page;
        })
        .catch((ex) => {
            rows.innerHTML = `<div class="order-row"><span style="grid-column:1/-1;color:#af3b2c">${esc(ex.message)}</span></div>`;
        });
}

/** Manage Pricing table. */
function renderServices(app, data) {
    const input = app.querySelector('[data-checkout-markup]');
    if (input && data.markup_percent != null) {
        input.disabled = false;
        input.value = data.markup_percent;
        app.querySelector('[data-save-markup]').disabled = false;
        app.querySelector('[data-active-markup]').textContent = Number(data.markup_percent) + '% active';
        input.oninput = () => {
            app.querySelector('[data-markup-preview]').textContent = input.validity.valid
                ? 'For every ' + money(100) + ', the customer pays ' + money(100 + input.valueAsNumber)
                : 'Enter a percentage with up to two decimal places.';
        };
        input.oninput();
    }
    const rows = app.querySelector('[data-admin-service-rows]');
    if (!rows) return;
    const list = data.services || [];
    rows.innerHTML = list.length
        ? list
              .map((svc) => `<div class="order-row"><strong>${esc(svc.name)}</strong><span class="num">${money(svc.base_price)}</span><span class="num">${svc.rate_per_kg == null ? '—' : money(svc.rate_per_kg) + ' / kg'}</span><em class="status ${svc.is_active ? 'ready' : 'is-bad'}">${svc.is_active ? 'Active' : 'Inactive'}</em><span class="num">${svc.transactions_count ?? 0}</span><span class="user-actions"><button type="button" class="action-btn-secondary" data-edit-service="${svc.id}">Edit</button></span></div>`)
              .join('')
        : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No services yet. Click Add service.</span></div>';
    paginate(rows);
}

const RATE_SIZE = { giant: 'Giant', titan: 'Titan' };

/** Machine rates: one row per wash price and per dryer time, editable in place. */
function renderRates(app, data) {
    const rows = app.querySelector('[data-admin-rate-rows]');
    if (!rows) return;
    const list = [...(data.machine_rates || [])].sort((a, b) => a.size.localeCompare(b.size) || (a.kind === 'wash' ? -1 : 1) - (b.kind === 'wash' ? -1 : 1) || a.minutes - b.minutes);
    rows.innerHTML = list.length
        ? list
              .map((r) => {
                  const wash = r.kind === 'wash';
                  const attrs = `data-rate-size="${esc(r.size)}" data-rate-kind="${esc(r.kind)}" data-rate-minutes="${r.minutes}"`;
                  const time = wash ? '38 min (fixed)' : `${r.minutes} min`;
                  const capacity = wash ? `<span class="rate-capacity"><input type="number" data-rate-capacity min="0" step="0.5" value="${r.capacity_kg ?? ''}" aria-label="Capacity in kg"> kg</span>` : '<span>—</span>';
                  return `<div class="order-row rate-row" ${attrs}><strong>${esc(RATE_SIZE[r.size] || r.size)}</strong><span>${wash ? 'Wash (per load)' : 'Dry'}</span><span>${time}</span>${capacity}<input type="number" data-rate-price min="0" step="0.01" value="${Number(r.price)}" aria-label="Price"><span class="user-actions"><button type="button" class="action-btn-secondary" data-save-rate>Save</button>${wash ? '' : '<button type="button" class="action-btn-danger" data-delete-rate="' + r.id + '">Remove</button>'}</span></div>`;
              })
              .join('')
        : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No machine rates yet.</span></div>';
}

/** Keep the inventory category filter without a separate category dashboard card. */
function renderCategories(app, data) {
    const cats = data.categories || [];
    const sel = app.querySelector('[data-inv-category-filter]');
    if (sel) {
        if (!app._invCatBound) {
            app._invCatBound = true;
            sel.addEventListener('change', () => {
                app._invCategory = sel.value;
                renderInventoryAnalytics(app, app._adminBootstrap || {});
            });
        }
        sel.innerHTML = '<option value="">All categories</option>' + cats.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
        sel.value = cats.some((c) => String(c.id) === app._invCategory) ? app._invCategory : '';
        app._invCategory = sel.value;
    }
}

function renderUsers(app, data) {
    const users = data.users || [];
    const admins = users.filter((u) => u.role === 'admin').length;
    const staff = users.filter((u) => u.role === 'staff').length;
    const set = (sel, v) => {
        const el = app.querySelector(sel);
        if (el) el.textContent = String(v);
    };
    set('[data-users-total]', users.length);
    set('[data-users-admins]', admins);
    const pending = users.filter((u) => u.role === 'pending').length;
    set('[data-users-staff]', staff);
    set('[data-users-pending]', pending ? `${pending} pending approval` : 'Accounts');
    const rows = app.querySelector('[data-admin-user-rows]');
    if (rows) {
        const roleFilter = app._usersKpi || 'all';
        const visibleUsers = users.filter((user) => roleFilter === 'all' || user.role === roleFilter);
        rows.innerHTML = visibleUsers.length
            ? visibleUsers
                  .map((u) => {
                      const role = u.role === 'admin' ? 'Admin' : u.role === 'pending' ? 'Pending' : u.role === 'rejected' ? 'Rejected' : 'Staff';
                      const isPending = u.role === 'pending';
                      const rejected = u.role === 'rejected';
                      const approve = isPending
                          ? `<button type="button" class="action-btn-primary" data-approve-user="${u.id}" title="Approve as staff">Approve</button><button type="button" class="action-btn-danger" data-reject-user="${u.id}" data-reject-name="${esc(u.name)}" title="Reject this sign-up">Reject</button>`
                          : '';
                      return `<div class="order-row"><strong>${esc(u.name)}</strong><span>${esc(u.email)}</span><span>${esc(role)}</span><em class="status ${u.role === 'rejected' ? 'is-bad' : isPending ? 'pending' : 'ready'}" title="${esc(u.rejection_reason || '')}">${u.role === 'rejected' ? 'Rejected' : isPending ? 'Pending approval' : 'Active'}</em><span class="user-actions">${rejected ? '<small style="color:var(--staff-muted)">Not eligible</small>' : `${approve}<button type="button" class="action-btn-secondary" data-edit-user="${u.id}" title="Edit user">Edit</button>`}</span></div>`;
                  })
                  .join('')
            : `<div class="order-row"><span style="grid-column:1/-1">${users.length ? 'No accounts in this role.' : 'No users yet.'}</span></div>`;
        paginate(rows);
    }
    const attendanceRows = app.querySelector('[data-admin-attendance-rows]');
    if (attendanceRows) {
        const attendance = data.staff_attendance || [];
        const formatTime = (value) => {
            if (!value) return '—';
            const date = new Date(value);
            return Number.isNaN(date.getTime()) ? '—' : date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        };
        attendanceRows.innerHTML = attendance.length
            ? attendance
                  .map((record) => {
                      const clockedOut = Boolean(record.clock_out);
                      const date = String(record.work_date || '').slice(0, 10) || '—';
                      const status = clockedOut ? 'Completed' : 'On duty';
                      return `<div class="order-row"><strong>${esc(record.staff?.name || 'Unknown staff')}</strong><span>${esc(date)}</span><span>${esc(formatTime(record.clock_in))}</span><span>${esc(formatTime(record.clock_out))}</span><em class="status ${clockedOut ? 'ready' : 'processing'}">${status}</em></div>`;
                  })
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No staff attendance records yet.</span></div>';
        paginate(attendanceRows);
    }
    document.querySelectorAll('[data-new-item-category], [data-edit-item-category]').forEach((catSel) => {
        if ((data.categories || []).length) {
            catSel.innerHTML = data.categories.map((c) => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
        }
    });
}


function renderDashboard(app, data) {
    const m = data.metrics || {};
    const bd = m.status_breakdown || {};
    const setText = (sel, val) => {
        const el = app.querySelector(sel);
        if (el) el.textContent = val;
    };

    setText('[data-kpi-active-value]', String(m.active_laundry ?? 0));
    setText(
        '[data-kpi-active-sub]',
        `${bd.processing || 0} processing · ${bd.ready_for_pickup || 0} ready · ${bd.pending || 0} pending`
    );
    setText('[data-kpi-stock-value]', String(m.low_stock_count ?? 0));
    setText(
        '[data-kpi-stock-sub]',
        (m.low_stock_count || 0) > 0 ? 'Action required' : 'All healthy'
    );
    const machineTotal = (data.machines || []).length;
    const attn = Number(m.machines_attention) || 0;
    setText('[data-kpi-machines-value]', machineTotal ? `${attn} of ${machineTotal}` : String(attn));
    setText(
        '[data-kpi-machines-sub]',
        (m.machines_attention || 0) > 0 ? 'Need attention' : 'All available'
    );

    // Summary panel metrics (same period)
    const setMetricByLabel = (label, value) => {
        app.querySelectorAll('[data-panel="summary"] .metric-grid article').forEach((art) => {
            if (art.querySelector('span')?.textContent?.trim() === label) {
                const strong = art.querySelector('strong');
                if (strong) strong.textContent = value;
            }
        });
    };
    setMetricByLabel('Total sales', money(m.period_sales ?? 0));
    setMetricByLabel('Total expenses', money(m.period_expenses ?? m.today_expenses ?? 0));
    setMetricByLabel('Net amount', money(m.net ?? 0));

    const kpi = app._dashKpi || 'active';
    renderActivityTable(app, data, kpi);
    paginate(app.querySelector('[data-dash-order-rows]'), { reset: true });
    renderAlerts(app, data);
    renderActivityModalList(app, data);
    renderBusyHoursChart(app, data);
    renderBarChart(app.querySelector('[data-chart-dash-sales]'), (data.analytics || {}).sales_by_day || [], {
        valueKey: 'amount',
        labelKey: 'date',
    });
    renderServiceShare(app.querySelector('[data-dash-service-share]'), (data.analytics || {}).service_mix || [], 'orders');
}



function filterOrders(data, kpi) {
    const orders = (kpi === 'active' ? data.active_orders : data.recent_orders) || [];
    if (kpi === 'active') {
        return orders.filter((o) =>
            ['pending', 'processing', 'ready_for_pickup'].includes(o.status)
        );
    }
    if (kpi === 'stock') return [];
    if (kpi === 'machines') return [];
    return orders;
}

function renderActivityTable(app, data, kpi) {
    const rows = app.querySelector('[data-dash-order-rows]');
    const title = app.querySelector('[data-dash-activity-title]');
    if (!rows) return;

    if (kpi === 'stock') {
        if (title) title.textContent = 'Low stock items';
        const items = data.low_stock || [];
        const head = rows.parentElement?.querySelector('.order-head');
        if (head) {
            head.innerHTML =
                '<span>Item</span><span>Category</span><span>On hand</span><span>Threshold</span><span>Status</span>';
        }
        rows.innerHTML = items.length
            ? items
                  .map(
                      (i) =>
                          `<div class="order-row"><strong>${esc(i.name)}</strong><span>${esc(i.category?.name || '—')}</span><span>${esc(qtyUnit(i.quantity_on_hand, i.unit))}</span><span>${i.low_stock_threshold ?? '—'}</span><em class="status pending">Low stock</em></div>`
                  )
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1">No low-stock items.</span></div>';
        return;
    }

    if (kpi === 'machines') {
        if (title) title.textContent = 'Machines needing attention';
        const head = rows.parentElement?.querySelector('.order-head');
        if (head) {
            head.innerHTML =
                '<span>Machine</span><span>Type</span><span>Status</span><span></span><span></span>';
        }
        const list = data.machines_attention || [];
        rows.innerHTML = list.length
            ? list
                  .map(
                      (m) =>
                          `<div class="order-row"><strong>${esc(m.name)}</strong><span>${esc(m.type || '—')}</span><em class="status pending">${(m.status || '').replace(/_/g, ' ')}</em><span></span><span></span></div>`
                  )
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1">All machines available.</span></div>';
        return;
    }

    if (title) {
        title.textContent =
            'Active laundry orders';
    }
    const head = rows.parentElement?.querySelector('.order-head');
    if (head) {
        head.innerHTML =
            '<span>Basket</span><span>Customer</span><span>Service</span><span class="num">Amount</span><span>Status</span>';
    }
    const list = filterOrders(data, kpi);
    rows.innerHTML = list.length
        ? list
              .map((tx) => {
                  const basket = tx.basket_tag?.code || '#' + tx.id;
                  const cust = tx.customer?.name || '—';
                  const svc =
                      tx.service?.name ||
                      (tx.transaction_type === 'self_service' ? 'Self Service' : 'Drop Off');
                  const amt = money(tx.total_amount || 0);
                  return `<div class="order-row" data-tx-id="${tx.id}" title="View transaction details"><strong>${esc(basket)}</strong><span>${esc(cust)}</span><span>${esc(svc)}</span><span class="num">${amt}</span><em class="status ${statusClass(tx.status)}">${statusLabel(tx.status)}</em></div>`;
              })
              .join('')
        : '<div class="order-row"><span style="grid-column:1/-1">No orders for this view.</span></div>';
}

/** Alerts are sorted urgent (red) first, then informative (blue). */
function renderAlerts(app, data) {
    const box = app.querySelector('[data-dash-alerts]');
    const countEl = app.querySelector('[data-dash-alert-count]');
    if (!box) return;
    const alerts = [];
    (data.staff_reports || []).forEach((r) => {
        alerts.push({ level: 'urgent', title: 'Staff report: low stock', body: r.message, dismissId: r.id });
    });
    (data.low_stock || []).forEach((i) => {
        const out = Number(i.quantity_on_hand) <= 0;
        alerts.push({
            level: 'urgent',
            title: `${out ? 'Out of stock' : 'Low stock'}: ${i.name}`,
            body: out ? 'None left. Record a stock receipt as soon as it arrives.' : `${qtyUnit(i.quantity_on_hand, i.unit)} left (threshold ${i.low_stock_threshold ?? '—'})`,
        });
    });
    (data.machines_attention || []).forEach((m) => {
        alerts.push({
            level: 'urgent',
            title: `Machine: ${m.name}`,
            body: `Status: ${(m.status || '').replace(/_/g, ' ')} · ${m.type || ''}`,
        });
    });
    (data.bills_attention || []).forEach((b) => {
        const overdue = b.timing === 'overdue';
        const left = b.balance == null ? 'amount not entered yet' : `${money(b.balance)} left`;
        alerts.push({
            level: 'urgent',
            title: `${overdue ? 'Overdue' : 'Due soon'}: ${b.name}`,
            body: `${left} · due ${b.due_date}`,
        });
    });
    const m = data.metrics || {};
    if ((m.active_laundry || 0) > 0 && (m.status_breakdown?.ready_for_pickup || 0) > 0) {
        alerts.push({
            level: 'info',
            title: 'Ready for pickup',
            body: `${m.status_breakdown.ready_for_pickup} order(s) waiting for customer claim`,
        });
    }
    alerts.sort((a, b) => (a.level === b.level ? 0 : a.level === 'urgent' ? -1 : 1));
    if (countEl) countEl.textContent = `${alerts.length} alert${alerts.length === 1 ? '' : 's'}`;
    box.innerHTML = alerts.length
        ? alerts
              .map((a) => {
                  const tag = `<span class="alert-tag">${a.level === 'urgent' ? 'Urgent' : 'Info'}</span>`;
                  const text = `<div>${tag}<strong>${esc(a.title)}</strong><small>${esc(a.body)}</small></div>`;
                  return a.dismissId
                      ? `<div class="dash-alert is-${a.level} has-action">${text}<button type="button" class="outline-action alert-dismiss" data-dismiss-alert="${a.dismissId}">Dismiss</button></div>`
                      : `<div class="dash-alert is-${a.level}">${text}</div>`;
              })
              .join('')
        : '<p class="dash-empty">No alerts right now.</p>';
}

function showActivityList() {
    const listView = document.querySelector('[data-activity-view="list"]');
    const detailView = document.querySelector('[data-activity-view="detail"]');
    if (listView) listView.hidden = false;
    if (detailView) detailView.hidden = true;
    const title = document.querySelector('[data-activity-title]');
    const hint = document.querySelector('[data-activity-hint]');
    if (title) title.textContent = 'Activity';
    if (hint) hint.textContent = 'Select a transaction to see full customer and purchase details.';
}

function showActivityDetail() {
    const listView = document.querySelector('[data-activity-view="list"]');
    const detailView = document.querySelector('[data-activity-view="detail"]');
    if (listView) listView.hidden = true;
    if (detailView) detailView.hidden = false;
}

function renderActivityModalList(app, data) {
    const list = document.querySelector('[data-activity-list]');
    if (!list) return;
    showActivityList();
    const orders = data.recent_orders || [];
    list.innerHTML = orders.length
        ? orders
              .map((tx) => {
                  const basket = tx.basket_tag?.code || '#' + tx.id;
                  const cust = tx.customer?.name || '—';
                  const svc =
                      tx.service?.name ||
                      (tx.transaction_type === 'self_service' ? 'Self Service' : 'Drop Off');
                  const kind =
                      tx.transaction_type === 'self_service'
                          ? 'Self Service'
                          : Number(tx.total_amount) > 0 && !(tx.service_id || tx.service)
                            ? 'Purchase'
                            : 'Laundry';
                  return `<div class="activity-row" data-activity-tx="${tx.id}" title="View full details">
                    <strong>${esc(basket)}</strong>
                    <span>${esc(cust)}</span>
                    <span>${esc(svc || kind)}</span>
                    <span>${money(tx.total_amount || 0)} · ${statusLabel(tx.status)}</span>
                  </div>`;
              })
              .join('')
        : '<div class="activity-row"><span style="grid-column:1/-1">No transactions in range.</span></div>';
    paginate(list, { reset: true });
}

function buildActivityDetailHtml(tx) {
    const basket = tx.basket_tag?.code || '#' + tx.id;
    const cust = tx.customer || {};
    const svc =
        tx.service?.name ||
        (tx.transaction_type === 'self_service' ? 'Self Service' : 'Drop Off');
    const isPurchaseOnly =
        !(tx.service_id || tx.service) &&
        (tx.inventory_items || []).length > 0 &&
        !(tx.garment_types || []).length;

    const garments = (tx.garment_types || [])
        .map((g) => {
            const qty = g.pivot?.quantity ?? g.quantity ?? 0;
            return `<div class="ad-line"><span>${esc(g.name)}</span><span>× ${qty}</span></div>`;
        })
        .join('');

    const items = (tx.inventory_items || [])
        .map((i) => {
            const qty = i.pivot?.quantity ?? 0;
            const line = i.pivot?.line_total ?? qty * (i.pivot?.unit_price || 0);
            return `<div class="ad-line"><span>${esc(i.name)} × ${qty}</span><span>${money(line)}</span></div>`;
        })
        .join('');

    const detergent =
        tx.detergent || tx.detergent_item
            ? `<div class="ad-line"><span>${esc((tx.detergent || tx.detergent_item).name)}</span><span>× ${tx.detergent_quantity ?? 0}</span></div>`
            : '';

    const created = tx.created_at ? String(tx.created_at).replace('T', ' ').slice(0, 16) : '—';

    return `
      <div class="ad-head">
        <div>
          <h3>${esc(cust.name || 'Walk-in / unknown')}</h3>
          <small>${esc(cust.contact_number || '')}${esc(cust.email ? ' · ' + cust.email : '')}</small>
        </div>
        <em class="status ${statusClass(tx.status)}">${statusLabel(tx.status)}</em>
      </div>
      <dl>
        <dt>Reference</dt><dd>${esc(basket)}</dd>
        <dt>Type</dt><dd>${isPurchaseOnly ? 'Purchase only' : tx.transaction_type === 'self_service' ? 'Self Service' : 'Drop Off laundry'}</dd>
        <dt>Service</dt><dd>${esc(svc)}</dd>
        <dt>Date</dt><dd>${created}</dd>
        <dt>Staff</dt><dd>${esc(tx.handled_by?.name || tx.handledBy?.name || '—')}</dd>
        <dt>Basket</dt><dd>${esc(tx.basket_tag?.code || '—')}</dd>
        <dt>Machines</dt><dd>${esc(tx.machine_summary || '—')}${(tx.machine_usages || []).length ? '<br><small>' + (tx.machine_usages || []).map((u) => esc((u.machine?.name || 'Machine') + ' ' + u.minutes + ' min')).join(', ') + '</small>' : ''}</dd>
        <dt>Load (kg)</dt><dd>${tx.load_weight_kg != null ? tx.load_weight_kg : '—'}</dd>
        <dt>Payment</dt><dd>${esc(tx.payment_status || '—')} · Cash tendered ${money(tx.cash_tendered || 0)} · Change ${money(tx.change_given || 0)}</dd>
      </dl>
      ${
          garments
              ? `<div class="ad-section"><h4>Garments</h4>${garments}</div>`
              : ''
      }
      ${
          detergent
              ? `<div class="ad-section"><h4>Detergent / softener</h4>${detergent}</div>`
              : ''
      }
      ${
          items
              ? `<div class="ad-section"><h4>Snacks / drinks / extras</h4>${items}</div>`
              : ''
      }
      ${
          tx.notes
              ? `<div class="ad-section"><h4>Notes</h4><p style="margin:0">${esc(tx.notes)}</p></div>`
              : ''
      }
      <div class="ad-total"><span>Total</span><span>${money(tx.total_amount || 0)}</span></div>
    `;
}


function openKpiDetailModal(title, hint, rowsHtml) {
    const t = document.querySelector('[data-kpi-detail-title]');
    const h = document.querySelector('[data-kpi-detail-hint]');
    const b = document.querySelector('[data-kpi-detail-body]');
    if (t) t.textContent = title || 'Details';
    if (h) h.textContent = hint || '';
    if (b) {
        b.innerHTML = rowsHtml || '<div class="activity-row"><span style="grid-column:1/-1">No data.</span></div>';
        paginate(b, { reset: true });
    }
    const el = document.querySelector('[data-kpi-detail-modal]');
    if (el) {
        el.hidden = false;
        el.removeAttribute('hidden');
        el.style.display = 'grid';
    }
}

function closeKpiDetailModal() {
    const el = document.querySelector('[data-kpi-detail-modal]');
    if (el) {
        el.hidden = true;
        el.setAttribute('hidden', '');
        el.style.display = 'none';
    }
}

function showSumKpiModal(app, kpi) {
    const data = app._adminBootstrap || {};
    const m = data.metrics || {};
    const finance = data.finance || [];
    if (kpi === 'sales') {
        const income = finance.filter((f) => f.type === 'income');
        const rangeFrom = data.range?.from || '';
        const rangeTo = data.range?.to || '';
        const orders = (data.recent_orders || []).filter((o) => {
            const day = String(o.created_at || '').slice(0, 10);
            return o.payment_status === 'paid' && day >= rangeFrom && day <= rangeTo;
        });
        const rows =
            orders
                .map((tx) => {
                    const basket = tx.basket_tag?.code || '#' + tx.id;
                    const cust = tx.customer?.name || '—';
                    return `<div class="activity-row"><strong>${esc(basket)}</strong><span>${esc(cust)}</span><span>${statusLabel(tx.status)}</span><span>${money(tx.total_amount || 0)}</span></div>`;
                })
                .join('') ||
            income
                .map(
                    (f) =>
                        `<div class="activity-row"><strong>Income</strong><span>${esc(f.description || '—')}</span><span>${esc(f.staff?.name || '—')}</span><span>${money(f.amount)}</span></div>`
                )
                .join('');
        openKpiDetailModal(
            'Total sales',
            `${money(m.period_sales || 0)} · ${m.paid_orders || 0} paid orders in range`,
            rows || '<div class="activity-row"><span style="grid-column:1/-1">No sales in this range.</span></div>'
        );
        return;
    }
    if (kpi === 'expenses') {
        const expense = finance.filter((f) => f.type === 'expense');
        const rows = expense
            .map(
                (f) =>
                    `<div class="activity-row"><strong>Expense</strong><span>${esc(f.description || '—')}</span><span>${esc(f.staff?.name || '—')}</span><span>${money(f.amount)}</span></div>`
            )
            .join('');
        openKpiDetailModal(
            'Total expenses',
            `${money(m.period_expenses || 0)} · includes stock receipts`,
            rows || '<div class="activity-row"><span style="grid-column:1/-1">No expenses in this range.</span></div>'
        );
        return;
    }
    // net
    const rows = finance
        .map((f) => {
            const type = f.type === 'expense' ? 'Expense' : 'Income';
            return `<div class="activity-row"><strong>${type}</strong><span>${esc(f.description || '—')}</span><span>${esc(f.staff?.name || '—')}</span><span>${money(f.amount)}</span></div>`;
        })
        .join('');
    openKpiDetailModal(
        'Net amount',
        `${money(m.net || 0)} · sales ${money(m.period_sales || 0)} − expenses ${money(m.period_expenses || 0)}`,
        rows || '<div class="activity-row"><span style="grid-column:1/-1">No finance rows in this range.</span></div>'
    );
}


function showDashKpiModal(app, kpi) {
    const data = app._adminBootstrap || {};
    const m = data.metrics || {};
    if (kpi === 'active') {
        const list = data.active_orders || [];
        const rows = list
            .map((tx) => {
                const basket = tx.basket_tag?.code || '#' + tx.id;
                return `<div class="activity-row"><strong>${esc(basket)}</strong><span>${esc(tx.customer?.name || '—')}</span><span>${statusLabel(tx.status)}</span><span>${money(tx.total_amount || 0)}</span></div>`;
            })
            .join('');
        openKpiDetailModal(
            'Active laundry',
            `${m.active_laundry || 0} order(s) in progress`,
            rows || '<div class="activity-row"><span style="grid-column:1/-1">No active orders.</span></div>'
        );
        return;
    }
    if (kpi === 'stock') {
        const items = data.low_stock || [];
        const rows = items
            .map(
                (i) =>
                    `<div class="activity-row"><strong>${esc(i.name)}</strong><span>${esc(i.category?.name || '—')}</span><span>${esc(qtyUnit(i.quantity_on_hand, i.unit))}</span><span>threshold ${i.low_stock_threshold ?? '—'}</span></div>`
            )
            .join('');
        openKpiDetailModal(
            'Low stock',
            `${m.low_stock_count || 0} item(s) need attention`,
            rows || '<div class="activity-row"><span style="grid-column:1/-1">Stock levels look healthy.</span></div>'
        );
        return;
    }
    if (kpi === 'machines') {
        const list = data.machines_attention || [];
        const rows = list
            .map(
                (x) =>
                    `<div class="activity-row"><strong>${esc(x.name)}</strong><span>${esc(x.type || '—')}</span><span>${(x.status || '').replace(/_/g, ' ')}</span><span></span></div>`
            )
            .join('');
        openKpiDetailModal(
            'Machines needing attention',
            `${m.machines_attention || 0} of ${(data.machines || []).length} machines`,
            rows || '<div class="activity-row"><span style="grid-column:1/-1">All machines available.</span></div>'
        );
        return;
    }
}

function openActivityDetail(app, txId) {
    const data = app._adminBootstrap || {};
    const local = [...(data.recent_orders || []), ...(data.active_orders || []), ...(data.cancelled_orders || [])].find((o) => String(o.id) === String(txId));
    const paint = (tx) => {
        const box = document.querySelector('[data-activity-detail]');
        const title = document.querySelector('[data-activity-title]');
        const hint = document.querySelector('[data-activity-hint]');
        if (box) {
            box.innerHTML = buildActivityDetailHtml(tx);
            if (tx.transaction_type === 'drop_off' && ['pending', 'processing'].includes(tx.status) && tx.requires_washer_snapshot === null && tx.requires_dryer_snapshot === null) {
                box.insertAdjacentHTML('beforeend', `<section><h3>Administrator review required</h3><p>Order #${esc(tx.id)} · ${esc(tx.service?.name || 'Service not recorded')} · ${esc(tx.machine_summary || 'No machine plan recorded')}</p><label class="modal-field">Machine requirements<select data-legacy-requirements><option value="">Select requirements</option><option value="washer">Washer only</option><option value="dryer">Dryer only</option><option value="both">Washer and dryer</option><option value="none">No machine required</option></select></label><label class="modal-field">Reason for resolution<input type="text" maxlength="500" data-legacy-reason></label><p class="modal-error" data-legacy-error hidden></p><button type="button" class="action-btn-primary" data-resolve-legacy="${esc(tx.id)}">Save requirements</button></section>`);
            }
        }
        if (title) title.textContent = 'Transaction detail';
        if (hint) {
            hint.textContent =
                (tx.customer?.name || 'Customer') +
                ' · ' +
                (tx.basket_tag?.code || '#' + tx.id);
        }
        showActivityDetail();
        const el = document.querySelector('[data-activity-modal]');
        if (el) {
            el.hidden = false;
            el.removeAttribute('hidden');
        }
    };

    api(`/ajax/admin/transactions/${txId}`)
        .then((r) => paint(r.transaction || r))
        .catch((err) => {
            if (local) paint(local);
            else console.warn(err.message);
        });
}


const EXPENSE_CATEGORY = { utilities: 'Utilities', rent: 'Rent', tax: 'Tax', supplies: 'Supplies', repairs: 'Repairs', other: 'Other', stock: 'Stock' };

/** Horizontal bars of expenses per category, biggest first. */
function renderCategoryBars(container, items) {
    if (!container) return;
    if (!items || !items.length) {
        container.innerHTML = '<p class="chart-empty">No expenses in this range.</p>';
        return;
    }
    const max = Math.max(...items.map((i) => Number(i.amount) || 0), 1);
    const total = items.reduce((sum, i) => sum + (Number(i.amount) || 0), 0);
    container.innerHTML = items
        .map((i, n) => {
            const w = Math.max(3, Math.round(((Number(i.amount) || 0) / max) * 100));
            const name = EXPENSE_CATEGORY[i.category] || i.category;
            return `<div class="rank-row"><span class="rank-no">${n + 1}</span><span class="rank-name" title="${esc(name)}">${esc(name)}</span><div class="rank-track"><div class="rank-fill is-expense" style="width:${w}%"></div></div><span class="rank-qty">${money(i.amount)} · ${Math.round(((Number(i.amount) || 0) / total) * 100)}%</span></div>`;
        })
        .join('');
}

function renderSummaryAnalytics(app, data) {
    const m = data.metrics || {};
    const an = data.analytics || {};
    renderCategoryBars(app.querySelector('[data-sum-expense-categories]'), an.expenses_by_category);
    const set = (sel, val) => {
        const el = app.querySelector(sel);
        if (el) el.textContent = val;
    };
    set('[data-sum-sales]', money(m.total_sales ?? m.period_sales ?? 0));
    set('[data-dash-sales]', money(m.total_sales ?? m.period_sales ?? 0));
    set('[data-dash-cash]', money(m.cash_received ?? 0));
    set('[data-dash-due]', money(m.outstanding_payments ?? 0));
    set('[data-dash-expenses]', money(m.paid_expenses ?? m.period_expenses ?? 0));
    set('[data-sum-cash]', money(m.cash_received ?? 0));
    set('[data-sum-outstanding]', money(m.outstanding_payments ?? 0));
    set('[data-sum-retrieval]', money(m.payments_collected_on_retrieval ?? 0));
    set('[data-sum-expenses]', money(m.paid_expenses ?? m.period_expenses ?? 0));
    set('[data-sum-net]', money(m.cash_less_expenses ?? m.net ?? 0));
    set('[data-sum-cancelled]', String(m.cancelled_orders ?? 0));
    set('[data-sum-sales-sub]', 'Includes ' + money(m.markup_total) + ' in markup');
    set('[data-sum-outstanding-sub]', `${(data.outstanding_payments || []).length} unpaid order${(data.outstanding_payments || []).length === 1 ? '' : 's'}`);
    set('[data-sum-expenses-sub]', 'Includes stock receipts');
    set('[data-sum-net-sub]', 'Cash collected − paid expenses');
    set('[data-sum-range-label]', `${data.range?.from || '—'} → ${data.range?.to || '—'}`);

    // Daily cash chart follows collection, including valid release payments.
    renderBarChart(app.querySelector('[data-chart-sales-expenses]'), an.cash_received_by_day || [], {
        valueKey: 'amount',
        labelKey: 'date',
    });


    // Service mix + popular products
    renderServiceShare(app.querySelector('[data-sum-service-mix]'), an.service_mix || [], 'revenue');

    renderProductPie(app.querySelector('[data-popular-product-rows]'), an.popular_products || []);

    renderCancelledArchive(app, data);

    // Sync summary date inputs from range
    const sf = app.querySelector('[data-sum-from]');
    const st = app.querySelector('[data-sum-to]');
    if (sf && data.range?.from) sf.value = data.range.from;
    if (st && data.range?.to) st.value = data.range.to;

    // Finance filter by KPI
    const sumKpi = app._sumKpi || 'net';
    renderFinanceFiltered(app, data, sumKpi);
}

export function renderCancelledArchive(app, data) {
    const rows = app.querySelector('[data-cancelled-rows]');
    const countEl = app.querySelector('[data-cancelled-count]');
    const list = data.cancelled_orders || [];
    const total = data.metrics?.cancelled_orders ?? list.length;
    if (countEl) countEl.textContent = `${total} cancelled`;
    if (!rows) return;
    rows.innerHTML = list.length
        ? list
              .map((tx) => {
                  const basket = tx.basket_tag?.code || '#' + tx.id;
                  const when = tx.updated_at ? String(tx.updated_at).replace('T', ' ').slice(0, 10) : '—';
                  const reason = (String(tx.notes || '').match(/\[Cancelled: ([^\]]*)\]/) || [])[1] || '—';
                  return `<div class="order-row" data-activity-tx="${tx.id}" title="View details"><span>${esc(when)}</span><strong>${esc(basket)}</strong><span>${esc(tx.customer?.name || '—')}</span><span class="num">${money(tx.total_amount || 0)}</span><span>${esc(reason)}</span></div>`;
              })
              .join('')
        : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No cancelled orders.</span></div>';
    paginate(rows);
}

export function renderFinanceFiltered(app, data, kpi) {
    app._sumKpi = kpi;
    app.querySelectorAll('[data-sum-kpi]').forEach((el) => {
        el.classList.toggle('is-active', el.dataset.sumKpi === kpi);
    });
    const showCancelled = kpi === 'cancelled';
    const finCard = app.querySelector('[data-sum-finance-card]');
    const canCard = app.querySelector('[data-sum-cancelled-card]');
    if (finCard) finCard.hidden = showCancelled;
    if (canCard) canCard.hidden = !showCancelled;
    const body = app.querySelector('[data-admin-finance-rows]');
    const title = app.querySelector('[data-sum-finance-title]');
    if (!body || showCancelled) return;
    let rows = data.finance || [];
    if (kpi === 'sales') rows = rows.filter((f) => f.type === 'income');
    else if (kpi === 'cash') rows = rows.filter((f) => f.type === 'income');
    else if (kpi === 'retrieval') rows = rows.filter((f) => f.type === 'income' && String(f.description || '').includes('(paid on release)'));
    else if (kpi === 'outstanding') rows = (data.outstanding_payments || []).map((tx) => ({ type: 'unpaid', description: `Order #${tx.id} · ${tx.customer?.name || 'Customer'} · ${tx.status.replaceAll('_', ' ')}`, amount: tx.outstanding_amount ?? tx.total_amount, staff: null }));
    else if (kpi === 'expenses') rows = rows.filter((f) => f.type === 'expense');
    if (title) {
        title.textContent =
            kpi === 'sales' ? 'Sales and payment activity' : kpi === 'cash' ? 'Cash collected' : kpi === 'retrieval' ? 'Payments collected on release' : kpi === 'outstanding' ? 'Customer payments due' : kpi === 'expenses' ? 'Paid expenses' : 'Finance activity';
    }
    body.innerHTML = rows.length
        ? rows
              .map((f) => {
                  const type = f.type === 'expense' ? 'Expense' : f.type === 'unpaid' ? 'Unpaid' : 'Income';
                  const who = f.staff?.name || '—';
                  return `<div class="order-row"><strong>${type}</strong><span>${esc(f.description || '—')}</span><span>${esc(who)}</span><span class="num">${money(f.amount)}</span></div>`;
              })
              .join('')
        : '<div class="order-row"><span style="grid-column:1/-1">No rows for this view.</span></div>';
    if ((data.metrics?.finance_total || 0) > (data.finance || []).length) {
        body.insertAdjacentHTML('beforeend', `<div class="order-row" data-page-skip><span style="grid-column:1/-1;color:var(--staff-muted)">Showing latest ${(data.finance || []).length} of ${data.metrics.finance_total} rows in this range.</span></div>`);
    }
    paginate(body);
}

function renderInventoryAnalytics(app, data) {
    const m = data.metrics || {};
    const set = (sel, val) => {
        const el = app.querySelector(sel);
        if (el) el.textContent = val;
    };
    set('[data-inv-sku]', String(m.inventory_skus ?? (data.inventory || []).length));
    set('[data-inv-low]', String(m.low_stock_count ?? 0));
    set('[data-inv-value]', money(m.inventory_value ?? 0));

    const mode = app._invKpi || 'all';
    const title = app.querySelector('[data-inv-table-title]');
    let items = data.inventory || [];
    if (mode === 'low') {
        items = data.low_stock || items.filter((i) => {
            const thr = i.low_stock_threshold;
            return thr != null && i.quantity_on_hand <= thr;
        });
        if (title) title.textContent = 'Low stock items';
    } else {
        if (title) title.textContent = mode === 'value' ? 'All items (with value)' : 'All items';
    }
    if (app._invCategory) items = items.filter((i) => String(i.inventory_category_id) === app._invCategory);

    const rows = app.querySelector('[data-admin-inventory-rows]');
    if (rows) {
        rows.innerHTML = items.length
            ? items
                  .map((i) => {
                      const low =
                          i.low_stock_threshold != null &&
                          Number(i.quantity_on_hand) <= Number(i.low_stock_threshold);
                      const out = Number(i.quantity_on_hand) <= 0;
                      const qtyLabel =
                          mode === 'value'
                              ? `${qtyUnit(i.quantity_on_hand, i.unit)} · ${money((i.unit_price || 0) * (i.quantity_on_hand || 0))}`
                              : qtyUnit(i.quantity_on_hand, i.unit);
                      const badge = low
                          ? `<em class="status stock-badge-low">${out ? 'Out of stock' : 'Low stock'}</em>`
                          : '<em class="status ready">In stock</em>';
                      return `<div class="order-row inv5${low ? ' is-low' : ''}"><strong>${low ? '<i class="low-dot" title="Low stock"></i>' : ''}${esc(i.name)}</strong><span>${esc(i.category?.name || '—')}</span><span>${esc(qtyLabel)}</span>${badge}<span class="user-actions"><button type="button" class="action-btn-secondary" data-edit-item="${i.id}" title="Edit this item">Edit</button></span></div>`;
                  })
                  .join('')
            : '<div class="order-row"><span style="grid-column:1/-1">No items.</span></div>';
        paginate(rows);
    }

    renderMovements(app, data, { resetPage: false });
    const arc = app.querySelector('[data-admin-archive-rows]');
    if (arc) {
        const recs = data.archive_records || [];
        arc.innerHTML = recs.length
            ? recs.map((r) => `<div class="order-row"><span>${esc(String(r.date || '').slice(0, 10))}</span><strong>${esc(r.item || '—')}</strong><span>${esc(r.category || '—')}</span><span>${esc(r.reason)}</span><span class="num">${r.quantity == null ? 'not recorded' : esc(qtyUnit(r.quantity, r.unit))}</span></div>`).join('')
            : '<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Nothing archived yet.</span></div>';
        paginate(arc);
    }
    const archSel = document.querySelector('[data-archive-item]');
    if (archSel) {
        archSel.innerHTML = (data.inventory || [])
            .filter((i) => Number(i.quantity_on_hand) > 0)
            .map((i) => `<option value="${esc(i.id)}">${esc(i.name)} (${esc(qtyUnit(i.quantity_on_hand, i.unit))})</option>`)
            .join('');
    }

    renderRankBars(app.querySelector('[data-chart-top-products]'), (data.analytics || {}).popular_products || []);
}

const REPORT_LABELS = {
    sales: 'Sales (revenue) report',
    expenses: 'Expenses report',
    full: 'Full summary',
};

function exportMeta(app, report) {
    const data = app._adminBootstrap || {};
    return [
        ['Report', REPORT_LABELS[report]],
        ['Exported by', `${app.dataset.userName || ''} <${app.dataset.userEmail || ''}>`],
        ['Exported at', new Date().toLocaleString('en-PH')],
        ['Date range', `${data.range?.from || ''} to ${data.range?.to || ''}`],
        [],
    ];
}

function buildSalesReport(app, data) {
    const m = data.metrics || {};
    const from = data.range?.from || '';
    const to = data.range?.to || '';
    const paid = (data.recent_orders || []).filter((o) => {
        const day = String(o.created_at || '').slice(0, 10);
        return o.payment_status === 'paid' && day >= from && day <= to;
    });
    const rows = [
        ...exportMeta(app, 'sales'),
        ['Total sales', m.period_sales ?? 0],
        ['Paid orders', m.paid_orders ?? 0],
        [],
        H(['Order', 'Date', 'Customer', 'Service', 'Amount', 'Status']),
        ...paid.map((tx) => [
            tx.basket_tag?.code || '#' + tx.id,
            String(tx.created_at || '').slice(0, 10),
            tx.customer?.name || '',
            tx.service?.name || tx.transaction_type || '',
            tx.total_amount ?? 0,
            tx.status || '',
        ]),
        [],
        H(['Income records', 'Description', 'Recorded by', 'Amount']),
        ...(data.finance || [])
            .filter((f) => f.type === 'income')
            .map((f) => ['Income', f.description || '', f.staff?.name || '', f.amount ?? 0]),
        [],
        H(['Sales by day', 'Amount']),
        ...((data.analytics || {}).sales_by_day || []).map((d) => [d.date, d.amount]),
        [],
        H(['Popular products', 'Qty sold', 'Revenue']),
        ...((data.analytics || {}).popular_products || []).map((p) => [p.name, p.qty_sold, p.revenue]),
    ];
    return { rows, name: `ssk-sales-report-${from}_to_${to}` };
}

function buildExpensesReport(app, data) {
    const m = data.metrics || {};
    const rows = [
        ...exportMeta(app, 'expenses'),
        ['Total expenses', m.period_expenses ?? 0],
        [],
        H(['Expense records', 'Description', 'Category', 'Recorded by', 'Amount']),
        ...(data.finance || [])
            .filter((f) => f.type === 'expense')
            .map((f) => ['Expense', f.description || '', EXPENSE_CATEGORY[f.category] || 'Other', f.staff?.name || '', f.amount ?? 0]),
        [],
        H(['Expenses by category', 'Amount']),
        ...((data.analytics || {}).expenses_by_category || []).map((c) => [EXPENSE_CATEGORY[c.category] || c.category, c.amount]),
        [],
        H(['Expenses by day', 'Amount']),
        ...((data.analytics || {}).expenses_by_day || []).map((d) => [d.date, d.amount]),
    ];
    return { rows, name: `ssk-expenses-report-${data.range?.from || ''}_to_${data.range?.to || ''}` };
}

/** PDF without a library: render the report in a hidden frame and open the print dialog (Save as PDF). */
function printReportPdf(title, name, rows) {
    const displayValue = (value) => {
        const text = String(value ?? '');
        const iso = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2})(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/);
        return iso ? `${iso[2]}/${iso[3]}/${iso[1]}${iso[4] ? ` ${iso[4]}:${iso[5]}` : ''}` : text;
    };
    const body = rows
        .map((r, i) => {
            if (!r.length) return '<tr class="gap"><td colspan="9"></td></tr>';
            const cells = r.map((c) => `<td>${esc(displayValue(c))}</td>`).join('');
            const cls = r.isHeader ? 'head' : i < 4 && r.length === 2 ? 'meta' : '';
            const keepNext = i + 1 < rows.length && /subtotal$/i.test(String(rows[i + 1][0] || ''));
            return `<tr class="${cls}${keepNext ? ' keep-next' : ''}">${cells}</tr>`;
        })
        .join('');
    const html = `<!doctype html><html><head><meta charset="utf-8"><title>${esc(name)}</title><style>
        @page { size: A4 landscape; margin: 12mm; }
        body { font: 10px/1.4 Arial, sans-serif; color: #143529; }
        h1 { font-size: 20px; margin: 0 0 4px; } .brand { color: #6b7d74; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 4px 6px; border-bottom: 1px solid #e3e8e4; vertical-align: top; overflow-wrap: break-word; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        tr.keep-next { break-after: avoid; page-break-after: avoid; }
        tr.head { break-after: avoid; page-break-after: avoid; }
        tr.head td { background: #e8f1ec; font-weight: 700; border-top: 1px solid #b9cfc4; }
        tr.meta td:first-child { font-weight: 700; width: 120px; }
        tr.gap td { border: 0; padding: 6px; }
    </style></head><body><h1>${esc(title)}</h1><div class="brand">SSK Laba Dami · Laundry Hub</div><table>${body}</table></body></html>`;

    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
    document.body.appendChild(frame);
    frame.srcdoc = html;
    frame.onload = () => {
        frame.contentWindow.focus();
        frame.contentWindow.print();
        setTimeout(() => frame.remove(), 60000);
    };
}

function deliverReport(app, report, format, data) {
    const built =
        report === 'sales'
            ? buildSalesReport(app, data)
            : report === 'expenses'
              ? buildExpensesReport(app, data)
              : buildFullReport(app, data, exportMeta(app, 'full'));
    if (format === 'csv' && report === 'full') {
        built.rows.push(
            [],
            H(['MACHINE ATTENTION', 'TYPE', 'SIZE', 'ATTENTION', 'AVAILABILITY', 'REMAINING USES', 'LIFETIME USES']),
            ...(data.machines || []).filter(machineNeedsAttention).map((machine) => [
                machine.name,
                machine.type,
                machine.size,
                Number(machine.remaining_maintenance_uses ?? 12) === 0 ? 'Cleaning due' : Number(machine.remaining_maintenance_uses ?? 12) === 1 ? '1 use left' : machine.status,
                machine.status,
                Number(machine.remaining_maintenance_uses ?? 12),
                Number(machine.lifetime_usage_count ?? 0),
            ]),
        );
    }
    if (format === 'pdf') printReportPdf(REPORT_LABELS[report], built.name, built.rows);
    else downloadCsv(`${built.name}.csv`, built.rows);
}

function openExportModal(app, preset) {
    const data = app._adminBootstrap || {};
    const set = (sel, v) => {
        const el = document.querySelector(sel);
        if (el) el.textContent = v;
    };
    set('[data-export-who]', `${app.dataset.userName || 'Admin'} (${app.dataset.userEmail || ''})`);
    set('[data-export-range]', `${data.range?.from || '—'} → ${data.range?.to || '—'}`);
    const sel = document.querySelector('[data-export-report]');
    if (sel) sel.value = preset;
    const err = document.querySelector('[data-export-error]');
    if (err) err.hidden = true;
}

function buildFullReport(app, data, meta = []) {
    const m = data.metrics || {};
    const orders = data.recent_orders || [];
    const selfServiceOrders = orders.filter((tx) => tx.transaction_type === 'self_service');
    const dropOffOrders = orders.filter((tx) => tx.transaction_type === 'drop_off');
    const income = (data.finance || []).filter((entry) => entry.type === 'income');
    const releasePayments = income.filter((entry) => String(entry.description || '').includes('(paid on release)'));
    const expenses = (data.finance || []).filter((entry) => entry.type === 'expense');
    const itemSummary = (tx) => (tx.inventory_items || [])
        .map((item) => `${item.name} ×${item.pivot?.quantity ?? 0}`)
        .join('; ');
    const orderRows = (rows) => rows.map((tx) => [
        String(tx.created_at || '').slice(0, 10),
        tx.basket_tag?.code || `#${tx.id}`,
        tx.customer?.name || '',
        tx.service?.name || tx.transaction_type || '',
        itemSummary(tx),
        tx.total_amount ?? 0,
        tx.payment_status || '',
        tx.status || '',
    ]);
    const rows = [
        ...meta,
        H(['CASH SUMMARY', 'AMOUNT', 'NOTES']),
        ['Total sales', m.period_sales ?? 0, 'Orders recorded in this date range'],
        ['Total cash collected', m.cash_received ?? 0, 'Payments collected in this date range'],
        ['Payments received upon retrieval', m.payments_collected_on_retrieval ?? 0, 'Already included in total cash received'],
        ['Outstanding unpaid drop-off', m.outstanding_payments ?? 0, 'Balance remaining at the report cutoff'],
        ['Paid expenses', m.paid_expenses ?? m.period_expenses ?? 0, 'Expense payments recorded in this date range'],
        ['Cash collected less paid expenses', m.cash_less_expenses ?? m.net ?? 0, 'Collected cash minus paid expenses'],
        [],
        H(['SELF SERVICE', 'BASKET', 'CUSTOMER', 'SERVICE', 'PRODUCTS', 'AMOUNT', 'PAYMENT', 'STATUS']),
        ...orderRows(selfServiceOrders),
        ['Self-service subtotal', '', '', '', '', selfServiceOrders.reduce((sum, tx) => sum + Number(tx.total_amount || 0), 0), '', ''],
        [],
        H(['DROP OFF', 'BASKET', 'CUSTOMER', 'SERVICE', 'PRODUCTS', 'AMOUNT', 'PAYMENT', 'STATUS']),
        ...orderRows(dropOffOrders),
        ['Drop-off subtotal', '', '', '', '', dropOffOrders.reduce((sum, tx) => sum + Number(tx.total_amount || 0), 0), '', ''],
        [],
        H(['PAYMENTS RECEIVED UPON RETRIEVAL', 'DATE', 'DESCRIPTION', 'RECORDED BY', 'AMOUNT']),
        ...releasePayments.map((entry) => ['Collection', entry.transaction_date || '', entry.description || '', entry.staff?.name || '', entry.amount ?? 0]),
        ['Retrieval-payment subtotal', '', '', '', releasePayments.reduce((sum, entry) => sum + Number(entry.amount || 0), 0)],
        [],
        H(['PAID EXPENSES', 'DATE', 'DESCRIPTION', 'CATEGORY', 'RECORDED BY', 'AMOUNT']),
        ...expenses.map((entry) => ['Expense', entry.transaction_date || '', entry.description || '', EXPENSE_CATEGORY[entry.category] || 'Other', entry.staff?.name || '', entry.amount ?? 0]),
        ['Paid-expense subtotal', '', '', '', '', expenses.reduce((sum, entry) => sum + Number(entry.amount || 0), 0)],
        [],
        H(['OUTSTANDING UNPAID DROP-OFF', 'CUSTOMER', 'SERVICE', 'ORDER DATE', 'BALANCE', 'LAUNDRY STATUS']),
        ...(data.outstanding_payments || []).map((tx) => ['Outstanding', tx.customer?.name || '', tx.service?.name || tx.transaction_type || '', String(tx.created_at || '').slice(0, 10), tx.outstanding_amount ?? tx.total_amount ?? 0, tx.status || '']),
        [],
        H(['DAILY TOTALS', 'DATE', 'TOTAL SALES', 'CASH RECEIVED', 'PAID EXPENSES']),
        ...((data.analytics || {}).sales_by_day || []).map((day) => {
            const cash = ((data.analytics || {}).cash_received_by_day || []).find((entry) => entry.date === day.date)?.amount ?? 0;
            const expense = ((data.analytics || {}).expenses_by_day || []).find((entry) => entry.date === day.date)?.amount ?? 0;
            return ['Daily total', day.date, day.amount, cash, expense];
        }),
    ];
    const from = data.range?.from || 'range';
    const to = data.range?.to || '';
    return { rows, name: `ssk-full-summary-${from}_to_${to}` };
}

/** Open the "type a reason" dialog; run(reason) must return a promise. */
function askReason(app, showModal, { title, hint, run }) {
    document.querySelector('[data-reason-title]').textContent = title;
    document.querySelector('[data-reason-hint]').textContent = hint;
    document.querySelector('[data-reason-input]').value = '';
    document.querySelector('[data-reason-error]').hidden = true;
    app._reasonRun = run;
    showModal('[data-reason-modal]');
}

function pricedInventoryItems(app) {
    return (app._adminBootstrap?.inventory || [])
        .filter((item) => item.status === 'active' && Number(item.unit_price) > 0)
        .sort((a, b) => a.name.localeCompare(b.name));
}

function procurementLineMarkup(app, { id = '', quantityInvoiced = '', quantityReceived = '', source = 'manual' } = {}) {
    const options = pricedInventoryItems(app)
        .map((item) => `<option value="${Number(item.id)}"${Number(id) === Number(item.id) ? ' selected' : ''}>${esc(item.name)}</option>`)
        .join('');

    return `<div class="po-receipt-line" data-po-line data-po-origin="${source}" data-item-id="${Number(id) || ''}">
        <label class="po-line-item"><span>Inventory item</span><select data-po-item required><option value="">Select a priced item</option>${options}</select></label>
        <label><span>Qty received</span><input type="number" data-po-qty min="1" step="1" value="${Number(quantityReceived) > 0 ? Number(quantityReceived) : ''}" inputmode="numeric" required></label>
        <label><span>Qty on invoice (optional)</span><input type="number" data-po-invoiced-qty min="0" step="1" value="${quantityInvoiced === '' || quantityInvoiced == null ? '' : Number(quantityInvoiced)}" inputmode="numeric"></label>
        <label class="po-line-confirm"><input type="checkbox" data-po-confirm-line required><span>I verified the item and entered quantities.</span></label>
        <strong class="po-line-review-status" data-po-line-status>Needs review</strong>
        <button type="button" class="text-button po-line-remove" data-po-remove-line>Remove item</button>
    </div>`;
}

function updateProcurementLineConfirmation(line) {
    const confirmed = Boolean(line.querySelector('[data-po-confirm-line]')?.checked);
    const status = line.querySelector('[data-po-line-status]');
    line.dataset.confirmed = confirmed ? 'true' : 'false';
    line.classList.toggle('is-confirmed', confirmed);
    if (status) status.textContent = confirmed ? 'Confirmed' : 'Needs review';
}

export function updateProcurementCost(modal, rawValue) {
    const total = modal.querySelector('[data-po-total]');
    const raw = rawValue.trim();
    const value = Number(raw);
    if (total) total.textContent = raw === '' ? 'Not entered' : (Number.isFinite(value) && value >= 0 ? money(value) : 'Enter a valid cost');
}

function bindProcurementScanner(app) {
    const modal = app.querySelector('[data-procurement-modal]');
    if (!modal || modal.dataset.scanBound === '1') return;
    modal.dataset.scanBound = '1';

    const invalidateConfirmation = (event) => {
        const costInput = event.target.closest('[data-po-cost]');
        if (costInput) {
            updateProcurementCost(modal, costInput.value);
        }
        const field = event.target.closest('[data-po-item], [data-po-invoiced-qty], [data-po-qty]');
        if (field) {
            const line = field.closest('[data-po-line]');
            const confirmation = line?.querySelector('[data-po-confirm-line]');
            if (line && confirmation?.checked) {
                confirmation.checked = false;
                updateProcurementLineConfirmation(line);
            }
        }
    };
    app.addEventListener('input', invalidateConfirmation);
    app.addEventListener('change', (event) => {
        const select = event.target.closest('[data-po-item]');
        if (select) {
            const line = select.closest('[data-po-line]');
            if (line) line.dataset.itemId = select.value;
            invalidateConfirmation(event);
        }
        const confirmation = event.target.closest('[data-po-confirm-line]');
        if (confirmation) updateProcurementLineConfirmation(confirmation.closest('[data-po-line]'));
    });
}

export function loadAdminBootstrap(app) {
    bindProcurementScanner(app);
    const q = rangeQuery(app);
    return api('/ajax/admin/bootstrap' + q)
        .then((data) => {
            app._adminBootstrap = data;
            if (data.range) {
                setDefaultDates(app, data.range.from, data.range.to);
            }
            if (!app._dashKpi) app._dashKpi = 'active';
            if (!app._sumKpi) app._sumKpi = 'net';
            if (!app._invKpi) app._invKpi = 'all';
            renderDashboard(app, data);
            renderSummaryAnalytics(app, data);
            renderCategories(app, data);
            renderInventoryAnalytics(app, data);
            renderUsers(app, data);
            renderMachines(app, data);
            renderCleaningHistory(app, data);
            renderServices(app, data);
            renderRates(app, data);

            // Receiving table
            const restocks = data.restocks || [];
            const rows = app.querySelector('[data-admin-restock-rows]');
            if (rows) {
                rows.innerHTML = restocks.length
                    ? restocks
                          .map((r) => {
                              const date = r.restocked_at ? String(r.restocked_at).slice(0, 10) : '—';
                              const inv = r.invoice_number || '—';
                              const item = r.item?.name || '—';
                              const supplier = r.supplier || '—';
                              const invQty = r.quantity_invoiced ?? '—';
                              const qty = r.quantity_received ?? '—';
                              const st = r.receipt_status || 'pending';
                              const badge = {
                                  pending: ['Needs review', 'is-wait'],
                                  partial: [`${r.stocked_quantity} of ${r.quantity_received} stocked`, 'is-wait'],
                                  stocked: ['In inventory', 'ready'],
                                  voided: ['Voided', 'is-bad'],
                              }[st];
                              const voidBtn = st === 'pending' ? `<button type="button" class="action-btn-danger" data-void-restock="${r.id}" title="Cancel a receipt entered by mistake">Void</button>` : '';
                              const action = `<span class="user-actions"><em class="status ${badge[1]}" title="${esc(r.void_reason || '')}">${esc(badge[0])}</em>${voidBtn}</span>`;
                              return `<div class="order-row"><strong>${date}</strong><span>${esc(inv)}</span><span>${esc(item)}</span><span>${esc(supplier)}</span><span class="num">${invQty}</span><span class="num">${qty}</span>${action}</div>`;
                          })
                          .join('')
                    : '<div class="order-row"><span style="grid-column:1/-1">No stock receipts yet. Click Record receipt to log a delivery and update inventory.</span></div>';
                paginate(rows);
            }
            const countEl = app.querySelector('[data-admin-restock-count]');
            if (countEl) countEl.textContent = String(data.metrics?.receipts_count ?? restocks.length);
            if (restocks[0]) {
                const last = app.querySelector('[data-admin-last-restock]');
                const sub = app.querySelector('[data-admin-last-restock-sub]');
                if (last) last.textContent = restocks[0].item?.name || '—';
                if (sub) {
                    sub.textContent =
                        (restocks[0].supplier || 'No supplier') +
                        ' · +' +
                        (restocks[0].quantity_received || 0);
                }
            }
            const awaiting = data.metrics?.receipts_awaiting_stock ?? 0;
            const awaitingEl = app.querySelector('[data-admin-restock-sub]');
            if (awaitingEl) awaitingEl.textContent = awaiting > 0 ? `${awaiting} awaiting review` : 'Inventory updated automatically';
            const spendEl = app.querySelector('[data-admin-month-spend]');
            if (spendEl && data.metrics) {
                spendEl.textContent = money(data.metrics.receipts_spend ?? 0);
            }
        })
        .catch((err) => {
            console.warn('SSK admin bootstrap:', err.message);
            const empty = (sel, msg) => {
                const el = app.querySelector(sel);
                if (el) el.innerHTML = `<div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">${esc(msg)}</span></div>`;
            };
            empty('[data-admin-inventory-rows]', 'Could not load inventory. ' + (err.message || 'Try refresh.'));
            empty('[data-admin-restock-rows]', 'Could not load receipts. ' + (err.message || 'Try refresh.'));
            empty('[data-admin-user-rows]', 'Could not load users. ' + (err.message || 'Try refresh.'));
            empty('[data-admin-attendance-rows]', 'Could not load staff attendance. ' + (err.message || 'Try refresh.'));
            empty('[data-dash-order-rows]', 'Could not load orders.');
            empty('[data-admin-finance-rows]', 'Could not load finance.');
            app._adminBootstrap = app._adminBootstrap || { metrics: {}, analytics: {}, inventory: [], restocks: [], users: [], recent_orders: [], finance: [], low_stock: [], machines: [] };
        });
}

export function handleAdminClick(t, e, ctx) {
    const legacy = t.closest('[data-resolve-legacy]');
    if (legacy) {
        e.preventDefault();
        if (legacy.disabled) return true;
        const box = legacy.closest('section');
        const choice = box.querySelector('[data-legacy-requirements]').value;
        const reason = box.querySelector('[data-legacy-reason]').value.trim();
        const error = box.querySelector('[data-legacy-error]');
        if (!choice || !reason) { error.textContent = 'Select requirements and enter a reason.'; error.hidden = false; return true; }
        legacy.disabled = true;
        api(`/ajax/admin/transactions/${legacy.dataset.resolveLegacy}/resolve-machine-requirements`, { method: 'POST', body: JSON.stringify({ requires_washer: ['washer', 'both'].includes(choice), requires_dryer: ['dryer', 'both'].includes(choice), reason }) })
            .then(() => { toast('Machine requirements saved.', 'success'); openActivityDetail(ctx.app, legacy.dataset.resolveLegacy); })
            .catch((ex) => { error.textContent = ex.message; error.hidden = false; })
            .finally(() => { legacy.disabled = false; });
        return true;
    }
    const { showModal, hideModal, openConfirm, openNotice, openError, app } = ctx;

    const kpiCard = t.closest('[data-kpi]');
    if (kpiCard && app.contains(kpiCard)) {
        e.preventDefault();
        e.stopPropagation();
        const kpi = kpiCard.dataset.kpi;
        app._dashKpi = kpi;
        app.querySelectorAll('[data-kpi]').forEach((el) => {
            el.classList.toggle('is-active', el === kpiCard);
        });
        if (app._adminBootstrap) {
            renderDashboard(app, app._adminBootstrap);
            showDashKpiModal(app, kpi);
        }
        return true;
    }

    const sumKpi = t.closest('[data-sum-kpi]');
    if (sumKpi) {
        e.preventDefault();
        e.stopPropagation();
        app._sumKpi = sumKpi.dataset.sumKpi;
        if (app._adminBootstrap) {
            renderFinanceFiltered(app, app._adminBootstrap, app._sumKpi);
            if (app._sumKpi === 'cancelled') {
                app.querySelector('[data-sum-cancelled-card]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                showSumKpiModal(app, app._sumKpi);
            }
        }
        return true;
    }

    if (t.closest('[data-close-kpi-detail]')) {
        e.preventDefault();
        closeKpiDetailModal();
        return true;
    }

    const machineKpi = t.closest('[data-mach-kpi]');
    if (machineKpi) {
        e.preventDefault();
        e.stopPropagation();
        app._machKpi = machineKpi.dataset.machKpi;
        app.querySelector('[data-mach-search]').value = '';
        app.querySelector('[data-mach-type]').value = '';
        app.querySelector('[data-mach-status]').value = '';
        app.querySelectorAll('[data-mach-kpi]').forEach((el) => el.classList.toggle('is-active', el === machineKpi));
        renderMachines(app, app._adminBootstrap || {}, { resetPage: true });
        app.querySelector('[data-admin-machine-rows]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return true;
    }

    const usersKpi = t.closest('[data-users-kpi]');
    if (usersKpi) {
        e.preventDefault();
        e.stopPropagation();
        app._usersKpi = usersKpi.dataset.usersKpi;
        app.querySelectorAll('[data-users-kpi]').forEach((el) => el.classList.toggle('is-active', el === usersKpi));
        renderUsers(app, app._adminBootstrap || {});
        app.querySelector('[data-admin-user-rows]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return true;
    }

    const invKpi = t.closest('[data-inv-kpi]');
    if (invKpi) {
        e.preventDefault();
        e.stopPropagation();
        app._invKpi = invKpi.dataset.invKpi;
        app.querySelectorAll('[data-inv-kpi]').forEach((el) => {
            el.classList.toggle('is-active', el === invKpi);
        });
        if (app._adminBootstrap) {
            renderInventoryAnalytics(app, app._adminBootstrap);
            const data = app._adminBootstrap;
            if (app._invKpi === 'low') {
                showDashKpiModal(app, 'stock');
            } else {
                const items = data.inventory || [];
                const rows = items
                    .map(
                        (i) =>
                            `<div class="activity-row"><strong>${esc(i.name)}</strong><span>${esc(i.category?.name || '—')}</span><span>${esc(qtyUnit(i.quantity_on_hand, i.unit))}</span><span>${app._invKpi === 'value' ? money((i.unit_price || 0) * (i.quantity_on_hand || 0)) : (Number(i.quantity_on_hand) <= Number(i.low_stock_threshold) ? 'Low stock' : 'In stock')}</span></div>`
                    )
                    .join('');
                openKpiDetailModal(
                    app._invKpi === 'value' ? 'Inventory value' : 'All inventory items',
                    `${items.length} SKU(s) · ${money(data.metrics?.inventory_value || 0)} on hand`,
                    rows || '<div class="activity-row"><span style="grid-column:1/-1">No items.</span></div>'
                );
            }
        }
        return true;
    }

    if (t.closest('[data-sum-apply-range]')) {
        e.preventDefault();
        e.stopPropagation();
        const from = app.querySelector('[data-sum-from]')?.value;
        const to = app.querySelector('[data-sum-to]')?.value;
        if (from || to) setDefaultDates(app, from, to);
        loadAdminBootstrap(app).then(() => {
            if (app._adminBootstrap) renderFinanceFiltered(app, app._adminBootstrap, app._sumKpi);
        });
        return true;
    }
    if (t.closest('[data-sum-export]')) {
        e.preventDefault();
        e.stopPropagation();
        openExportModal(app, app._sumKpi === 'expenses' ? 'expenses' : app._sumKpi === 'sales' ? 'sales' : 'full');
        showModal('[data-export-modal]');
        return true;
    }
    if (t.closest('[data-close-export]')) {
        e.preventDefault();
        hideModal('[data-export-modal]');
        return true;
    }
    if (t.closest('[data-confirm-export]')) {
        e.preventDefault();
        const report = document.querySelector('[data-export-report]')?.value || 'full';
        const format = document.querySelector('[data-export-format]')?.value === 'csv' ? 'csv' : 'pdf';
        const data = app._adminBootstrap || {};
        const err = document.querySelector('[data-export-error]');
        api('/ajax/admin/exports', {
            method: 'POST',
            body: JSON.stringify({ report, format, from: data.range?.from || null, to: data.range?.to || null }),
        })
            .then(() => api(`/ajax/admin/report?from=${data.range?.from || ''}&to=${data.range?.to || ''}`))
            .then((full) => {
                deliverReport(app, report, format, { ...data, recent_orders: full.orders, finance: full.finance });
                hideModal('[data-export-modal]');
                if (format === 'csv') openNotice('Export started', `${REPORT_LABELS[report]} downloaded as CSV.`, 'success');
            })
            .catch((ex) => {
                if (err) {
                    err.hidden = false;
                    err.textContent = ex.message;
                }
            });
        return true;
    }
    const dismissBtn = t.closest('[data-dismiss-alert]');
    if (dismissBtn) {
        e.preventDefault();
        dismissBtn.disabled = true;
        api(`/ajax/admin/notifications/${dismissBtn.dataset.dismissAlert}/read`, { method: 'POST', body: '{}' })
            .then(() => loadAdminBootstrap(app))
            .catch((ex) => {
                dismissBtn.disabled = false;
                openError('Alert', ex);
            });
        return true;
    }

    if (t.closest('[data-dash-apply-range]')) {
        e.preventDefault();
        const from = app.querySelector('[data-dash-from]')?.value;
        const to = app.querySelector('[data-dash-to]')?.value;
        if (from || to) setDefaultDates(app, from, to);
        loadAdminBootstrap(app);
        return true;
    }
    if (t.closest('[data-dash-export]')) {
        e.preventDefault();
        openExportModal(app, 'full');
        showModal('[data-export-modal]');
        return true;
    }

    if (t.closest('[data-open-activity]')) {
        e.preventDefault();
        if (app._adminBootstrap) renderActivityModalList(app, app._adminBootstrap);
        showModal('[data-activity-modal]');
        return true;
    }
    if (t.closest('[data-close-activity]')) {
        e.preventDefault();
        hideModal('[data-activity-modal]');
        showActivityList();
        return true;
    }
    if (t.closest('[data-activity-back]')) {
        e.preventDefault();
        showActivityList();
        return true;
    }
    const activityRow = t.closest('[data-activity-tx]');
    if (activityRow) {
        e.preventDefault();
        openActivityDetail(app, activityRow.dataset.activityTx);
        return true;
    }
    const dashRow = t.closest('[data-tx-id]');
    if (dashRow && app.querySelector('[data-panel="dashboard"]')?.contains(dashRow)) {
        e.preventDefault();
        openActivityDetail(app, dashRow.dataset.txId);
        return true;
    }


    const approveBtn = t.closest('[data-approve-user]');
    if (approveBtn) {
        e.preventDefault();
        api(`/ajax/admin/users/${approveBtn.dataset.approveUser}`, {
            method: 'PATCH',
            body: JSON.stringify({ role: 'staff' }),
        })
            .then(() => {
                openNotice('User approved', 'The account can now sign in as staff.', 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => openError('Approve user', ex));
        return true;
    }
    const rejectBtn = t.closest('[data-reject-user]');
    if (rejectBtn) {
        e.preventDefault();
        askReason(app, showModal, {
            title: 'Reject this sign-up',
            hint: `${rejectBtn.dataset.rejectName || 'This account'} will not be able to log in. The reason is kept on record, and you can approve them later from Edit.`,
            run: (reason) => api(`/ajax/admin/users/${rejectBtn.dataset.rejectUser}/reject`, { method: 'POST', body: JSON.stringify({ reason }) }).then(() => {
                openNotice('Sign-up rejected', 'The account was rejected and cannot log in.', 'success');
                loadAdminBootstrap(app);
            }),
        });
        return true;
    }
    const editUserBtn = t.closest('[data-edit-user]');
    if (editUserBtn) {
        e.preventDefault();
        const u = ((app._adminBootstrap || {}).users || []).find((x) => String(x.id) === editUserBtn.dataset.editUser);
        if (!u) return true;
        const setVal = (sel, v) => {
            const el = document.querySelector(sel);
            if (el) el.value = v;
        };
        setVal('[data-edit-user-id]', u.id);
        setVal('[data-edit-user-name]', u.name);
        setVal('[data-edit-user-email]', u.email);
        setVal('[data-edit-user-role]', u.role);
        setVal('[data-edit-user-password]', '');
        const editErr = document.querySelector('[data-edit-user-error]');
        if (editErr) editErr.hidden = true;
        showModal('[data-edit-user-modal]');
        return true;
    }
    if (t.closest('[data-close-edit-user]')) {
        e.preventDefault();
        hideModal('[data-edit-user-modal]');
        return true;
    }
    if (t.closest('[data-confirm-edit-user]')) {
        e.preventDefault();
        const editErr = document.querySelector('[data-edit-user-error]');
        const val = (sel) => document.querySelector(sel)?.value || '';
        const body = {
            name: val('[data-edit-user-name]').trim(),
            email: val('[data-edit-user-email]').trim(),
            role: val('[data-edit-user-role]'),
        };
        const pw = val('[data-edit-user-password]');
        if (pw) body.password = pw;
        api(`/ajax/admin/users/${val('[data-edit-user-id]')}`, { method: 'PATCH', body: JSON.stringify(body) })
            .then(() => {
                hideModal('[data-edit-user-modal]');
                openNotice('User updated', body.email, 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                if (editErr) {
                    editErr.hidden = false;
                    editErr.textContent = ex.message;
                }
            });
        return true;
    }

    if (t.closest('[data-open-add-user]')) {
        e.preventDefault();
        const err = document.querySelector('[data-add-user-error]');
        if (err) err.hidden = true;
        ['[data-new-user-name]', '[data-new-user-email]', '[data-new-user-password]'].forEach((sel) => {
            const el = document.querySelector(sel);
            if (el) el.value = '';
        });
        showModal('[data-add-user-modal]');
        return true;
    }
    if (t.closest('[data-close-add-user]')) {
        e.preventDefault();
        hideModal('[data-add-user-modal]');
        return true;
    }
    if (t.closest('[data-confirm-add-user]')) {
        e.preventDefault();
        const name = (document.querySelector('[data-new-user-name]')?.value || '').trim();
        const email = (document.querySelector('[data-new-user-email]')?.value || '').trim();
        const password = document.querySelector('[data-new-user-password]')?.value || '';
        const role = document.querySelector('[data-new-user-role]')?.value || 'staff';
        const err = document.querySelector('[data-add-user-error]');
        if (!name || !email || password.length < 8) {
            if (err) {
                err.hidden = false;
                err.textContent = 'Name, email, and password (min 8) are required.';
            }
            return true;
        }
        api('/ajax/admin/users', {
            method: 'POST',
            body: JSON.stringify({ name, email, password, role }),
        })
            .then((r) => {
                hideModal('[data-add-user-modal]');
                openNotice('User created', r.user?.email || email, 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                if (err) {
                    err.hidden = false;
                    err.textContent = ex.message;
                }
            });
        return true;
    }

    const editItemBtn = t.closest('[data-edit-item]');
    if (editItemBtn) {
        e.preventDefault();
        const item = ((app._adminBootstrap || {}).inventory || []).find((x) => String(x.id) === editItemBtn.dataset.editItem);
        if (!item) return true;
        const setVal = (sel, v) => {
            const el = document.querySelector(sel);
            if (el) el.value = v ?? '';
        };
        setVal('[data-edit-item-id]', item.id);
        setVal('[data-edit-item-name]', item.name);
        setVal('[data-edit-item-category]', item.inventory_category_id);
        const unitSel = document.querySelector('[data-edit-item-unit]');
        if (unitSel && ![...unitSel.options].some((o) => o.value === item.unit)) unitSel.add(new Option(item.unit, item.unit));
        setVal('[data-edit-item-unit]', item.unit);
        setVal('[data-edit-item-price]', item.unit_price);
        setVal('[data-edit-item-qty]', item.quantity_on_hand);
        setVal('[data-edit-item-threshold]', item.low_stock_threshold);
        setVal('[data-edit-item-sellable]', item.is_sellable ? '1' : '0');
        const editErr = document.querySelector('[data-edit-item-error]');
        if (editErr) editErr.hidden = true;
        showModal('[data-edit-item-modal]');
        return true;
    }
    if (t.closest('[data-close-edit-item]')) {
        e.preventDefault();
        hideModal('[data-edit-item-modal]');
        return true;
    }
    if (t.closest('[data-confirm-edit-item]')) {
        e.preventDefault();
        const val = (sel) => document.querySelector(sel)?.value ?? '';
        const id = val('[data-edit-item-id]');
        const body = {
            name: val('[data-edit-item-name]').trim(),
            inventory_category_id: Number(val('[data-edit-item-category]')),
            unit: val('[data-edit-item-unit]').trim(),
            unit_price: Number(val('[data-edit-item-price]')),
            quantity_on_hand: Number(val('[data-edit-item-qty]')),
            low_stock_threshold: Number(val('[data-edit-item-threshold]')),
            is_sellable: val('[data-edit-item-sellable]') === '1',
        };
        const editErr = document.querySelector('[data-edit-item-error]');
        const showErr = (msg) => {
            if (editErr) {
                editErr.hidden = false;
                editErr.textContent = msg;
            }
        };
        if (!body.name || !body.unit || !body.inventory_category_id) {
            showErr('Name, category and unit are required.');
            return true;
        }
        if (![body.unit_price, body.quantity_on_hand, body.low_stock_threshold].every((n) => Number.isFinite(n) && n >= 0)) {
            showErr('Price, quantity and low-stock level must be numbers of 0 or more.');
            return true;
        }
        api(`/ajax/admin/inventory/${id}`, { method: 'PATCH', body: JSON.stringify(body) })
            .then(() => {
                hideModal('[data-edit-item-modal]');
                openNotice('Item updated', body.name + ' was saved.', 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => showErr(ex.message));
        return true;
    }

    if (t.closest('[data-open-add-item]')) {
        e.preventDefault();
        const sellable = document.querySelector('[data-new-item-sellable]');
        if (sellable) sellable.value = '';
        const err = document.querySelector('[data-add-item-error]');
        if (err) err.hidden = true;
        showModal('[data-add-item-modal]');
        return true;
    }
    if (t.closest('[data-close-add-item]')) {
        e.preventDefault();
        hideModal('[data-add-item-modal]');
        return true;
    }
    if (t.closest('[data-confirm-add-item]')) {
        e.preventDefault();
        const name = (document.querySelector('[data-new-item-name]')?.value || '').trim();
        const categoryId = Number(document.querySelector('[data-new-item-category]')?.value || 0);
        const unit = (document.querySelector('[data-new-item-unit]')?.value || 'piece').trim();
        const price = Number(document.querySelector('[data-new-item-price]')?.value || 0);
        const qty = Number(document.querySelector('[data-new-item-qty]')?.value || 0);
        const thr = Number(document.querySelector('[data-new-item-threshold]')?.value || 0);
        const sellable = document.querySelector('[data-new-item-sellable]')?.value ?? '';
        const err = document.querySelector('[data-add-item-error]');
        if (!name || !categoryId || sellable === '') {
            if (err) {
                err.hidden = false;
                err.textContent = 'Name, category and customer sales availability are required.';
            }
            return true;
        }
        api('/ajax/admin/inventory', {
            method: 'POST',
            body: JSON.stringify({
                name,
                inventory_category_id: categoryId,
                unit,
                unit_price: price,
                quantity_on_hand: qty,
                low_stock_threshold: thr,
                is_sellable: sellable === '1',
            }),
        })
            .then(() => {
                hideModal('[data-add-item-modal]');
                openNotice('Item added', name + ' is now in inventory.', 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                if (err) {
                    err.hidden = false;
                    err.textContent = ex.message;
                }
            });
        return true;
    }

    const saveRate = t.closest('[data-save-rate]');
    if (saveRate) {
        e.preventDefault();
        const row = saveRate.closest('[data-rate-size]');
        const wash = row.dataset.rateKind === 'wash';
        const cap = row.querySelector('[data-rate-capacity]')?.value;
        const body = { size: row.dataset.rateSize, kind: row.dataset.rateKind, minutes: wash ? null : Number(row.dataset.rateMinutes), price: Number(row.querySelector('[data-rate-price]').value), capacity_kg: wash && cap !== '' ? Number(cap) : null };
        api('/ajax/admin/machine-rates', { method: 'POST', body: JSON.stringify(body) })
            .then(() => {
                openNotice('Rate saved', 'New orders will use this price.', 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => openError('Machine rate', ex));
        return true;
    }
    if (t.closest('[data-add-rate]')) {
        e.preventDefault();
        const val = (sel) => document.querySelector(sel)?.value ?? '';
        const body = { size: val('[data-new-rate-size]'), kind: 'dry', minutes: Number(val('[data-new-rate-minutes]')), price: Number(val('[data-new-rate-price]')) };
        const err = document.querySelector('[data-rate-error]');
        api('/ajax/admin/machine-rates', { method: 'POST', body: JSON.stringify(body) })
            .then(() => {
                err.hidden = true;
                document.querySelector('[data-new-rate-minutes]').value = '';
                document.querySelector('[data-new-rate-price]').value = '';
                openNotice('Drying time saved', `${body.minutes} min for ${RATE_SIZE[body.size]} dryers.`, 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                err.hidden = false;
                err.textContent = ex.message;
            });
        return true;
    }
    const delRate = t.closest('[data-delete-rate]');
    if (delRate) {
        e.preventDefault();
        openConfirm('Remove drying time?', 'Staff will no longer be able to pick this drying time. Past orders are not changed.', () => {
            api(`/ajax/admin/machine-rates/${delRate.dataset.deleteRate}`, { method: 'DELETE' })
                .then(() => loadAdminBootstrap(app))
                .catch((ex) => openError('Machine rate', ex));
        });
        return true;
    }

    if (t.closest('[data-open-add-machine]') || t.closest('[data-edit-machine]')) {
        e.preventDefault();
        const editId = t.closest('[data-edit-machine]')?.dataset.editMachine;
        const m = editId ? ((app._adminBootstrap || {}).machines || []).find((x) => String(x.id) === editId) : null;
        const setVal = (sel, v) => {
            const el = document.querySelector(sel);
            if (el) el.value = v;
        };
        document.querySelector('[data-machine-modal-title]').textContent = m ? 'Edit machine' : 'Add machine';
        setVal('[data-machine-form-id]', m?.id ?? '');
        setVal('[data-machine-form-name]', m?.name ?? '');
        setVal('[data-machine-form-type]', m?.type ?? 'washer');
        setVal('[data-machine-form-size]', m?.size ?? 'giant');
        setVal('[data-machine-form-status]', ['available', 'reserved', 'maintenance', 'out_of_service'].includes(m?.status) ? m.status : 'available');
        document.querySelector('[data-machine-error]').hidden = true;
        showModal('[data-machine-modal]');
        return true;
    }
    if (t.closest('[data-close-machine]')) {
        e.preventDefault();
        hideModal('[data-machine-modal]');
        return true;
    }
    if (t.closest('[data-confirm-machine]')) {
        e.preventDefault();
        const val = (sel) => document.querySelector(sel)?.value ?? '';
        const id = val('[data-machine-form-id]');
        const body = { name: val('[data-machine-form-name]').trim(), type: val('[data-machine-form-type]'), size: val('[data-machine-form-size]'), status: val('[data-machine-form-status]') };
        const err = document.querySelector('[data-machine-error]');
        if (!body.name) {
            err.hidden = false;
            err.textContent = 'Enter a machine name (e.g. Washer 3).';
            return true;
        }
        api(id ? `/ajax/admin/machines/${id}` : '/ajax/admin/machines', { method: id ? 'PATCH' : 'POST', body: JSON.stringify(body) })
            .then(() => {
                hideModal('[data-machine-modal]');
                openNotice(id ? 'Machine updated' : 'Machine added', body.name + ' was saved.', 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                err.hidden = false;
                err.textContent = ex.message;
            });
        return true;
    }
    const delMachine = t.closest('[data-delete-machine]');
    if (delMachine) {
        e.preventDefault();
        const m = ((app._adminBootstrap || {}).machines || []).find((x) => String(x.id) === delMachine.dataset.deleteMachine);
        openConfirm('Delete machine?', `${m?.name || 'This machine'} will be removed. Machines with order history cannot be deleted; set them to Out of service instead.`, () => {
            api(`/ajax/admin/machines/${delMachine.dataset.deleteMachine}`, { method: 'DELETE' })
                .then(() => {
                    openNotice('Machine deleted', (m?.name || 'The machine') + ' was removed.', 'success');
                    loadAdminBootstrap(app);
                })
                .catch((ex) => openError('Delete machine', ex));
        });
        return true;
    }

    if (t.closest('[data-open-add-service]') || t.closest('[data-edit-service]')) {
        e.preventDefault();
        const editId = t.closest('[data-edit-service]')?.dataset.editService;
        const svc = editId ? ((app._adminBootstrap || {}).services || []).find((x) => String(x.id) === editId) : null;
        const setVal = (sel, v) => {
            document.querySelector(sel).value = v;
        };
        document.querySelector('[data-service-modal-title]').textContent = svc ? 'Edit service' : 'Add service';
        setVal('[data-service-id]', svc?.id ?? '');
        setVal('[data-service-name]', svc?.name ?? '');
        setVal('[data-svc-price]', svc?.base_price ?? '');
        setVal('[data-service-rate]', svc?.rate_per_kg ?? '');
        setVal('[data-service-active]', svc && !svc.is_active ? '0' : '1');
        const washer = svc?.requires_washer;
        const dryer = svc?.requires_dryer;
        setVal('[data-service-machine-requirements]', washer == null || dryer == null ? '' : washer ? (dryer ? 'both' : 'washer') : (dryer ? 'dryer' : 'none'));
        document.querySelector('[data-service-error]').hidden = true;
        showModal('[data-service-modal]');
        return true;
    }
    if (t.closest('[data-close-service]')) {
        e.preventDefault();
        hideModal('[data-service-modal]');
        return true;
    }
    const saveMarkup = t.closest('[data-save-markup]');
    if (saveMarkup) {
        const input = app.querySelector('[data-checkout-markup]');
        if (!input.reportValidity()) return true;
        const rate = input.valueAsNumber;
        openConfirm('Update checkout markup?', 'Apply ' + rate + '% to all new sales, including products? Existing orders keep their original total.', () => {
            saveMarkup.disabled = true;
            api('/ajax/admin/checkout-markup', { method: 'PATCH', body: JSON.stringify({ markup_percent: rate }) })
                .then(() => {
                    app._adminBootstrap.markup_percent = rate;
                    renderServices(app, app._adminBootstrap);
                    openNotice('Markup updated', 'Refresh open staff checkouts to use the new rate.', 'success');
                })
                .catch((ex) => openError('Update markup', ex))
                .finally(() => { saveMarkup.disabled = false; });
        });
        return true;
    }

    if (t.closest('[data-confirm-service]')) {
        e.preventDefault();
        const val = (sel) => document.querySelector(sel).value;
        const id = val('[data-service-id]');
        const rate = val('[data-service-rate]');
        const body = { name: val('[data-service-name]').trim(), base_price: Number(val('[data-svc-price]')), rate_per_kg: rate === '' ? null : Number(rate), is_active: val('[data-service-active]') === '1' };
        const requirements = val('[data-service-machine-requirements]');
        if (requirements) {
            body.requires_washer = ['washer', 'both'].includes(requirements);
            body.requires_dryer = ['dryer', 'both'].includes(requirements);
        }
        const err = document.querySelector('[data-service-error]');
        if (!body.name || val('[data-svc-price]') === '' || !(body.base_price >= 0) || (!id && !requirements)) {
            err.hidden = false;
            err.textContent = 'Enter a name, a drop-off price (0 or more), and machine requirements for a new service.';
            return true;
        }
        const saveButton = t.closest('[data-confirm-service]');
        if (saveButton.disabled) return true;
        saveButton.disabled = true;
        api(id ? `/ajax/admin/services/${id}` : '/ajax/admin/services', { method: id ? 'PATCH' : 'POST', body: JSON.stringify(body) })
            .then(() => {
                hideModal('[data-service-modal]');
                openNotice('Service saved', body.name + ' prices are updated for new orders.', 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                err.hidden = false;
                err.textContent = ex.message;
            }).finally(() => { saveButton.disabled = false; });
        return true;
    }

    const stockBtn = t.closest('[data-stock-restock]');
    if (stockBtn) {
        e.preventDefault();
        const row = ((app._adminBootstrap || {}).restocks || []).find((x) => String(x.id) === stockBtn.dataset.stockRestock);
        if (!row) return true;
        document.querySelector('[data-stock-id]').value = row.id;
        document.querySelector('[data-stock-info]').textContent = `${row.item?.name || 'Item'} · invoice ${row.invoice_number || '—'} · ${row.quantity_received} received, ${row.stocked_quantity} already in inventory, ${row.remaining_quantity} left to add.`;
        const qtyEl = document.querySelector('[data-stock-qty]');
        qtyEl.value = row.remaining_quantity;
        qtyEl.max = row.remaining_quantity;
        document.querySelector('[data-stock-error]').hidden = true;
        showModal('[data-stock-modal]');
        return true;
    }
    if (t.closest('[data-close-stock]')) {
        e.preventDefault();
        hideModal('[data-stock-modal]');
        return true;
    }
    if (t.closest('[data-confirm-stock]')) {
        e.preventDefault();
        const err = document.querySelector('[data-stock-error]');
        const qty = Number(document.querySelector('[data-stock-qty]').value);
        const max = Number(document.querySelector('[data-stock-qty]').max);
        if (!Number.isInteger(qty) || qty < 1 || qty > max) {
            err.hidden = false;
            err.textContent = `Enter a whole number from 1 to ${max}.`;
            return true;
        }
        api(`/ajax/admin/procurement/${document.querySelector('[data-stock-id]').value}/stock`, { method: 'POST', body: JSON.stringify({ quantity: qty }) })
            .then((r) => {
                hideModal('[data-stock-modal]');
                openNotice('Added to inventory', r.message, 'success');
                loadAdminBootstrap(app);
            })
            .catch((ex) => {
                err.hidden = false;
                err.textContent = ex.message;
            });
        return true;
    }
    const voidBtn = t.closest('[data-void-restock]');
    if (voidBtn) {
        e.preventDefault();
        askReason(app, showModal, {
            title: 'Void this receipt',
            hint: 'Use this only for a receipt entered by mistake that has not been added to inventory. Its expense is removed from the finance records.',
            run: (reason) => api(`/ajax/admin/procurement/${voidBtn.dataset.voidRestock}/void`, { method: 'POST', body: JSON.stringify({ reason }) }).then((r) => {
                openNotice('Receipt voided', r.message, 'success');
                loadAdminBootstrap(app);
            }),
        });
        return true;
    }
    if (t.closest('[data-close-reason]')) {
        e.preventDefault();
        hideModal('[data-reason-modal]');
        return true;
    }
    if (t.closest('[data-confirm-reason]')) {
        e.preventDefault();
        const err = document.querySelector('[data-reason-error]');
        const reason = document.querySelector('[data-reason-input]').value.trim();
        if (reason.length < 3) {
            err.hidden = false;
            err.textContent = 'Type a short reason (at least 3 letters).';
            return true;
        }
        app._reasonRun(reason)
            .then(() => hideModal('[data-reason-modal]'))
            .catch((ex) => {
                err.hidden = false;
                err.textContent = ex.message;
            });
        return true;
    }

    if (t.closest('[data-audit-prev]')) {
        loadAudit(app, Math.max(1, (app._auditPage || 1) - 1));
        return true;
    }
    if (t.closest('[data-audit-next]')) {
        loadAudit(app, (app._auditPage || 1) + 1);
        return true;
    }

    // Stock receiving (procurement)
    if (t.closest('[data-retry-pending-receipt]')) {
        e.preventDefault();
        const retry = t.closest('[data-retry-pending-receipt]');
        try {
            const pending = readPendingReceipt(app);
            if (pending) sendPendingReceipt(app, pending, ctx, retry, true);
        } catch {
            const error = document.querySelector('[data-po-error]');
            if (error) { error.hidden = false; error.textContent = 'Cannot access receipt recovery information. Ask an administrator for help.'; }
        }
        return true;
    }
    if (t.closest('[data-open-procurement]')) {
        e.preventDefault();
        const err = document.querySelector('[data-po-error]');
        try {
            const pending = readPendingReceipt(app);
            if (pending) {
                if (err) { err.hidden = false; err.textContent = 'A previous stock receiving operation is unresolved. Retry the original operation.'; }
                const retry = document.querySelector('[data-retry-pending-receipt]');
                if (retry) retry.hidden = false;
                const save = document.querySelector('[data-confirm-procurement]');
                if (save) save.disabled = true;
                showModal('[data-procurement-modal]');
                return true;
            }
        } catch {
            if (err) { err.hidden = false; err.textContent = 'Cannot access receipt recovery information. Check browser storage or ask an administrator.'; }
            const save = document.querySelector('[data-confirm-procurement]');
            if (save) save.disabled = true;
            showModal('[data-procurement-modal]');
            return true;
        }
        if (err) err.hidden = true;
        const set = (sel, val) => {
            const el = document.querySelector(sel);
            if (el) el.value = val;
        };
        set('[data-po-invoice]', '');
        set('[data-po-invoice-date]', '');
        set('[data-po-supplier]', '');
        set('[data-po-cost]', '');
        const total = document.querySelector('[data-po-total]');
        if (total) total.textContent = 'Not entered';
        set('[data-po-notes]', '');
        const lines = document.querySelector('[data-po-lines]');
        if (lines) lines.innerHTML = '';
        const details = document.querySelector('[data-procurement-modal] details');
        if (details) details.open = false;
        const modal = document.querySelector('[data-procurement-modal]');
        if (modal) {
            delete modal.dataset.operationId;
            delete modal.dataset.requestPending;
        }
        const saveBtn = document.querySelector('[data-confirm-procurement]');
        if (saveBtn) saveBtn.disabled = false;
        showModal('[data-procurement-modal]');
        document.querySelector('[data-po-add-item]')?.click();
        return true;
    }
    if (t.closest('[data-po-add-item]')) {
        e.preventDefault();
        const lines = document.querySelector('[data-po-lines]');
        const error = document.querySelector('[data-po-error]');
        const items = pricedInventoryItems(app);
        if (!items.length) {
            if (error) {
                error.textContent = 'There are no active priced inventory items available to add.';
                error.hidden = false;
            }
            return true;
        }
        if (error) error.hidden = true;
        lines?.querySelector('.dash-empty')?.remove();
        lines?.insertAdjacentHTML('beforeend', procurementLineMarkup(app));
        return true;
    }
    if (t.closest('[data-po-remove-line]')) {
        e.preventDefault();
        t.closest('[data-po-line]')?.remove();
        return true;
    }
    if (t.closest('[data-close-procurement]')) {
        e.preventDefault();
        hideModal('[data-procurement-modal]');
        return true;
    }
    if (t.closest('[data-confirm-procurement]')) {
        e.preventDefault();
        const saveButton = t.closest('[data-confirm-procurement]');
        if (saveButton.disabled) return true;
        const lines = [...document.querySelectorAll('[data-po-line]')].map((line) => {
            const invoiceQuantity = (line.querySelector('[data-po-invoiced-qty]')?.value || '').trim();
            return {
                inventory_item_id: Number(line.querySelector('[data-po-item]')?.value || 0),
                quantity_invoiced: invoiceQuantity === '' ? null : Number(invoiceQuantity),
                quantity_received: Number(line.querySelector('[data-po-qty]')?.value || 0),
                confirmed: Boolean(line.querySelector('[data-po-confirm-line]')?.checked),
            };
        });
        const supplier = (document.querySelector('[data-po-supplier]')?.value || '').trim();
        const invoice = (document.querySelector('[data-po-invoice]')?.value || '').trim();
        const invoiceDate = document.querySelector('[data-po-invoice-date]')?.value || null;
        const notes = (document.querySelector('[data-po-notes]')?.value || '').trim();
        const costRaw = document.querySelector('[data-po-cost]')?.value;
        const cost = costRaw === '' || costRaw == null ? null : Number(costRaw);
        const err = document.querySelector('[data-po-error]');
        if (!lines.length || lines.length > 50 || lines.some((line) =>
            !line.inventory_item_id ||
            (line.quantity_invoiced !== null && (!Number.isInteger(line.quantity_invoiced) || line.quantity_invoiced < 0)) ||
            !Number.isInteger(line.quantity_received) ||
            line.quantity_received < 1 ||
            !line.confirmed
        )) {
            if (err) {
                err.hidden = false;
                err.textContent = 'Add up to 50 priced items, enter valid received quantities and confirm every line. Invoice quantities are optional.';
            }
            return true;
        }
        const mismatches = lines
            .filter((line) => line.quantity_invoiced !== null && line.quantity_received !== line.quantity_invoiced)
            .map((line) => {
                const item = pricedInventoryItems(app).find((candidate) => Number(candidate.id) === line.inventory_item_id);
                return `${item?.name || 'Item'}: invoice ${line.quantity_invoiced}, received ${line.quantity_received}`;
            });
        openConfirm(
            'Save Stock Receiving?',
            `Record ${lines.length} item${lines.length === 1 ? '' : 's'}${supplier ? ' from ' + supplier : ''}.${invoice ? ' Invoice ' + invoice + '.' : ''}${mismatches.length ? ` Quantity difference: ${mismatches.join('; ')}.` : ''} Inventory quantities will be updated automatically upon saving.`,
            () => {
                if (saveButton.disabled) return false;
                const modal = document.querySelector('[data-procurement-modal]');
                const operationId = (modal?.dataset?.operationId) || (globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `rc_${Date.now()}_${Math.random().toString(36).slice(2, 12)}`);
                const payload = {
                        operation_id: operationId,
                        items: lines.map(({ inventory_item_id, quantity_received, quantity_invoiced, confirmed }) => ({
                            inventory_item_id,
                            quantity_received,
                            quantity_invoiced,
                            confirmed,
                        })),
                        supplier: supplier || null,
                        invoice_number: invoice || null,
                        invoice_date: invoiceDate,
                        restocked_at: invoiceDate,
                        cost: cost,
                        notes: notes || null,
                    };
                sendPendingReceipt(app, payload, ctx, saveButton);
            }
        );
        return true;
    }
    return false;
}
