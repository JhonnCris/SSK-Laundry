<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"><head>@include('partials.head', ['title' => 'SSK Laba Dami | Staff'])</head>
<body class="staff-body"><main class="staff-app" data-staff-app data-shop-name="{{ config('shop.name') }}" data-shop-tagline="{{ config('shop.tagline') }}" data-shop-address="{{ config('shop.address') }}" data-claim-days="{{ config('shop.claim_days') }}">
<aside class="staff-sidebar">
<a class="brand" href="#"><img class="brand-logo" src="{{ asset('images/ssk-laba-dami-logo.jpg') }}" alt="SSK Laba Dami Laundry Hub logo" width="48" height="48"><span class="brand-text"><strong>SSK Laba Dami</strong><small>Laundry Hub</small></span></a>
<nav class="staff-nav">
<p class="nav-group-label">Staff operations</p>
<button class="is-active" data-screen="attendance"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>Attendance</span></button>
<button data-screen="customers" data-needs-duty><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3"/><path d="M5 21c.5-4 3-6 7-6s6.5 2 7 6"/></svg><span>Customers</span></button>
<button data-screen="transactions" data-needs-duty><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v16H3zM3 9h18M8 9v11"/><path d="M12 14h5M12 18h4"/></svg><span>New transaction</span></button>
<button data-screen="queue"><svg viewBox="0 0 24 24"><path d="M5 3h14v18H5zM8 7h8M8 12h8M8 17h5"/></svg><span>Active Laundry</span><b data-nav-badge="queue" hidden>0</b></button>
<button data-screen="sales"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4zM8 8h8M8 12h4M8 16h8"/><path d="M16 12v4"/></svg><span>Sales</span></button>
<button data-screen="expenses" data-needs-duty><span>Paid expense</span></button>
<button data-screen="maintenance" data-needs-duty><span>Machine cleaning</span><b data-nav-badge="maintenance" hidden>0</b></button>
<button class="stock-group-toggle" type="button" data-stock-toggle aria-expanded="true" aria-controls="stock-subnav"><svg viewBox="0 0 24 24"><path d="M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10"/></svg><span>Stocks</span><svg class="stock-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5"/></svg></button>
<div class="stock-subnav" id="stock-subnav" data-stock-subnav>
<button data-screen="inventory"><span>Inventory</span><b data-nav-badge="inventory" hidden>0</b></button>
<button data-screen="archived"><span>Archived</span><b data-nav-badge="archived" hidden>0</b></button>
</div>
</nav>
<button class="staff-user" data-profile type="button"><span>{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span><div><strong>{{ auth()->user()->name }}</strong><small>Staff account · Manage</small></div><i>⌄</i></button>
</aside>
<section class="staff-workspace"><header class="mobile-staff-header"><button data-sidebar-toggle type="button" aria-label="Open navigation">☰</button><strong>SSK Laba Dami</strong></header>
<section class="prototype-panel" data-panel="transactions"><div class="page-intro"><div><p class="eyebrow">Transaction logbook</p><h1>Record transaction</h1><p>Choose a service or products, then review the total and payment.</p></div></div><button type="button" class="checkout-jump" data-metric-jump=".transaction-summary">Notes &amp; payment <strong data-total>₱0.00</strong></button><div class="transaction-layout logbook-layout"><div class="transaction-main"><section class="staff-card customer-card transaction-stage">
<div class="customer-context" data-customer-context>
    <div class="customer-context-empty" data-customer-empty>
        <label class="field">
            <span class="field-label">Customer name</span>
            <input type="text" data-quick-customer-name list="quick-customer-list" placeholder="Enter or search customer name" autocomplete="off">
            <datalist id="quick-customer-list" data-quick-customer-list></datalist>
        </label>
    </div>
    <div class="customer-context-selected" data-customer-selected hidden>
        <div>
            <p class="context-label">Customer</p>
            <strong data-tx-customer-name>—</strong>
            <span data-tx-customer-phone class="customer-context-phone"></span>
        </div>
        <button type="button" class="text-button" data-change-customer>Change customer</button>
    </div>
</div>
<div class="section-heading"><div><h2>Choose laundry service</h2><p id="service-choice-help">Drop off is handled by staff. Self service lets the customer use available machines.</p></div><div class="service-toggle" role="group" aria-label="Laundry service" aria-describedby="service-choice-help"><button class="is-selected" data-service="drop_off" type="button" aria-pressed="true">Drop off</button><button data-service="self_service" type="button" aria-pressed="false">Self service</button></div></div>

<div data-workflow="drop_off">
<div class="wide-field basket-optional" data-basket-control>
    <span id="basket-tag-label">Basket tag <small>Optional for drop-off</small></span>
    <button class="outline-action" type="button" data-reassign-basket data-basket-add>Add basket <small>(optional)</small></button>
    <div class="tag-field" data-basket-selected hidden>
        <input data-basket-tag value="" aria-labelledby="basket-tag-label" readonly>
        <button type="button" data-reassign-basket>Change</button>
        <button type="button" class="text-button" data-clear-basket>Remove</button>
    </div>
    <div class="basket-picker" data-basket-picker hidden>
        <p class="basket-picker-title">Available baskets</p>
        <ul class="basket-picker-list" data-basket-list>
            <li><span style="padding:8px;color:var(--staff-muted);font-size:13px">Loading available baskets…</span></li>
        </ul>
        <div class="basket-picker-actions">
            <button type="button" class="text-button" data-basket-cancel>Cancel</button>
            <button type="button" class="save-button basket-save" data-basket-confirm disabled>Save basket</button>
        </div>
    </div>
</div>
<div class="form-grid workflow-bottom field-align">
    <label class="field">
        <span class="field-label">Load weight (kg)</span>
        <input type="number" data-load-kg min="0" max="50" step="0.5" placeholder="e.g. 5.0" inputmode="decimal">
        <small class="field-hint">Record actual load weight for the order.</small>
    </label>
    <label class="field">
        <span class="field-label">Service type</span>
        <select data-service-price data-pricing="flat">
            <option value="0" data-none="1">None (snacks &amp; drinks only)</option>
        </select>
        <small class="field-hint field-hint-spacer">&nbsp;</small>
    </label>
    <div class="field detergent-selector-field">
        <span class="field-label">Detergent / Downy (optional)</span>
        <div class="detergent-selector" data-detergent-list>
            <p class="dash-empty is-loading">Loading detergent inventory…</p>
        </div>
    </div>
</div>
<section class="machine-plan-card" aria-describedby="dropoff-machine-help">
    <div class="section-heading"><div><h2>Actual machines <small>(optional now)</small></h2><p id="dropoff-machine-help">Select the washer or dryer used and the real number of uses. The system records maintenance use only when this order is marked Ready for pickup.</p></div></div>
    <div class="machine-plan-picker" data-dropoff-machine-picker><p class="dash-empty is-loading">Loading machines…</p></div>
</section>
</div>
<div data-workflow="self_service" hidden>
<label class="field"><span class="field-label">Service type</span><select data-service-price data-pricing="flat"><option value="0" data-none="1">Choose a service</option></select></label>
<div class="machine-picker" data-machine-picker><p class="dash-empty is-loading">Loading machines…</p></div>
<div class="machine-total" data-machine-total hidden></div>
<div class="form-grid workflow-bottom field-align">
    <label class="field">
        <span class="field-label">Load weight (kg) <small>(optional)</small></span>
        <input type="number" data-load-kg min="0" max="50" step="0.5" placeholder="e.g. 6.5" inputmode="decimal">
        <small class="field-hint" data-capacity-hint>Price is per machine, not per kg.</small>
    </label>
    <span></span>
    <div class="field detergent-selector-field" data-self-service-detergent>
        <span class="field-label">Detergent / Downy (optional)</span>
        <div class="detergent-selector" data-detergent-list>
            <p class="dash-empty is-loading">Loading detergent inventory…</p>
        </div>
    </div>
</div>
<p class="kg-price-preview" data-kg-preview hidden>Machine charge: <strong>—</strong></p>
</div>
</section>
<section class="staff-card add-ons-card transaction-stage"><div class="section-heading"><div><h2>Products sold separately <small>(optional)</small></h2><p>Choose quantities (VOL) for items sold, including bags.</p></div><button class="text-button" data-clear-items type="button">Clear items</button></div><div class="add-on-list" data-snack-list><p class="dash-empty is-loading" style="padding:8px 0;margin:0">Loading priced items from inventory…</p></div></section></div><aside class="transaction-summary"><details class="notes-card"><summary>Notes <small>(optional)</small></summary><label><textarea aria-label="Transaction notes" placeholder="Special requests, stains, or payment note..."></textarea></label></details>
<section class="summary-card">
<div class="summary-top">
    <p data-summary-title>Transaction total &amp; payment</p>
    <p class="summary-empty" data-summary-empty>Nothing recorded yet. Choose a service or add products to see the total.</p>
    <dl data-summary-service-block hidden>
        <div data-row-basket><dt>Basket tag</dt><dd data-summary-tag>—</dd></div>
        <div data-row-service><dt>Service</dt><dd data-summary-service>—</dd></div>
        <div data-row-kg hidden><dt>Load weight</dt><dd data-summary-kg>—</dd></div>
        <div data-row-duration hidden><dt>Machines recorded</dt><dd data-summary-duration>—</dd></div>
        <div data-row-service-type hidden><dt>Base service price</dt><dd data-summary-service-type>—</dd></div>
    </dl>
    <dl data-summary-items-block data-summary-items hidden></dl>
    <dl data-summary-markup hidden>
        <div><dt>Subtotal</dt><dd data-summary-subtotal></dd></div>
        <div><dt>Markup (<span data-markup-rate></span>%)</dt><dd data-markup-amount></dd></div>
    </dl>
</div>
<div class="summary-total" data-summary-total-block hidden><span>Total</span><strong data-total>₱0.00</strong></div>
<fieldset class="inline-payment" data-inline-payment hidden>
    <legend>Payment status</legend>
    <label><input type="radio" name="inline-payment-mode" value="now" data-inline-payment-mode checked> Paid now</label>
    <label data-inline-pay-later><input type="radio" name="inline-payment-mode" value="later" data-inline-payment-mode> Pay upon retrieval</label>
    <label data-inline-cash-field>Cash tendered by customer<input type="number" data-inline-payment-cash min="0" step="0.01" inputmode="decimal" placeholder="0.00"></label>
    <p class="field-hint" data-inline-change hidden>Change: <strong>₱0.00</strong></p>
</fieldset>
<button class="save-button" data-save type="button" disabled>Save transaction</button>
</section>
<p class="save-notice" data-save-notice aria-live="polite"></p>
<div class="post-save-toast" data-post-save-banner role="status" aria-live="polite" hidden>
    <span class="post-save-icon" aria-hidden="true">✓</span>
    <div class="post-save-copy">
        <strong>Transaction saved successfully.</strong>
        <span data-post-save-text>Order #—</span>
    </div>
    <button type="button" class="outline-action" data-open-saved-receipt>Print receipt</button>
    <button type="button" class="post-save-dismiss" data-dismiss-saved-banner aria-label="Dismiss notification">×</button>
</div>
</aside></div></section>
<div class="modal-backdrop" data-history-modal hidden>
<section class="profile-modal action-modal history-modal" role="dialog" aria-modal="true" aria-labelledby="history-modal-title">
<button class="modal-close" data-close-history type="button" aria-label="Close laundry history">×</button>
<h2 id="history-modal-title">Laundry history</h2>
<div class="history-tabs" role="tablist" aria-label="History type"><button type="button" class="history-tab is-active" data-history-tab="live" role="tab" aria-selected="true">Live orders</button><button type="button" class="history-tab" data-history-tab="historical" role="tab" aria-selected="false">Historical records</button></div>
<p class="modal-hint" data-history-hint>Every order already marked as claimed, newest first.</p>
<input class="search-input" data-history-search aria-label="Search laundry history" placeholder="Search by customer, order or service">
<div class="history-filters" data-historical-filters hidden><label>From<input type="date" data-historical-from></label><label>To<input type="date" data-historical-to></label><button type="button" class="outline-action" data-apply-historical-dates>Apply</button></div>
<p class="history-summary" data-historical-summary hidden></p>
<div class="history-table">
<div class="history-row history-head"><span data-history-head-date>Claimed</span><span data-history-head-record>Order</span><span data-history-head-customer>Customer</span><span data-history-head-service>Service</span><span class="num">Total</span></div>
<div data-history-rows><div class="history-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading history…</span></div></div>
</div>
<div class="history-server-pager" data-historical-pager hidden><button type="button" class="pager-btn" data-historical-page="previous">Previous</button><span data-historical-page-status></span><button type="button" class="pager-btn" data-historical-page="next">Next</button></div>
<div class="modal-actions"><button type="button" class="save-button" data-close-history>Close</button></div>
</section>
</div>

<!-- Payment modal: Transaction → Payment → Receipt -->
<div class="modal-backdrop" data-payment-modal hidden>
<section class="profile-modal action-modal payment-modal" role="dialog" aria-modal="true" aria-labelledby="payment-modal-title">
<button class="modal-close" data-close-payment type="button" aria-label="Close payment dialog">×</button>
<h2 id="payment-modal-title" data-payment-title>Record payment</h2>
<p class="modal-hint" data-payment-hint>Collect cash from the customer, then confirm to issue a receipt.</p>
<div class="payment-summary" data-payment-summary></div>
<fieldset class="payment-methods" data-payment-methods hidden>
    <legend>Payment option</legend>
    <label><input type="radio" name="payment-mode" value="new" data-payment-mode="new" checked><span><strong>Pay now</strong><small>Collect payment before saving.</small></span></label>
    <label><input type="radio" name="payment-mode" value="later" data-payment-mode="later"><span><strong>Pay later upon receiving</strong><small>Collect payment when the customer picks up the laundry.</small></span></label>
</fieldset>
<label class="modal-field">Amount due<input type="text" data-payment-due readonly></label>
<label class="modal-field" data-payment-cash-field>Cash tendered by customer<input type="number" data-payment-cash min="0" step="0.01" placeholder="0.00" inputmode="decimal"></label>
<div class="payment-change" data-payment-change-row hidden>
    <span>Change</span>
    <strong data-payment-change>₱0.00</strong>
</div>
<p class="modal-error" data-payment-error role="alert" hidden></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-payment>Cancel</button>
<button type="button" class="save-button" data-confirm-payment disabled>Confirm payment</button>
</div>
</section>
</div>

<!-- Receipt modal (after successful payment) -->
<div class="modal-backdrop" data-receipt-modal hidden>
<section class="profile-modal receipt-modal" role="dialog" aria-modal="true" aria-label="Receipt">
<button class="modal-close" data-close-receipt type="button" aria-label="Close receipt">×</button>
<div data-receipt-body></div>
<div class="modal-actions receipt-actions">
<div class="receipt-actions-row">
<button type="button" class="outline-action" data-send-receipt-email hidden>Email receipt</button>
<button type="button" class="outline-action" data-print-receipt>Print receipt</button>
</div>
<button type="button" class="save-button" data-new-tx-same-customer hidden>New Transaction</button>
</div>
<p class="receipt-action-notice" data-receipt-email-notice aria-live="polite"></p>
</section>
</div>

<!-- Generic action toast / notice modal for secondary buttons -->


<div class="modal-backdrop" data-add-basket-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="add-basket-modal-title">
<button class="modal-close" data-close-add-basket type="button" aria-label="Close add basket dialog">×</button>
<h2 id="add-basket-modal-title">Add basket</h2>
<p class="modal-hint">Enter a basket number or code (e.g. 021 or #021). It will start as Available.</p>
<label class="modal-field">Basket code
<input type="text" data-new-basket-code placeholder="#021" maxlength="20">
</label>
<p class="modal-error" data-add-basket-error role="alert" hidden></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-add-basket>Cancel</button>
<button type="button" class="save-button" data-confirm-add-basket>Save basket</button>
</div>
</section>
</div>

<div class="modal-backdrop" data-archive-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="archive-modal-title">
<button class="modal-close" data-close-archive type="button" aria-label="Close archive item dialog">×</button>
<h2 id="archive-modal-title">Archive item</h2>
<p class="modal-hint">Mark stock as expired, spoiled, or damaged.</p>
<label class="modal-field">Item
<select data-archive-item></select>
</label>
<label class="modal-field">Reason
<select data-archive-reason>
<option value="expired">Expired</option>
<option value="spoiled">Spoiled</option>
<option value="damaged">Damaged</option>
</select>
</label>
<label class="modal-field">Quantity to remove
<input type="number" data-archive-qty min="1" step="1" value="1">
</label>
<p class="modal-error" data-archive-error role="alert" hidden></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-archive>Cancel</button>
<button type="button" class="save-button" data-confirm-archive>Archive</button>
</div>
</section>
</div>


<div class="modal-backdrop" data-add-customer-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="add-customer-modal-title">
<button class="modal-close" data-close-add-customer type="button" aria-label="Close add customer dialog">×</button>
<h2 id="add-customer-modal-title">Add New Customer</h2>
<p class="modal-hint">After saving, you will continue to a new transaction for this customer.</p>
<label class="modal-field">First name<input type="text" data-new-customer-first placeholder="e.g. Juan" maxlength="80" autocomplete="given-name"></label>
<label class="modal-field">Middle name <small>(optional)</small><input type="text" data-new-customer-middle placeholder="e.g. Dela" maxlength="80" autocomplete="additional-name"></label>
<label class="modal-field">Last name<input type="text" data-new-customer-last placeholder="e.g. Cruz" maxlength="80" autocomplete="family-name"></label>
<label class="modal-field">Phone / SMS<input type="text" data-new-customer-phone placeholder="09XX XXX XXXX" maxlength="40"></label>
<label class="modal-field">Email <small>(optional)</small><input type="email" data-new-customer-email placeholder="name@email.com"></label>
<label class="modal-field">Address <small>(optional)</small><input type="text" data-new-customer-address placeholder="Street, barangay, city"></label>
<p class="modal-error" data-add-customer-error role="alert" hidden></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-add-customer>Cancel</button>
<button type="button" class="save-button" data-confirm-add-customer>Save &amp; start laundry</button>
</div>
</section>
</div>

<div class="modal-backdrop" data-edit-customer-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="edit-customer-modal-title">
<button class="modal-close" data-close-edit-customer type="button" aria-label="Close edit customer dialog">×</button>
<h2 id="edit-customer-modal-title">Edit contact</h2>
<p class="modal-hint">Name is locked to protect past transaction history. Update phone/SMS or email only.</p>
<label class="modal-field">Name<input type="text" data-edit-customer-name readonly></label>
<label class="modal-field">Phone / SMS<input type="text" data-edit-customer-phone maxlength="40"></label>
<label class="modal-field">Email <small>(optional)</small><input type="email" data-edit-customer-email></label>
<input type="hidden" data-edit-customer-id>
<p class="modal-error" data-edit-customer-error role="alert" hidden></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-edit-customer>Cancel</button>
<button type="button" class="save-button" data-confirm-edit-customer>Save changes</button>
</div>
</section>
</div>


<div class="modal-backdrop" data-confirm-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-modal-title">
<button class="modal-close" data-close-confirm type="button" aria-label="Close confirmation dialog">×</button>
<h2 id="confirm-modal-title" data-confirm-title>Confirm</h2>
<p class="modal-hint" data-confirm-body></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-confirm>Cancel</button>
<button type="button" class="save-button" data-confirm-yes>Yes, continue</button>
</div>
</section>
</div>

<div class="modal-backdrop" data-correct-machine-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="correct-machine-title">
<button class="modal-close" data-close-correct-machine type="button" aria-label="Close machine correction">×</button>
<h2 id="correct-machine-title">Add or correct machines</h2>
<p class="modal-hint">Use this only when the saved machines differ from the actual laundry work. Usage is recorded when the order is marked Ready for pickup.</p>
<input type="hidden" data-correct-machine-order>
<div class="machine-plan-picker" data-correct-machine-rows></div>
<p class="form-error" data-correct-machine-error hidden></p>
<div class="modal-actions"><button type="button" class="text-button" data-close-correct-machine>Cancel</button><button type="button" class="save-button" data-save-correct-machine>Save machines</button></div>
</section>
</div>

<div class="modal-backdrop" data-cancel-order-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="cancel-order-modal-title">
<button class="modal-close" data-close-cancel-order type="button" aria-label="Close cancel order dialog">×</button>
<h2 id="cancel-order-modal-title">Cancel order</h2>
<p class="modal-hint">The order is removed from sales, its stock is returned, and it is kept in Cancelled orders. This cannot be undone.</p>
<input type="hidden" data-cancel-order-id>
<label class="modal-field">Reason<input type="text" data-cancel-order-reason maxlength="200" placeholder="e.g. Customer changed mind"></label>
<p class="modal-error" data-cancel-order-error role="alert" hidden></p>
<div class="modal-actions">
<button type="button" class="text-button" data-close-cancel-order>Keep order</button>
<button type="button" class="save-button" data-confirm-cancel-order>Cancel order</button>
</div>
</section>
</div>

<div class="modal-backdrop" data-notice-modal hidden>
<section class="profile-modal action-modal" role="dialog" aria-modal="true" aria-labelledby="notice-modal-title">
<button class="modal-close" data-close-notice type="button" aria-label="Close notice">×</button>
<h2 id="notice-modal-title" data-notice-title>Notice</h2>
<p data-notice-body class="modal-hint"></p>
<div class="modal-actions">
<button type="button" class="save-button" data-close-notice>OK</button>
</div>
</section>
</div>
<section class="prototype-panel" data-panel="queue"><div class="page-intro"><div><p class="eyebrow">Laundry workflow</p><h1>Active Laundry</h1><p>Track every current order through release.</p></div><button class="action-btn-secondary" type="button" data-open-history title="Orders already marked claimed">History →</button></div>
<section class="staff-card full-card table-card">
<div class="order-row order-head"><span>Order</span><span>Customer</span><span>Service</span><span>Status</span><span>Action</span></div>
<div data-queue-rows></div>
</section></section>
<section class="prototype-panel" data-panel="sales">
<div class="page-intro"><div><p class="eyebrow">Payments</p><h1>Sales Record</h1><p>Browse transactions and reopen receipts.</p></div></div>
<details class="staff-card coin-card">
    <summary>Record coin collection or cashier handover</summary>
    <form data-coin-form>
        <label class="field">Movement
            <select name="direction" required>
                <option value="">Choose movement</option>
                <option value="collected">Collected</option>
                <option value="sent_to_cashier">Sent to cashier</option>
            </select>
        </label>
        <div class="coin-counts">
            @foreach ([1, 5, 10, 20] as $peso)
                <label class="field">₱{{ $peso }} pieces
                    <input type="number" min="0" max="9999" step="1" inputmode="numeric" data-peso="{{ $peso }}" placeholder="0">
                    <span data-coin-subtotal>₱0.00</span>
                </label>
            @endforeach
        </div>
        <p>Cash movement only. Sales totals stay unchanged.</p>
        <button type="submit" class="save-button" disabled>Record <span data-coin-total>0 pieces · ₱0.00</span></button>
        <p role="status" data-coin-result></p>
    </form>
</details>
<section class="staff-card full-card table-card">
<div class="sales-filter"><label for="sale-record-filter">Filter</label><select id="sale-record-filter" data-sale-filter><option value="" hidden>All records</option><option value="day" selected>Day</option><option value="week">Week</option><option value="month">Month</option></select><button class="action-btn-secondary" type="button" data-sale-all>Show all</button></div>
<div class="order-row sale-row sale-head"><span>Order</span><span>Date</span><span>Customer</span><span>Status</span><span>Total</span><span>Receipt</span></div>
<div data-sale-rows><div class="order-row"><span>Loading sales records…</span></div></div>
</section></section>
<section class="prototype-panel" data-panel="expenses"><div class="page-intro"><div><p class="eyebrow">Already paid</p><h1>Record paid expense</h1><p>Record payment for an existing bill, or a different paid cost.</p></div></div><section class="staff-card full-card expense-compact"><div class="transaction-main"><label class="modal-field">Record<select data-staff-expense-mode><option value="bill">Payment for an existing bill</option><option value="standalone">Other paid expense</option></select></label><div data-staff-bill-fields><label class="modal-field">Choose unpaid bill<select data-staff-expense-bill><option value="">Loading unpaid bills…</option></select></label><p class="modal-hint" data-staff-bill-balance>Select a bill to see its remaining balance.</p></div><div data-staff-standalone-fields hidden><label class="modal-field">What was paid for<input data-staff-expense-description maxlength="160" placeholder="e.g. Repair supplies"></label><label class="modal-field">Category<select data-staff-expense-category><option value="utilities">Utilities</option><option value="rent">Rent</option><option value="tax">Tax</option><option value="supplies">Supplies</option><option value="repairs">Repairs</option><option value="other">Other</option></select></label></div><div class="form-grid"><label class="modal-field">Amount paid<input type="number" data-staff-expense-amount min="0.01" step="0.01"></label><label class="modal-field">Payment date<input type="date" data-staff-expense-date></label></div><label class="modal-field">Receipt/reference <small>(optional)</small><input data-staff-expense-reference maxlength="80"></label><p class="form-error" data-staff-expense-error hidden></p><button class="action-btn-primary" type="button" data-save-staff-expense>Save paid expense</button></div></section></section>
<section class="prototype-panel" data-panel="customers">
<div class="page-intro">
    <div>
        <p class="eyebrow">Customer hub</p>
        <h1>Manage Customer</h1>
        <p>Find a customer, update contact info, or start a laundry order.</p>
    </div>
    <button class="action-btn-primary" type="button" data-open-add-customer>Add New Customer</button>
</div>
<section class="staff-card full-card table-card">
    <input class="search-input" data-customer-search aria-label="Search customers" placeholder="Search by name or phone number">
    <div class="order-row order-head">
        <span>Name</span>
        <span>Phone / SMS</span>
        <span>Email</span>
        <span>Orders</span>
        <span>Last visit</span>
        <span>Action</span>
    </div>
    <div data-customer-rows></div>
</section>
</section>
<section class="prototype-panel" data-panel="maintenance"><div class="page-intro"><div><h1>Machine cleaning</h1><p>Record actual cleaning after it is done. Uses count machine use, not time.</p></div></div><section class="staff-card full-card table-card"><div class="order-row order-head"><span>Machine</span><span>Uses since cleaning</span><span>Cleaning status</span><span>Action</span></div><div data-maintenance-rows></div></section></section>
<section class="prototype-panel" data-panel="inventory"><div class="page-intro"><div><p class="eyebrow">Stock overview</p><h1>Inventory Tracking</h1><p>View stock levels and archive damaged, spoiled, or expired items. New stock is added by Admin through Procurement.</p></div>
<div style="display:flex;gap:10px;flex-wrap:wrap">
<button class="action-btn-secondary" type="button" data-open-archive title="Mark stock as expired, spoiled, or damaged">Archive item →</button>
</div></div>
<section class="staff-card full-card table-card"><div class="section-heading" style="padding:16px 20px 0;margin-bottom:0"><h2>Supplies & consumables</h2></div>
<div class="table-filters"><select data-staff-inv-category aria-label="Filter by category"><option value="">All categories</option></select></div>
<div class="order-row order-head inv4"><span>Item</span><span>Category</span><span>Quantity</span><span>Status</span></div>
<div data-inventory-rows></div>
</section>
<section class="staff-card full-card table-card" style="margin-top:18px">
<div class="section-heading" style="padding:16px 20px 0;margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
    <h2 style="margin:0">Laundry baskets</h2>
    <select class="basket-filter" data-basket-filter aria-label="Filter baskets by status"><option value="">All baskets</option><option value="in_use">In use</option><option value="available">Available</option></select>
    <button class="action-btn-primary" type="button" data-open-add-basket title="Register a new basket tag">Add basket →</button>
</div>
<div class="order-row order-head"><span>Basket</span><span>Status</span><span>Assigned to</span><span>Order</span></div>
<div data-basket-rows></div>
</section></section>
<section class="prototype-panel" data-panel="archived">
<div class="page-intro"><div><p class="eyebrow">Stock</p><h1>Archived</h1><p>Stock removed as expired, spoiled, or damaged, with how many were removed.</p></div></div>
<section class="staff-card full-card table-card">
<div class="order-row order-head"><span>Date</span><span>Item</span><span>Category</span><span>Reason</span><span>Quantity removed</span></div>
<div data-archived-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">No archived items.</span></div></div>
</section>
</section>
<section class="prototype-panel is-visible" data-panel="attendance">
<div class="page-intro">
    <div>
        <p class="eyebrow">Timekeeping</p>
        <h1>Attendance Tracking</h1>
        <p>Clock in and out for your shift. Today’s record is shown below.</p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button class="action-btn-primary" type="button" data-clock-in title="Start your shift">Clock in →</button>
        <button class="action-btn-secondary" type="button" data-clock-out title="End your shift">Clock out →</button>
    </div>
</div>
<section class="staff-card duty-banner is-locked" data-duty-lock>
    <div><strong>Clock in to start your shift</strong><p>Manage Customer and Transactions stay locked until you clock in. After you clock out they lock again.</p></div>
</section>
<section class="staff-card duty-banner is-ready" data-duty-guide hidden>
    <div><strong>You are on duty</strong><p>Record a transaction and find or add the customer on the same form.</p></div>
    <button class="action-btn-primary" type="button" data-screen="transactions">Record transaction →</button>
</section>
<div class="metric-grid">
    <article class="metric-kpi" role="button" tabindex="0" data-metric-jump="[data-attendance-rows]" title="Show your recent attendance"><span>Status today</span><strong data-att-status>—</strong><small data-att-status-sub>Not clocked in</small></article>
    <article class="metric-kpi" role="button" tabindex="0" data-metric-jump="[data-attendance-rows]" title="Show your recent attendance"><span>Hours so far</span><strong data-att-hours>—</strong><small>Updates on clock out</small></article>
    <article class="metric-kpi" role="button" tabindex="0" data-metric-jump="[data-attendance-rows]" title="Show your recent attendance records"><span>Records</span><strong data-att-count>0</strong><small>Most recent 10 shown</small></article>
</div>
<section class="staff-card full-card table-card">
    <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0"><h2>Recent attendance</h2></div>
    <div class="order-row order-head"><span>Date</span><span>Clock in</span><span>Clock out</span><span>Status</span></div>
    <div data-attendance-rows></div>
</section>
</section>
</section>
<div class="modal-backdrop" data-modal hidden><section class="profile-modal" role="dialog" aria-modal="true" aria-label="Account settings"><button class="modal-close" data-close-modal type="button" aria-label="Close account menu">×</button>
<div data-modal-view="menu"><span class="profile-avatar">SS</span><h2>{{ auth()->user()->name }}</h2><p>{{ auth()->user()->email }}</p><div class="settings-options"><button data-show-view="profile" type="button">Edit profile settings <span>›</span></button><button data-show-view="password" type="button">Change password <span>›</span></button><button data-show-view="display" type="button">Display settings <span>›</span></button><button data-show-view="language" type="button">Language <span>›</span></button><form method="POST" action="{{ route('logout') }}">@csrf<button class="logout-button" type="submit">Log out</button></form></div></div>
<div data-modal-view="profile" hidden><button class="text-button" data-show-view="menu" type="button">‹ Back</button><h2>Edit profile</h2><livewire:settings.profile-modal-form /></div>
<div data-modal-view="password" hidden><button class="text-button" data-show-view="menu" type="button">‹ Back</button><h2>Change password</h2><livewire:settings.password-modal-form /></div>
<div data-modal-view="display" hidden><button class="text-button" data-show-view="menu" type="button">‹ Back</button><h2>Display settings</h2>
    <div class="appearance-options">
        <div>
            <label class="group-label">Theme</label>
            <div class="option-toggle" data-theme-toggle>
                <button type="button" data-theme-option="light">Light</button>
                <button type="button" data-theme-option="dark">Dark</button>
            </div>
        </div>
        <div>
            <label class="group-label">Text size</label>
            <small style="color:var(--staff-muted);font-size:calc(12px * var(--text-scale))">Enlarge text if it's hard to read.</small>
            <div class="option-toggle" data-text-size-toggle>
                <button type="button" data-text-size-option="normal">Normal</button>
                <button type="button" data-text-size-option="large">Large</button>
                <button type="button" data-text-size-option="xlarge">Extra large</button>
            </div>
        </div>
    </div>
</div>
<div data-modal-view="language" hidden><button class="text-button" data-show-view="menu" type="button">‹ Back</button><h2>Language</h2>
    <small style="color:var(--staff-muted);font-size:calc(12px * var(--text-scale))">Choose the language used by the system text.</small>
    <div class="option-toggle" data-locale-toggle>
        <button type="button" data-locale-option="en">English</button>
        <button type="button" data-locale-option="fil">Filipino (Tagalog)</button>
    </div>
</div>
</section></div>
@include('partials.help-guide')
</main></body></html>
