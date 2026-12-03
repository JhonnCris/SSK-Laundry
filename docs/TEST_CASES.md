# Laundry Hub Management System — Test Cases

## Purpose

This manual acceptance test suite covers the main staff, admin, and customer-facing workflows. It complements, but does not replace, the automated Pest feature tests in `tests/`.

## Test setup and safety

- Run against a dedicated test/staging environment, never the live store database.
- Use accounts for each role: guest, pending user, staff, and admin.
- Prepare disposable customers, available and unavailable machines, active laundry services, detergent/Downy products, snacks/drinks, and inventory with known stock and prices.
- Keep the initial stock counts, service prices, machine rates, and cash balances so results can be checked.
- Clean up created test accounts, customers, orders, inventory changes, and files after the run where supported.
- Do not put credentials or production customer information in test evidence.
- Mark each case **Pass**, **Fail**, or **Blocked** and record the build, environment, tester, date, and actual result.

## Authentication and account access

| ID | Priority | Preconditions | Steps | Expected result |
|---|---|---|---|---|
| AUTH-01 | P1 | Signed out | Open the home page, then choose **Log in**. | Home page renders; login page opens and provides the expected authentication form. |
| AUTH-02 | P1 | Verified staff or admin account exists | Sign in with the correct email and password. | User is authenticated and taken to the correct role-specific page. |
| AUTH-03 | P1 | Sign-in page is open | Submit an incorrect password for an existing account. | Sign-in is rejected, an error is shown, and the user remains unauthenticated. |
| AUTH-04 | P1 | Signed out; unused email available | Register a new account and submit valid details. | Account is created as pending approval; it does not receive staff/admin access automatically. |
| AUTH-05 | P1 | Pending account exists | Sign in and attempt to open the staff dashboard or staff API. | Access is denied or the pending-approval page is shown; protected staff operations are unavailable. |
| AUTH-06 | P1 | Staff account exists | Attempt to open the admin page and call an admin-only operation. | Staff cannot access admin screens or admin-only endpoints. |
| AUTH-07 | P1 | Admin account exists | Open the staff dashboard URL and the admin dashboard URL. | Admin is routed to the admin experience and does not receive staff-only access. |
| AUTH-08 | P2 | Signed-in user | Sign out, then use browser Back to revisit a protected page. | User is signed out; protected information is not available from the back-forward cache. |

## Staff attendance and customers

| ID | Priority | Preconditions | Steps | Expected result |
|---|---|---|---|---|
| STAFF-01 | P1 | Staff account is off duty | Open Attendance Tracking and clock in. | A new open shift is recorded; status shows on duty; Clock in is disabled and Clock out is enabled. |
| STAFF-02 | P1 | Staff has an open shift | Try to clock in again before clocking out. | A second open shift is not created; the active shift remains unchanged. |
| STAFF-03 | P1 | Staff has an open shift | Clock out, then clock in again on the same work date. | First shift is completed; a new shift is created; Clock in is disabled during the new shift. |
| STAFF-04 | P1 | Staff is off duty | Try to add a customer or save a transaction. | The operation is blocked until staff clocks in. |
| STAFF-05 | P1 | Staff is clocked in | Add a customer with valid first name, last name, and contact number. | Customer is saved and appears in the customer list. |
| STAFF-06 | P1 | Staff is clocked in; customer already exists | Add the same customer using a differently formatted version of the same phone number. | Duplicate is identified and not silently created. |
| STAFF-07 | P2 | Staff is clocked in; a different customer has the same phone number | Start customer creation and complete the same-phone confirmation flow. | Creation proceeds only after the confirmation; existing customer data remains unchanged. |
| STAFF-08 | P2 | Customer exists | Edit the customer’s contact information and reload the list. | Updated details persist and are reflected in customer search/results. |
| STAFF-09 | P1 | Staff is clocked in | Select a customer, start a transaction, then change the selected customer. | Transaction context displays the selected customer; changing it updates the displayed customer without creating an order. |

## Transactions, services, and inventory sales

