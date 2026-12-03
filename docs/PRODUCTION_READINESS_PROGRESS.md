# Production readiness checkpoint

## Completed and verified

- The revised workspace is isolated from the original project. The original logo remains byte-for-byte identical to its reference copy.
- Git safeguards exclude local environment files, UAT configuration, database exports, SQLite files, generated caches, logs, and dependencies.
- The project is published to the `release/preproduction-readiness` branch of <https://github.com/JhonnCris/SSK-Laundry>.
- Latest source commit before the runtime correction: `2b83fd46eb58e79d84a476f763ff9bd99f997ba2` (`Fix Render frontend dependency build`).
- GitHub Actions PHP 8.2 tests and linter completed successfully for the earlier application commit `f2c2d0cd3ba050df524d427a7f88cc7a0b0cbdaf`. On Nov 30, 2026, the `tests` and `linter` workflows for `ebead85` completed successfully; the tests workflow included the new Ubuntu Docker-image build step.
- TiDB Cloud UAT configuration exists only in ignored local `.env.uat`; it is not tracked by Git.
- TiDB DNS resolution, TLS negotiation, and Laravel MySQL connectivity were verified.
- The `ssk_laundry_uat` database existed empty before initialization. All 23 normal forward migrations now show as applied. No destructive migration command was used.
- Synthetic UAT records and dedicated owner/staff accounts were seeded. Account passwords are retained only in ignored local configuration.
- TiDB compatibility checks passed for foreign keys (29 present), `FOR UPDATE`, transaction rollback, inventory preservation after rollback, financial aggregation, and persistence across separate connections.
- The receipt-tracking migration now checks for existing columns/tables before creating them, making a retry safe after partially completed DDL.

## Remaining limitations

- Full browser/controller UAT against TiDB is still required for staff and owner workflows: sales, drop-off collection, stock receiving, expense entry, reports, CSV export, and mobile use.
- No Vercel deployment has been created or authorized.
- Local Pest execution was restored after the sandbox cache-write restriction was resolved; the GitHub Actions PHP 8.2 workflow had already passed.
- Rotate the UAT database password before wider access because early local connection diagnostics exposed connection metadata. No password was committed to Git.

## Hosting provider decision

Vercel Hobby was not used because its current terms restrict it to personal, non-commercial use. Render's free Docker web service is approved for this temporary UAT environment; it supports containerized PHP and managed TLS but spins down after 15 idle minutes and may restart.

## Render configuration status (pending deployment)

- Render's new-web-service form is prepared for `ssk-laundry-uat`, using the revised repository and `release/preproduction-readiness` branch, Docker runtime, Singapore region, and Free plan.
- Advanced settings are prepared with health check `/up`, repository-root build context, `Dockerfile`, no command override, and Auto-Deploy enabled. Render Free does not allow the pre-deploy command, so migrations cannot run automatically.
- The Docker image now explicitly installs `ca-certificates`; TiDB TLS uses `/etc/ssl/certs/ca-certificates.crt`.
- The Render service is Live at <https://ssk-laundry-uat.onrender.com>. Render deployment `dep-dc6bt6gjo6nc73dn1ln0` for `ebead85` succeeded after 32 seconds.
- Verified hosted checks: HTTPS `/up` returned HTTP 200; Laravel rendered the health response; the public homepage loaded with the established branding; and an unauthenticated request to `/dashboard` redirected to `/login` (HTTP 302). No hosted authenticated workflow, TiDB transaction, or session-persistence test has yet been recorded.
- `APP_URL` must be the exact Render-assigned HTTPS URL after service creation. Do not substitute a provisional value.
- Rotate the TiDB UAT password before deployment, then manually update the corresponding protected Render variable. Do not expose the replacement value in source control, logs, or documentation.

## Render build investigation

- The first Render deployment from `7a7f317` failed during the frontend `npm run build` step. The build log identified the root cause: `resources/css/app.css` imports Flux CSS from Composer's `vendor/livewire/flux` package, but the frontend Docker stage did not contain `vendor/`.
- The Dockerfile now installs production Composer dependencies in a dedicated `dependencies` stage and copies that stage's `vendor/` directory into both the frontend and final PHP stages. This preserves the existing Flux integration instead of removing its required stylesheet import.
- Local `npm run build` completed successfully with 49 transformed modules. Docker is not installed locally, so the Render rebuild is the required container-level verification.
- Render deployment `dep-dc6bcsa9lscs738ac030` from `2b83fd4` passed the former Vite stage and started Apache on port 10000, but `/up` returned HTTP 500. The displayed `Target class [view] does not exist` exception was a secondary error while Laravel attempted to render the original bootstrap failure.
- Root cause: the runtime creates the configured `/tmp/laravel-cache` directory as root, but Apache runs PHP as `www-data`. Laravel must write its services manifest at startup because the image intentionally excludes stale cache manifests; that write cannot succeed without ownership being transferred. In addition, the final Composer command suppressed package discovery, leaving the production image without the package manifest required to register Composer-provided packages.
- Implemented correction: the final image now runs Composer's normal post-autoload package discovery, copies the generated package manifest to the configured temporary cache path, and assigns both temporary Laravel cache and compiled-view directories to `www-data` before Apache starts. The change does not alter credentials, migrations, seeders, or UAT data.
- The GitHub Actions workflow now includes an Ubuntu Docker-image build step so the container build is independently checked before Render receives a deployment.
- Validation before push: Composer's production lock-file dry run completed, and `npm run build` completed with 49 transformed modules. The local Artisan bootstrap check remains blocked by the pre-existing local vendor/autoloader inconsistency; it was not repaired locally to preserve the development environment. The GitHub Actions Linux Docker build and the next Render deployment are the pending production-container validations.
- Render deployment `dep-dc6bsfbrjlhs739simhg` from `ce301f0` correctly reached Composer package discovery but failed during image build with `Please provide a valid cache path.` The failure is isolated to ordering: `.dockerignore` excludes `storage/framework`, while the Dockerfile created Laravel's compiled-view directory after Composer invoked `artisan package:discover`. The next minimal correction creates writable Laravel directories before package discovery. No environment-variable, credential, database, migration, or seeder change is required.
- Render deployment `dep-dc6bt6gjo6nc73dn1ln0` from `ebead85` confirmed the correction: the Linux Docker build, Composer package discovery, application startup, and Render `/up` health check completed successfully.

## Exact next steps for Render pre-production deployment

1. Rotate the TiDB UAT password and manually replace the protected Render database-password variable.
2. Obtain explicit confirmation to click **Deploy web service**. This creates the isolated UAT service and is not a production release.
3. Record the assigned HTTPS URL and manually set `APP_URL` to that exact URL; redeploy only if Render requires configuration changes to take effect.
4. Verify build and runtime logs, `/up`, HTTPS, TiDB TLS connection, sessions, authentication, and the non-destructive hosted UAT workflow checklist.
5. Monitor TiDB Starter storage and request-unit consumption weekly. Export encrypted synthetic-data backups before deleting the temporary instance; TiDB Starter deletion is not restorable.

## Scope guardrails

- Keep the original project and local `test_ssk_laba` database unchanged.
- Do not import real customers, transactions, workbook data, or production credentials.
- Do not enable paid TiDB resources, raise the zero-spend limit, merge the release branch, or deploy without explicit authorization.

## Hosted UAT milestone — Nov 30, 2026

### Completed Staff validation

- Authentication completed through manual credential entry; the staff account reached the hosted Staff Operations dashboard.
- Direct navigation to `/admin` as staff returned the user to the staff dashboard. Attendance gating initially kept customer and transaction operations locked; clock-in created one on-duty shift and unlocked those operations.
- A synthetic customer was created and persisted. A paid drop-off order was recorded with a 6 kg load, Wash with Dry service, and one Ariel item. Its receipt showed a total of PHP 130.00 and the visible Ariel stock decreased from 25 to 24.
- A second synthetic drop-off order was saved unpaid, advanced Pending -> Processing -> Ready for pickup, then collected and released for PHP 70.00. The order left the active queue after release.
- Reloading the hosted dashboard retained the authenticated staff identity and, after the normal data fetch completed, retained the open attendance state and active-order data.
- The hosted interface showed no garment-level entry fields in the tested drop-off workflow and no active machine timer/progress-monitoring workflow.

### Completed Owner validation before interruption

- Authentication completed through manual credential entry; the owner account reached the hosted Admin dashboard.
- Dashboard figures included the synthetic paid orders and showed active laundry, low-stock alerts, and selected-range reporting.
- Bills & Expenses displayed the configured rent, electricity, water, and tax bills. It also showed the existing one-off expense.
- Inventory displayed the configured Consumable, Detergent, Snack/Drink, and Supply categories, the Ariel sale movement, and the damaged/expired/spoiled archive controls.
- A controlled synthetic stock receipt for one Downy unit was recorded and added to inventory. TiDB subsequently confirmed `quantity_received=1`, `stocked_quantity=1`, a stock timestamp, and Downy on-hand quantity 5.
- Sales & Summary showed PHP 330.00 paid sales, PHP 664.00 expenses, and PHP -334.00 net for the displayed range, with the two hosted UAT income records and the stock-receipt expense visible in the finance activity.

### Persistence and integrity evidence

- Direct, TLS-protected read-only TiDB verification confirmed two verified UAT accounts, order 30001 as paid/pending with one income record, order 30002 as paid/claimed with one income record, and the controlled stock receipt fully added to inventory.
- No migration, reset, seeder rerun, account recreation, credential change, or destructive database operation occurred during this milestone.

### Interrupted and pending

- CSV export was opened and switched to CSV format, but browser automation timed out before a downloaded file and its contents could be verified. The reference September workbook is a daily aggregate matrix (wash, dry, and product columns), while the current CSV exporters use labelled, multi-section reports. The exact desired mapping is therefore a client decision; do not alter export structure without confirmation.
- The hosted Owner validation was interrupted by the Codex browser-use limit before a final export check, pricing/machine screen review, responsive layouts, contextual Help & guides, logout/back-button behavior, duplicate-submission/concurrent-operation checks, failed-request recovery, and restart persistence could be completed.
- Hosted self-service validation for Titan/Giant rates, fixed 38-minute washer duration, 10-minute dryer increments, and multiple selected washer/dryer quantities remains unverified in the browser. Source inspection confirms these rules are implemented, but it is not a hosted UAT pass.
- Hosted product-only sale remains unverified because available counter products showed zero stock. Damaged-stock handling was reviewed at the Owner control level but not executed against UAT stock to avoid unnecessary changes.

### Exact continuation

1. Re-open the hosted Owner session and verify Sales & Summary CSV download against an agreed client export layout.
2. Inspect Manage Pricing and create only controlled, non-destructive self-service test selections to verify Titan/Giant rates, one fixed 38-minute washer charge, permitted dryer intervals, and multiple-machine totals.
3. Complete narrow/mobile and tablet checks, contextual Help & guides checks, logout/back-button behavior, duplicate-submit protection, and restart persistence.
4. Record only new evidence in the UAT documents, then obtain actual client acceptance before any real-business release.

