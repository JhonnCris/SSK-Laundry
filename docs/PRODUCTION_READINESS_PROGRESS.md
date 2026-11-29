# Production readiness checkpoint

## Completed and verified

- The revised workspace is isolated from the original project. The original logo remains byte-for-byte identical to its reference copy.
- Git safeguards exclude local environment files, UAT configuration, database exports, SQLite files, generated caches, logs, and dependencies.
- The project is published to the `release/preproduction-readiness` branch of <https://github.com/JhonnCris/SSK-Laundry>.
- Latest source commit: `7a7f3176792f823204a6babe751b7bc248ba22b2` (`Ensure Render image includes TLS CA bundle`).
- GitHub Actions PHP 8.2 tests and linter completed successfully for the earlier application commit `f2c2d0cd3ba050df524d427a7f88cc7a0b0cbdaf`. The later Render-only configuration commits have not been revalidated in this checkpoint.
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

## Render configuration status (pending deployment)

- Render's new-web-service form is prepared for `ssk-laundry-uat`, using the revised repository and `release/preproduction-readiness` branch, Docker runtime, Singapore region, and Free plan.
- Advanced settings are prepared with health check `/up`, repository-root build context, `Dockerfile`, no command override, and Auto-Deploy enabled. Render Free does not allow the pre-deploy command, so migrations cannot run automatically.
- The Docker image now explicitly installs `ca-certificates`; TiDB TLS uses `/etc/ssl/certs/ca-certificates.crt`.
- The Render service has been created, but its first deployment failed before application startup. No successful runtime, HTTPS, health-check, or hosted validation result exists yet.
- `APP_URL` must be the exact Render-assigned HTTPS URL after service creation. Do not substitute a provisional value.
- Rotate the TiDB UAT password before deployment, then manually update the corresponding protected Render variable. Do not expose the replacement value in source control, logs, or documentation.

## Render build investigation

- The first Render deployment from `7a7f317` failed during the frontend `npm run build` step. The build log identified the root cause: `resources/css/app.css` imports Flux CSS from Composer's `vendor/livewire/flux` package, but the frontend Docker stage did not contain `vendor/`.
- The Dockerfile now installs production Composer dependencies in a dedicated `dependencies` stage and copies that stage's `vendor/` directory into both the frontend and final PHP stages. This preserves the existing Flux integration instead of removing its required stylesheet import.
- Local `npm run build` completed successfully with 49 transformed modules. Docker is not installed locally, so the Render rebuild is the required container-level verification.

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