| ID | Priority | Preconditions | Steps | Expected result |
|---|---|---|---|---|
| TX-01 | P1 | Staff is clocked in; active service exists | Select a customer; create a Drop Off order; choose a basket, service, and load weight. | Summary shows the correct service, basket, and load; total uses the configured service price. |
| TX-02 | P1 | Staff is clocked in; snacks/drinks are in stock | Create a purchase with no laundry service; add an item and quantity; pay and save. | Purchase is saved without a laundry queue entry; total is correct and stock decreases by the purchased quantity. |
| TX-03 | P1 | Staff is clocked in; at least two detergent/Downy products are in stock | Select multiple products, such as 5 Downy and 3 Ariel; review and save the order. | Each product has its own quantity; summary and total include both line items; each item’s stock decreases by its selected quantity. |
| TX-04 | P1 | Staff is clocked in; detergent inventory is available | In Drop Off workflow, select more than one detergent/Downy item and add a service. | Multiple selected products are included in the same transaction; configured service and item prices are used. |
| TX-05 | P1 | Washer is available; staff is clocked in | In Self Service, select a washer and add detergent/Downy products. | Detergent selector is visible; order total includes the current washer rate and each selected product. |
| TX-06 | P1 | Dryer is available; staff is clocked in | In Self Service, select only a dryer. | Detergent/Downy selector is hidden, and no detergent item is included in the summary or saved order. |
| TX-07 | P1 | Washer and dryer are available | Select both, then deselect the washer so only the dryer remains; select the washer again. | Detergent/Downy selector follows the current selection: visible with a washer, hidden for dryer-only. Hidden selections are not charged or submitted. |
| TX-08 | P1 | Washer and dryer are available; valid rates configured | Select multiple machines and select a valid dryer duration. | Each machine charge uses its configured size/type/time rate; order summary and saved total match the rates. |
| TX-09 | P1 | Machine has an active order or is unavailable | Try to select it for a new Self Service order. | Unavailable machine cannot be selected; save is prevented if no eligible machine is selected. |
| TX-10 | P1 | Stock quantity is lower than requested quantity | Add more units of an inventory product than are available and submit. | Transaction is rejected with a clear stock error; no partial order or stock deduction is saved. |
| TX-11 | P1 | Staff has prepared a valid transaction | Submit payment with cash below the amount due. | Confirmation remains disabled or submission is rejected; no transaction is saved. |
| TX-12 | P1 | Staff has prepared a valid transaction | Submit a valid transaction, then resubmit using the same payment token. | Exactly one order and one sale are recorded; duplicate submission does not charge or deduct stock twice. |
| TX-15 | P1 | Processing drop-off with no recorded actual machine use | Mark the order Ready for pickup, choose the actual machine(s), and submit; retry the same Ready action. | The first transition records each genuine use atomically, updates only the selected maintenance counters, and the repeated status request adds no use. No standalone machine-use workflow is required. |
| TX-13 | P2 | Staff has prepared an order with detergent and/or snacks | Review the payment summary and receipt. | Every selected product and quantity appears with its correct line amount; grand total and change are correct. |
| TX-14 | P1 | Staff has a service, detergent/Downy, or snack product selected | Change the order workflow or deselect the relevant items; then review total and save payload behavior. | Items from the inactive workflow are excluded; displayed total matches the items actually submitted. |

## Laundry processing, cancellation, and staff operations

| ID | Priority | Preconditions | Steps | Expected result |
|---|---|---|---|---|
| OPS-01 | P1 | A Drop Off order has been saved | Move order through Pending → Processing → Ready for pickup → Claimed. | Only valid forward transitions are accepted; status and history update after each step. |
| OPS-02 | P1 | Order is at a valid status | Try an invalid status transition or attempt to cancel through the status-change action. | Invalid transition is rejected; cancellation remains available only through the cancel workflow. |
| OPS-03 | P1 | Drop Off order is marked unpaid | Mark it ready, then collect payment when claiming it. | Order remains unpaid until collection; successful payment records the correct amount and releases the order. |
| OPS-04 | P1 | Active order contains inventory items or detergent | Cancel the order with a valid reason. | Order is archived as cancelled, the reason is retained, and all deducted inventory is returned once. |
| OPS-05 | P1 | Order is already claimed | Attempt to cancel it. | Cancellation is rejected; order and stock remain unchanged. |
| OPS-06 | P2 | Claimed orders exist | Open laundry history and search/browse records. | Claimed orders appear in history; active or unclaimed orders do not appear as completed history. |
| OPS-07 | P1 | Available basket exists | Assign basket to an open order, then try to assign it to another order. | Basket is marked in use for the first order and is not offered as available to a second order. |
| OPS-08 | P2 | Stock item exists | Archive part of its stock with a valid reason; try archiving more than the remaining quantity. | Valid archive movement is recorded; over-archive or zero quantity is rejected; archive history shows quantity and reason. |
| OPS-09 | P2 | Machine is not currently in use | Change availability to maintenance, then restore it to available. | Machine status updates and the machine cannot be picked while unavailable. |
| OPS-10 | P2 | Staff account is clocked out | Attempt to use customer and transaction operations after clock-out. | Staff duty-gated operations are blocked again. |