## Client requirement override — Dec 2, 2026

- Superseded: fixed washer-duration tracking, dryer operation-duration tracking, time slots, reservations, timers, estimated completion, and active machine-operation monitoring.
- Retained: individual machine selection, Titan/Giant billing, multiple-machine records, machine usage history, and lifetime usage counts.
- The current dryer price configuration is minute-tiered. Preserve only the smallest billing selection if the client confirms those tiers remain in use; do not treat it as run-time monitoring.
- Blocker before maintenance implementation: the client must identify which machine types require the 12-use tub-cleaning cycle. Dryers must not be included by assumption.

## Machine-maintenance implementation — Dec 2, 2026

- Client confirmed the 12-use policy applies to all washers and dryers.
- Added a forward-only migration for `machines.lifetime_usage_count`, `machines.remaining_maintenance_uses`, and immutable `machine_cleanings` history. Existing machine usage records seed lifetime counts only; each machine begins the new maintenance cycle at 12 remaining uses without claiming a historical cleaning event.
- A committed self-service transaction now increments each selected machine once, reduces that machine's counter without going below zero, and creates a deduplicated maintenance notification at one or zero remaining uses. Payment collection, retrieval, and reload do not run this update path.
- Added the authenticated, on-duty Staff endpoint for manual cleaning completion. It records the staff member, timestamp, and pre-cleaning count; resets only the maintenance counter to 12; retains lifetime count; clears the outstanding machine warning; and records a completion notification.
- Staff-facing duration wording was simplified: washer charges are shown per use and dryer minute tiers are labelled billing tiers. Existing server-side dryer billing validation remains until the client changes the pricing structure.
- Targeted PHP syntax checks and `npm run build` passed. Automated feature tests and hosted validation remain required before deployment; local Laravel/Pest execution was subsequently restored.
- Staff now has a single Machine cleaning navigation entry that lists every machine, lifetime uses, remaining maintenance uses, approaching/due status, and an immediate Record cleaning action. The action calls the authenticated on-duty endpoint and reloads the maintenance state after confirmation.
- Admin machine rows now expose the same lifetime/remaining-use state. Full Admin history and notification presentation remains pending.
- Added isolated-database maintenance feature coverage for all-machine self-service usage and early cleaning preservation. Execution is currently blocked because this local checkout has no `vendor/autoload.php`; the failure occurred before Laravel/Pest could bootstrap.
- Composer locked dependencies were restored successfully with `composer install --no-interaction --prefer-dist`; `vendor/autoload.php` is present and `php artisan about` boots Laravel 12.69.2.
- The new forward-only maintenance migration applied successfully through the complete migration chain on an isolated in-memory SQLite database. It did not touch local MySQL, TiDB, Render, or hosted UAT.
- The earlier PHPUnit/Pest bootstrap symptom was traced to denied writes to Laravel's cache directory in the local sandbox, not an inherent PHP 8.5 incompatibility. With normal local runtime writes approved, direct PHPUnit/Pest and `artisan test` execute successfully.
- Root cause resolved: the sandbox denied PHP writes to `bootstrap/cache`, causing Laravel package discovery to report the cache as unwritable. With ordinary local runtime writes approved, the test runner works under PHP 8.5. `MachineMaintenanceTest` passes (2 tests, 9 assertions); focused existing machine-rate/unpaid and cancellation regression tests pass (14 tests, 78 assertions).
- Added a guarded drop-off actual-machine-usage endpoint. It records machines only after a drop-off enters Processing or Ready for pickup, skips an already-associated machine for that transaction, updates the corresponding independent counters atomically, and is not invoked by order creation, payment collection, or retrieval. Staff UI wiring and direct feature coverage remain next.

## Local maintenance continuation — Dec 2, 2026

- Corrected the drop-off usage design after schema verification. `transaction_machines` deliberately retains one row per transaction and physical machine; the forward-only migration adds `usage_count` to represent explicit, genuine repeated uses without duplicating that historical association. Dryer billing tiers remain in `minutes` for pricing only and never create maintenance uses.
- Added `machine_usage_submissions`, keyed by a one-time client token. A replay receives HTTP 409 and cannot increment counters. A later, new token may validly add further uses of the same physical machine to the same transaction.
- Added Staff Active Laundry wiring: a Processing or Ready drop-off now offers **Record machine use**. Staff select actual completed machines and an explicit 1–12 use count; the form states that it does not affect the customer charge. It is unavailable for unpaid/pending creation, so machines are not counted before use.
- Isolated SQLite migration validation reran successfully through all 23 migrations, including the revised forward-only migration. `MachineMaintenanceTest` now passes **3 tests, 18 assertions**, covering self-service washer/dryer counting, early cleaning preservation, a repeated real drop-off use, and idempotent retry rejection. No MySQL/TiDB or hosted data was touched.
- Remaining next implementation: Admin cleaning-history/maintenance-notification presentation, Staff visual/audio notification behavior, then expanded concurrency/rollback coverage. Local MySQL/TiDB-specific migration validation remains unverified because no safe isolated local MySQL database has been identified; SQLite proof is not presented as MySQL/TiDB proof.
- Admin Manage Machines now includes a paginated **Cleaning history** table with completion time, machine, responsible Staff member, and the counter value before cleaning. The existing Admin machine rows remain the persistent approaching/due visual alert. Production frontend build passed (50 modules). The focused UI detector reported one pre-existing hidden supplier-invoice preview image without `src`; it is not part of machine maintenance and remains hidden until its own upload workflow assigns a local preview.
- Staff maintenance now provides a persistent in-page Cleaning alert plus a de-duplicated browser-session toast when a machine has one or zero uses remaining. An attendant may click **Play alert sound** to hear a short Web Audio cue; no audio auto-play or permission bypass is attempted, and the visible alert remains the fallback. Frontend build and the targeted three-test maintenance suite still pass.

## Financial reporting revision — Dec 2, 2026

- The Admin summary now separates **Total sales** (order date), **Cash received** (actual payment-collection date), **Customer payments due**, **Collected on release**, **Paid expenses**, and **Cash less expenses**. Release collections remain part of cash received and are not counted as a new sale.
- Added the outstanding-payment dataset for all non-cancelled unpaid orders, including customer, order, processing status, and amount. The summary UI provides a plain-language payable count and a filtered detail view.
- Finance date filters now use database-portable date comparisons. This corrected an SQLite finding where a date field was stored with a midnight time component; the same approach remains compatible with MySQL/TiDB date columns.
- `FinancialReportingTest` uses sales and release collection on separate synthetic dates, plus an unpaid order and expense. Focused financial plus maintenance validation passed: **4 tests, 25 assertions**. Production frontend build passed.
- Still pending: Staff expense entry route/UI with duplicate prevention; expanded maintenance concurrency/rollback coverage; authenticated browser validation; CSV downloaded-file reconciliation; full suite and safe isolated MySQL compatibility validation.

## Safe checkpoint — before Staff paid-expense batch (Dec 2, 2026)

- Completed local work is saved in the working tree. Most recent focused validation: `php artisan test --compact tests/Feature/FinancialReportingTest.php tests/Feature/MachineMaintenanceTest.php` — **4 passed, 25 assertions**; `vendor/bin/pint --dirty --format agent` — passed; production `npm run build` — passed.
- Current migration status: maintenance is represented by one forward-only migration validated only against isolated SQLite; no migration has been run against local persistent MySQL, hosted TiDB, or the original project in this continuation.
- Next batch: add a minimal Staff on-duty endpoint and Staff form for an already-paid expense, reuse `finance_transactions`, attach the authenticated Staff record, reject an exact accidental duplicate, and add a narrow feature test. No online payment, bill mutation, or hosted action is authorized.
- After that batch: run its targeted test plus the financial regression, then checkpoint before any further work.

## Staff paid-expense workflow — completed local batch (Dec 2, 2026)

