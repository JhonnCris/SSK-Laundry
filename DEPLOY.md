# Pre-production database testing with TiDB Cloud Starter

This guide is only for a disposable pre-production/UAT database. Do not deploy this project, import production records, or copy real customer data under this guide.

## Guardrails

- Use synthetic UAT records only.
- Do not add a payment method, enable consumption billing, or raise a spending limit.
- Do not commit `.env`, `.env.tidb`, SQL dumps, or service-account files.
- Keep the local `test_ssk_laba` database unchanged until cloud migration and smoke tests pass.
- TiDB Cloud Starter does not restore deleted instances; export a backup before deletion.

## Create the database

1. In TiDB Cloud, create a **MySQL-compatible Starter** instance with the free plan. Do not enable scalable billing.
2. Create a database named `ssk_laba_uat_2026` and generate the database password in the connection dialog. Store it only in a password manager.
3. Download the ISRG Root X1 certificate to a local protected path, for example `C:\certs\isrgrootx1.pem`. TiDB Cloud Starter requires TLS.
4. Copy `.env.example` to a local, ignored `.env.tidb` file and set only the database values below. Do not paste its contents into tickets, chat, or GitHub.

```dotenv
DB_CONNECTION=mysql
DB_HOST=<TiDB host from Connect>
DB_PORT=4000
DB_DATABASE=ssk_laba_uat_2026
DB_USERNAME=<quoted TiDB user from Connect>
DB_PASSWORD=<generated password>
MYSQL_ATTR_SSL_CA=C:\certs\isrgrootx1.pem
```

The TiDB connection dialog is the source of truth for host name and user name. Do not assume MySQL's default port or omit TLS.

## Validate compatibility before UAT

Open a new PowerShell window in this project and set the values only for that process. Then run the schema migration against the empty cloud database:

```powershell
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '<TiDB host from Connect>'
$env:DB_PORT = '4000'
$env:DB_DATABASE = 'ssk_laba_uat_2026'
$env:DB_USERNAME = '<TiDB user from Connect>'
$env:DB_PASSWORD = '<generated password>'
$env:MYSQL_ATTR_SSL_CA = 'C:\certs\isrgrootx1.pem'

php artisan migrate --force
php artisan db:seed --force
```

Use only the project's synthetic seed data. Validate sign-in, one paid sale, one drop-off payment/collection, stock receiving, an expense, a report export, and a cancellation. Check `php artisan migrate:status` afterwards. If migration or a transaction fails, stop UAT and retain the exact non-secret error text for investigation.

## Backup, restore, and end of test

Before UAT and at least weekly, export the cloud test database to an encrypted local location using a TLS-enabled MySQL client. Treat every export as sensitive; do not add it to the repository. Restore only into a new disposable TiDB database after first confirming its schema is empty and migration-compatible.

Monitor the TiDB Cloud console weekly. The free MySQL-compatible Starter allowance is currently 5 GiB row storage, 5 GiB columnar storage, and 50 million Request Units per month for each of the first five instances in an organization. When a free limit is reached, new connections can be denied and existing ones throttled; do not enable billing as a workaround without approval.

At the end of UAT, export any evidence that must be retained, delete synthetic test data or the disposable instance, and rotate the database password if the instance is retained.
