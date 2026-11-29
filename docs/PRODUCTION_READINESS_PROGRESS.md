# Production readiness checkpoint

## Completed and verified

- The revised workspace is isolated from the original project. The original logo remains byte-for-byte identical to its reference copy.
- Git safeguards exclude local environment files, UAT configuration, database exports, SQLite files, generated caches, logs, and dependencies.
- The project is published to the `release/preproduction-readiness` branch of <https://github.com/JhonnCris/SSK-Laundry>.
- Latest source commit: `f2c2d0cd3ba050df524d427a7f88cc7a0b0cbdaf` (`Make receipt migration retry-safe`).
- GitHub Actions PHP 8.2 tests and linter completed successfully for the latest commit.
- TiDB Cloud UAT configuration exists only in ignored local `.env.uat`; it is not tracked by Git.
- TiDB DNS resolution, TLS negotiation, and Laravel MySQL connectivity were verified.
- The `ssk_laundry_uat` database existed empty before initialization. All 23 normal forward migrations now show as applied. No destructive migration command was used.
- Synthetic UAT records and dedicated owner/staff accounts were seeded. Account passwords are retained only in ignored local configuration.
- TiDB compatibility checks passed for foreign keys (29 present), `FOR UPDATE`, transaction rollback, inventory preservation after rollback, financial aggregation, and persistence across separate connections.
- The receipt-tracking migration now checks for existing columns/tables before creating them, making a retry safe after partially completed DDL.

## Remaining limitations

- Full browser/controller UAT against TiDB is still required for staff and owner workflows: sales, drop-off collection, stock receiving, expense entry, reports, CSV export, and mobile use.
- No Vercel deployment has been created or authorized.
- Local Pest execution remains unavailable under the machine's PHP 8.5 runner/bootstrap issue; the GitHub Actions PHP 8.2 workflow passed.
- Rotate the UAT database password before wider access because early local connection diagnostics exposed connection metadata. No password was committed to Git.

## Hosting provider decision

Vercel Hobby was not used because its current terms restrict it to personal, non-commercial use. Render's free Docker web service is approved for this temporary UAT environment; it supports containerized PHP and managed TLS but spins down after 15 idle minutes and may restart.

## Exact next steps for Render pre-production deployment

1. Create/import the Render Docker web service from `release/preproduction-readiness`; select the Free instance and Singapore if it is available.
2. Enter only `APP_KEY`, `APP_URL`, `DB_HOST`, `DB_USERNAME`, and `DB_PASSWORD` in Render's protected environment dashboard. Keep TLS verification enabled with the configured Linux CA bundle path.
3. Preserve production-safe UAT configuration: debug disabled, database sessions/cache, synchronous queue, stderr logging, and writable `/tmp` cache/view paths.
4. Deploy only after confirming the service points to `ssk_laundry_uat` and TLS remains enabled.
6. Run the UAT browser checklist with synthetic data: owner/staff login, self-service sale, drop-off payment and collection, product sale, inventory receipt/adjustment, expense, reports, CSV export, and persistence after restart.
7. Monitor TiDB Starter storage and request-unit consumption weekly. Export encrypted synthetic-data backups before deleting the temporary instance; TiDB Starter deletion is not restorable.

## Scope guardrails

- Keep the original project and local `test_ssk_laba` database unchanged.
- Do not import real customers, transactions, workbook data, or production credentials.
- Do not enable paid TiDB resources, raise the zero-spend limit, merge the release branch, or deploy without explicit authorization.
