import { api, isUncertainWrite, toast } from './core.js';

export function loadStaffBillOptions(app) {
    return api('/ajax/staff/bill-payment-options').then((result) => {
        app._staffBillOptions = result.statements || [];
        const select = app.querySelector('[data-staff-expense-bill]');
        if (select) select.innerHTML = '<option value="">Choose an unpaid bill</option>' + app._staffBillOptions.map((bill) => `<option value="${bill.id}">${bill.name} · ${bill.period_month} · ₱${Number(bill.balance).toFixed(2)} left</option>`).join('');
    });
}

export function handleStaffExpenseClick(target, event, ctx) {
    const saveButton = target.closest('[data-save-staff-expense]');
    if (!saveButton) return false;
    event.preventDefault();
    if (saveButton.disabled) return true;
    const app = ctx.app;
    const value = (selector) => app.querySelector(selector)?.value.trim() || '';
    const error = app.querySelector('[data-staff-expense-error]');
    const body = {
        description: value('[data-staff-expense-description]'),
        category: value('[data-staff-expense-category]'),
        amount: Number(value('[data-staff-expense-amount]')),
        paid_on: value('[data-staff-expense-date]'),
        reference_no: value('[data-staff-expense-reference]') || null,
        client_token: crypto.randomUUID(),
    };
    const mode = value('[data-staff-expense-mode]') || 'bill';
    const billId = value('[data-staff-expense-bill]');
    if ((mode === 'bill' && !billId) || (mode === 'standalone' && !body.description) || !(body.amount > 0) || !body.paid_on) {
        error.hidden = false;
        error.textContent = 'Enter what was paid for, the amount, and the payment date.';
        return true;
    }
    const url = mode === 'bill' ? `/ajax/staff/bill-statements/${billId}/payments` : '/ajax/staff/expenses';
    let uncertain = false;
    saveButton.disabled = true;
    api(url, { method: 'POST', body: JSON.stringify(body) })
        .then((result) => {
            error.hidden = true;
            toast(result.message || 'Expense recorded.', 'success');
            ['[data-staff-expense-description]', '[data-staff-expense-amount]', '[data-staff-expense-reference]'].forEach((selector) => { app.querySelector(selector).value = ''; });
            if (mode === 'bill') return loadStaffBillOptions(app).catch(() => {
                uncertain = true;
                error.hidden = false;
                error.textContent = 'Expense saved, but bill options could not be refreshed. Refresh the page before recording another payment.';
            });
        })
        .catch((exception) => {
            uncertain = isUncertainWrite(exception);
            error.hidden = false;
            error.textContent = uncertain ? 'Could not confirm this expense. Check the expense log or ask an administrator before trying again.' : exception.message;
        })
        .finally(() => { saveButton.disabled = uncertain; });
    return true;
}

export function handleStaffExpenseInput(target, app) {
    if (!target.matches('[data-staff-expense-mode], [data-staff-expense-bill]')) return false;
    const billMode = (app.querySelector('[data-staff-expense-mode]')?.value || 'bill') === 'bill';
    app.querySelector('[data-staff-bill-fields]').hidden = !billMode;
    app.querySelector('[data-staff-standalone-fields]').hidden = billMode;
    const bill = (app._staffBillOptions || []).find((item) => String(item.id) === app.querySelector('[data-staff-expense-bill]')?.value);
    const hint = app.querySelector('[data-staff-bill-balance]');
    if (hint) hint.textContent = bill ? `${bill.name} for ${bill.period_month}: ₱${Number(bill.balance).toFixed(2)} remaining.` : 'Select a bill to see its remaining balance.';
    return true;
}
