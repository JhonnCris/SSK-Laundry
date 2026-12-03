# SSK Laba Dami revision traceability

## Authoritative evidence

- Client revision brief supplied with this project.
- `SSK LAUNDRY - SEPTEMBER  2026.xlsx`: September self-service, drop-off, and summary sheets.

## Module disposition

| Module | Disposition | Reason |
| --- | --- | --- |
| Transactions and payments | Retain and simplify | Counter sales, drop-off orders, balances, receipts, and cancellation directly address duplicate and mismatched records. |
| Inventory and stock movements | Retain | Sales deduction, stock-in, losses, adjustments, and history address missing stock visibility. |
| Expenses and reports | Retain | Owner reporting must distinguish revenue, collections, expenses, and stock movements. |
| Customer and basket records | Retain | Supports drop-off identification and collection without duplicating transaction entry. |
| Machine progress/status monitoring | Remove | It requires ongoing staff attention without supporting the documented one-attendant workflow. Self-service sales retain their historical machine and price records only. |
| Machine rates and equipment setup | Retain | Needed to price self-service transactions and mark unavailable equipment, not to monitor live cycles. |
| Attendance | Requires clarification | Present implementation gates normal transactions behind clock-in; this may add workload beyond the client evidence. |

## Durable implementation decisions

- A self-service transaction is completed when paid at the counter. It is not added to the active laundry queue and does not reserve a machine or start a timer.
- Drop-off orders retain their simple pending, ready-for-pickup, and claimed lifecycle because it supports payment and collection tracking.
- Existing database structures and historical records remain intact. No destructive migrations are included.
- Revised local development uses an isolated `test_ssk_laba` database configuration, never the original database name.

## Validation commands

```powershell
php artisan test --compact tests/Feature/MachineRatesAndUnpaidTest.php
php artisan test --compact tests/Feature/StaffTransactionPricingTest.php
vendor/bin/pint --dirty --format agent
npm run build
```

## UAT traceability

| Requirement area | Manual UAT coverage | Reference |
| --- | --- | --- |
| Role access and staff workflow | Authentication, staff attendance, customers, transactions, processing | `TEST_CASES.md`: AUTH-01–08, STAFF-01–09, TX-01–14, OPS-01–10 |
| Inventory and receiving | Stock levels, receiving, movements, archived stock | `TEST_CASES.md`: ADMIN-03–06, OPS-08, EXTRA-03; `UAT_GUIDE.md` steps 4–5 |
| Expenses and reports | Expenses, bills, date filters, export | `TEST_CASES.md`: ADMIN-01–02, ADMIN-10–11; `UAT_GUIDE.md` step 5 |
| Learnability and contextual guidance | Independent task completion, error recovery, Help & guides | `UAT_GUIDE.md` learnability checks |
| Client observation and acceptance | Feedback, decisions, acceptance record | `UAT_FEEDBACK_FORM.md` |

## Hosted UAT evidence — Nov 30, 2026

| Requirement | Hosted evidence | Status |
| --- | --- | --- |
| Staff authentication and authorization | Manual staff login completed; direct `/admin` navigation returned to the staff dashboard. | Passed |
| Attendance gate | Customer and transaction controls were locked before clock-in and unlocked after an on-duty shift was recorded. | Passed; client policy decision remains open |
| Paid and unpaid drop-off | One paid and one unpaid synthetic drop-off were recorded. The unpaid order required cash collection before release. | Passed |
| Transaction/inventory integrity | Paid order reduced Ariel from 25 to 24; TiDB confirmed one income row per hosted UAT order. | Passed |
| Order lifecycle | Unpaid order advanced through Pending, Processing, Ready for pickup, then paid and claimed. | Passed |
| Owner reports and expenses | Hosted dashboard and Sales & Summary showed the UAT income and stock expense; Bills & Expenses showed rent, electricity, water, and tax bills. | Passed |
| Product categories | Owner inventory listed Consumable, Detergent, Snack/Drink, and Supply. | Passed |
| Stock receiving | Controlled receipt was saved then explicitly added to inventory; TiDB confirmed the receipt and quantity. | Passed |
| Damaged-stock handling | Owner archive control exposed Expired, Spoiled, and Damaged reasons. No stock was archived during this non-destructive run. | Control verified; execution unverified |
| Garment-level tracking exclusion | Tested drop-off workflow contained no garment-level fields. | Passed for hosted workflow |
| No active machine monitoring | Hosted active-laundry view used only order lifecycle statuses; no machine timer/progress screen was exercised. | Passed for hosted workflow |
| Titan/Giant machine rates; 38-minute wash; 10-minute drying; multiple machines | Implemented source rules found, but owner pricing and hosted self-service behavior were not completed before interruption. | Unverified hosted UAT |
| CSV matching the September workbook | Workbook is a daily aggregate matrix; current CSV is a labelled multi-section report. No agreed field mapping or downloaded-file review exists. | Client decision / unverified |

