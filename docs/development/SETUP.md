# Local development setup

## Requirements

Use the committed lockfiles. The verified environment is 64-bit PHP 8.5.11, Composer, Node.js 24.21.0/npm, SQLite and optionally MariaDB 11.4. Confirm your installed packages with `composer show --direct` and `npm ls --depth=0`; manifest ranges are not installed versions. Exact numeric code requires 64-bit integers. PHP needs the extensions required by Composer plus PDO SQLite/MySQL for the selected databases, fileinfo and process execution for media/testing.

Image uploads require a maintained ImageMagick CLI at `CATALOG_IMAGE_BINARY` (default `/usr/bin/magick`), supported PNG/JPEG/WebP coders and a restrictive ImageMagick security policy. Missing image tooling disables upload safely; do not bypass decoding/sanitization. Docker, Python 3 and Chromium are test-runner prerequisites, not new production services.

## Existing checkout: preserve its data

Do not overwrite `.env`, regenerate an existing application key, reset a database or run default seeders. The preserved demo database has only the original 17 migrations; six additional migrations are pending. Follow [DATABASE_MIGRATIONS.md](../operations/DATABASE_MIGRATIONS.md) for an authorized upgrade. Installing source is not permission to enable old accounts.

Avoid `composer setup`: its current script generates a key and runs migrations. `composer create-project` hooks also create/migrate a default SQLite database. `composer test` clears the application config cache; use the explicit isolated PHPUnit command in [TESTING.md](TESTING.md) instead.

## New isolated local environment

1. Install from lockfiles with `composer install` and `npm ci` only when dependencies are absent. These are setup instructions, not commands automatically performed by repository maintenance. Preserve `.npmrc` script policy and do not replace lockfiles.
2. Copy `.env.example` to `.env` only if `.env` does not exist. Set the application name and local URL. Generate an app key with `php artisan key:generate --no-interaction` only for this new environment with a blank key.
3. Select a **new empty database**, for example a newly created `database/local-empty.sqlite`, and put its absolute path in `DB_DATABASE`. Keep `DB_CONNECTION=sqlite` and remove conflicting `DB_URL`. Confirm the destination is neither the existing demo nor any valuable database before running `php artisan migrate --no-interaction`.
4. Do not run `DatabaseSeeder` or `DemoShopSeeder` as an installation/bootstrap procedure. They contain synthetic legacy demo identities and historical accounting demonstrations. If a fresh database needs initial manual plans, review `SubscriptionPlanSeeder` and its values first, then seed that class only on the explicitly selected new database. Plan assignment snapshots remain platform-controlled.
5. Configure SMTP to a private local sink for verification/invitation/recovery. The default log mailer is intentionally rejected for credential delivery. Set valid sender and application URL; never put provider secrets into examples or test fixtures.
6. Bootstrap the first platform administrator through the interactive trusted-console procedure in the migration runbook. No default login credential is supplied. Verify email before platform access, then provision a pending shop, invite its owner, assign an eligible plan and activate it through the implemented workflow.

## Running the application

Use `npm run dev` and `php artisan serve` in separate terminals, or the existing `composer run dev`. For compiled assets use `npm run build`. Inertia resolves pages under `resources/js/Pages`; layouts/components are under `resources/js/Components`. No standalone SPA/API server is needed.

Private images belong to `storage/app/private/tenants/...` and are served through authorized controller routes; do not publish that directory with a storage symlink. Runtime caches, sessions, logs, local databases and generated build output stay ignored. `storage/` placeholders remain versioned.

[Testing](TESTING.md) creates its own databases and storage. It never requires resetting or seeding your local business database. Three-language interface verification does not imply approval of catalog-content translation fallback.
