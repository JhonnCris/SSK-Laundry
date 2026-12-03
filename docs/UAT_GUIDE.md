# SSK Laba Dami UAT guide

## Purpose and safety

Use only the isolated local application at `http://127.0.0.1:8001` and the `test_ssk_laba` database. Use the supplied UAT accounts and synthetic records only. Do not send emails, SMS, or notifications during UAT.

## Demonstration access

The UAT facilitator provides separate local Owner and Staff account credentials privately at the start of the session. Change or delete these accounts after client UAT.

## Recommended client sequence

1. Sign in as Staff. Confirm the role-specific menu and open the `?` Help & guides button.
2. Clock in, find or add a test customer, then record one paid drop-off transaction and one product sale.
3. In Active Laundry, move only the drop-off order through Processing, Ready for pickup, and Claimed. Confirm that an unpaid drop-off cannot be released before payment.
4. Sign in as Owner. In Stock Receiving, record a supplier delivery and add it to inventory. Check the movement history and low-stock alerts.
5. Record a one-time expense. In Sales & Summary, filter the test date and confirm sales, expenses, and net amount. Export CSV or PDF.
6. Open the `?` Help & guides button at desktop and phone widths. Ask the tester to complete one familiar task without opening help, then one unfamiliar task using help.
7. Record observations in the feedback form. Leave acceptance fields blank until the client decides.

## Learnability checks for non-technical users

| Task | Pass condition | Result / notes |
| --- | --- | --- |
| Start a staff shift | Tester finds Attendance and clocks in without assistance. | |
| Record a cash sale | Tester can select a customer, review the total, collect cash, and read change. | |
| Find stock status | Tester identifies a low-stock item and reads its quantity. | |
| Receive stock | Tester can explain that a receipt is recorded first and added to inventory second. | |
| Find a report | Tester filters Sales & Summary and identifies total sales, expenses, and net amount. | |
| Recover from an error | Tester understands a visible validation message and can correct the input. | |
| Use contextual guidance | Tester can open `?`, choose a relevant guide/FAQ, and return to the task. | |

## UAT result record

| Build / date | Tester | Environment | Result | Notes |
| --- | --- | --- | --- | --- |
| | | Local revised application | | |

## Hosted UAT evidence — Nov 30, 2026

- Render UAT service: `https://ssk-laundry-uat.onrender.com`.
- Completed controlled Staff path: login, duty gate, customer creation, paid drop-off with stock deduction, unpaid drop-off, payment on release, and staff-to-owner route restriction.
- Completed controlled Owner path: dashboard/report review, rent/electricity/water bill visibility, product-category review, controlled stock receipt and stock-in, and financial summary review.
- Pending hosted checks: actual CSV file contents, self-service machine pricing/duration/multiple-machine selections, responsive desktop/mobile/tablet behavior, Help & guides, logout/back-button behavior, duplicate/concurrent submissions, interruption recovery, and restart persistence.
- The September workbook remains read-only evidence. Its SUMMARY worksheet is a daily aggregate matrix; agree the export mapping with the client before changing CSV output.

## Known limitations and client decisions

- Self-service is a paid counter sale. It records the selected machine and price historically, but does not track a live machine cycle or physical pickup.
- Attendance currently blocks staff customer and transaction actions until clock-in. Confirm with the client whether this is required for payroll/accountability or should be simplified.
- UAT should validate actual client terminology, local operating practice, and whether the drop-off lifecycle matches the shop's real handoff process.
- The system is prepared for client UAT only; this is not a deployment or client acceptance record.

## Isolated local UAT update — Dec 3, 2026

- The local validation environment confirmed Staff product-stock rejection at zero stock, drop-off payment/release integrity, maintenance warning/due/cleaning history, Admin financial reconciliation, and actual CSV download.
- The Full Summary CSV is functionally validated for date range, structure, records, and totals. Keep client-specific ordering and workbook mapping open until the client supplies a definitive export reference.
- For staff mobile testing, confirm **Machine cleaning** shows the Cleaning due item and an immediately visible **Record cleaning** action. The optional sound button is a browser-permission-dependent cue; the persistent visual alert is the fallback.
- Local UAT is evidence of implementation readiness only. MySQL concurrency/rollback testing still needs a separately isolated automated-test database, and client acceptance/hosted revalidation remain separate stages.