## Requirement override — Dec 2, 2026

- The former hosted-UAT checks for a fixed 38-minute washer duration and 10-minute dryer duration selection are **superseded** as operational-monitoring requirements. They are not passed or failed criteria.
- No active workflow may reintroduce machine timers, countdowns, start/end times, slots, reservations, completion estimates, or automatic completion detection.
- Existing dryer rate rows are minute-tiered. They require a separate client decision on whether to retain a minimal billing-tier selection or replace the price schedule; no replacement pricing rule will be inferred.
- Individual machine identity, Titan/Giant pricing, multiple-machine transactions, transaction usage history, and lifetime usage counts remain required.
- Tub-cleaning counters must apply only to client-confirmed machine types. The client has not confirmed whether dryers are in scope, so maintenance-counter implementation is blocked on that decision.

### Resolved maintenance scope — Dec 2, 2026

- Client confirmed all washers and dryers use the independent 12-use maintenance cycle.
- Implemented: individual lifetime usage, non-negative remaining-use counters, transaction-bound usage updates, deduplicated due/approaching notifications, and persistent manual-cleaning history.
- Pending validation: Staff maintenance UI/action, audible notification fallback, Admin maintenance report, concurrent transaction proof, and hosted migration/UAT.

### Local continuation — Dec 2, 2026

- **Drop-off actual machine usage:** one `transaction_machines` row continues to identify each physical machine, while `usage_count` records legitimate repeated uses. A submission token rejects accidental retry; dryer billing minutes do not affect use counts. Local feature regression passed; hosted UAT remains unverified.
- **Staff workflow:** the redundant standalone **Record machine use** action is removed. A Processing → Ready for pickup drop-off transition asks for actual machine selections and quantities only when no actual usage is already recorded. The same atomic status request records usage without changing charge, payment, retrieval, or machine runtime state.
- **Admin workflow:** Manage Machines now presents lifecycle counts/status and cleaning history (machine, accountable Staff member, completion time, and pre-cleaning remaining uses). Admin notification-specific browser validation remains pending.
- **Staff alerting:** The maintenance panel retains visual due/approaching state and displays a session-de-duplicated toast. A user-initiated optional sound cue avoids browser autoplay restrictions; visual state remains available if audio is unsupported or muted.

### Financial reporting revision — Dec 2, 2026

- **Sales versus cash:** Total sales follows the date an order is recorded. Cash received follows the finance payment date. A payment collected on release is separately visible but is never another sale.
- **Outstanding payments:** Non-cancelled unpaid drop-off orders are exposed to Admin with customer, order, laundry status, payment status, and balance. Browser UAT remains pending.

### Isolated local UAT evidence — Dec 3, 2026

| Requirement | Local evidence | Status |
| --- | --- | --- |
| Product stock safeguard | Water reached zero after Order #3; a further browser purchase was server-rejected with no extra transaction, finance row, or stock movement. | Implemented and verified |
| Machine usage and maintenance | Real Staff orders #5/#6 moved both synthetic machines through one-use warning and Cleaning due; washer cleaning reset only its cycle to 12 and preserved lifetime/history. | Implemented and verified |
| Maintenance notification/history | Staff persistent alert and optional sound control appeared; Admin showed warning and Staff-attributed cleaning history. Notification rows record one-use warnings and cleaning completion. Audible automatic playback remains permission-dependent and unverified. | Implemented; partially verified |
| Admin maintenance summary/export | Cleaning-due machines now count in Admin attention KPI/filter and the Full Summary CSV. | Implemented and verified |
| Financial reporting | Admin screen and MySQL reconcile sales/cash ₱485, release collections ₱70, expenses ₱11, cash less expenses ₱474, and no unpaid balance. | Implemented and verified |
| CSV functional export | Authenticated Admin downloaded a valid 38-row Full Summary CSV with reconciled figures and date range. Definitive client layout mapping remains pending. | Implemented and verified / format pending |
| Responsive UAT | Admin report and Staff maintenance screens have no page-level horizontal overflow at desktop, tablet, and mobile widths. Staff mobile maintenance actions are visible full-width controls. | Implemented and verified |

### Disposable MySQL integrity evidence — Dec 3, 2026

