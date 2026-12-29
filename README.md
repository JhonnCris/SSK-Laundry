# SSK Laundry Hub Management System

A staff member can record a load, assign a machine and follow the order through pickup. Managers can review stock and sales without counting older ledger entries as new orders.

[Follow a laundry order in the interactive walkthrough](https://jhonncrislerlazar.onrender.com/work/ssk-laundry/)

## What happens if the connection drops?

A cashier submits an order, but the response never reaches the browser. Should the cashier submit it again? The tests in this project describe how the system distinguishes a retry from a new sale.

```mermaid
flowchart TD
    A[Submit order] --> B{Operation already recorded?}
    B -->|No| C[Record the transaction]
    B -->|Yes| D{Same request?}
    D -->|Yes| E[Return the recorded transaction]
    D -->|No| F[Return HTTP 409]
```

## Read the code

- [Transaction retry tests](tests/Feature/TransactionIdempotencyTest.php) cover identical submissions and conflicting requests that reuse an operation ID.
- [Database migration](database/migrations/2026_12_10_000002_add_idempotency_to_laundry_transactions_table.php) shows how the operation is stored.
- [Feature tests](tests/Feature) cover order processing, reporting and historical records.

## Development

This project uses PHP 8.2 or later, Laravel 12 and Pest. See [Composer dependencies](composer.json) and the [CI workflows](.github/workflows) for the project setup.

With dependencies installed and a separate disposable testing database configured, run the retry checks from the repository root.

```sh
php artisan test tests/Feature/TransactionIdempotencyTest.php
```
