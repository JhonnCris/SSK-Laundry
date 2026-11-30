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
- Local Pest execution remains unavailable under the machine's PHP 8.5 runner/bootstrap issue; the GitHub Actions PHP 8.2 workflow passed.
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
