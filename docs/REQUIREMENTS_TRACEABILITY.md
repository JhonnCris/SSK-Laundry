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