## Disposable local integrity update — Dec 3, 2026

- MySQL concurrency and rollback checks were completed only in `ssk_laundry_concurrency_validation`. The browser-UAT database and dedicated accounts were not modified.
- The remaining automated limitation is the local PHP/PHPUnit bootstrap runtime: targeted explicit files run with a preloaded autoloader, while a current complete-suite result remains unavailable.

## Audible alert manual confirmation

1. Sign in as Staff and open **Machine cleaning** while a machine has one remaining use or is Cleaning due.
2. Click **Play alert sound** after ordinary browser interaction.
3. Confirm one audible cue, refresh, and confirm the persistent visual cleaning alert remains.
4. Verify no duplicate notification row appears without a new qualifying machine-use event.

Browser automation confirmed the control, warning state, visual fallback, and absence of console errors, but cannot confirm speaker output.

## Normal local database recovery

- Normal revised database: `test_ssk_laba`; browser and destructive-test databases remain separate.
- Pre-migration backup: `storage/backups/test_ssk_laba-pre-migration-2026-12-03.sql` (Git-ignored). Do not restore it over a database without separate authorization.
- Local normal-database migration is paused pending approval for the data-affecting inventory catalog-sync migration; no normal record was changed during final validation.

- Specific decision: the historical catalog migration would activate Water Big stock (30 bottles) and set its price to ₱30 from the current archived ₱20. It would also create zero-stock Water and Zonrox ColorSafe entries. Confirm the intended current catalog before approving this operation.

- Technical note: selected later structural migrations can run without the historical catalog migration, but a future ordinary migration would then still execute the catalog change. Do not use that workaround in normal or hosted environments.

## Catalog initialization policy

- Normal migration never imports September workbook catalog values. If a new installation intentionally needs those optional reference products, run `php artisan db:seed --class=SeptemberWorkbookCatalogSeeder --no-interaction` after reviewing its effect. The seeder inserts only missing names/aliases and never changes existing catalog values, stock, or statuses.
- Do not run this optional initializer against `test_ssk_laba` or hosted TiDB without a separate business decision.

## Hosted UAT synchronization — Dec 3, 2026

- The UAT TiDB schema is aligned to all 25 migrations. Its existing UAT users, records, and catalog were preserved; no local test records were transferred.
- Before a future hosted schema change, verify TiDB Cloud’s current Backup page and retain a recoverable snapshot. On the zero-cost Starter plan, automatic snapshot retention is limited; restoration creates a separate instance and is an administrator-controlled recovery operation.
- Do not run `SeptemberWorkbookCatalogSeeder` against the hosted UAT database without a separate catalog decision. It is optional and is never invoked by normal migrations.
- Hosted application smoke testing remains pending until the finalized release commit is deployed. Use existing UAT accounts and synthetic UAT data only; do not alter existing account credentials.

## Hosted UAT status — Dec 3, 2026

- The finalized UAT revision is deployed at `https://ssk-laundry-uat.onrender.com` from commit `75d3675`. The service is HTTPS-enabled and has passed public health plus Admin/Staff smoke checks.
- For controlled client UAT, use the existing separately shared Owner/Admin and Staff UAT accounts only. Start with Staff clock-in, use synthetic records only, and report an issue with the date/time, role, screen, expected result, and actual result. Do not change account credentials or hosted environment settings.
- On free Render, allow for a cold-start delay after inactivity. TiDB Cloud Starter’s automatic recovery snapshot has limited retention; verify current backup status before any future hosted schema operation.
- Client decisions still needed before acceptance: the definitive CSV layout/column mapping, basket-assignment policy, confirmation of audible maintenance behavior in the target browser, and formal business acceptance.

## Final client-revision manual checks — Dec 3, 2026

- CSV functional export was verified locally. The remaining CSV decision is only the client’s definitive column/layout preference beyond a flat grouped CSV.
- Basket assignment is confirmed optional: leave Basket Tag blank for a valid drop-off or choose an available physical basket when one is used.
- To confirm physical audio: while logged in as Staff, open **Machine cleaning**, press **Enable sound**, then **Test alert sound**. Confirm one short sound is heard with device volume on. Create or observe one newly eligible warning, refresh once, and confirm the visual alert persists without repeated sound. Repeat on the intended phone; mobile viewport emulation does not replace this physical-device check.

### Confirmed local device result