## Admin operations and reporting

| ID | Priority | Preconditions | Steps | Expected result |
|---|---|---|---|---|
| ADMIN-01 | P1 | Admin is signed in; activity and sales exist | Open Dashboard and filter by a date range. | Counts, activity, charts, and service mix reflect the selected date range. |
| ADMIN-02 | P1 | Admin is signed in | Export a report as CSV, then PDF; try an unsupported file type if available. | Supported files download with the expected report data and export audit record; unsupported type is rejected. |
| ADMIN-03 | P1 | Admin is signed in | Add a product category and inventory item with valid details. | Category/item is saved and appears in the relevant inventory and staff selectors. |
| ADMIN-04 | P1 | Inventory item exists | Edit the item’s details and on-hand quantity. | Changes persist; quantity changes are reflected in stock movement history. |
| ADMIN-05 | P1 | Inventory item has known stock | Add a stock receipt in multiple parts and confirm each part. | On-hand stock increases once per confirmed part and a stock movement is recorded for each receipt. |
| ADMIN-06 | P1 | Unstocked receipt exists | Void the receipt, then attempt to void a receipt already added to inventory. | Unstocked receipt can be voided with the matching expense handled; stocked receipt cannot be voided in a way that corrupts stock. |
| ADMIN-07 | P1 | Service exists | Change service price and mark it inactive; refresh staff transaction screen. | New price is used for future orders; inactive service is no longer offered to staff. |
| ADMIN-08 | P1 | Machine/rates are configurable | Add/edit a machine and set washer/dryer rates; try invalid or duplicate configurations. | Valid configuration persists and drives staff pricing; invalid/duplicate values are rejected. |
| ADMIN-09 | P1 | Pending user exists | Approve the user and verify staff access; reject another pending user with a reason. | Approved user is linked to the correct role; rejected user cannot access staff operations and rejection reason is retained. |
| ADMIN-10 | P1 | At least one bill exists | Record a partial payment, then pay the remaining balance. | Balance decreases accurately; each payment is recorded as an expense; bill status reflects outstanding/paid state. |
| ADMIN-11 | P2 | Admin is signed in | Add a one-off expense and void it; attempt to void a protected sale or stock row. | Expense is recorded and can be voided with an audit trail; protected entries cannot be removed through expense voiding. |
| ADMIN-12 | P2 | Admin is signed in; audit events exist | Open Activity Log, navigate pages, and review an event. | Events show correct actor/action/time and pagination does not duplicate or omit adjacent records. |
| ADMIN-13 | P1 | Staff and admin accounts exist | Call admin APIs as staff and staff APIs as a pending user. | Unauthorized role receives a forbidden/unauthenticated response; no protected data or mutation is returned. |

## Customer notifications and account settings

| ID | Priority | Preconditions | Steps | Expected result |
|---|---|---|---|---|
| EXTRA-01 | P2 | A Drop Off order is waiting for pickup and notification configuration is enabled | Open its signed notification link and opt in; try an altered/expired link. | Valid link permits the intended opt-in; invalid or expired signature is rejected. |
| EXTRA-02 | P2 | Signed-in user | Update profile details, change password, and update display/language preferences. | Valid changes persist after reload; invalid inputs are rejected with useful validation feedback. |
| EXTRA-03 | P2 | Low-stock item exists | Flag it from staff inventory and inspect admin alerts; attempt to flag an item that is not low. | Low-stock report appears once and resolves after restock; non-low item cannot be flagged. |
| EXTRA-04 | P2 | Staff and admin pages are available | Check dashboard and transaction screens at desktop and narrow/mobile widths. | Navigation, forms, selectors, modals, and tables remain readable and usable without obscured controls or horizontal clipping. |

## Existing automated coverage

### Machine maintenance additions — Dec 2, 2026