- Implemented `StaffApiController::recordPaidExpense`, protected by existing Staff authorization and on-duty gating. It records only already-paid/confirmed expenses, uses the existing `finance_transactions` ledger, attaches the authenticated Staff record, and has no online-payment behavior.
- Added `POST /ajax/staff/expenses`, a concise Staff **Paid expense** panel, and `resources/js/staff/expenses.js`. Required fields are description, category, amount, and payment date; receipt/reference is optional. The UI gives clear duplicate/error feedback and does not expose Admin bill controls.
- Duplicate protection rejects an exact same-Staff, description, category, amount, payment-date, and reference combination with HTTP 409. This intentionally permits legitimate recurring expenses with a changed date or reference.
- Added `tests/Feature/StaffPaidExpenseTest.php`. Targeted `StaffPaidExpenseTest` plus `FinancialReportingTest` passed: **2 tests, 10 assertions**. PHP syntax checks and Pint passed. Production `npm run build` completed successfully with **51 modules transformed**; `git diff --check` found no whitespace errors (only Git's existing CRLF normalization notice for `docs/TEST_CASES.md`).
- Files in this batch: `app/Http/Controllers/StaffApiController.php`, `routes/web.php`, `resources/views/dashboard.blade.php`, `resources/js/staff/boot.js`, `resources/js/staff/expenses.js`, and `tests/Feature/StaffPaidExpenseTest.php`.
- Exact next action: confirm the frontend build result and run `git diff --check`; then inspect simplified transaction interactions before beginning another implementation batch. Do not rerun migrations. Remaining unexecuted items: expanded maintenance concurrency/rollback/notification coverage, CSV reconciliation, browser validation, isolated MySQL compatibility validation, and consolidated suite.

## Staff expense integrity follow-up — completed local batch (Dec 2, 2026)

- Replaced the initial content-based duplicate rule because it could incorrectly reject two genuine separately paid expenses with the same details. A new forward-only `expense_submission_tokens` migration provides one unique client token per request instead. Retry of the same token returns HTTP 409; a separately initiated expense with a new token is accepted.
- Isolated SQLite migration validation passed through all **24** migrations, including `2026_12_02_000002_create_expense_submission_tokens_table`. No persistent local database, TiDB, or hosted resource was touched. This remains SQLite-only evidence, not MySQL/TiDB proof.
- `StaffPaidExpenseTest` now verifies authenticated/on-duty Staff attribution, one replay rejection, one legitimate same-details/new-token acceptance, and Admin summary inclusion. Focused Staff-expense plus financial regression: **2 passed, 14 assertions**; Pint passed; diff whitespace check passed.
- Files added/changed in this follow-up: `database/migrations/2026_12_02_000002_create_expense_submission_tokens_table.php`, `app/Http/Controllers/StaffApiController.php`, `resources/js/staff/expenses.js`, and `tests/Feature/StaffPaidExpenseTest.php`.
- Next safe batch: inspect the Staff transaction form for a single confirmed simplification opportunity; do not start MySQL, browser, or full-suite operations until a new checkpoint is saved.

## Expense obligation boundary review — Dec 2, 2026

- Verified structure: Admin bill payments are `finance_transactions` linked by `bill_statement_id` and are bounded by the statement balance under a database transaction. Staff manual expenses are intentionally standalone ledger entries with no bill-statement association. Submission-token protection therefore prevents replay/concurrency duplication of the same Staff request but cannot safely infer that a free-form Staff expense and a bill payment represent one obligation; matching amount/date/category would reject legitimate separate payments.
- No unsafe heuristic was added. The remaining operational safeguard is to use Admin **Bills & Expenses** for an existing monthly bill and Staff **Paid expense** only for a standalone already-paid cost. Linking a Staff entry to an existing bill statement would require a deliberate client workflow decision (whether Staff may create/part-pay monthly obligations), so it remains a documented business-rule decision rather than a fabricated automatic match.
- A focused regression command was started for Staff expense, financial reporting, transaction pricing/unpaid flow, cancellation, and Admin modules. The captured execution output showed progress only and was interrupted before the test runner's final summary; do **not** treat it as passed. Exact resume command: `php artisan test --compact tests/Feature/StaffPaidExpenseTest.php tests/Feature/FinancialReportingTest.php tests/Feature/MachineRatesAndUnpaidTest.php tests/Feature/OrderCancellationTest.php tests/Feature/AdminModulesTest.php`.
- Next executable action: rerun that same focused regression to obtain its final result, then proceed with the narrow transaction simplicity review. No migration or persistent database operation is pending for this action.

## Staff existing-bill payment — backend completed (Dec 2, 2026)

- Implemented a shared `BillsApiController::recordExistingStatementPayment` helper. Admin and Staff payment paths now share the same locked-statement balance validation and finance-entry creation, avoiding duplicated financial business logic.
- Added `POST /ajax/staff/bill-statements/{statement}/payments`. It requires authenticated, on-duty Staff; records the Staff member, payment date, and existing `bill_statement_id`; prevents overpayment through the established locked statement check; and does not grant bill creation/edit/delete permissions.
- Targeted Staff bill/expense plus Admin modules regression: **16 passed, 95 assertions**. Pint and diff whitespace checks passed. Files changed: `app/Http/Controllers/BillsApiController.php`, `app/Http/Controllers/StaffApiController.php`, `routes/web.php`, and `tests/Feature/StaffPaidExpenseTest.php`.
- Remaining incomplete in this requirement: the Staff form still needs progressive-disclosure selection/display of existing unpaid bill statements and a submission token for retry-idempotency on bill-payment requests. Backend balance locking handles concurrent overpayment, but does not by itself label an exact replay as idempotent. This must be completed before browser validation.
- Migration status unchanged: the expense-token migration is SQLite-validated only; no persistent local MySQL, hosted TiDB, or original database migration was executed. Exact next action: expose existing unpaid bill statements in the Staff Paid Expense panel, then add a bill-payment retry token test.

## Staff existing-bill payment — completed local batch (Dec 2, 2026)

- Staff **Paid expense** now uses progressive disclosure: **Payment for an existing bill** shows only existing unpaid/partial statements with bill name, period, and remaining balance; **Other paid expense** retains the standalone form. The read-only options endpoint does not create, edit, or configure bill obligations.
- Existing-bill payments use the same `expense_submission_tokens` table as standalone expenses. Token lookup, locked balance validation, finance entry, and token insert execute in one outer transaction; a replay returns HTTP 409. Separate partial payments remain possible with a new token, subject to the existing remaining-balance limit.
- Added/updated files: `app/Http/Controllers/StaffApiController.php`, `routes/web.php`, `resources/views/dashboard.blade.php`, `resources/js/staff/expenses.js`, `resources/js/staff/boot.js`, and `tests/Feature/StaffPaidExpenseTest.php`.
- Validation: syntax checks passed; Pint fixed and passed; Staff bill/expense plus Admin modules regression **16 passed, 96 assertions**; production frontend build passed with **51 modules transformed**; diff whitespace check passed.
- Migration status: no migration added in this batch. Existing expense-token migration remains isolated-SQLite validated only. Next action: run the saved focused financial/transaction suite with final output, then inspect only confirmed Staff transaction-flow friction before another UI change.

## Focused transaction and financial regression — Dec 2, 2026

- Completed the previously interrupted focused suite with final output: `StaffPaidExpenseTest`, `FinancialReportingTest`, `MachineRatesAndUnpaidTest`, `OrderCancellationTest`, and `AdminModulesTest` — **31 passed, 181 assertions** in 20.56 seconds.
- This covers Staff standalone and existing-bill expenses, date-based finance metrics, paid/unpaid transaction flows, later collection, machine pricing/tier validation, cancellation, stock/receipt expense handling, and Admin modules. It is isolated-test-database evidence only.
- Next safe batch: narrow Staff transaction workflow inspection. Do not make a change unless a concrete extra interaction or confusing term is found; then run only affected tests and checkpoint before proceeding to maintenance concurrency/CSV/MySQL/browser work.

## Feature-freeze local validation checkpoint — Dec 2, 2026

- Feature freeze is active: no additional product feature or broad UI work was started. `git diff --check` remains clean apart from Git's pre-existing CRLF normalization notice for `docs/TEST_CASES.md`.
- Full `php artisan test --compact` was launched twice. The first process completed (no remaining PHP process), but the execution surface truncated the final test summary; the second summary-limited run likewise returned no final text. Do **not** classify either full-suite attempt as passed or failed. The targeted evidence remains valid: latest focused transaction/financial suite **31 passed, 181 assertions**; Staff bill/expense + Admin modules **16 passed, 96 assertions**.
- Local MySQL client discovery returned no available `mysql` executable. No safe isolated MySQL instance has been identified, so MySQL/TiDB migration/locking/concurrency validation remains blocked. SQLite-only migration evidence must not be generalized.
- Browser UAT remains pending manual authentication and a safe isolated dataset. CSV client-format reconciliation remains blocked by the missing definitive layout, although existing exporter behavior can still be checked in a later authenticated local session.
- Exact next executable action: run the full suite from a terminal that retains final output, then manually authenticate to the local application for browser UAT. Independently, inspect the existing export download in that session and compare its totals with the tested report data. Do not change code absent a reproduced defect.

## Final validation blocker checkpoint — Dec 2, 2026

- Definitive full-suite evidence remains blocked by the local runner/output boundary. `php artisan test --compact` was logged to `storage/logs/final-local-regression-2026-12-02.log`, but the process terminated after writing only a dot; a five-file feature-group run similarly showed completed test progress dots but no summary or post-command exit output. This is not recorded as a pass. Targeted suites with final summaries remain the valid automated evidence.
- Local MySQL assessment: `C:\xampp\mysql\bin\mysql.exe` exists, but service-manager access is denied and no running `mysqld`/`mariadbd` process was observable. Application DB settings are present but intentionally redacted; no separately named disposable database has been verified. No MySQL command, connection, database creation, or migration was attempted, preserving the existing development/original/hosted databases.
- Browser/CSV UAT remains actionable only after manual local authentication. Do not inspect passwords. Start the local service in a future session, provide its URL, request Staff login first, then use isolated test data and perform the download/reconciliation checks.
- Current feature-freeze status: no new product change was made in this validation phase. Last verified build: 51 modules transformed; last verified syntax/Pint/diff checks passed; latest focused regression: 31 passed / 181 assertions; latest Staff bill/expense/Admin regression: 16 passed / 96 assertions.
- Exact next actions: (1) run the full suite from an interactive local terminal that retains exit output and append its final summary to the validation log; (2) obtain manual Staff authentication at the locally served app, then perform browser UAT and CSV download verification; (3) if MySQL service access is explicitly authorized, verify an unused disposable database name before any state-changing command.

## Pre-MySQL validation checkpoint — Dec 2, 2026

- User explicitly authorized only `ssk_laundry_final_validation` for disposable local MySQL validation. Read-only Laravel/MariaDB checks confirmed host `127.0.0.1:3306` (localhost) is reachable and the named database does **not** exist. The normal configured database is `test_ssk_laba`; it was neither modified nor selected for validation.
- Next authorized action: create exactly `ssk_laundry_final_validation`, set per-command `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, and `DB_DATABASE=ssk_laundry_final_validation`, then run forward migrations. No reset/wipe command is authorized or needed.

## Isolated local MySQL migration validation — Dec 2, 2026

- Verified local MariaDB at `127.0.0.1:3306`; verified `ssk_laundry_final_validation` was absent; created exactly that user-authorized disposable database. The normal `test_ssk_laba`, original project, and hosted resources were not modified.
- Applied the entire forward-only chain successfully: **25 migrations** at batch 1, including both machine-maintenance and expense-submission-token migrations. `php artisan migrate:status` reports every migration as Ran.
- This proves the migration DDL executes on the available local MariaDB/MySQL-compatible server. Foreign-key, token uniqueness, transaction-locking, and concurrent-operation behavior still require explicit MySQL-targeted test execution; PHPUnit's normal configuration remains SQLite in-memory, so it must not be mislabeled as MySQL validation.
- Next action: start the local application with explicit `DB_DATABASE=ssk_laundry_final_validation`, request manual Staff login, then perform controlled browser UAT/CSV download testing against the disposable database. No migration reset or deletion is required.

## Local browser UAT handoff — Dec 2, 2026

- Local Laravel service is running and `/up` returned HTTP 200 at `http://127.0.0.1:8002`. It was started with process-local `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, and `DB_DATABASE=ssk_laundry_final_validation`; the normal environment configuration was not edited.
- Required user action: manually log in as the existing **Staff** account at `http://127.0.0.1:8002/login`. Do not create/reset accounts. After Staff validation, manual Admin login will be requested separately.
- Exact next action after login: use controlled synthetic records in the disposable MySQL database to validate Staff transactions, standalone and existing-bill expenses, machine use/cleaning, and CSV download before switching roles.

## Dedicated local UAT accounts — Dec 2, 2026

- Created only in `ssk_laundry_final_validation` after manual password entry through the local registration page. Passwords were not read, logged, documented, or changed by Codex.
- `local.uat.staff@ssk-laba.test` — role **staff**, linked Staff record present; purpose: Staff browser/UAT and future academic screenshots.
- `local.uat.owner@ssk-laba.test` — role **admin**; purpose: Admin/Owner browser/UAT and future academic screenshots.
- Both accounts were email-verified and role-assigned only in the disposable local validation database. No existing account, hosted user, role, password, original project, or normal local database record was changed.
- Next action: manually sign in as `local.uat.staff@ssk-laba.test` at `http://127.0.0.1:8002/login`, using the password just selected. Then continue Staff UAT with synthetic validation data; later use the Owner account for Admin UAT.

## Browser UAT checkpoint — Staff and Admin (Dec 2, 2026)

- Isolation evidence: the running local service remains at `http://127.0.0.1:8002`; read-only local MariaDB checks against `ssk_laundry_final_validation` found the dedicated Staff account, one Staff attendance row, and one Staff-recorded synthetic finance row. The normal `test_ssk_laba`, hosted TiDB, Render, and original project were not selected or modified.
- Verified as Staff: authenticated login; attendance gating; clock-in and reload persistence; unlocked navigation; standalone paid-expense entry; Staff attribution; logout; and the progressive-disclosure paid-expense screen. The empty isolated dataset correctly showed no selectable existing bill.
- Verified as Admin: authenticated dashboard navigation; the financial screen separates Total sales, Cash received, Customer payments due, Collected on release, Paid expenses, and Cash less expenses. The Staff synthetic `₱10.00` expense appeared once with the Staff name and reduced cash-less-expenses accordingly.
- Confirmed and corrected browser defect: the Staff **Machine cleaning** panel was nested inside the hidden Customers panel in `resources/views/dashboard.blade.php`, producing a blank workspace. The panel is now a sibling screen; production `npm run build` passed (51 modules). After reload, the panel renders its no-machine state correctly.
- Created only synthetic records in `ssk_laundry_final_validation` through the Admin UI: `UAT Washer 1` (Giant washer) and `UAT Dryer 1` (Titan dryer). Both begin at zero lifetime uses and twelve uses remaining. This permits the pending Staff transaction/maintenance test; no production-like machine record was changed.
- CSV: Admin export UI accepted a Full summary CSV selection. The local browser did not expose a newly saved file in `C:\Users\jhonn\Downloads`; no downloaded-file content or reconciliation is claimed. The older CSV files there are not evidence for this validation.
- Automated validation status: frontend build passed after the markup correction. `php artisan test --compact tests/Feature/MachineMaintenanceTest.php tests/Feature/StaffPaidExpenseTest.php` could not start because the runner reported it could not open `vendor/autoload.php`, despite the file being present immediately after; this is an unresolved runner/runtime issue and is not a failed application test result.
- Exact next action: use the current Admin session to create one synthetic bill statement if its UI permits, then switch to Staff for actual transaction, existing-bill-payment, machine-use, and cleaning browser checks. Independently diagnose the test-runner bootstrap inconsistency before rerunning the targeted tests or the full suite. Do not delete the validation database or its UAT accounts.

## Browser UAT checkpoint — maintenance and existing bill payment (Dec 2, 2026)

- Staff **Machine cleaning** now displayed the synthetic Giant washer and Titan dryer with independent `0` lifetime uses and `12 uses left` states. A deliberately early cleaning of `UAT Washer 1` succeeded and visibly confirmed that its remaining cycle reset to 12. This creates one synthetic cleaning-history record attributed to the authenticated Staff account; lifetime use remained 0.
- Staff **Payment for an existing bill** displayed eligible unpaid/partial bills with billing period and remaining balance. A synthetic `₱1.00` partial payment against the BIR rent-tax statement succeeded, with a unique UAT receipt reference, and the UI confirmed “Bill payment recorded.” This is browser evidence of the Staff-only payment path, separate from the prior `₱10.00` standalone expense.
- Admin Bill & Expenses showed existing monthly obligations, bills/paid/left amounts, and the Staff standalone expense. No Admin bill configuration, original record, or hosted data was changed; the one payment is confined to the disposable validation database.
- Still unverified in browser: actual self-service and drop-off transaction submission, individual/multiple machine use increments, warning-threshold notifications, duplicate-request feedback, payment on retrieval, product stock deductions, responsive breakpoints, and downloaded-file CSV reconciliation. Do not infer those from the completed API/targeted-test evidence.
- Recovery action: the Staff session is currently authenticated and on duty at `http://127.0.0.1:8002/dashboard`; continue with a synthetic customer/transaction only after checking the new transaction form can support a non-destructive isolated record. Then return to Admin to verify the partial bill balance, cleaning history, and financial summary. The local test-runner configuration bootstrap failure remains independently unresolved.

## Transaction-flow inspection checkpoint — Dec 2, 2026

- The authenticated Staff transaction screen was inspected against the isolated MySQL UAT dataset. It clearly presents drop-off/self-service choices, service pricing, optional supplies/products, and a disabled review step until a customer plus billable item is selected. Machine operating timers, reservations, and live-monitoring controls are absent.
- The form still uses a four-step review label and requires selection/creation of a synthetic customer before a transaction can be submitted. Inventory quantities in this isolated dataset are zero, so actual product-deduction testing requires a separate synthetic stock receipt; do not mistake the visible zero-stock controls for successful sales coverage.
- No transaction, product sale, stock movement, or machine-use increment was created in this inspection. The active Staff session is intentionally left open at the transaction screen for the next controlled record. Pending browser evidence remains: self-service/drop-off submission, multiple machine-use count, stock deduction, unpaid/release collection, maintenance threshold alert, Admin reconciliation of the partial bill/cleaning history, responsive layouts, and CSV downloaded-file contents.

## Paid self-service transaction UAT — Dec 2, 2026

- Added one synthetic customer and submitted exactly one paid self-service transaction through the authenticated Staff browser UI. The receipt showed **₱125.00** total/cash, **₱0.00** change, and one Giant washer (`₱65.00`) plus one Titan dryer (`₱60.00` billing tier). No operation duration, reservation, or live machine state was introduced.
- Read-only MariaDB reconciliation against `ssk_laundry_final_validation` confirmed transaction `#1` is `self_service`, `claimed`, `paid`, total/cash `125.00`, change `0.00`; it has exactly two machine associations with `usage_count = 1` each. `UAT Washer 1` and `UAT Dryer 1` each moved from lifetime `0` / remaining `12` to lifetime `1` / remaining `11`.
- The isolated finance ledger now has three rows (the prior standalone expense, the prior Staff bill partial payment, and this paid transaction). No duplicate transaction or extra machine-use record was found by the reconciliation query.
- Remaining browser work: unpaid drop-off plus payment/retrieval, product/stock movement (inventory is still zero), repeated genuine use and warning/overdue maintenance threshold, Admin cross-check after this transaction, responsive views, actual saved CSV contents. Do not claim those paths as verified.

## Unpaid drop-off lifecycle UAT — Dec 3, 2026

- Recovered the interrupted synthetic drop-off rather than recreating it. Read-only MariaDB evidence confirmed order `#2` as `drop_off`, initially created at `₱70.00`, then `processing`/`unpaid` with exactly one actual washer association and no premature machine use at order creation.
- Browser lifecycle completed: Processing → actual washer use → Ready for pickup → collect `₱70.00` → release. The UI reported `Paid and released` with `₱0.00` change, and the refreshed Active Laundry view has no active orders.
- Final database reconciliation: order `#2` is `claimed` / `paid`, cash `70.00`, change `0.00`; exactly one finance row totaling `70.00`; exactly one machine association totaling one use. Payment/retrieval did not add machine use. Counters remain Dryer lifetime `1` / remaining `11`; Washer lifetime `2` / remaining `10`.
- This verifies a later collection increases cash once without a second sale or machine use. Product/inventory validation remains pending because every existing synthetic stock item is at zero.
- Basket note: the browser form showed an empty basket field and the backend accepts an empty basket code; nonetheless the synthetic order submitted successfully and the receipt was produced. No basket fixture was created. The UI’s previously observed disabled-looking save control was visual state rather than a backend rejection. Treat mandatory basket assignment as unconfirmed client policy; do not change it without client direction.
- Exact next actions: create the minimum synthetic stock receipt only in the validation DB for one product-deduction case; then perform Admin reconciliation/CSV export, maintenance threshold fixture validation, responsive checks, and separate MySQL/full-runner validation.

## Product and inventory UAT — Dec 3, 2026

- Fixture preparation: only in `ssk_laundry_final_validation`, Water inventory item `#10` was set from 0 to 2 opening units directly to permit one controlled sale. This fixture operation is not represented as a production stock-receipt workflow.
- Browser evidence: Staff selected **Water × 2** at `₱20.00` each; the review and receipt showed `₱40.00` total, cash `₱40.00`, and zero change. Order `#3` persisted as paid/claimed.
- Read-only reconciliation: `transaction_items` contains item `#10`, quantity 2, unit price `20.00`; inventory fell from 2 to 0; one Staff-attributed `inventory_adjustments` row recorded `quantity_change = -2` for order `#3`; and exactly one `₱40.00` finance row exists. This proves pricing, quantity, inventory deduction, movement, persistence, and financial posting for the successful purchase.
- Insufficient-stock validation remains unverified as a browser rejection. The post-sale zero stock display prevents another Water quantity selection; do not claim server-side rejection coverage from that UI state alone. Duplicate request prevention remains covered by earlier targeted code/test evidence but was not re-driven in this browser sale.
- Next action: use an isolated near-threshold fixture for Washer/Dryer maintenance validation, then sign in as Admin for finance/cleaning-history/CSV checks. Retain all three synthetic orders and their UAT records.

## Zero-stock safeguard UAT — Dec 3, 2026

- Staff attempted one additional **Water × 1** counter purchase only after the completed product sale left Water at zero. The payment screen accepted the test cash amount, but the server rejected confirmation with the visible validation message: **“Not enough stock for Water (0 left).”**
- Read-only MariaDB reconciliation in `ssk_laundry_final_validation` confirmed the protected result: highest transaction remains `#3` and total transactions remain `3`; Water quantity remains `0`; there is still exactly one Water sale, one Water inventory adjustment, and zero finance entries for a transaction after `#3`.
- This closes the insufficient-stock browser safeguard without creating a negative balance, invalid transaction, inventory movement, or finance entry. The selector allowing a temporary quantity choice at zero stock is a minor UI affordance issue, but server-side integrity is intact; retain under feature freeze unless it demonstrably interferes with normal operations.
- Exact next action: prepare a near-threshold fixture for the two existing UAT machines strictly in the isolated database, then drive a real Staff machine-use/cleaning flow and later reconcile Admin notifications/history.

## Maintenance threshold UAT — Dec 3, 2026

- Controlled fixture preparation changed **only** `remaining_maintenance_uses` on the two synthetic machines from their current values to `2`; lifetime-use counters and prior history were deliberately preserved. This is fixture preparation, not historical data.
- Real Staff actions then created two paid self-service machine-use orders: `#5` and `#6`, each `₱125.00`, each with exactly one Giant-washer and one Titan-dryer association at `usage_count = 1`. Order `#5` crossed both machines from `2` to the one-use warning; the UI displayed a persistent “2 machines need cleaning attention” alert. Read-only MariaDB reconciliation confirmed Washer lifetime `3`/remaining `1` and Dryer lifetime `2`/remaining `1`.
- Order `#6` crossed each machine from one remaining use to zero. The actual Staff **Machine cleaning** page displayed both machines as **Cleaning due**, with independent lifetime counts (Washer `4`, Dryer `3`) and a persistent attention alert. No timer, reservation, or live-operation state was involved.
- Staff recorded actual cleaning for **UAT Washer 1**. The confirmation stated that remaining uses reset to `12`; the screen then showed Washer `4` lifetime uses / `12 uses left` and Dryer `3` lifetime uses / `Cleaning due`. MySQL history has the Staff record (`staff_id 1`) with `remaining_uses_before = 0`; the earlier controlled early-cleaning history remains intact. Cleaning history and lifetime counts were preserved.
- The optional **Play alert sound** action executed without browser-console errors. Audible playback and post-permission automatic playback cannot be objectively observed by automation, so this remains browser-permission-dependent and unverified rather than passed.
- Notification storage contains four records after these tests, but Admin notification presentation and cleaning-completion visibility still require Admin-browser validation. Refresh/idempotency and concurrent MySQL behavior also remain separate pending validation.
- Exact next action: manually authenticate the dedicated local Admin UAT account at `http://127.0.0.1:8002/login`, then reconcile finance/bills, maintenance history/notifications, and download CSV exports. Do not alter the isolated UAT records already created.

## Admin reconciliation and CSV UAT — Dec 3, 2026

- Admin authentication succeeded on the dedicated local UAT Owner account. The Dec 1–3 Admin summary and direct MySQL aggregation reconciled exactly: **Total sales ₱485.00**, **Cash received ₱485.00**, **Customer payments due ₱0.00**, **Collected on release ₱70.00** (included in cash, not another sale), **Paid expenses ₱11.00**, and **Cash less expenses ₱474.00**. The five synthetic paid/claimed orders and two Staff-attributed expense entries are visible in the report.
- Admin Machine Management verified the overdue dryer (`3` lifetime uses, **Cleaning due**) and the reset washer (`4` lifetime uses, `12 uses left`). Cleaning history shows both Staff-attributed washer cleaning records, including the latest completion at zero remaining uses.
- Confirmed and corrected a maintenance-summary defect: the Admin table correctly showed the due dryer, but the **Need attention** KPI and Full Summary CSV counted only `maintenance`/`out_of_service` operational status. `resources/js/staff/admin.js` and `app/Http/Controllers/AdminApiController.php` now also treat `remaining_maintenance_uses <= 1` as needing attention. The KPI visibly changed from `0` to `1`, and its filter returns the due dryer only.
- Added focused regression coverage in `tests/Feature/MachineMaintenanceTest.php` for an available machine at zero remaining uses appearing in the Admin attention metric. PHP syntax checks and `vendor/bin/pint --dirty --format agent` passed. The targeted Artisan test command again did not return a final result within the capture window, so it remains **inconclusive**, not passed.
- Functional CSV UAT passed: an authenticated Admin downloaded `ssk-full-summary-2026-12-01_to_2026-12-03 (1).csv`. It has a valid 38-row CSV structure with correct date range, five orders, sales `485`, expenses `11`, net `474`, Water `2` / `40`, and ten low-stock items. The initial export exposed the same `Machines attention = 0` defect; the regenerated download now correctly reports **Machines attention = 1**. Exact client-specific column ordering/format still awaits the definitive reference.
- Production frontend build passed after the Admin maintenance correction (`51` modules). No server, database schema, hosted resource, normal local database, or existing account was changed.
- Exact next action: complete responsive browser checks at the requested breakpoints, then address remaining safe local constraints: definitive Pest/PHPUnit output capture and MySQL concurrency/rollback require a separately authorized disposable automated-test database to avoid touching these preserved browser fixtures.

## Responsive and regression-runner evidence — Dec 3, 2026

- Admin responsive UAT passed for the Sales & Summary screen at **1920×1080**, **768×1024**, and **390×844**. DOM checks found no horizontal overflow at any width. At tablet size, the financial date controls, filter, export action, KPI cards, and navigation remained available. At mobile size, the collapsed menu, report controls, readable financial cards, and help control remained visible; no confirmed responsive defect was found.
- Definitive historical full-regression evidence was recovered from `storage/logs/final-local-regression-2026-12-02.log`: **137 passed, 574 assertions, exit code 0, 100.45 seconds**. This remains a baseline predating the latest Admin maintenance-summary correction.
- Current focused test execution is blocked by the local Windows PHP runtime rather than an application assertion. `vendor/autoload.php` exists, resolves, and can be read by `file_get_contents`, but PHP 8.5.12 reports `is_readable()` as `false` for it and even for `artisan`/`composer.json`; PHPUnit 11.5.56 consequently exits with `Cannot open bootstrap script ... vendor/autoload.php`. `open_basedir` is empty and the logged-in user has inherited FullControl ACL. The available PHP 8.2.12 backup has the same `is_readable()` result and an incompatible extension setup. Do not classify the new test as passed until this local PHP environment is repaired or a compatible runner is supplied.
- Exact next action: manually sign in as the existing dedicated Staff UAT account for the remaining representative Staff responsive/alert check. Separately, MySQL concurrency/rollback testing remains blocked because it requires a newly authorized, disposable automated-test database; the preserved `ssk_laundry_final_validation` browser fixtures must not be reset or concurrently stressed.

## Staff responsive maintenance correction — Dec 3, 2026

- Staff reauthentication succeeded. The due-dryer visual alert and **Play alert sound** control remain present; the page correctly shows Dryer `3` lifetime uses / **Cleaning due** and Washer `4` lifetime uses / `12 uses left`.
- Confirmed and corrected a mobile usability defect: at `390×844`, the generic table minimum width caused the cleaning action to fall outside the visible card. `resources/js/staff/maintenance.js` now identifies maintenance rows, and `resources/css/staff-adjustments.css` stacks only that panel’s mobile rows with labelled lifetime/status values and a full-width, minimum-44px cleaning action. No other table or workflow was redesigned.
- Revalidated Staff maintenance controls: no page-level horizontal overflow at `390×844` or `768×1024`; both cleaning actions are within the viewport. Desktop control availability had already been verified. `npm run build` passed (51 modules).
- Impeccable detector was run for the changed UI files. It reported only pre-existing unrelated side-border/layout-transition warnings elsewhere in `staff-adjustments.css`; no unrelated visual changes were made under feature freeze.
- Read-only local notification evidence: warning rows exist for both UAT machines at one use left; cleaning-completion rows exist for the Washer’s early and zero-use cleaning resets. Admin browser showed the due-machine warning and Staff-attributed cleaning history. Audible automatic alerts remain browser-permission-dependent and unverified.
- Current blockers: a separately authorized disposable MySQL automated-test database is needed for concurrency/rollback stress cases; PHPUnit/Pest is blocked by the local PHP `is_readable()` defect despite historical full-suite evidence. The temporary port-8002 service remains healthy; normal `.env` and `test_ssk_laba` remain unmodified.
- Exact next action: obtain explicit authorization for a separately named disposable MySQL automated-test database before concurrency/rollback testing, or conclude the local UAT checkpoint with those limitations. Do not modify the preserved browser-UAT database or normal local environment.

## Concurrency validation pre-checkpoint — Dec 3, 2026

- Explicit authorization received for the single disposable local database `ssk_laundry_concurrency_validation`. Read-only preflight confirmed MariaDB is local (`LAPTOP-ML1BB54B:3306`), no default database was selected, and that exact database name did not exist.
- The next operation is limited to creating and migrating only `ssk_laundry_concurrency_validation` using process-local environment variables. `test_ssk_laba`, `ssk_laundry_final_validation`, hosted TiDB, and all non-UAT records remain excluded from this work.

## Disposable MySQL migration checkpoint — Dec 3, 2026

- The authorized disposable database `ssk_laundry_concurrency_validation` was created on the verified local MariaDB host (`LAPTOP-ML1BB54B:3306`) and migrated through all **25** forward-only migrations using process-local testing configuration. It is distinct from `test_ssk_laba` and the preserved `ssk_laundry_final_validation` browser-UAT database.
- Next action: run targeted, actual multi-connection concurrency and rollback checks only against `ssk_laundry_concurrency_validation`; then record their evidence before attempting the current Pest/PHPUnit runner workaround. Do not reset, migrate, truncate, or delete either preserved database.

## Disposable MySQL concurrency validation — Dec 3, 2026

- All destructive work remained in `ssk_laundry_concurrency_validation`; the local server identity remains `LAPTOP-ML1BB54B:3306`. The database has all 25 forward migrations. `test_ssk_laba` and `ssk_laundry_final_validation` were listed but neither selected for a write operation.
- Actual overlapping independent MySQL connections validated row locking: two concurrent synthetic machine-use transactions produced exactly `lifetime_usage_count = 2` and `remaining_maintenance_uses = 10`; two concurrent deductions of one in-stock item returned row counts `1` and `0`, ending at zero stock (never negative).
- A concurrent cleaning/use test serialized correctly: cleaning a due machine then recording one use ended at lifetime `6`, remaining `11`, with exactly one cleaning-history row. Two concurrent `₱60` payments against a `₱100` synthetic bill posted row counts `1` and `0`, leaving exactly `₱60` paid and `₱40` remaining. A duplicate-token race left exactly one token and one associated finance row; the losing transaction produced MySQL unique-key error 1062 and did not leave a second financial row.
- Targeted application regression succeeded on this disposable MySQL database using the tested runner workaround: `C:\xampp\php\php.exe -d auto_prepend_file=vendor/autoload.php vendor/pestphp/pest/bin/pest --no-configuration --testdox ...` returned **7 passed, 39 assertions, exit code 0**. It covered maintenance counting/cleaning/attention/drop-off idempotency, Staff standalone expense and bounded bill payment idempotency/overpayment, and later-release financial separation. Evidence: `storage/logs/concurrency-targeted-2026-12-03.log`, `.exit.txt`, and `concurrency-targeted-junit.xml`.
- Current full-suite capture remains inconclusive. The normal PHPUnit configuration bootstrap still fails because PHP 8.5.12 reports workspace files unreadable through `is_readable()` despite successful direct reads. A direct no-configuration full-directory run and a spawned remainder-file run each emitted only the PHPUnit header and no exit summary/JUnit cases. They are saved as attempted evidence, not results. The workaround is verified for explicitly named files only; continue in small explicit non-overlapping file groups before claiming a current full-suite result.
- Exact next action: run remaining explicit test files in bounded groups through the preloaded-autoload workaround, then update final totals from actual group logs. Re-run Pint/build only if source changes. Preserve both validation databases.

## Final local readiness checkpoint — Dec 3, 2026

- Documentation was updated with the disposable-MySQL evidence. `git diff --check` completed with no whitespace error (only the existing CRLF normalization warning for `docs/TEST_CASES.md`). No source change was made during the concurrency-validation batch; the previously successful Pint and production-build results remain the latest source-validation evidence.
- Local readiness is strong for the browser-UAT paths, targeted MySQL integrity checks, financial reconciliation, functional CSV export, and responsive fixes. It is **not** production readiness or client acceptance.
- Remaining limitations: current complete regression-suite evidence is unavailable because this Windows PHP runtime reports `is_readable()` false for workspace files and the normal PHPUnit bootstrap cannot open `vendor/autoload.php`; direct no-configuration full-directory/remainder attempts emitted only headers. The explicitly named targeted group did run and passed. Automatic audible alert playback remains subject to browser permission and cannot be objectively heard by the automation. Exact client CSV column/layout mapping and basket-assignment policy remain pending client decisions.
- Preservation evidence: `test_ssk_laba`, `ssk_laundry_final_validation`, and `ssk_laundry_concurrency_validation` all exist locally. Destructive test work was restricted to the latter. Do not drop either validation database. The temporary port-8002 service and normal `.env` were not edited in this batch.
- Exact next action if additional automated proof is required: execute individual remaining test files (not a directory) using `C:\xampp\php\php.exe -d auto_prepend_file=vendor/autoload.php vendor/pestphp/pest/bin/pest --no-configuration --testdox <explicit-file-path>` with process-local `APP_ENV=testing` and the disposable database variables; record each file's exit/output before aggregating. First resolve why multi-file/directory invocations terminate after only the PHPUnit header.

## Regression recovery safety checkpoint — Dec 3, 2026

- The first three independently completed current files remain valid: `AccountApprovalTest` (6/10), `AdminModulesTest` (14/85), and `AlertsAndHistoryTest` (8/34): **28 tests, 129 assertions** total.
- A later overlapping foreground/background orchestration attempt invalidated the remainder results: logs show schema tables being dropped/created while other `RefreshDatabase` tests were starting (`migrations`/application-table missing errors and foreign-key creation failures). These are orchestration-environment failures, not classified as application defects. Do not aggregate any failed/incomplete rows from that attempt.
- Before resuming, ensure no PHP/PowerShell test process remains, reset only `ssk_laundry_concurrency_validation` (explicitly authorized disposable target), then run one sequential orchestrator. No preserved database may be reset.

## Sequential regression recovery — Dec 3, 2026

- Confirmed no active test process before resetting only `ssk_laundry_concurrency_validation`; `migrate:fresh --force --no-interaction` completed there and migration status returned all 25 migrations. The three preserved databases were not selected for this operation.
- A single sequential runner then completed six definitive individual files without overlap: `AccountApprovalTest` (6/10), `AdminModulesTest` (14/85), `AlertsAndHistoryTest` (8/34), `AuthenticationTest` (4/9), `EmailVerificationTest` (3/6), and `PasswordConfirmationTest` (3/7): **37 tests, 151 assertions**, all exit 0. Per-file logs and JUnit files are in `storage/logs/per-file-regression-recovery-2026-12-03/`.
- The runner stopped while starting `PasswordResetTest` without an output or JUnit result and without leaving a PHP/PowerShell process. This is an incomplete execution, not a test pass/failure. The local PHP environment remains unusually slow (Authentication took about 127 seconds) and process interruption behavior remains unresolved. Do not begin normal-database backup/migration or hosted synchronization until full current regression is recovered.
- Alert check: the Staff warning, Cleaning due status, persistent visual fallback, and user-triggered **Play alert sound** control are present. Clicking the control produced no console warnings/errors. Speaker output cannot be established by available browser automation; classify actual audible playback as pending manual confirmation. Manual procedure: sign in as Staff, open **Machine cleaning** with a warning/due machine, click **Play alert sound**, then confirm one audible cue; refresh and verify the visual alert remains without repeated notification rows.
- Exact safe next action: resume only `tests/Feature/Auth/PasswordResetTest.php` using the preloaded-autoload single-file command and append its result to the recovery summary; do not start another loop while any process exists. If it again terminates before output, record the runtime blocker and stop current-suite recovery rather than touching normal or hosted databases.

## Final local readiness-gate checkpoint — Dec 3, 2026

- Final static validation after the recovery attempt passed: PHP syntax for affected controllers and maintenance test, `vendor/bin/pint --dirty --format agent`, `npm run build` (51 modules), and `git diff --check`. The only diff output is the pre-existing CRLF normalization warning for `docs/TEST_CASES.md`.
- The readiness gate remains **not satisfied** solely because the current full test suite lacks complete definitive evidence. Consequently, no backup, migration, cache change, data check, or startup reconfiguration was performed against the normal local database, and no hosted/GitHub/Render/TiDB inspection or synchronization was started.
- Preserve all three named local databases. The next session resumes `PasswordResetTest` singly, then each remaining unaccounted file singly with the same disposable database and per-file log/JUnit capture. Only after every file has a definitive result may normal-database preparation be considered.

## Definitive current regression recovery — Dec 3, 2026

- The single-runner recovery is complete: all **28** intended test files passed individually against `ssk_laundry_concurrency_validation`, totaling **138 tests, 577 assertions**, all process exit code 0, in 606.58 seconds. Per-file text logs, 24 JUnit XML files, and `summary.tsv` are preserved in `storage/logs/per-file-regression-recovery-2026-12-03/`.
- Individual file execution preserves Pest/Laravel test isolation (`RefreshDatabase` where declared) but is not identical to a normal one-process full-suite command; it was necessary only because the local PHP runtime's `is_readable()` behavior prevents the configured bootstrap and directory/multi-file invocation from reporting reliable results. No file was double-counted; the first three completed files were carried forward exactly once.
- Readiness gate satisfied for safe normal-local environment preparation. Historical evidence remains separate: Dec 2 full suite was 137/574; it is not used as current evidence.
- Next action: verify the normal revised-project database configuration without printing credentials; back it up and validate its schema/count baseline before considering only pending forward migrations. Hosted synchronization remains conditional and must not begin until normal-local preparation completes.

## Normal local database pre-backup checkpoint — Dec 3, 2026

- Read-only configuration verification confirms the revised normal environment targets local MySQL database `test_ssk_laba`; MariaDB host identity is `LAPTOP-ML1BB54B:3306`. The database exists with 33 tables and 22 recorded migrations. Credentials were not displayed.
- Next operation is a non-destructive local dump of only `test_ssk_laba`, followed by read-only structural validation and baseline table counts. No validation database, hosted database, or original project will be selected.

## Normal local backup and migration review — Dec 3, 2026

- Backup completed and is Git-ignored: `storage/backups/test_ssk_laba-pre-migration-2026-12-03.sql` (54,178 bytes, 33 `CREATE TABLE` statements, 22 `INSERT` statements). Baseline retained: users 7, transactions 3, inventory items 11, machines 3, finance transactions 4. No restore was performed.
- Normal `test_ssk_laba` has 22 recorded migrations and three pending files. The two Dec 2 schema migrations are forward-only and were previously validated in isolated MySQL. However, the earlier pending `2026_11_02_054615_sync_priced_inventory_catalog_from_september_workbook` is not schema-only: it changes matching product categories/names/unit prices/status and archives duplicate-name inventory items.
- **Blocker:** applying normal `php artisan migrate` would first execute that catalog-sync migration, altering current business pricing/catalog data. Running later migrations out of order would leave an earlier migration pending and is not a safe release state. Client/business confirmation is required before this data-affecting migration can be applied. Therefore the normal database was not migrated or otherwise modified, and hosted inspection/synchronization has not started.
- Safe recovery: restore only if separately authorized using the saved dump; otherwise normal local data remains unchanged. Next action requiring user direction: approve/reject the catalog synchronization against `test_ssk_laba`, or provide a safe intended resolution for that pending migration. After that decision, rerun migration status, apply only approved forward migrations, verify record counts and startup, then assess hosted synchronization.

## Read-only catalog migration impact assessment — Dec 3, 2026

- Source review confirms `2026_11_02_054615_sync_priced_inventory_catalog_from_september_workbook` was introduced as a September-workbook catalog synchronization, not a structural prerequisite. It inserts categories if missing, normalizes matching product fields, creates missing listed products, and archives duplicate alias matches. It does not preserve an existing current price when its workbook value differs.
- `test_ssk_laba` comparison: Ariel #2, Downy #3, Zonrox #8, Zonrox big bottle #9, Supot transparent #10, and Supot blue #11 already match the migration's proposed category/unit/price/status. `Zonrox ColorSafe` does not exist and would be created at zero stock (`Detergent`, bottle, ₱10, active). `Water` does not exist and would be created at zero stock (`Snack/Drink`, bottle, ₱20, active). There are no alias/duplicate matches, so no existing product would be archived.
- Material change requiring a business decision: **Water Big #6** currently is `Snack/Drink`, bottle, **₱20**, **archived**, quantity **30**, with one inventory-movement row. The migration would change it to **₱30** and **active**. Its financial/transaction item history count is zero, but the stocked quantity makes the operational/pricing effect real. `Softdrinks #5` remains untouched (archived, quantity 40); all other current catalog rows are untouched or matching.
- The current normal catalog therefore cannot be assumed to be stale. Migration values are historical workbook values, not confirmed current client prices. The catalog migration is already recorded only in both isolated validation databases; hosted TiDB status has not been accessed because hosted work is conditional on safe normal-local preparation.
- Dependency review: Dec 2 maintenance migration adds only machine/use/history structures; Dec 2 expense-token migration adds only token/finance foreign-key structure. Neither references catalog rows, prices, categories, or the 2026-11 migration. Isolated MariaDB has all 25 migrations and successfully exercised both structural features, but Laravel's ordered migration ledger means applying only later migrations to normal data while leaving the earlier pending migration unrecorded would create an inconsistent history. No safe automatic strategy exists without either approving the catalog data change or introducing a separately authorized migration-history strategy.
- **Decision required:** approve the exact Water Big change (and two zero-stock product additions), reject catalog synchronization and authorize a new migration-history approach, or provide current catalog rules. Until then normal local migration, normal startup conversion, and hosted synchronization remain paused.

## Forward-only migration-strategy validation checkpoint — Dec 3, 2026

- Option 3 is authorized. The next isolated operation will reset only `ssk_laundry_concurrency_validation`, reproduce the normal database's 22-migration baseline, then invoke the two Dec 2 migrations by explicit path. This tests Laravel's technical capability and migration-ledger consequences without touching `test_ssk_laba`, the browser-UAT database, or hosted resources.
- This is not yet a proposed normal-database operation. No migration file, existing migration history, catalog value, or environment configuration will be modified during the strategy evaluation.

## Isolated forward-only strategy result — Dec 3, 2026

- In `ssk_laundry_concurrency_validation` only, Laravel was reset to the 22-migration baseline, a synthetic Water Big was set to archived / ₱20 / quantity 30, and the two Dec 2 structural migrations were run by explicit path. Both installed successfully; Water Big remained unchanged; their repeat invocation returned `Nothing to migrate`; both structural migration records exist and the 2026-11 catalog record remains absent.
- This proves the requested technical point: Laravel can execute later selected migration paths without executing an earlier pending file. It also proves why that is **not a safe normal strategy**: standard future `artisan migrate` still sees the 2026-11 catalog migration as pending and will apply the historical catalog update. Running later migrations by path would leave a non-monotonic migration ledger and does not prevent a later catalog overwrite.
- Fresh installs execute the historical catalog migration as part of the normal chain. The Dec 2 migrations have no source/data dependency on it, but migration-history continuity does. Isolated validation therefore establishes no compliant automatic route that both preserves the normal catalog and keeps the standard migration ledger consistent without changing the already-applied historical migration's behavior or its deployment policy.
- No normal/local hosted database or migration file was changed. The concurrency database remains a disposable validation environment in an intentionally out-of-order state; do not use it as a normal migration-history model.
- **Authorization blocker:** the only candidates now require a separate decision: (a) approve catalog migration behavior for normal/hosted data; or (b) approve a designed change to the historical migration/deployment policy, including its impact on environments where it is already recorded. Until one is explicitly approved, normal-local migration and hosted synchronization remain paused.

## Authorized catalog policy implementation — Dec 3, 2026

- Under explicit authorization, `2026_11_02_054615_sync_priced_inventory_catalog_from_september_workbook` was changed from a business-data synchronization to a documented no-op. Its identifier and normal Laravel execution remain intact; already-migrated environments do not re-execute it, while pending/fresh environments record it without changing catalog data.
- `SeptemberWorkbookCatalogSeeder` now holds the former workbook values as an intentionally invoked initializer. It only inserts missing exact/alias-unmatched products and categories; it never updates, reactivates, archives, reprices, renames, or changes stock for existing products. It is not included in normal migrations or automatically run anywhere.
- Isolated MariaDB Scenario A: normal migration chain from the 22-migration baseline preserved synthetic Water Big as archived / ₱20 / quantity 30, created neither Water nor Zonrox ColorSafe, installed both Dec 2 structural schema changes, recorded all 25 migrations, and a repeat normal migrate returned no work. Scenario B: fresh normal migration chain recorded 25 migrations with complete maintenance/token schema and no September-only Water, Water Big, or ColorSafe data. Scenario C compatibility is inherent in Laravel's migration ledger: environments with the historical record already present do not re-run the modified file; no such persistent environment was modified.
- Targeted `SecurityHardeningTest` passed **17 tests, 67 assertions, exit 0** with persistent log and JUnit evidence (`storage/logs/catalog-policy-security.*`). A fresh full per-file regression run has started only against `ssk_laundry_concurrency_validation`; do not touch normal or hosted databases until it completes.

## Normal migration pre-checkpoint — Dec 3, 2026

- Current policy-change regression is complete: **28 files, 139 tests, 581 assertions**, all exit 0; persistent evidence is in `storage/logs/per-file-regression-catalog-policy-2026-12-03/` (27 JUnit XML files plus final explicit OrderCancellation evidence). Syntax, Pint, production build, and diff check passed after the policy change.
- The existing normal backup remains structurally present and unchanged (`storage/backups/test_ssk_laba-pre-migration-2026-12-03.sql`, SHA-256 `DFB4814038FED18165DC880AD7EAB47A1D82F56D6E1EC6397CF1EB5B42E0CB4C`). Current normal baseline matches the backup-era counts: users 7, transactions 3, inventory items 11, machines 3, finance rows 4, income ₱134, expense ₱70; Water Big #6 remains archived / ₱20 / quantity 30.
- Next action is the authorized non-destructive normal `artisan migrate` chain against `test_ssk_laba`. The modified historical migration will record normally as a no-op; no seeder will be run.

## Normal local operational readiness — Dec 3, 2026

- Authorized normal migration completed against `test_ssk_laba`: the no-op historical catalog policy migration and both Dec 2 structural migrations ran normally; all **25** migrations are recorded. No seeder, reset, destructive command, or synthetic data was used.
- Post-migration preservation matches the pre-migration baseline: users 7, transactions 3, inventory items 11, machines 3, finance rows 4, income ₱134, expense ₱70. Water Big #6 remains archived / ₱20 / quantity 30; Water and Zonrox ColorSafe remain absent; no local UAT accounts exist in the normal database. Required maintenance columns and `machine_cleanings`, `machine_usage_submissions`, and `expense_submission_tokens` tables exist.
- Normal local service is healthy at `http://127.0.0.1:8000` (`/up` HTTP 200); the default connection is MySQL and Staff/Admin route definitions are available. Normal `.env` was preserved; no credential or account change was made. Both `ssk_laundry_final_validation` and `ssk_laundry_concurrency_validation` remain retained.

## Hosted synchronization assessment — Dec 3, 2026

- Local branch and origin default/target branch are `release/preproduction-readiness` at deployed commit `3327f18cc6fa395b5d105691f2ac84b6cc61cbda`; finalized local application changes are uncommitted and therefore are not hosted. Render UAT health at `https://ssk-laundry-uat.onrender.com/up` returned HTTPS HTTP 200.
- Hosted synchronization is necessary to expose finalized functionality, but is **paused**: current hosted TiDB identity/migration status and a safe backup/recovery mechanism have not been independently verified in this session. Do not commit, push, deploy, or migrate TiDB until those safety conditions are established and the intended diff is separated from unrelated PAPER assets, local backups, and test logs.
- Remaining non-blocking client/manual items: actual audible alert confirmation, definitive CSV column/layout mapping, basket-assignment policy, and client acceptance.

## Hosted UAT safety gate — Dec 3, 2026

- Verified the authenticated TiDB Cloud instance as **ssk-laundry-uat**, an active MySQL-compatible TiDB Cloud Starter instance in Singapore. The hosted application remains available at `https://ssk-laundry-uat.onrender.com`.
- TiDB Cloud’s Backup page shows a successful automatic snapshot at **2026-12-02 18:00:15 UTC**, recoverable until **2026-12-03 18:00:15 UTC**. This is the supported recovery point for the zero-cost Starter service; restore creates a separate instance and must be a deliberate recovery action. A local MariaDB `mysqldump` attempt was rejected by TiDB’s unsupported savepoint behavior; its incomplete local artifact was removed and is not treated as a backup.
- Read-only TLS inspection of `ssk_laundry_uat` confirmed 23 recorded migrations, two UAT accounts, 10 inventory items, 3 machines, and 5 finance rows. The historical September catalog migration is already recorded; hosted catalog values were not changed. Its existing `Water`, `Water Big`, and `Zonrox ColorSafe` rows remain as hosted data and must not be reconciled from local catalog data.
- The two pending migrations are only `2026_12_02_000001_add_machine_usage_maintenance` and `2026_12_02_000002_create_expense_submission_tokens_table`; their target tables/columns do not yet exist. TiDB 8.5.3 documentation confirms support for the migrations’ `ADD COLUMN ... AFTER` and foreign-key operations. Next action: take a final read-only baseline of roles/financial totals, then run only these forward migrations against the verified hosted UAT database before pushing the compatible application release.

## Hosted UAT schema alignment — Dec 3, 2026

- The verified TiDB UAT backup gate was satisfied through TiDB Cloud’s successful automatic snapshot (recoverable through Dec 3 18:00 UTC). No paid plan, paid backup, or new hosted resource was enabled.
- Only the two pending forward migrations were run against `ssk_laundry_uat`; both completed successfully and all **25** migrations are now recorded. The already-recorded historical catalog migration did not rerun, and `SeptemberWorkbookCatalogSeeder` was not invoked.
- Post-migration read-only comparison preserves the hosted baseline: 2 users (1 Admin, 1 Staff), 3 transactions, 5 finance rows, 10 inventory items, and 3 machines. Reviewed hosted catalog rows retain their pre-migration values. Maintenance and expense-token tables/columns now exist.
- The minimal staged release contains finalized application code, migrations, focused tests, built assets, and readiness documentation only. It excludes `.env.uat`, backups, regression logs, and the unrelated PAPER files/assets. Next action: commit and push the reviewed release to `release/preproduction-readiness`, then verify the single Render auto-deployment and perform non-destructive hosted smoke checks.

## Hosted UAT deployment and smoke checks — Dec 3, 2026

- Release commit `75d36754e42106eaac1eb5a13f797a4520d637fe` was pushed to `release/preproduction-readiness`. Render performed one auto-deployment, completed successfully in 54.2 seconds, and explicitly identifies that commit as its source. Build logs show the production Vite build, optimized Composer autoload, Apache/PHP 8.2 startup, and Render `/up` checks returning HTTP 200.
- Public smoke checks passed: `https://ssk-laundry-uat.onrender.com/up` responds successfully; the branded login screen renders without debug markers; unauthenticated `/dashboard` redirects to login. The service is a free instance and may cold-start after inactivity.
- Authenticated Admin smoke checks passed without modifying hosted records: dashboard, Sales & Summary, Inventory navigation, and machine-management panels render. The report correctly separates sales (`₱330`), cash received (`₱350`), collected on release (`₱70`, not a new sale), paid expenses (`₱664`), and cash less expenses (`-₱314`) for the existing hosted data. Machine maintenance shows 3 machines with lifetime/remaining-use fields and no live operation monitoring.
- Authenticated CSV smoke check passed: the Admin downloaded a valid 41-line Full Summary CSV. It reconciles the figures represented by that current format (period sales `330`, period expenses `664`) and the requested date range. The current format does not represent separate cash/release values; definitive column/layout mapping remains a client decision.
- Authenticated Staff smoke checks passed without creating new UAT transactions: Staff attendance gating is visible; transaction, paid-expense, and machine-cleaning actions lock until clock-in; a direct Admin route request redirects to the Staff dashboard. This confirms role restriction and operational simplicity. Existing dedicated hosted UAT data and credentials were not changed.
- Final hosted post-deployment TLS query confirms 25 migrations, 2 users, 3 transactions, 5 finance rows, 10 inventory items, and 3 machines—unchanged from the post-migration baseline. No local validation data was transferred.
- To avoid a second documentation-only Render build, this final hosted checkpoint is intentionally left as a local working-tree documentation update; code and deployment artifacts are already represented by the deployed commit. Pending client/manual decisions: browser-audible maintenance confirmation, definitive CSV layout, basket-assignment policy, and formal client acceptance.

## Targeted financial CSV and maintenance-audio revision — Dec 3, 2026 (pre-change checkpoint)

- Scope is local-only against the stable release baseline. No Git push, Render deployment, TiDB operation, normal-business database write, IT12, or IT14 document change is authorized for this batch.
- Read-only inspection selected the original client workbook `C:\Users\jhonn\Downloads\SSK LAUNDRY - SEPTEMBER  2026.xlsx` (the supplied spelling has one fewer space). It contains seven worksheets and is an operational multi-sheet ledger with merged daily grids, a separate `SUMMARY` sheet, formula totals, and a cash section that separately lists self service, drop-off payments received, collection from previous job, and total cash received. It is not directly representable as one flat CSV.
- Confirmed export gap: the current Full Summary CSV contains sales, expenses, and net only; the dashboard/API already calculate cash received, collection on release, outstanding balances, paid expenses, and cash less expenses. Confirmed audio gap: Staff warning uses a one-off Web Audio oscillator and returns success before `AudioContext` playback is actually resumed/allowed, so it cannot truthfully show enabled/blocked state or support a reliable opt-in for later alerts.
- Exact next action: implement the smallest report-data/export and Staff maintenance-audio changes, add focused tests, then run targeted Pest, Pint, Vite build, and isolated browser technical checks. Preserve all existing financial, maintenance, and catalog behavior.

## Targeted CSV and audible-alert implementation checkpoint — Dec 3, 2026

- Implemented locally only; no normal-business database, validation database, hosted TiDB, Render, GitHub, or deployment state was changed. The isolated browser UAT target remains `http://127.0.0.1:8002` and must be preserved.
- Financial report changes: `AdminApiController::bootstrap()` now calculates **Outstanding Unpaid Drop-Off** as the balance at the selected report cutoff (order total less linked income recorded through that date), so a later release payment cannot rewrite a prior period's balance. `reportData()` now includes ordered product lines for CSV details. The Full Summary CSV was reorganized around the client workbook convention: cash-summary section; separate self-service, drop-off, retrieval-payment, paid-expense, outstanding-balance, and daily-total sections. It shows Total Sales, Total Cash Received, Payments Received Upon Retrieval (explicitly a subset), Paid Expenses, and Cash Received Less Paid Expenses without double counting retrieval payments.
- Audio changes: `resources/js/staff/maintenance.js` now uses a shared Web Audio context, waits for `resume()` before declaring playback successful, provides an explicit **Enable sound/Test alert sound** Staff action, persists a successful opt-in, attempts one short sound only for a new machine-alert signature, and truthfully shows enabled/pending/blocked/unavailable state while retaining the visual alert. The implementation uses synthesized Web Audio rather than a downloaded audio file, so there is no separate audio-resource-load failure path.
- Confirmed defect corrected: SQLite rejected the first cutoff query because it used `HAVING` on a non-aggregate outer query. It was changed to an equivalent portable `WHERE` expression. Targeted `FinancialReportingTest.php` then passed: **2 tests, 12 assertions, exit 0**, using an in-memory isolated test database. The initial test invocation was stopped before test execution because it inherited the normal local MySQL target; no normal data was modified.
- Completed checks after the targeted code change: PHP syntax (`AdminApiController.php`), `vendor/bin/pint --dirty --format agent`, `npm run build` (51 modules), and `git diff --check` all passed. The only diff warning is the pre-existing CRLF normalization notice for `docs/TEST_CASES.md`.
- Modified files in this batch: `app/Http/Controllers/AdminApiController.php`, `resources/js/staff/admin.js`, `resources/js/staff/maintenance.js`, `tests/Feature/FinancialReportingTest.php`, and this checkpoint. Existing uncommitted readiness/traceability/test/UAT docs and unrelated PAPER files/assets remain preserved.
- Pending browser checks (do not represent as passed): reload of the existing local Staff UAT tab at port 8002 expired its session. After manual Staff sign-in, verify the new visible audio status and enable/test control; capture browser console output; verify a new maintenance-warning signature performs a playback attempt only once, visual fallback remains, and no audio exception is logged. Then sign in as Admin if needed, download the actual Full Summary CSV, inspect headers/sections/escaping/date totals, and reconcile it against the on-screen report and isolated records. Actual physical speaker output remains manual confirmation even if browser playback invocation succeeds. Mobile viewport emulation is layout-only and not proof of mobile audio output.
- Workbook evidence retained: `C:\Users\jhonn\Downloads\SSK LAUNDRY - SEPTEMBER  2026.xlsx` is a seven-sheet operational ledger (merged daily grids, separate SUMMARY/formulas, and cash/previous-job collection sections), so one CSV cannot reproduce its sheet layout or formulas. Current CSV follows its grouping and familiar cash terminology as closely as a flat file permits. Do not import workbook catalog/pricing data.
- Exact next executable action: wait for the user to complete the already requested manual Staff authentication at `http://127.0.0.1:8002/login`; then continue only the pending isolated browser CSV/audio technical checks and update this checkpoint before any further scope. Do not start new tests, migrations, commits, pushes, or deployments until that work is complete and sufficient usage is available.

## CSV, audible-alert, and optional-basket consolidation — Dec 3, 2026

- Optional basket policy is implemented locally: no basket is preselected after bootstrap or form reset; the Drop-off label and Filipino translation state that basket assignment is optional; a supplied basket must now exist and be available, while an omitted basket remains valid. No migration was needed because `basket_tag_id` is already nullable.
- Added focused coverage for basket-free drop-off and invalid/unavailable basket selections. Combined targeted regression passed: **21 tests, 88 assertions, exit 0** (FinancialReporting + SecurityHardening, isolated in-memory test configuration).
- Fresh definitive per-file regression against only `ssk_laundry_concurrency_validation` passed: **28 files, 142 tests, 595 assertions, all exit 0**. Persistent per-file logs/JUnit XML and `summary.tsv` are in `storage/logs/per-file-regression-final-client-revisions-elevated-2026-12-03/`. The earlier sandbox-blocked MariaDB run is invalid environmental output and is not part of this result.
- Current code checks passed: PHP syntax for both changed controllers, Pint, Vite production build (51 modules), and diff check. No normal or hosted database operation, commit, push, or deployment has occurred in this revision.
- Browser validation remains deliberately incomplete: the local Staff session at port 8002 is authenticated but attendance-gated. A clock-in confirmation did not update the UI and subsequently reported a page-expired response after a stale session; no console error was emitted. This is an isolated-session/CSRF blocker, not evidence that audio or CSV failed. Do not mark physical sound, actual CSV download, mobile audio, or basket UI browser behavior as passed until a fresh on-duty Staff/Admin session is available.
- Exact next action: manually sign in again at `http://127.0.0.1:8002/login`, clock in on the Attendance screen, and keep the tab open; then verify Staff sound enablement and Admin actual CSV download before considering a remote synchronization.

## Local browser continuation — Dec 3, 2026

- The preserved isolated Staff UAT session at `http://127.0.0.1:8002` was refreshed after `artisan view:clear`; the Staff account is authenticated and on duty. The actual New transaction screen now visibly shows **“Basket Tag — Optional for drop-off”**, an empty basket field, and **“Choose basket”**. This confirms the corrected Staff interface loads from the refreshed view and does not preselect a basket.
- Technical audio verification completed in the authenticated Staff Machine cleaning interface: ordinary Staff interaction enabled the shared Web Audio context, the UI accurately changed to **Sound enabled / Test alert sound**, a test playback invocation completed without browser-console errors, and the existing Cleaning Due visual alert remained visible. This verifies browser permission/resume handling and the accessible visual fallback, but does not prove a physical speaker was audible.
- Still pending and deliberately unclaimed: Admin-authenticated actual Full Summary CSV download/reconciliation; an actual newly generated warning state through the browser to observe alert deduplication/resolution; physical laptop and phone audio confirmation; and actual-device mobile audio validation. No local data, migrations, commit, push, deployment, or hosted resource was changed during this continuation.
- Exact next action: preserve the Staff tab, then use a manually authenticated Admin UAT session to download and inspect the Full Summary CSV against the isolated report and records. Afterwards perform the short physical-audio check; do not begin hosted synchronization until those local validation results are recorded.

## Local financial CSV verification — Dec 3, 2026

- An authenticated Admin generated and downloaded `ssk-full-summary-2026-11-27_to_2026-12-03 (1).csv` from the isolated local UAT application. The actual file contains the revised flat-CSV structure: CASH SUMMARY; SELF SERVICE; DROP OFF; PAYMENTS RECEIVED UPON RETRIEVAL; PAID EXPENSES; OUTSTANDING UNPAID DROP-OFF; and DAILY TOTALS. The separate retrieval-payment line explicitly says it is already included in total cash received.
- Reconciliation passed for the selected range. The Admin screen, the downloaded CSV, and a read-only query explicitly targeting `ssk_laundry_final_validation` agree: Total Sales **₱485**, Total Cash Received **₱485**, Payments Received Upon Retrieval **₱70**, Outstanding Unpaid Drop-Off **₱0**, Paid Expenses **₱11**, and Cash Received Less Paid Expenses **₱474**. The ₱70 release payment appears once in cash received and separately as its non-additive subset; it does not create another sale.
- CSV formula escaping, quoted date-range/export metadata, date filtering, authorization, and section/record completeness were exercised through the actual Admin download. It follows the familiar cash grouping from the seven-sheet September workbook while correctly documenting that a single CSV cannot reproduce its merged multi-sheet/formula layout. Exact client column ordering beyond this flat-file representation remains pending client confirmation.
- No source code, migration, normal-business database, hosted service, TiDB record, Git commit, or deployment changed during browser CSV validation. Remaining local validation is limited to physical laptop/phone confirmation of the technically verified Staff maintenance sound and optional actual-device alert triggering; do not begin hosted synchronization until that status is deliberately resolved.

## Final local client-revision verification — Dec 3, 2026

- Physical audio confirmation was supplied by the tester: **laptop heard** and **phone heard**. This confirms the explicit Staff playback control on the target devices; it does not imply guaranteed sound when a browser/device is muted, closed, locked, or suspended.
- Actual Staff warning-path check passed in `ssk_laundry_final_validation`: an existing Cleaning Due synthetic machine loaded through Machine cleaning with persisted opt-in, invoked the automatic warning path, reached Sound enabled status, and produced no browser-console errors. A subsequent navigation did not display a duplicate warning notice for the unchanged machine/remaining-use signature. The visual warning remained present independently of sound.
- Manual synthetic cleaning then passed through the actual Staff interface: confirmation named the machine, remaining uses reset from zero to **12**, lifetime use remained **3**, and the maintenance attention badge/alert cleared. This confirms warning resolution and cleaning accountability flow without changing normal or hosted records.
- Basket lifecycle confidence is final: the current 142-test/595-assertion suite includes both basket-free drop-off creation and the independent unpaid drop-off lifecycle (pending → processing → ready → paid on release → claimed), while the browser confirms the optional input presentation. Selected-basket holder/release and invalid/unavailable basket rejection remain covered by SecurityHardening tests. No code changed after the 142-test final revision run.
- Next action: final read-only local health/diff checks, then prepare a reviewed consolidated UAT release commit. Before remote action, preserve unrelated PAPER files/assets, logs, backups, and credentials; TiDB migration is not expected because the existing hosted schema already has all 25 migrations.