- The UAT tester heard the maintenance test sound on both laptop and phone. In normal use, sound remains best-effort: the visual Cleaning Due warning is authoritative when a browser is muted, backgrounded, locked, or suspends audio.

## Current UAT baseline

- Hosted UAT: `https://ssk-laundry-uat.onrender.com`, revision `62bd239` on `release/preproduction-readiness`.
- Local normal application: `http://127.0.0.1:8000`; retain the two isolated validation databases for future controlled verification and screenshots.
- The remaining acceptance items are business—not technical release blockers: final client preference for exact CSV columns/order beyond grouped flat CSV, continued confirmation that optional basket policy matches operations, and formal client acceptance after controlled hosted UAT.

## Latest local client-revision checks

- **Basket is optional:** for a drop-off order, leave **Basket Tag** blank to continue without a basket; use **Choose basket** only when a physical basket is assigned. A selected basket must be available.
- **Sound:** open **Machine cleaning**, tap **Enable sound** once, and confirm the status changes to enabled. Trigger a new one-use-left or Cleaning Due condition, then verify one short alert and the persistent visual warning. If the browser blocks audio, the visual warning remains the required fallback; test physical sound separately on each intended laptop/phone.
- **Full Summary CSV:** Admin selects the report date range and exports Full Summary CSV. Confirm its CASH SUMMARY includes Total Sales, Total Cash Received, Payments Received Upon Retrieval (already part of total cash), Outstanding Unpaid Drop-Off, Paid Expenses, and Cash Received Less Paid Expenses. The layout follows the workbook's familiar grouped ledger convention, but a flat CSV cannot reproduce its multiple worksheets, merged cells, or formulas.

## Revised drop-off machine workflow — Dec 4, 2026

1. Select actual named washers/dryers and genuine uses in **New transaction**. This saves a plan only and must not change maintenance yet.
2. At the completed operation, select **Mark Ready for pickup**. The normal confirmation must reuse the saved machines and must not ask again.
3. Confirm counters change once at Ready. Payment, retrieval, refresh, and repeat Ready must not change them again.
4. Use **Add/Correct machines** only before Ready if the actual machine differs from the saved plan.
5. Check New transaction and Paid expense at desktop, tablet, and mobile. Basket and notes remain optional; bill/other paid expense disclosure remains intact.

Current browser result is pending: the local server bound to `ssk_laundry_final_validation` cannot persist in this execution runner. Do not substitute normal or hosted data for this check.

## Compact transaction workflow follow-up — Dec 3, 2026

1. On **New transaction**, confirm the customer context remains compact; select a service/machine and any visible product quantities; leave **Add basket (optional)** closed for an unassigned drop-off, or select an available basket and then use Change/Remove. Confirm payment normally and verify the receipt remains available.
2. For a drop-off, record actual machine plans during **New transaction**. At **Ready for pickup**, confirm the ordinary dialog reuses that plan without a machine picker, records the completed use once, and does not increment again on a controlled retry.
3. On **Paid expense**, select an existing bill or Other paid expense. Confirm the form shows only the relevant fields, bill balance remains visible for a bill, amount/date are grouped, and a reference remains optional.
4. Repeat the transaction and expense screens at 1366×768, 768×1024, and 390×844. Check that primary actions, fields, language guidance, and validation messages stay accessible without horizontal clipping.

- Automated complement: the current compact-workflow revision has a fresh **28-file / 143-test / 603-assertion** durable MariaDB regression result. The manual cases above remain necessary for actual layout, click-path, and contextual-guidance confirmation; automated results do not substitute for them.

### Manual release-gate procedure

1. In the existing on-duty Staff session at `http://127.0.0.1:8002/dashboard`, open **New transaction**. At desktop, 768×1024, and 390×844, confirm that the compact customer/service/product/payment grouping is understandable, **Add basket (optional)** stays out of the way unless used, and Notes does not obstruct an ordinary transaction.
2. Open **Paid expense**. Switch once between an existing bill and Other paid expense; confirm only the relevant fields appear, the selected bill’s remaining balance is readable, and amount/date/reference remain clear.
3. For an isolated synthetic Processing drop-off with a saved machine plan, press **Mark Ready for pickup**. Confirm no selection is repeated, Ready records the plan once, and there is no standalone **Record machine use** action. Do not repeat against normal-business data.
