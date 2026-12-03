import { api, esc, toast } from './core.js';

function playMaintenanceSound() {
    const AudioContext = window.AudioContext || window.webkitAudioContext;
    if (!AudioContext) {
        return false;
    }
    const context = new AudioContext();
    const oscillator = context.createOscillator();
    const gain = context.createGain();
    oscillator.frequency.value = 880;
    gain.gain.setValueAtTime(0.08, context.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, context.currentTime + 0.35);
    oscillator.connect(gain).connect(context.destination);
    oscillator.start();
    oscillator.stop(context.currentTime + 0.35);
    oscillator.addEventListener('ended', () => context.close());
    return true;
}

export function renderMaintenance(app, data) {
    const rows = app.querySelector('[data-maintenance-rows]');
    if (!rows) return;
    const machines = data.machines || [];
    const due = machines.filter((m) => Number(m.remaining_maintenance_uses ?? 12) <= 1);
    const badge = app.querySelector('[data-nav-badge="maintenance"]');
    if (badge) { badge.textContent = String(due.length); badge.hidden = due.length === 0; }
    rows.innerHTML = `${due.length ? `<div class="order-row maintenance-alert-row"><strong>Cleaning alert</strong><span style="grid-column:2/-1">${due.length} machine${due.length > 1 ? 's need' : ' needs'} attention. <button type="button" class="text-button" data-play-maintenance-alert>Play alert sound</button></span></div>` : ''}${machines.map((m) => {
        const remaining = Number(m.remaining_maintenance_uses ?? 12);
        const status = remaining === 0 ? 'Cleaning due' : remaining === 1 ? '1 use left' : `${remaining} uses left`;
        return `<div class="order-row maintenance-row"><strong>${esc(m.name)}</strong><span class="maintenance-uses">${Number(m.lifetime_usage_count ?? 0)}</span><span class="maintenance-status"><em class="status ${remaining <= 1 ? 'is-bad' : 'ready'}">${esc(status)}</em></span><span class="maintenance-action"><button class="action-btn-primary" type="button" data-record-cleaning="${m.id}">Record cleaning</button></span></div>`;
    }).join('') || '<div class="order-row"><span style="grid-column:1/-1">No machines configured.</span></div>'}`;

    const alertKey = `ssk-maintenance-alert:${due.map((machine) => `${machine.id}:${machine.remaining_maintenance_uses}`).join(',')}`;
    if (due.length && sessionStorage.getItem(alertKey) !== 'shown') {
        toast(`${due.length} machine${due.length > 1 ? 's need' : ' needs'} cleaning attention.`, 'info');
        sessionStorage.setItem(alertKey, 'shown');
    }
}

export function handleMaintenanceClick(t, e, ctx) {
    if (t.closest('[data-play-maintenance-alert]')) {
        e.preventDefault();
        if (!playMaintenanceSound()) {
            ctx.openNotice('Sound unavailable', 'This browser cannot play the optional cleaning alert. The visible maintenance alert remains available.', 'info');
        }
        return true;
    }
    const button = t.closest('[data-record-cleaning]');
    if (!button) return false;
    e.preventDefault();
    button.disabled = true;
    api(`/ajax/staff/machines/${button.dataset.recordCleaning}/cleanings`, { method: 'POST' })
        .then((result) => { ctx.openNotice('Cleaning recorded', result.message, 'success'); ctx.loadStaffBootstrap(); })
        .catch((error) => ctx.openError('Record cleaning', error))
        .finally(() => { button.disabled = false; });
    return true;
}
