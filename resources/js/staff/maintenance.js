import { api, esc, toast } from './core.js';

const SOUND_PREFERENCE_KEY = 'ssk-maintenance-sound-enabled';
let audioContext = null;
let audioState = 'disabled';

function audioSupport() {
    return window.AudioContext || window.webkitAudioContext || null;
}

function savedSoundPreference() {
    return localStorage.getItem(SOUND_PREFERENCE_KEY) === 'enabled';
}

function soundStatusText() {
    if (!audioSupport()) return 'Sound unavailable on this browser. The visual alert remains active.';
    if (audioState === 'enabled') return 'Sound enabled. New cleaning warnings play one short alert when this tab is active.';
    if (audioState === 'pending') return 'Sound was enabled previously. This browser will attempt a new alert when its audio policy permits it.';
    if (audioState === 'blocked') return 'Sound was blocked. Tap Enable sound again; the visual alert remains active.';
    return 'Sound is off. Tap Enable sound once to allow short cleaning alerts.';
}

async function playMaintenanceSound() {
    const AudioContext = audioSupport();
    if (!AudioContext) {
        audioState = 'unavailable';
        return false;
    }
    try {
        audioContext ??= new AudioContext();
        if (audioContext.state !== 'running') await audioContext.resume();
        if (audioContext.state !== 'running') throw new Error('Audio context did not start');
        const oscillator = audioContext.createOscillator();
        const gain = audioContext.createGain();
        oscillator.frequency.value = 880;
        gain.gain.setValueAtTime(0.08, audioContext.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, audioContext.currentTime + 0.35);
        oscillator.connect(gain).connect(audioContext.destination);
        oscillator.start();
        oscillator.stop(audioContext.currentTime + 0.35);
        audioState = 'enabled';
        return true;
    } catch (error) {
        audioState = 'blocked';
        return false;
    }
}

function playNewAlertOnce(due) {
    const alertKey = `ssk-maintenance-audio:${due.map((machine) => `${machine.id}:${machine.remaining_maintenance_uses}`).join(',')}`;
    if (!savedSoundPreference() || sessionStorage.getItem(alertKey) === 'played') return;
    sessionStorage.setItem(alertKey, 'played');
    playMaintenanceSound();
}

export function renderMaintenance(app, data) {
    const rows = app.querySelector('[data-maintenance-rows]');
    if (!rows) return;
    const machines = data.machines || [];
    const due = machines.filter((m) => Number(m.remaining_maintenance_uses ?? 12) <= 1);
    const badge = app.querySelector('[data-nav-badge="maintenance"]');
    if (badge) { badge.textContent = String(due.length); badge.hidden = due.length === 0; }
    if (savedSoundPreference() && audioState === 'disabled') audioState = 'pending';
    rows.innerHTML = `${due.length ? `<div class="order-row maintenance-alert-row"><strong>Cleaning alert</strong><span style="grid-column:2/-1">${due.length} machine${due.length > 1 ? 's need' : ' needs'} attention. <button type="button" class="text-button" data-play-maintenance-alert>${audioState === 'enabled' ? 'Preview alert sound' : 'Enable sound'}</button> <small class="maintenance-sound-status" data-maintenance-sound-status>${esc(soundStatusText())}</small></span></div>` : ''}${machines.map((m) => {
        const remaining = Number(m.remaining_maintenance_uses ?? 12);
        const status = remaining === 0 ? 'Cleaning due' : remaining === 1 ? '1 use left' : `${remaining} uses left`;
        const cycleUses = Math.max(0, Math.min(12, 12 - remaining));
        return `<div class="order-row maintenance-row"><strong>${esc(m.name)}</strong><span class="maintenance-uses">${cycleUses} / 12 recorded uses<small> · ${Number(m.lifetime_usage_count ?? 0)} lifetime</small></span><span class="maintenance-status"><em class="status ${remaining <= 1 ? 'is-bad' : 'ready'}">${esc(status)}</em></span><span class="maintenance-action"><button class="action-btn-primary" type="button" data-record-cleaning="${m.id}">Record cleaning</button></span></div>`;
    }).join('') || '<div class="order-row"><span style="grid-column:1/-1">No machines configured.</span></div>'}`;

    const alertKey = `ssk-maintenance-alert:${due.map((machine) => `${machine.id}:${machine.remaining_maintenance_uses}`).join(',')}`;
    if (due.length && sessionStorage.getItem(alertKey) !== 'shown') {
        toast(`${due.length} machine${due.length > 1 ? 's need' : ' needs'} cleaning attention.`, 'info');
        sessionStorage.setItem(alertKey, 'shown');
    }
    if (due.length) playNewAlertOnce(due);
}

export function handleMaintenanceClick(t, e, ctx) {
    if (t.closest('[data-play-maintenance-alert]')) {
        e.preventDefault();
        playMaintenanceSound().then((played) => {
            if (played) {
                localStorage.setItem(SOUND_PREFERENCE_KEY, 'enabled');
                ctx.openNotice('Sound enabled', 'A short sound will play for a new cleaning warning when this active tab permits it.', 'success');
            } else {
                localStorage.removeItem(SOUND_PREFERENCE_KEY);
                ctx.openNotice('Sound unavailable', soundStatusText(), 'info');
            }
            renderMaintenance(ctx.app, ctx.app._bootstrap || {});
        });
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
