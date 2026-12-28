<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>@include('partials.head', ['title' => 'SSK Laba Dami | Admin'])</head>
<body class="staff-body">
<main class="staff-app" data-staff-app data-role="admin" data-user-id="{{ auth()->id() }}" data-user-name="{{ auth()->user()->name }}" data-user-email="{{ auth()->user()->email }}">

<aside class="staff-sidebar">
    <a class="brand" href="{{ route('admin.dashboard') }}">
        <img class="brand-logo" src="{{ asset('images/ssk-laba-dami-logo.jpg') }}" alt="SSK Laba Dami Laundry Hub logo" width="48" height="48">
        <span class="brand-text"><strong>SSK Laba Dami</strong><small>Admin console</small></span>
    </a>
    <nav class="staff-nav">
        <p class="nav-group-label">Overview</p>
        <button class="is-active" data-screen="dashboard" type="button">
            <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
            <span>Dashboard</span>
        </button>
        <button data-screen="summary" type="button">
            <svg viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
            <span>Sales &amp; Summary</span>
        </button>
        <p class="nav-group-label">Operations</p>
        <button data-screen="manage-inventory" type="button">
            <svg viewBox="0 0 24 24"><path d="M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7M12 11v10"/></svg>
            <span>Manage Inventory</span>
        </button>
        <button data-screen="procurement" type="button">
            <svg viewBox="0 0 24 24"><path d="M6 6h15l-1.5 9h-12zM6 6L5 3H2M9 20a1 1 0 100-2 1 1 0 000 2zm8 0a1 1 0 100-2 1 1 0 000 2z"/></svg>
            <span>Stock Receiving</span>
        </button>
        <button data-screen="bills" type="button">
            <svg viewBox="0 0 24 24"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/></svg>
            <span>Bills &amp; Expenses</span>
        </button>
        <button data-screen="manage-machines" type="button">
            <svg viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13" r="4"/><path d="M8 6.5h.01M11 6.5h.01"/></svg>
            <span>Manage Machines</span>
        </button>
        <p class="nav-group-label">Management</p>
        <button data-screen="manage-pricing" type="button">
            <svg viewBox="0 0 24 24"><path d="M20 12l-8 8-9-9V3h8zM7.5 7.5h.01"/></svg>
            <span>Manage Pricing</span>
        </button>
        <button data-screen="manage-users" type="button">
            <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20c.5-3.5 2.5-5.5 6-5.5s5.5 2 6 5.5M16 11a3 3 0 100-6M19 20c-.3-2.5-1.5-4-3.5-4.8"/></svg>
            <span>Manage Users</span>
        </button>
        <button data-screen="audit" type="button">
            <svg viewBox="0 0 24 24"><path d="M9 4h6M8 2h8v4H8zM6 5H5a1 1 0 00-1 1v15a1 1 0 001 1h14a1 1 0 001-1V6a1 1 0 00-1-1h-1M8 12h8M8 16h5"/></svg>
            <span>Activity Log</span>
        </button>
    </nav>
    <button class="staff-user" data-profile type="button">
        <span>{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
        <div>
            <strong>{{ auth()->user()->name }}</strong>
            <small>Admin account · Manage</small>
        </div>
        <i>⌄</i>
    </button>
</aside>

<section class="staff-workspace">
    <header class="mobile-staff-header">
        <button data-sidebar-toggle type="button">☰</button>
        <strong>SSK Laba Dami · Admin</strong>
    </header>

    {{-- Admin: Dashboard --}}
    <section class="prototype-panel is-visible" data-panel="dashboard">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Overview</p>
                <h1>Dashboard</h1>
                <p>Sales, payments, expenses, and stock alerts at a glance.</p>
            </div>
            <div class="dash-toolbar">
                <label class="dash-filter">
                    <span>From</span>
                    <input type="date" data-dash-from aria-label="Filter from date">
                </label>
                <label class="dash-filter">
                    <span>To</span>
                    <input type="date" data-dash-to aria-label="Filter to date">
                </label>
                <button class="action-btn-primary" type="button" data-dash-apply-range>Filter</button>
                <button class="outline-action" type="button" data-dash-export title="Export a report">Export →</button>
            </div>
        </div>

        <div class="metric-grid dash-kpis dash-kpis-4" aria-label="Financial overview for the selected period">
            <article class="kpi-card"><span>Total recorded sales</span><strong data-dash-sales>—</strong><small>Orders recorded in this period</small></article>
            <article class="kpi-card"><span>Payments collected</span><strong data-dash-cash>—</strong><small>Collected in this period</small></article>
            <article class="kpi-card"><span>Customer payments due</span><strong data-dash-due>—</strong><small>Balance at the report cutoff</small></article>
            <article class="kpi-card"><span>Paid expenses</span><strong data-dash-expenses>—</strong><small>Paid in this period</small></article>
        </div>
        <div class="metric-grid dash-kpis dash-kpis-2" aria-label="Operational reminders">
            <article class="kpi-card is-active" data-kpi="active" tabindex="0" role="button" title="Click to show active laundry orders">
                <span>Active laundry</span>
                <strong data-kpi-active-value>—</strong>
                <small data-kpi-active-sub>Click to filter activity</small>
            </article>
            <article class="kpi-card" data-kpi="stock" tabindex="0" role="button" title="Click to show low-stock items">
                <span>Low stock</span>
                <strong data-kpi-stock-value>—</strong>
                <small data-kpi-stock-sub>Action required</small>
            </article>
        </div>

        <div class="dash-panels">
            <section class="staff-card full-card">
                <div class="section-heading">
                    <h2 data-dash-activity-title>Order activity</h2>
                    <button class="text-button" type="button" data-open-activity title="View transaction details">Activity</button>
                </div>
                <div class="order-row order-head"><span>Basket</span><span>Customer</span><span>Service</span><span>Amount</span><span>Status</span></div>
                <div data-dash-order-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading orders…</span></div></div>
            </section>

            <section class="staff-card full-card">
                <div class="section-heading">
                    <h2>Alerts</h2>
                    <small class="alert-legend"><i class="alert-key is-urgent"></i>Urgent <i class="alert-key is-info"></i>Info · <span data-dash-alert-count>0 alerts</span></small>
                </div>
                <div data-dash-alerts><p class="dash-empty">Loading alerts…</p></div>
            </section>
        </div>

        <section class="staff-card full-card dash-busy-card" style="margin-top:18px">
            <div class="section-heading">
                <h2>Busiest hours</h2>
                <small style="color:var(--staff-muted)">Orders by time of day in the selected range</small>
            </div>
            <div class="chart-bars chart-hours chart-hours-wide" data-chart-busy-hours><p class="chart-empty">Loading busiest hours…</p></div>
            <p class="busy-peak-note" data-busy-peak-note></p>
        </section>

        <div class="dash-panels" style="margin-top:18px">
            <section class="staff-card full-card">
                <div class="section-heading">
                    <h2>Sales per day</h2>
                    <small style="color:var(--staff-muted)">₱, selected range</small>
                </div>
                <div class="chart-bars" data-chart-dash-sales><p class="chart-empty">Loading sales…</p></div>
            </section>
            <section class="staff-card full-card">
                <div class="section-heading">
                    <h2>Orders by service</h2>
                    <small style="color:var(--staff-muted)">Share of orders</small>
                </div>
                <div data-dash-service-share><p class="dash-empty">Loading service mix…</p></div>
            </section>
        </div>
    </section>

    {{-- Admin: Sales & Summary --}}
    <section class="prototype-panel" data-panel="summary">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Finance</p>
                <h1>Sales & Summary</h1>
                <p>Review sales, payments, customer balances and expenses for the selected period.</p>
            </div>
            <div class="dash-toolbar">
                <label class="dash-filter">
                    <span>From</span>
                    <input type="date" data-sum-from aria-label="Summary from date">
                </label>
                <label class="dash-filter">
                    <span>To</span>
                    <input type="date" data-sum-to aria-label="Summary to date">
                </label>
                <button class="outline-action" type="button" data-sum-apply-range>Filter</button>
                <button class="action-btn-primary" type="button" data-sum-export title="Export a report">Export →</button>
            </div>
        </div>

        <div class="metric-grid dash-kpis summary-kpis">
            <article class="kpi-card" data-sum-kpi="sales" tabindex="0" role="button" title="Show orders recorded in this period">
                <span>Total sales</span>
                <strong data-sum-sales>—</strong>
                <small data-sum-sales-sub>Orders recorded in this period</small>
            </article>
            <article class="kpi-card" data-sum-kpi="cash" tabindex="0" role="button" title="Show money collected in this period">
                <span>Cash collected</span>
                <strong data-sum-cash>—</strong>
                <small>Collected in this period</small>
            </article>
            <article class="kpi-card" data-sum-kpi="outstanding" tabindex="0" role="button" title="Show customers who still need to pay">
                <span>Customer payments due</span>
                <strong data-sum-outstanding>—</strong>
                <small data-sum-outstanding-sub>0 unpaid orders</small>
            </article>
            <article class="kpi-card" data-sum-kpi="retrieval" tabindex="0" role="button" title="Show payments collected on laundry release">
                <span>Collected on release</span>
                <strong data-sum-retrieval>—</strong>
                <small>Part of cash collected, not new sales</small>
            </article>
            <article class="kpi-card" data-sum-kpi="expenses" tabindex="0" role="button" title="Show expense rows">
                <span>Paid expenses</span>
                <strong data-sum-expenses>—</strong>
                <small data-sum-expenses-sub>Includes stock receipts</small>
            </article>
            <article class="kpi-card is-active" data-sum-kpi="net" tabindex="0" role="button" title="Show all finance rows">
                <span>Cash less expenses</span>
                <strong data-sum-net>—</strong>
                <small data-sum-net-sub>Cash collected − paid expenses</small>
            </article>
            <article class="kpi-card" data-sum-kpi="cancelled" tabindex="0" role="button" title="Show cancelled orders">
                <span>Cancelled orders</span>
                <strong data-sum-cancelled>—</strong>
                <small>Excluded from sales</small>
            </article>
        </div>

        <section class="staff-card full-card" style="margin-top:8px">
            <div class="section-heading"><h2>Daily cash collected</h2><small data-sum-range-label style="color:var(--staff-muted)">—</small></div>
            <div class="chart-bars" data-chart-sales-expenses><p class="chart-empty">Loading daily cash…</p></div>
        </section>

        <div class="dash-panels" style="margin-top:18px">
            <section class="staff-card full-card">
                <div class="section-heading"><h2>Service mix</h2><small style="color:var(--staff-muted)">Share of sales</small></div>
                <div data-sum-service-mix><p class="dash-empty">Loading service mix…</p></div>
            </section>
            <section class="staff-card full-card">
                <div class="section-heading"><h2>Popular products</h2><small style="color:var(--staff-muted)">Snacks, drinks & extras sold</small></div>
                <div data-popular-product-rows><p class="chart-empty">Loading products…</p></div>
            </section>
        </div>

        <section class="staff-card full-card" style="margin-top:18px">
            <div class="section-heading"><h2>Expenses by category</h2><small style="color:var(--staff-muted)">Where the money went in this range</small></div>
            <div data-sum-expense-categories><p class="chart-empty">Loading expenses…</p></div>
        </section>

        <section class="staff-card full-card table-card" data-sum-finance-card style="margin-top:18px">
            <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0;display:flex;justify-content:space-between;align-items:center">
                <h2 data-sum-finance-title style="margin:0">Finance activity</h2>
            </div>
            <div class="order-row order-head"><span>Type</span><span>Description</span><span>Recorded by</span><span class="num">Amount</span></div>
            <div data-admin-finance-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading finance…</span></div></div>
        </section>

        <section class="staff-card full-card table-card archive-table" data-sum-cancelled-card hidden style="margin-top:18px">
            <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0;display:flex;justify-content:space-between;align-items:center">
                <h2 style="margin:0">Cancelled orders</h2>
                <small data-cancelled-count style="color:var(--staff-muted)">0 cancelled</small>
            </div>
            <p class="modal-hint" style="padding:6px 20px 0;margin:0">Cancelled orders are kept here for reference and are not counted in sales, orders or charts.</p>
            <div class="order-row order-head"><span>Cancelled</span><span>Order</span><span>Customer</span><span class="num">Amount</span><span>Reason</span></div>
            <div data-cancelled-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading cancelled orders…</span></div></div>
        </section>
    </section>

    {{-- Admin: Manage Inventory --}}
    <section class="prototype-panel" data-panel="manage-inventory">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Stock control</p>
                <h1>Manage Inventory</h1>
                <p>Stock levels, value, low-stock alerts, and what sells most from the counter.</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap"><button class="action-btn-secondary" type="button" data-open-archive title="Remove expired, spoiled or damaged stock">Archive stock →</button><button class="action-btn-primary" type="button" data-open-add-item>Add item →</button></div>
        </div>
        <div class="metric-grid dash-kpis">
            <article class="kpi-card is-active" data-inv-kpi="all" tabindex="0" role="button" title="Show all items">
                <span>SKUs tracked</span>
                <strong data-inv-sku>—</strong>
                <small>All inventory items</small>
            </article>
            <article class="kpi-card" data-inv-kpi="low" tabindex="0" role="button" title="Show low stock only">
                <span>Low stock</span>
                <strong data-inv-low>—</strong>
                <small>Below threshold</small>
            </article>
            <article class="kpi-card" data-inv-kpi="value" tabindex="0" role="button" title="Show all with values">
                <span>On-hand value</span>
                <strong data-inv-value>—</strong>
                <small>Quantity on hand × selling price per item</small>
            </article>
        </div>
        <div class="dash-panels">
            <section class="staff-card full-card table-card">
                <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0"><h2 data-inv-table-title>All items</h2></div>
                <div class="table-filters"><select data-inv-category-filter aria-label="Filter by category"><option value="">All categories</option></select></div>
                <div class="order-row order-head inv5"><span>Item</span><span>Category</span><span>Quantity</span><span>Status</span><span>Action</span></div>
                <div data-admin-inventory-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading inventory…</span></div></div>
            </section>
            <section class="staff-card full-card">
                <div class="section-heading"><h2>Top sellers</h2><small style="color:var(--staff-muted)">From paid orders in current range</small></div>
                <div class="rank-bars" data-chart-top-products></div>
            </section>
        </div>
        <section class="staff-card full-card table-card">
            <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0"><h2>Stock movements</h2><small style="color:var(--staff-muted)">Every stock in and out: deliveries, sales, archives, edits</small></div>
            <div class="table-filters"><input type="search" class="search-input" data-move-search placeholder="Search by item or reason" aria-label="Search stock movements"></div>
            <div class="order-row order-head"><span>Date</span><span>Item</span><span class="num">Change</span><span>Reason</span><span>By</span></div>
            <div data-admin-movement-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading movements…</span></div></div>
        </section>
        <section class="staff-card full-card table-card" data-panel-archive>
            <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0"><h2>Archived stock</h2><small style="color:var(--staff-muted)">Expired, spoiled and damaged</small></div>
            <div class="order-row order-head"><span>Date</span><span>Item</span><span>Category</span><span>Reason</span><span class="num">Qty removed</span></div>
            <div data-admin-archive-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading…</span></div></div>
        </section>
    </section>

    {{-- Admin: Stock Receiving (invoice-based) --}}
    <section class="prototype-panel" data-panel="procurement">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Receiving</p>
                <h1>Stock Receiving</h1>
                <p>Record delivered supplies and update inventory quantities automatically.</p>
            </div>
            <button class="action-btn-primary" type="button" data-open-procurement title="Record goods received from an invoice">Record receipt →</button>
        </div>
        <div class="metric-grid">
            <article class="metric-kpi" role="button" tabindex="0" data-metric-jump="[data-admin-restock-rows]" title="Show received product lines"><span>Received product lines</span><strong data-admin-restock-count>0</strong><small data-admin-restock-sub>0 not yet in inventory</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-metric-jump="[data-admin-restock-rows]" title="Show receipts included in invoice spend"><span>Invoice spend</span><strong data-admin-month-spend>₱0</strong><small>Receipt costs in range</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-metric-jump="[data-admin-restock-rows]" title="Show the latest receipt"><span>Last receipt</span><strong data-admin-last-restock>—</strong><small data-admin-last-restock-sub>No records yet</small></article>
        </div>
        <section class="staff-card full-card table-card">
            <div class="order-row order-head"><span>Received</span><span>Invoice #</span><span>Item</span><span>Supplier</span><span class="num">Invoiced</span><span class="num">Received qty</span><span>Inventory</span></div>
            <div data-admin-restock-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading receipts…</span></div></div>
        </section>
    </section>

    {{-- Admin: Bills & Expenses --}}
    <section class="prototype-panel" data-panel="bills">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Expenses</p>
                <h1>Bills &amp; Expenses</h1>
                <p>Review expenses and record bill payments for the selected month.</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap"><button class="action-btn-primary" type="button" data-open-add-expense>Record expense</button><button class="action-btn-secondary" type="button" data-open-add-bill>Add bill</button></div>
        </div>
        <div class="bills-month">
            <button type="button" class="pager-btn" data-bills-prev aria-label="Previous month">‹</button>
            <input type="month" data-bills-month aria-label="Month">
            <button type="button" class="pager-btn" data-bills-next aria-label="Next month">›</button>
        </div>
        <div class="metric-grid">
            <article class="metric-kpi" role="button" tabindex="0" data-bills-kpi="billed" title="Show bills with an amount this month"><span>Billed this month</span><strong data-bills-billed>—</strong><small>Total of bills with an amount</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-bills-kpi="paid" title="Show bills with payments"><span>Paid so far</span><strong data-bills-paid>—</strong><small>Payments on these bills</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-bills-kpi="outstanding" title="Show bills with a remaining balance"><span>Left to pay</span><strong data-bills-left>—</strong><small>Due on the last day of the month</small></article>
        </div>
        <section class="staff-card full-card table-card">
            <div class="section-heading section-heading-wrap" style="padding:16px 20px 0;margin-bottom:0"><h2 data-bills-heading>Bills this month</h2></div>
            <div class="order-row order-head bill-row"><span>Bill</span><span>Due</span><span class="num">Billed</span><span class="num">Paid</span><span class="num">Left</span><span>Status</span><span>Action</span></div>
            <div data-bill-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Open this screen to load bills…</span></div></div>
        </section>
        <section class="staff-card full-card table-card" style="margin-top:18px">
            <div class="section-heading section-heading-wrap" style="padding:16px 20px 0;margin-bottom:0"><h2>Expenses this month</h2><small data-expenses-total style="color:var(--staff-muted)"></small></div>
            <label class="modal-field" style="padding:0 20px">Search expenses<input type="search" data-expense-search placeholder="Description, category or reference"></label>
            <div class="order-row order-head exp-row"><span>Date</span><span>Description</span><span>Category</span><span>Reference</span><span class="num">Amount</span><span>Action</span></div>
            <div data-expense-rows></div>
        </section>
        <section class="staff-card full-card table-card" style="margin-top:18px">
            <div class="section-heading section-heading-wrap" style="padding:16px 20px 0;margin-bottom:0"><h2>Manage bills</h2><small style="color:var(--staff-muted)">Stopped bills no longer appear on new months</small></div>
            <div class="order-row order-head tpl-row"><span>Bill</span><span>Payee</span><span>Category</span><span class="num">Usual amount</span><span>Status</span><span>Action</span></div>
            <div data-bill-template-rows></div>
        </section>
    </section>

    {{-- Admin: Manage Pricing --}}
    <section class="prototype-panel" data-panel="manage-pricing">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Prices</p>
                <h1>Manage Pricing</h1>
                <p>Set base prices for services and machines. Changes apply to new orders only.</p>
            </div>
            <button class="action-btn-primary" type="button" data-open-add-service>Add service →</button>
        </div>
        <section class="staff-card full-card" style="padding:18px;margin-bottom:16px">
            <h2>Checkout markup <small data-active-markup></small></h2>
            <p>Applies once to the full subtotal for drop-off, self-service and product sales. Use 0% if prices already include markup.</p>
            <div class="section-heading section-heading-wrap">
                <label class="modal-field">Markup (%)<input type="number" data-checkout-markup min="0" max="999.99" step="0.01" required disabled></label>
                <output data-markup-preview aria-live="polite"></output>
                <button type="button" class="action-btn-primary" data-save-markup disabled>Save markup</button>
            </div>
        </section>
        <section class="staff-card full-card table-card">
            <div class="order-row order-head"><span>Service</span><span class="num">Base price</span><span class="num">Per-kg rate</span><span>Status</span><span class="num">Orders</span><span>Action</span></div>
            <div data-admin-service-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading services…</span></div></div>
        </section>
        <section class="staff-card full-card table-card">
            <div class="section-heading section-heading-wrap" style="padding:16px 20px 0;margin-bottom:0"><h2>Machine rates</h2><small style="color:var(--staff-muted)">Self-service prices are per washer use or configured dryer billing tier. No run-time monitoring is recorded.</small></div>
            <div class="order-row order-head rate-row"><span>Size</span><span>Service</span><span>Time</span><span>Capacity</span><span>Price (₱)</span><span>Action</span></div>
            <div data-admin-rate-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading rates…</span></div></div>
            <div class="order-row rate-row" data-new-rate-row>
                <select data-new-rate-size aria-label="Machine size"><option value="giant">Giant</option><option value="titan">Titan</option></select>
                <span>Add drying time</span>
                <input type="number" data-new-rate-minutes min="10" max="120" step="10" placeholder="minutes" aria-label="Drying minutes"><span></span>
                <input type="number" data-new-rate-price min="0" step="0.01" placeholder="price" aria-label="Price">
                <span class="user-actions"><button type="button" class="action-btn-primary" data-add-rate>Add</button></span>
            </div>
            <p class="modal-error" data-rate-error hidden style="margin:0 20px 16px"></p>
        </section>
    </section>

    {{-- Admin: Manage Machines --}}
    <section class="prototype-panel" data-panel="manage-machines">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Equipment</p>
                <h1>Manage Machines</h1>
                <p>Review recorded machine uses and cleaning needs.</p>
            </div>
            <button class="action-btn-primary" type="button" data-open-add-machine>Add machine →</button>
        </div>
        <div class="metric-grid machine-summary-kpis">
            <article class="metric-kpi" role="button" tabindex="0" data-mach-kpi="all" title="Show all machines"><span>Total machines</span><strong data-mach-total>0</strong><small data-mach-types>Washers and dryers</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-mach-kpi="attention" title="Show machines needing attention"><span>Need attention</span><strong data-mach-attention>0</strong><small>Maintenance / out of service</small></article>
        </div>
        <section class="staff-card full-card table-card">
            <div class="table-filters">
                <input type="search" class="search-input" data-mach-search placeholder="Search by machine name" aria-label="Search machines">
                <select data-mach-type aria-label="Filter by type">
                    <option value="">All types</option>
                    <option value="washer">Washers</option>
                    <option value="dryer">Dryers</option>
                </select>
                <select data-mach-status aria-label="Filter by status">
                    <option value="">All statuses</option>
                    <option value="available">Available</option>
                    <option value="in_use">In use</option>
                    <option value="reserved">Reserved</option>
                    <option value="maintenance">Maintenance</option>
                    <option value="out_of_service">Out of service</option>
                </select>
            </div>
            <div class="order-row order-head"><span>Machine</span><span>Type · size</span><span>Status</span><span class="num">Usage · cleaning</span><span>Action</span></div>
            <div data-admin-machine-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading machines…</span></div></div>
        </section>
        <section class="staff-card full-card table-card" style="margin-top:18px">
            <div class="section-heading" style="padding:16px 20px 0;margin-bottom:0"><div><h2>Cleaning history</h2><p>Most recent cleaning records, including the staff member who completed each one.</p></div></div>
            <div class="order-row order-head"><span>Completed</span><span>Machine</span><span>Staff</span><span class="num">Uses before cleaning</span></div>
            <div data-admin-cleaning-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading cleaning history…</span></div></div>
        </section>
    </section>

    {{-- Admin: Manage Users --}}
    <section class="prototype-panel" data-panel="manage-users">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Accounts</p>
                <h1>Manage Users</h1>
                <p>Create and update staff and admin accounts and their roles.</p>
            </div>
            <button class="action-btn-primary" type="button" data-open-add-user>Add user →</button>
        </div>
        <div class="metric-grid">
            <article class="metric-kpi" role="button" tabindex="0" data-users-kpi="all" title="Show all user accounts"><span>Total users</span><strong data-users-total>0</strong><small data-users-pending>Accounts</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-users-kpi="admin" title="Show admin accounts"><span>Admins</span><strong data-users-admins>0</strong><small>Full access</small></article>
            <article class="metric-kpi" role="button" tabindex="0" data-users-kpi="staff" title="Show staff accounts"><span>Staff</span><strong data-users-staff>0</strong><small>Operations</small></article>
        </div>
        <section class="staff-card full-card table-card">
            <div class="order-row order-head"><span>Name</span><span>Email</span><span>Role</span><span>Status</span><span>Action</span></div>
            <div data-admin-user-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading users…</span></div></div>
        </section>
        <section class="staff-card full-card table-card" style="margin-top:18px">
            <div class="section-heading" style="padding:18px 20px 0;margin-bottom:0">
                <div>
                    <h2>Staff attendance</h2>
                    <p>Latest 100 clock-in and clock-out records.</p>
                </div>
            </div>
            <div class="order-row order-head"><span>Staff</span><span>Work date</span><span>Clock in</span><span>Clock out</span><span>Status</span></div>
            <div data-admin-attendance-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Loading attendance…</span></div></div>
        </section>
    </section>

    {{-- Admin: Activity Log --}}
    <section class="prototype-panel" data-panel="audit">
        <div class="page-intro">
            <div>
                <p class="eyebrow">Admin · Accountability</p>
                <h1>Activity Log</h1>
                <p>Who did what: receipts, stock changes, user approvals, machines and exports.</p>
            </div>
        </div>
        <section class="staff-card full-card table-card">
            <div class="table-filters"><input type="search" class="search-input" data-audit-search placeholder="Search by action or user email" aria-label="Search activity"></div>
            <div class="order-row order-head"><span>When</span><span>Who</span><span>Action</span><span>Details</span></div>
            <div data-audit-rows><div class="order-row"><span style="grid-column:1/-1;color:var(--staff-muted)">Open this screen to load activity…</span></div></div>
            <div class="pager" data-audit-pager><button type="button" class="pager-btn" data-audit-prev>‹ Prev</button><span class="pager-info" data-audit-info></span><button type="button" class="pager-btn" data-audit-next>Next ›</button></div>
        </section>
    </section>
</section>





<div class="modal-backdrop" data-service-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-1">
        <button class="modal-close" data-close-service type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-1" data-service-modal-title>Add service</h2>
        <p class="modal-hint">New prices apply to new orders only. Past orders keep what was charged.</p>
        <input type="hidden" data-service-id>
        <label class="modal-field">Name<input type="text" data-service-name maxlength="80" placeholder="e.g. Wash Only"></label>
        <label class="modal-field">Base service price before markup (₱)<input type="number" data-svc-price min="0" step="0.01"></label>
        <label class="modal-field">Self-service rate per kg (₱) <small>(leave empty if not offered as self-service)</small><input type="number" data-service-rate min="0" step="0.01"></label>
        <label class="modal-field">Status
            <select data-service-active>
                <option value="1">Active (can be sold)</option>
                <option value="0">Inactive (hidden from staff)</option>
            </select>
        </label>
        <label class="modal-field">Machine Requirements
            <select data-service-machine-requirements>
                <option value="">Machine requirements not configured</option>
                <option value="washer">Washer only</option>
                <option value="dryer">Dryer only</option>
                <option value="both">Washer and dryer</option>
                <option value="none">No machine required</option>
            </select>
            <small>Changes to machine requirements apply only to newly created orders. Configuration is required before a service can be used in new transactions.</small>
        </label>
        <p class="modal-error" data-service-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-service>Cancel</button>
            <button type="button" class="save-button" data-confirm-service>Save service</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-pay-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-2">
        <button class="modal-close" data-close-pay type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-2" data-pay-title>Record payment</h2>
        <p class="modal-hint" data-pay-hint></p>
        <input type="hidden" data-pay-statement-id>
        <label class="modal-field">Amount on the bill (₱)<input type="number" data-pay-billed min="0" step="0.01" inputmode="decimal"></label>
        <label class="modal-field">Paying now (₱)<input type="number" data-pay-amount min="0" step="0.01" inputmode="decimal"></label>
        <label class="modal-field">Date paid<input type="date" data-pay-date></label>
        <label class="modal-field">Reference / OR number <small>(optional)</small><input type="text" data-pay-reference maxlength="80"></label>
        <label class="modal-field">Notes <small>(optional)</small><input type="text" data-pay-notes maxlength="255"></label>
        <p class="modal-error" data-pay-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-pay>Cancel</button>
            <button type="button" class="save-button" data-confirm-pay>Record payment</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-bill-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-3">
        <button class="modal-close" data-close-bill type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-3" data-bill-modal-title>Add bill</h2>
        <p class="modal-hint">A bill that repeats every month and is due on the last day of the month.</p>
        <input type="hidden" data-bill-id>
        <label class="modal-field">Name<input type="text" data-bill-name maxlength="120" placeholder="e.g. Internet"></label>
        <label class="modal-field">Payee <small>(optional)</small><input type="text" data-bill-payee maxlength="120"></label>
        <label class="modal-field">Category
            <select data-bill-category>
                <option value="utilities">Utilities</option>
                <option value="rent">Rent</option>
                <option value="tax">Tax</option>
                <option value="supplies">Supplies</option>
                <option value="repairs">Repairs</option>
                <option value="other">Other</option>
            </select>
        </label>
        <label class="modal-field">Usual amount (₱) <small>(leave empty if it changes every month)</small><input type="number" data-bill-usual min="0" step="0.01" inputmode="decimal"></label>
        <label class="modal-field">Status
            <select data-bill-active><option value="1">Active</option><option value="0">Stopped</option></select>
        </label>
        <p class="modal-error" data-bill-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-bill>Cancel</button>
            <button type="button" class="save-button" data-confirm-bill>Save bill</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-expense-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-4">
        <button class="modal-close" data-close-expense type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-4">Record expense</h2>
        <p class="modal-hint">Enter the details of the business expense.</p>
        <label class="modal-field">Date paid<input type="date" data-exp-date></label>
        <label class="modal-field">Category
            <select data-exp-category>
                <option value="supplies">Supplies</option>
                <option value="repairs">Repairs</option>
                <option value="utilities">Utilities</option>
                <option value="rent">Rent</option>
                <option value="tax">Tax</option>
                <option value="other">Other</option>
            </select>
        </label>
        <label class="modal-field">Amount (₱)<input type="number" data-exp-amount min="0" step="0.01" inputmode="decimal"></label>
        <label class="modal-field">What was paid for<input type="text" data-exp-description maxlength="160" placeholder="e.g. Hose replacement"></label>
        <label class="modal-field">Reference / OR number <small>(optional)</small><input type="text" data-exp-reference maxlength="80"></label>
        <p class="modal-error" data-exp-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-expense>Cancel</button>
            <button type="button" class="save-button" data-confirm-expense>Save expense</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-void-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-5">
        <button class="modal-close" data-close-void type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-5">Remove this entry?</h2>
        <p class="modal-hint">Use this for a payment or expense entered by mistake. It is removed from expenses and the reason is kept in the Activity Log.</p>
        <input type="hidden" data-void-id>
        <label class="modal-field">Reason<input type="text" data-void-reason maxlength="200" placeholder="e.g. Entered twice"></label>
        <p class="modal-error" data-void-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-void>Cancel</button>
            <button type="button" class="action-btn-danger" data-confirm-void>Remove entry</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-machine-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-6">
        <button class="modal-close" data-close-machine type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-6" data-machine-modal-title>Add machine</h2>
        <p class="modal-hint">Machines appear in staff self-service and in the dashboard.</p>
        <input type="hidden" data-machine-form-id>
        <label class="modal-field">Name<input type="text" data-machine-form-name maxlength="60" placeholder="e.g. Washer 3"></label>
        <label class="modal-field">Type
            <select data-machine-form-type>
                <option value="washer">Washer</option>
                <option value="dryer">Dryer</option>
            </select>
        </label>
        <label class="modal-field">Size
            <select data-machine-form-size>
                <option value="giant">Giant</option>
                <option value="titan">Titan</option>
            </select>
        </label>
        <label class="modal-field">Status
            <select data-machine-form-status>
                <option value="available">Available</option>
                <option value="reserved">Reserved</option>
                <option value="maintenance">Maintenance</option>
                <option value="out_of_service">Out of service</option>
            </select>
        </label>
        <p class="modal-error" data-machine-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-machine>Cancel</button>
            <button type="button" class="save-button" data-confirm-machine>Save machine</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-archive-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-7">
        <button class="modal-close" data-close-archive type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-7">Archive stock</h2>
        <p class="modal-hint">Remove expired, spoiled or damaged stock. It is kept in the archive records.</p>
        <label class="modal-field">Item<select data-archive-item></select></label>
        <label class="modal-field">Reason
            <select data-archive-reason>
                <option value="expired">Expired</option>
                <option value="spoiled">Spoiled</option>
                <option value="damaged">Damaged</option>
            </select>
        </label>
        <label class="modal-field">Quantity to remove<input type="number" data-archive-qty min="1" step="1" value="1"></label>
        <p class="modal-error" data-archive-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-archive>Cancel</button>
            <button type="button" class="save-button" data-confirm-archive>Archive</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-stock-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-8">
        <button class="modal-close" data-close-stock type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-8">Add to inventory</h2>
        <p class="modal-hint" data-stock-info></p>
        <input type="hidden" data-stock-id>
        <label class="modal-field">Quantity to add now<input type="number" data-stock-qty min="1" step="1"></label>
        <p class="modal-hint">Count what is actually on the shelf. If only part of the delivery is stocked, the rest stays on the receipt for later.</p>
        <p class="modal-error" data-stock-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-stock>Cancel</button>
            <button type="button" class="save-button" data-confirm-stock>Add to inventory</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-reason-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-9">
        <button class="modal-close" data-close-reason type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-9" data-reason-title>Reason</h2>
        <p class="modal-hint" data-reason-hint></p>
        <label class="modal-field">Reason<input type="text" data-reason-input maxlength="200" placeholder="Type a short reason"></label>
        <p class="modal-error" data-reason-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-reason>Cancel</button>
            <button type="button" class="save-button" data-confirm-reason>Confirm</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-add-user-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-10">
        <button class="modal-close" data-close-add-user type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-10">Add user</h2>
        <p class="modal-hint">Create a staff or admin account. They can sign in with this email and password.</p>
        <label class="modal-field">Name<input type="text" data-new-user-name placeholder="Full name"></label>
        <label class="modal-field">Email<input type="email" data-new-user-email placeholder="name@example.com"></label>
        <label class="modal-field">Password<input type="password" data-new-user-password placeholder="Min 8 characters"></label>
        <label class="modal-field">Role
            <select data-new-user-role>
                <option value="staff">Staff</option>
                <option value="admin">Admin</option>
            </select>
        </label>
        <p class="modal-error" data-add-user-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-add-user>Cancel</button>
            <button type="button" class="save-button" data-confirm-add-user>Create user</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-edit-user-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-11">
        <button class="modal-close" data-close-edit-user type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-11">Edit user</h2>
        <p class="modal-hint">Set the role to Staff or Admin to approve an account. "Pending" blocks access until approved. Rejected sign-ups cannot be approved.</p>
        <input type="hidden" data-edit-user-id>
        <label class="modal-field">Name<input type="text" data-edit-user-name maxlength="120"></label>
        <label class="modal-field">Email<input type="email" data-edit-user-email maxlength="190"></label>
        <label class="modal-field">Role
            <select data-edit-user-role>
                <option value="pending">Pending (no access)</option>
                <option value="staff">Staff</option>
                <option value="admin">Admin</option>
            </select>
        </label>
        <label class="modal-field">New password <small>(optional)</small><input type="password" data-edit-user-password placeholder="Leave blank to keep current"></label>
        <p class="modal-error" data-edit-user-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-edit-user>Cancel</button>
            <button type="button" class="save-button" data-confirm-edit-user>Save changes</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-export-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-12">
        <button class="modal-close" data-close-export type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-12">Export report</h2>
        <p class="modal-hint">Confirm the details below. The file is only created after you click Export.</p>
        <dl class="export-summary">
            <dt>Exported by</dt><dd data-export-who>—</dd>
            <dt>Report</dt>
            <dd>
                <select data-export-report>
                    <option value="sales">Sales (revenue) report</option>
                    <option value="expenses">Expenses report</option>
                    <option value="full">Full summary (sales, expenses, stock, machines)</option>
                </select>
            </dd>
            <dt>File type</dt>
            <dd>
                <select data-export-format>
                    <option value="pdf">PDF (print / save as PDF)</option>
                    <option value="csv">CSV (spreadsheet)</option>
                </select>
            </dd>
            <dt>Date range</dt><dd data-export-range>—</dd>
        </dl>
        <p class="modal-error" data-export-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-export>Cancel</button>
            <button type="button" class="save-button" data-confirm-export>Export</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-add-item-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-13">
        <button class="modal-close" data-close-add-item type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-13">Add inventory item</h2>
        <p class="modal-hint">New items appear in staff inventory and stock receiving.</p>
        <label class="modal-field">Name<input type="text" data-new-item-name placeholder="e.g. Downy Sachet"></label>
        <label class="modal-field">Category
            <select data-new-item-category></select>
        </label>
        <label class="modal-field">Sold / counted by
            <select data-new-item-unit>
                <option value="piece">Piece</option>
                <option value="sachet">Sachet</option>
                <option value="bottle">Bottle</option>
                <option value="pack">Pack</option>
                <option value="box">Box</option>
                <option value="can">Can</option>
                <option value="liter">Liter</option>
                <option value="kilogram">Kilogram</option>
            </select>
        </label>
        <label class="modal-field">Selling price per item (AMOUNT, ₱)<input type="number" data-new-item-price min="0" step="0.01" value="0"></label>
        <label class="modal-field">Starting quantity<input type="number" data-new-item-qty min="0" value="0"></label>
        <label class="modal-field">Low-stock threshold<input type="number" data-new-item-threshold min="0" value="5"></label>
        <label class="modal-field">Available for customer sales
            <select data-new-item-sellable required><option value="">Choose an option</option><option value="1">Yes</option><option value="0">No</option></select>
            <small>Enable this for products customers can purchase. Disable it for supplies used internally by the laundry shop.</small>
        </label>
        <p class="modal-error" data-add-item-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-add-item>Cancel</button>
            <button type="button" class="save-button" data-confirm-add-item>Save item</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-edit-item-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-14">
        <button class="modal-close" data-close-edit-item type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-14">Edit inventory item</h2>
        <p class="modal-hint">Changing the quantity is recorded as a stock adjustment. To add delivered stock, use Stock Receiving instead.</p>
        <input type="hidden" data-edit-item-id>
        <label class="modal-field">Name<input type="text" data-edit-item-name maxlength="120"></label>
        <label class="modal-field">Category
            <select data-edit-item-category></select>
        </label>
        <label class="modal-field">Sold / counted by
            <select data-edit-item-unit>
                <option value="piece">Piece</option>
                <option value="sachet">Sachet</option>
                <option value="bottle">Bottle</option>
                <option value="pack">Pack</option>
                <option value="box">Box</option>
                <option value="can">Can</option>
                <option value="liter">Liter</option>
                <option value="kilogram">Kilogram</option>
            </select>
        </label>
        <label class="modal-field">Selling price per item (AMOUNT, ₱)<input type="number" data-edit-item-price min="0" step="0.01"></label>
        <label class="modal-field">Quantity on hand<input type="number" data-edit-item-qty min="0" step="1"></label>
        <label class="modal-field">Low-stock threshold<input type="number" data-edit-item-threshold min="0" step="1"></label>
        <label class="modal-field">Available for customer sales
            <select data-edit-item-sellable required><option value="1">Yes</option><option value="0">No</option></select>
            <small>Enable this for products customers can purchase. Disable it for supplies used internally by the laundry shop.</small>
        </label>
        <p class="modal-error" data-edit-item-error hidden></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-edit-item>Cancel</button>
            <button type="button" class="save-button" data-confirm-edit-item>Save changes</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-kpi-detail-modal hidden>
    <section class="profile-modal action-modal admin-modal activity-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-15">
        <button class="modal-close" data-close-kpi-detail type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-15" data-kpi-detail-title>Details</h2>
        <p class="modal-hint" data-kpi-detail-hint></p>
        <div class="activity-list" data-kpi-detail-body></div>
        <div class="modal-actions">
            <button type="button" class="save-button" data-close-kpi-detail>Close</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-activity-modal hidden>
    <section class="profile-modal action-modal admin-modal activity-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-16">
        <button class="modal-close" data-close-activity type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-16" data-activity-title>Activity</h2>
        <p class="modal-hint" data-activity-hint>Select a transaction to see full customer and purchase details.</p>

        <div data-activity-view="list">
            <div class="activity-list" data-activity-list></div>
        </div>

        <div data-activity-view="detail" hidden>
            <button type="button" class="text-button activity-back" data-activity-back>← Back to list</button>
            <div class="activity-detail" data-activity-detail></div>
        </div>

        <div class="modal-actions">
            <button type="button" class="save-button" data-close-activity>Close</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-procurement-modal hidden>
    <section class="profile-modal action-modal admin-modal receive-modal" role="dialog" aria-modal="true" aria-labelledby="receive-stock-title">
        <button class="modal-close" data-close-procurement type="button" aria-label="Close">×</button>
        <header class="po-modal-header">
            <h2 id="receive-stock-title">Receive stock</h2>
            <p class="modal-hint">Enter the supplies you received.</p>
        </header>
        <div class="po-receipt-lines" data-po-lines aria-live="polite"></div>
        <button type="button" class="text-button po-add-btn" data-po-add-item>+ Add another product</button>
        <div class="po-total-row">
            <span>Total purchase cost</span>
            <strong data-po-total>Not entered</strong>
        </div>
        <details class="po-optional-details">
            <summary>
                <span>Purchase cost, invoice and supplier details</span>
                <span style="display:inline-flex;align-items:center;gap:6px;"><small>Optional</small><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg></span>
            </summary>
            <div class="po-details-grid">
                <label class="modal-field">Invoice number
                    <input type="text" data-po-invoice>
                </label>
                <label class="modal-field">Invoice date
                    <input type="date" data-po-invoice-date>
                </label>
                <label class="modal-field">Supplier
                    <input type="text" data-po-supplier>
                </label>
                <label class="modal-field"><span>Invoice total cost (₱) <small>Optional</small></span>
                    <input type="number" data-po-cost min="0" step="0.01">
                </label>
                <label class="modal-field"><span>Notes</span>
                    <input type="text" data-po-notes maxlength="255" placeholder="e.g. Short 2 pcs vs invoice">
                </label>
            </div>
        </details>
        <p class="modal-error" data-po-error hidden></p>
        <button type="button" class="outline-action" data-retry-pending-receipt hidden>Retry previous stock receiving</button>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-procurement>Cancel</button>
            <button type="button" class="save-button" data-confirm-procurement>Save Stock Receiving</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-confirm-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-18">
        <button class="modal-close" data-close-confirm type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-18" data-confirm-title>Confirm</h2>
        <p class="modal-hint" data-confirm-body></p>
        <div class="modal-actions">
            <button type="button" class="text-button" data-close-confirm>Cancel</button>
            <button type="button" class="save-button" data-confirm-yes>Yes, continue</button>
        </div>
    </section>
</div>

<div class="modal-backdrop" data-notice-modal hidden>
    <section class="profile-modal action-modal admin-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-19">
        <button class="modal-close" data-close-notice type="button" aria-label="Close dialog">×</button>
        <h2 id="admin-dialog-title-19" data-notice-title>Notice</h2>
        <p data-notice-body class="modal-hint"></p>
        <div class="modal-actions">
            <button type="button" class="save-button" data-close-notice>OK</button>
        </div>
    </section>
</div>

{{-- Profile modal --}}
<div class="modal-backdrop" data-modal hidden>
    <section class="profile-modal" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title-20">
        <button class="modal-close" data-close-modal type="button" aria-label="Close dialog">×</button>
        <div data-modal-view="menu">
            <span class="profile-avatar">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
            <h2 id="admin-dialog-title-20">{{ auth()->user()->name }}</h2>
            <p>{{ auth()->user()->email }}</p>
            <p style="font-size:12px;color:var(--staff-muted);margin-top:4px">Role: Admin</p>
            <div class="settings-options">
                <button data-show-view="profile" type="button">Edit profile settings <span>›</span></button>
                <button data-show-view="password" type="button">Change password <span>›</span></button>
                <button data-show-view="display" type="button">Display settings <span>›</span></button>
                <button data-show-view="language" type="button">Language <span>›</span></button>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="logout-button" type="submit">Log out</button>
                </form>
            </div>
        </div>
        <div data-modal-view="profile" hidden>
            <button class="text-button" data-show-view="menu" type="button">‹ Back</button>
            <h2>Edit profile</h2>
            <livewire:settings.profile-modal-form />
        </div>
        <div data-modal-view="password" hidden>
            <button class="text-button" data-show-view="menu" type="button">‹ Back</button>
            <h2>Change password</h2>
            <livewire:settings.password-modal-form />
        </div>
        <div data-modal-view="display" hidden>
            <button class="text-button" data-show-view="menu" type="button">‹ Back</button>
            <h2>Display settings</h2>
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
            </section>
</div>

@include('partials.help-guide')
</main>
</body>
</html>
