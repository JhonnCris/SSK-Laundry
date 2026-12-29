# SSK Laundry Hub Management System

At the counter, staff record a load and assign a machine. They update the order as it moves from washing to pickup. The shop keeps older sales in a separate ledger so they don’t count toward today’s takings.

[Follow a laundry order in the interactive walkthrough](https://jhonncrislerlazar.onrender.com/work/ssk-laundry/)

## What happens if the connection drops?

The cashier clicks Save. The sale goes through, but the browser times out. When the cashier retries, the operation ID lets the app return the original sale. If the order details changed, the app returns HTTP 409 instead.

```mermaid
flowchart TD
    A[Submit order] --> B{Operation already recorded?}
    B -->|No| C[Record the transaction]
    B -->|Yes| D{Same request?}
    D -->|Yes| E[Return the recorded transaction]
    D -->|No| F[Return HTTP 409]
```

## Where to check this

- [Transaction retry tests](tests/Feature/TransactionIdempotencyTest.php) cover identical submissions and conflicting requests that reuse an operation ID.
- [Database migration](database/migrations/2026_12_10_000002_add_idempotency_to_laundry_transactions_table.php) shows how the operation is stored.
- [Feature tests](tests/Feature) cover order processing, reporting and historical records.

## Development

[PHP 8.2+, Laravel 12 and Pest](composer.json) · [CI workflows](.github/workflows)

Install the project dependencies and configure a separate test database. Then run the retry tests from the project root.

```sh
php artisan test tests/Feature/TransactionIdempotencyTest.php
```