| ID | Preconditions | Steps | Expected result | Local result |
| --- | --- | --- | --- | --- |
| MAINT-01 | On-duty staff; washer and dryer at one remaining use | Save one paid self-service order using both | Each actual machine increments once and reaches zero; no negative counter | Passed |
| MAINT-02 | On-duty staff; machine with prior use | Record cleaning before due | Only that machine resets to 12; lifetime count and cleaning history remain | Passed |
| MAINT-03 | On-duty staff; Processing drop-off | Submit two explicit uses of the same washer, replay the same token, then submit one new use | First request increments by two; replay is rejected; new token increments by one; billing intervals do not participate | Passed |

| FIN-01 | One order and one unpaid order recorded yesterday; payment collected today; expense paid today | Filter Admin summary to today | Total sales is zero for today; cash received includes the release payment; outstanding is retained; paid expense and cash-less-expense reconcile | Passed locally |
| FIN-02 | On-duty Staff; Admin account; same paid-expense details | Save once, replay the same token, then save with a new token; view Admin summary | Replay is rejected, the distinct entry is retained, both entries retain Staff accountability, and paid expenses reconcile | Passed locally |

| MAINT-04 | Synthetic washer and dryer at two remaining uses | Record two real Staff self-service uses with both machines; record washer cleaning after it becomes due | One-use warning then Cleaning due appears independently; only cleaned washer resets to 12; history/accountability persist | Passed locally (orders #5/#6) |
| MAINT-05 | Due synthetic dryer | Open Admin Manage Machines and Full Summary CSV | Attention KPI/filter and CSV include the due machine | Passed locally after Dec 3 correction |
| INV-09 | Water stock at zero after controlled sale | Attempt one additional Water purchase and payment | Server rejects stock shortage; no order, finance row, or inventory movement is created | Passed locally |
| ADMIN-02 | Authenticated Admin; Dec 1–3 local UAT period | Download Full Summary CSV and inspect contents | Valid CSV, date range and totals reconcile with UI/MySQL; exact client layout remains pending | Passed locally / format pending |
| EXTRA-04 | Staff maintenance and Admin Finance screens | Inspect at 1920×1080, 768×1024, and 390×844 | No page overflow; required controls remain reachable. Staff cleaning actions are visible on mobile. | Passed locally |

The repository contains Pest feature tests for authentication, account approval, customer validation, attendance, transaction pricing, machine rates, cancellation, inventory, bills, alerts, history, and security hardening. Run the automated suite separately with:

```powershell
php artisan test --compact
```

Record the command exit code and test summary alongside manual execution results. A blocked test run is not a pass.

## Hosted UAT execution record — Nov 30, 2026

| Case(s) | Result | Evidence |
| --- | --- | --- |
| AUTH-02, AUTH-06 | Pass | Manual staff and owner sign-ins reached their role-specific dashboards. Staff direct navigation to `/admin` was rejected by redirection to the staff dashboard. |
| STAFF-01, STAFF-04, STAFF-05 | Pass | Clock-in unlocked operations; a controlled synthetic customer was saved. |
| TX-01, TX-11, TX-13 | Pass | Paid 6 kg drop-off with one Ariel item produced a PHP 130.00 receipt, zero change, and one-unit Ariel deduction. |
| OPS-01, OPS-03 | Pass | Controlled unpaid drop-off progressed Pending -> Processing -> Ready for pickup -> paid/claimed; cash was required before release. |
| ADMIN-01 | Pass | Owner dashboard and Sales & Summary rendered UAT sales, expense, net, active-laundry, low-stock, service-mix, and finance records. |
| ADMIN-03 | Pass | Hosted inventory displayed the configured product categories. |
| ADMIN-05 | Pass | A one-unit controlled Downy receipt was recorded and explicitly added to inventory; later TiDB read-only verification confirmed it. |
| ADMIN-02 | Blocked | CSV format was selected, but browser automation timed out before download/content verification. |
| TX-02 to TX-08, TX-10, TX-12, TX-14; OPS-02, OPS-04 to OPS-10; ADMIN-04, ADMIN-06 to ADMIN-13; EXTRA-01 to EXTRA-04 | Unverified | Not repeated or not reached before the browser-use interruption. Do not infer a pass from source or earlier local tests. |

## Disposable MySQL integrity execution — Dec 3, 2026

- Database target: `ssk_laundry_concurrency_validation` only, migrated through 25 forward migrations.
- Explicit preloaded-autoload Pest group: **7 passed, 39 assertions, exit 0**.
- Independent concurrent connection checks: two machine uses → lifetime 2 / remaining 10; competing one-unit stock deductions → exactly one success; competing bill payments → ₱60 posted / ₱40 remaining; duplicate-token race → one token and one finance row.
- Current full-suite capture remains inconclusive; it must not be reported as passed.

### Sequential recovery status — Dec 3, 2026

- Current passed individual files: `AccountApprovalTest`, `AdminModulesTest`, `AlertsAndHistoryTest`, `AuthenticationTest`, `EmailVerificationTest`, and `PasswordConfirmationTest` — 37 tests / 151 assertions total.
- `PasswordResetTest` was interrupted before producing a result. Its result and all later files remain unexecuted for current-suite purposes.

### Current suite recovery completion — Dec 3, 2026

- The interrupted file and every remaining test file subsequently completed under the single-runner method: **28 files, 138 tests, 577 assertions, all exit code 0**.
- Evidence root: `storage/logs/per-file-regression-recovery-2026-12-03/` (one text log/JUnit result per executed file where supported, plus consolidated `summary.tsv`).

## Normal database preparation status — Dec 3, 2026

- Backup and baseline were completed before any migration attempt. No normal-database migration was run: an earlier pending catalog-sync migration changes business catalog/pricing records and needs explicit business approval.

- Isolated validation confirms the two Dec 2 structural migrations function with MariaDB. Their normal-database application remains intentionally blocked by the earlier catalog migration's business-data effect, not by an unverified schema dependency.

- Explicit-path repeat validation in the disposable database returned `Nothing to migrate` and preserved archived Water Big at ₱20 / quantity 30. Its pending catalog migration proves this is not an acceptable normal migration-history solution.

## Catalog policy regression — Dec 3, 2026

- `SecurityHardeningTest`: 17 passed / 67 assertions after replacing automatic workbook synchronization coverage with migration no-op and explicit non-overwriting seeder coverage.

## Hosted schema synchronization record — Dec 3, 2026

| Check | Result | Evidence |
| --- | --- | --- |
| TiDB UAT identity / TLS | Passed | Active `ssk-laundry-uat` MySQL-compatible Starter instance verified through the authenticated console and encrypted Laravel connection. |
| Recovery checkpoint | Passed | TiDB Cloud automatic snapshot succeeded Dec 2 18:00 UTC and remains restorable through Dec 3 18:00 UTC. |
| Forward migrations | Passed | The two pending Dec 2 migrations completed; 25 migration rows now recorded. |
| Hosted record preservation | Passed | User, role, transaction, finance, inventory-item, machine, and reviewed catalog counts matched before/after migration. |
| Hosted application smoke test | Pending | Requires deployment of the finalized release commit and non-destructive post-deployment verification. |

## Hosted deployment smoke record — Dec 3, 2026

| Case | Result | Evidence |
| --- | --- | --- |
| DEPLOY-01: Render deployment of final UAT commit | Pass | Auto-deploy of `75d3675` succeeded; source revision matches branch head. |
| DEPLOY-02: HTTPS health and initialization | Pass | Render `/up` health checks returned 200 after Apache/PHP 8.2 startup; branded login renders without debug output. |
| DEPLOY-03: Admin UAT smoke | Pass | Dashboard, financial summary, machine maintenance, and CSV download were available under Admin session. |
| DEPLOY-04: Staff authorization smoke | Pass | Attendance-gated Staff controls rendered; direct Admin route redirected to Staff dashboard. |
| DEPLOY-05: Hosted CSV functional check | Pass / client format pending | 41-line Full Summary CSV downloaded with date range, period sales 330, and period expenses 664. Separate cash/release columns are not in this current format. |
- Full post-policy sequential suite: **28 files, 139 tests, 581 assertions, all exit code 0**. Evidence root: `storage/logs/per-file-regression-catalog-policy-2026-12-03/`.

## Final client-revision automated regression — Dec 3, 2026

- `FinancialReportingTest.php` + `SecurityHardeningTest.php`: **21 passed / 88 assertions**, including selected-report cutoff balance, later retrieval cash separation, basket-free drop-off, and invalid/unavailable basket rejection.
- Fresh complete per-file MariaDB suite: **28 files / 142 tests / 595 assertions**, all exit 0. Evidence: `storage/logs/per-file-regression-final-client-revisions-elevated-2026-12-03/summary.tsv` plus per-file logs and JUnit XML. It targets only `ssk_laundry_concurrency_validation`.
- Pending manual browser cases: authenticated Staff audio enable/test/status, triggered alert deduplication and resolution; authenticated Admin actual Full Summary CSV download/reconciliation; desktop/mobile optional-basket presentation. These are not represented as passed.

## Final client-revision browser follow-up — Dec 3, 2026

- **CSV-BR-01:** Pass. Authenticated Admin downloaded Full Summary CSV for 2026-11-27 through 2026-12-03. CASH SUMMARY and sections match the displayed finance cards and read-only isolated-UAT totals: 485 sales, 485 cash, 70 release collection (subset), 0 outstanding, 11 expenses, 474 cash less expenses.
- **BASKET-BR-01:** Pass. Authenticated on-duty Staff saw an empty optional basket field and Choose basket action in New transaction; no basket was auto-selected.
- **AUDIO-BR-01:** Partial pass. Normal Staff interaction enabled/resumed Web Audio and Test alert sound completed without console error; visual Cleaning Due fallback remained. Human-confirmed physical sound, fresh-warning deduplication/resolution, and actual-phone output remain pending.

- **AUDIO-BR-02:** Pass. A real Cleaning Due synthetic machine invoked the automatic alert path with saved opt-in; the browser showed enabled state and no console errors. Re-navigation did not display a duplicate notice. Staff-recorded cleaning reset the one affected machine to 12 remaining uses, preserved lifetime uses, and cleared the visual attention state. Tester confirmed audible playback on laptop and phone.
- **BASKET-LIFE-01:** Pass by consolidated evidence. Basket-free drop-off creation, unpaid lifecycle/payment on release, optional browser input presentation, assigned-basket holder/release behavior, and invalid/unavailable rejection are covered by the current final suite/browser check.

## Hosted consolidated-release smoke check — Dec 3, 2026

- **HOSTED-CSV-REV-01:** Pass. Authenticated Admin on `ssk-laundry-uat.onrender.com` downloaded the new Full Summary CSV. CASH SUMMARY and supporting sections agree with rendered figures: 330 sales, 350 cash, 70 retrieval (already included), 0 outstanding, 664 expenses, and -314 cash less expenses.
- **HOSTED-REV-01:** Pass. HTTPS health returned 200 and the served production asset included the CSV, optional basket, and maintenance-audio revision fingerprints. No hosted record was created or modified.

## Excel-inspired workflow refinement — Dec 3, 2026

- **TX-15:** Pass (automated). `MachineMaintenanceTest.php` confirms Processing → Ready with a genuine washer selection creates one usage association, increments lifetime usage once, changes remaining uses 12 → 11, and a repeated Ready request does not increment it. Module result: **5 tests / 29 assertions / exit 0**.
- **UI-WORKFLOW-01:** Pending manual local Staff UAT. Verify the compact New transaction screen at 1366×768, tablet, and mobile: optional basket remains collapsed until selected, products remain usable, notes stay optional, payment/receipt remain reachable, and the Ready confirmation replaces the former separate machine-use action.
- **EXP-WORKFLOW-01:** Pending manual local Staff UAT. Verify the compact paid-expense screen retains bill/standalone progressive disclosure, bill balance feedback, partial payment, local-date default, and receipt/reference optionality.

- **REG-WORKFLOW-01:** Pass. Fresh persistent per-file orchestration at `storage/logs/per-file-regression-excel-workflow-2026-12-03/summary.tsv` reports **28 files / 143 tests / 603 assertions / all exit code 0**, using only `ssk_laundry_concurrency_validation`. Each file has a durable log and JUnit XML; there are no failed or incomplete rows.

## MACHINE-PLAN-BR-01 — revised workflow (pending browser UAT)

1. In isolated Staff UAT, create a drop-off and select named machines and genuine use counts in **New transaction**.
2. Confirm creation leaves their lifetime and remaining-maintenance values unchanged.
3. Move it to Processing and then Ready. Confirm ordinary Ready has no machine picker and consumes the stored plans once.
4. Retry Ready and collect/release payment; counters must remain unchanged.
5. Before Ready on a second isolated order, use **Add/Correct machines**, save the same plan twice, and confirm one plan remains. Inspect desktop, 768×1024, and 390×844.

Automated complement: machine-focused tests passed **11 / 64**; current complete per-file regression passed **28 files / 144 tests / 605 assertions**. Browser result is pending because this runner cannot retain a local isolated port-8002 server.