| Requirement | Evidence | Status |
| --- | --- | --- |
| Concurrent integrity | Independent MySQL connections protected machine counters, one-unit stock, bill balance, cleaning/use ordering, and duplicate submission tokens. | Implemented and verified in disposable MySQL |
| Current automated evidence | Explicit maintenance, expense, and financial group: 7 passed, 39 assertions, exit 0. | Partially verified |
| Full suite | Normal bootstrap is blocked by local PHP `is_readable()` behavior; fallback full-run attempts did not produce test cases or a final summary. | Environment blocked / not passed |

### Current recovery evidence — Dec 3, 2026

- Six single-file current runs account for 37 tests / 151 assertions with exit code 0. The remainder is unverified pending one-file recovery; do not substitute the historical suite result.
- PHP syntax, Pint, production Vite build, and diff checks passed after the latest source changes.

### Definitive current regression — Dec 3, 2026

- **138 tests / 577 assertions / 28 files / all exit code 0** through sequential, isolated single-file execution. Per-file logs and JUnit evidence are retained locally. This is current evidence; the 137/574 result remains historical only.

### Normal local migration safety — Dec 3, 2026

- `test_ssk_laba` backup and baseline checks completed. Migration is blocked pending business approval because an earlier pending catalog-sync migration changes product details/prices and archives duplicates before the required new schema migrations can run.

### Catalog migration decision — Dec 3, 2026

- Read-only assessment found one material existing-record change: Water Big #6 would move from archived ₱20 to active ₱30 while stock quantity 30 remains. Two zero-stock products would be added; no duplicate archival is currently triggered. This is a client catalog/pricing decision, not an application compatibility requirement.

### Migration-history strategy validation — Dec 3, 2026

- Explicit-path execution can apply the two Dec 2 structural migrations without catalog changes, but leaves the historical catalog migration pending; a later ordinary migration would still apply it. This is technically valid but operationally unsafe and is not approved for normal or hosted use.

### Final catalog policy and normal database — Dec 3, 2026

- The authorized historical migration is now a no-op; optional September workbook initialization is an explicit, non-overwriting seeder. Normal `test_ssk_laba` completed all 25 migrations with catalog and business-record preservation verified.
- Hosted update is required but blocked pending independently verified TiDB backup/recovery and migration status.

### Hosted schema synchronization — Dec 3, 2026

- **TiDB UAT safety:** Verified `ssk-laundry-uat` as the active MySQL-compatible Starter instance. A successful managed automatic snapshot is available through Dec 3 18:00 UTC; this is the recovery path before the forward migration.
- **Schema alignment:** The hosted UAT database now records all 25 migrations. The two additive maintenance/idempotency migrations completed successfully. Pre/post comparison preserved two users (one Admin, one Staff), three transactions, five finance rows, ten inventory items, three machines, and the existing hosted catalog rows.
- **Catalog policy:** The previously recorded historical catalog migration was not rerun. No September workbook seeder was executed and no hosted price, status, quantity, or product was reconciled from local data.

### Hosted deployment smoke evidence — Dec 3, 2026

| Requirement | Hosted evidence | Status |
| --- | --- | --- |
| Release deployment / HTTPS health | Render auto-deployed commit `75d3675`; build, Apache/PHP startup, and `/up` health checks passed. Public HTTPS login is available. | Passed |
| Admin authorization and reporting | Admin console rendered report separation for sales, cash, release collections, expenses, and net; no debug output. | Passed smoke check |
| Staff authorization / attendance gating | Staff dashboard rendered; restricted operational actions remained attendance-gated; direct `/admin` redirected to Staff. | Passed smoke check |
| Maintenance interface | Admin machine management rendered lifetime counts and remaining-use fields without live-machine monitoring. | Passed smoke check |
| Hosted CSV availability | Authenticated Admin downloaded a valid Full Summary CSV and its represented sales/expense values reconciled. | Passed; layout pending |

### Client revision consolidation — Dec 3, 2026

| Requirement | Current local evidence | Status |
| --- | --- | --- |
| Financial CSV separates sales, cash, retrieval payments, outstanding drop-off, expenses, and cash less expenses | Full Summary CSV implementation changed; cutoff calculation regression passed; workbook grouping inspected. | Implemented; browser download pending |
| Retrieval collections are not double-counted as sales or cash | Financial reporting tests cover later release collection and cutoff balance. | Verified automated |
| Audible maintenance alert is truthful under autoplay restrictions | Shared Web Audio context, explicit enable/test control, persisted opt-in, single-new-alert dedupe, and visible fallback implemented. | Implemented; physical playback pending |
| Basket assignment is optional | UI no longer preselects a basket; backend accepts omission and rejects invalid/unavailable supplied baskets. | Verified automated; browser pending |

### Final client-revision browser evidence — Dec 3, 2026

| Requirement | Current local evidence | Status |
| --- | --- | --- |
| Financial CSV separates the six confirmed values | Authenticated Admin downloaded the revised Full Summary CSV; its CASH SUMMARY and section rows reconcile to the Admin screen and read-only `ssk_laundry_final_validation` query (sales/cash/retrieval/outstanding/expenses/net = 485/485/70/0/11/474). | Implemented and verified locally |
| Retrieval cash is not double counted | The download labels retrieval cash as already included; the source/query and CSV agree that ₱70 is a subset of ₱485 cash, with no duplicate sale. | Implemented and verified locally |
| Basket assignment is optional in Staff UI | Authenticated on-duty Staff New transaction screen visibly shows optional basket label, blank field, and Choose basket action; focused automated coverage remains passing. | Implemented and verified locally |
| Audible maintenance warning | Authenticated Staff ordinary interaction resumed the Web Audio context, displayed Sound enabled/Test alert sound, and reported no console error; visual fallback was visible. Physical speaker output and actual-device/mobile confirmation remain manual. | Implemented; partial browser verification |

| Audible maintenance warning — final device/browser evidence | Laptop and phone test playback heard by tester. Actual Cleaning Due browser path reached enabled state without console errors, visual fallback persisted, unchanged signature avoided duplicate notice, and recorded cleaning cleared the alert/reset only that machine. | Implemented and verified locally; platform limitations documented |

### Consolidated UAT release — Dec 3, 2026

| Requirement | Hosted evidence | Status |
| --- | --- | --- |
| Consolidated revision deployment | Commit `62bd239` is the verified UAT branch head; served bundle matches revised CSV, basket, and audio implementation fingerprint. | Passed |
| Hosted financial CSV | Authenticated Admin downloaded revised Full Summary CSV; figures match Sales & Summary (330 sales / 350 cash / 70 release subset / 0 outstanding / 664 expenses / -314 cash less expenses). | Passed smoke check |

### Excel-inspired workflow refinement — Dec 3, 2026

| Requirement | Evidence | Status |
|---|---|---|
| Compact transaction recording workspace | Removed the misleading staged tracker; retained customer context, service/machine selection, visible product quantities, financial review, receipt, and existing pricing/inventory logic. Optional notes are disclosed only when needed. | Implemented; manual Staff browser check pending |
| Optional basket presentation | A blank default has a compact **Add basket (optional)** action; selected tags have clear Change/Remove controls. The existing nullable persistence and availability validation are unchanged. | Implemented; automated behavior remains passed; manual updated-layout check pending |
| Drop-off actual machine use at Ready transition | Focused regression verifies an actual machine use is stored atomically with Processing → Ready, decrements that machine exactly once, and a repeated Ready request does not increment again. | Implemented and verified (5 tests / 29 assertions module) |
| Simplified Staff paid expense | Existing-bill and standalone paid expense routes remain progressive-disclosure choices. Labels and amount/date grouping are simplified; balance, partial-payment, idempotency, attribution, and authorization remain unchanged. | Implemented; manual Staff browser check pending |

| Final combined automated regression | Fresh per-file MariaDB orchestration accounts for all 28 intended files: 143 tests, 603 assertions, all exit code 0; current compact-workflow revision. | Implemented and verified |
| Hosted schema preservation | Existing 25-migration TiDB schema was already compatible; no migration or data write was required for this release. | Passed |

### Corrected automated machine-use workflow — Dec 4, 2026

| Requirement | Evidence | Status |
|---|---|---|
| Individual machines and genuine physical uses recorded once during drop-off creation | New nullable `planned_usage_count` holds a plan per selected physical machine; actual `usage_count` remains zero until completion. | Implemented and automated-tested |
| Ordinary Ready does not repeat machine selection | Ready consumes the stored plan atomically and has no machine picker. | Implemented and automated-tested; browser pending |
| Exceptional correction does not create duplicate plans | Pre-Ready Add/Correct machines replaces unconsumed plans; repeated identical saves remain one plan. | Implemented and automated-tested |
| Maintenance updates once at completed operation | Ready consumption changes lifetime/remaining counters once; repeat Ready and release/payment do not consume again. | Implemented and automated-tested |
| Excel-inspired recording and compact expense UI | Built production assets; direct local browser confirmation is pending a persistent isolated UAT server. | Implemented; browser blocked |
