# cPanel preproduction runbook

This runbook deploys one Laravel application on a dedicated cPanel subdomain. Build Vite assets off-host and ship Composer's production dependencies. For a fresh install use a separate, empty database and the [qualified ZIP](../../releases/cpanel/d394e58/). Keep legacy data and all contents of an archived Shop.zip out of a fresh target.

**Host status, 2026-11-30:** the operator reports that the Yegara deployment works. A completed redacted host acceptance matrix and restore record have not been filed in this repository. The matrix below therefore says **Evidence pending** rather than claiming a failed host or independently verified acceptance. Local qualification is in the [candidate record](../../releases/cpanel/d394e58/QUALIFICATION.md). Record date, exact release commit and redacted host evidence for each check; mark **Verified** only after that host check is recorded.

For a fresh packaged installation, follow the [File Manager and browser setup guide](WEB_INSTALLER.md). The CLI sequence below remains available for existing installations and upgrades. Back up the web installer’s private `.shop-settings.json` alongside `.env`.

## Compatibility matrix

| Area | Requirement | Actual host evidence to record | Status |
| --- | --- | --- | --- |
| PHP runtime | 64-bit PHP **8.4.1+ within PHP 8**, required extensions and PDO MySQL. Confirm web, CLI, Composer, Artisan and cron PHP if added. | MultiPHP setting, protected one-time web results, absolute CLI path and platform check output. No redacted evidence filed. | **Evidence pending** |
| Database | Separate database and scoped account. MariaDB 10.11 or 11.4, InnoDB, utf8mb4 database default and strict app sessions. | Earlier operator report identified Yegara 10.11.19-MariaDB-cll-lve and an initial utf8mb3 schema. Record actual installed schema and application-session/ledger checks. | **Evidence pending** |
| Document root | Laravel public as root, or a split root with matching assets and a private entry point. | cPanel Domains setting, actual paths, front controller, authenticated deep link, hashed JS/CSS. No redacted evidence filed. | **Evidence pending** |
| Public exposure | Source, environment, vendor, Git, media and backups outside all web roots. Access gate covers Laravel and assets. | Denials on the designated host, aliases and parent paths, working host PHP handler and merged access/rewrite rules. No redacted evidence filed. | **Evidence pending** |
| Media | ImageMagick, PNG/JPEG/WebP, private writes, limited coder/resources, authorized reads and PHP web process execution. | Web upload/render and rejection evidence, ImageMagick path/version, policy and private path checks. No redacted evidence filed. | **Evidence pending** |
| HTTPS and app config | Valid TLS, separate credentials and stable key, HTTPS app URL, debug disabled and secure host-scoped cookies. | TLS chain, HTTP redirect/denial, cookie attributes, `/up`, assets, authenticated pages and access restriction. No redacted evidence filed. | **Evidence pending** |
| Mail | Authenticated SMTP with TLS, permitted sender and HTTPS links. | Arrival and completion of invitation, verification and password reset in controlled inboxes. Local SMTP sink evidence is separate. No redacted provider evidence filed. | **Evidence pending** |
| CLI and scheduling | Fresh browser setup under Directory Privacy, or trusted Terminal/SSH or provider CLI. Upgrades require an authorized CLI path. No worker or cron needed for this release. | Verified channel, absolute PHP and Artisan paths and execution as the intended app operator. No redacted evidence filed. | **Evidence pending** |
| Recovery | Consistent database/media backup and protected configuration/key restore to a separate target. | Restore evidence covering fresh sign-in, private image and a representative inventory reconciliation. No redacted evidence filed. | **Evidence pending** |

## 1. Build and inspect the release

Use Git, Python 3.12+, Composer 2, 64-bit PHP with PDO MySQL, and Node.js 24/npm in a trusted build environment. The helper reads a committed source snapshot through Git, uses both lockfiles, stages production Composer dependencies and builds Vite through `npm ci` and `npm run build`. The runtime archive contains PHP source, migrations, compiled assets and their manifests, initial empty runtime directories, and production vendors. Its SHA-256 and exact Git source commit identify the candidate.

~~~bash
python3 docs/operations/build-cpanel-release.py --commit d394e58f4bf00a5373d4b21073483c018f1d28a2 --output release-artifacts
# Optionally add --php /absolute/php --composer /absolute/composer.phar.
cd release-artifacts
release_archive=ethionext-shop-d394e58f4bf0-cpanel.zip
sha256sum -c "$release_archive.sha256"
unzip -tq "$release_archive"
~~~

Set the real filename before verifying it. Check `RELEASE.json` inside the archive for the exact commit and build versions. Upload only the runtime archive. A separate source-review Git bundle, if supplied, stays off-host. The runtime archive excludes environment files, keys, backup dumps, logs, test/demo data, repository metadata, Node dependencies and uncompiled frontend source. If replacing bundled production vendor files, use the verified host PHP to run `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction` against the extracted lockfile. Upgrading dependencies on-host would invalidate the release evidence.

## 2. Verify the provider's PHP and database

1. Create the dedicated domain and select an explicit web PHP version in MultiPHP Manager. Obtain the actual Terminal/SSH PHP path. For EasyApache an example is `/opt/cpanel/ea-php84/root/usr/bin/php`. Ask the provider whether Apache or LiteSpeed honors the bundled rewrite rules and Directory Privacy and whether the web PHP handler can require files from the private account path. [cPanel domain setup](https://docs.cpanel.net/cpanel/domains/domains/manage-the-domain/) · [MultiPHP Manager](https://docs.cpanel.net/cpanel/software/multiphp-manager-for-cpanel/)
2. Use the cPanel database wizard or provider equivalent. Record the exact **prefixed** database and user names, hostname/socket and port. Scope permissions to that schema. Provide the required DDL during migration, or use an authorized migration account. Check `SELECT VERSION(), @@sql_mode, @@default_storage_engine, @@character_set_database, @@collation_database;` in the target schema. Require InnoDB, utf8mb4 and strict application connections. The phpMyAdmin session may use its own mode. For a verified empty utf8mb3 schema use the correction in the File Manager guide. An engine outside the qualified series needs a separate disposable instance matching it, with fresh and upgrade migrations, exact inventory results and independent concurrency tests passing before support is claimed. Keep the guarded test runners off the actual cPanel app database. [cPanel database wizard](https://docs.cpanel.net/cpanel/databases/mysql-database-wizard/)
3. Verify native web and CLI ctype, curl, DOM, fileinfo, filter, hash, libxml/XML, mbstring, OpenSSL, PCRE, PDO, PDO MySQL, session and tokenizer. Several ship with the PHP core. The full test lock also requires JSON and XMLWriter. PDO SQLite and pcntl serve local test workflows. Verify `open_basedir`, ability to write `storage/` and `bootstrap/cache/`, and the web runtime's `proc_open` for media. Composer checks package requirements separately from these application/hosting requirements. [Laravel runtime requirements](https://laravel.com/docs/13.x/deployment)

~~~bash
PHP=/verified/absolute/php
APP=/home/ACCOUNT/private/ethionext-preprod
"$PHP" -v
"$PHP" -r 'printf("version=%s sapi=%s bits=%d pdo=%s\n", PHP_VERSION, PHP_SAPI, PHP_INT_SIZE*8, implode(",", PDO::getAvailableDrivers()));'
"$PHP" -m
cd "$APP"
"$PHP" /verified/path/composer.phar check-platform-reqs --lock --no-dev
~~~

Have the provider run the commands with a trusted private Composer PHAR when the host lacks Composer. To examine web PHP, use a temporary probe behind the already configured access gate. Return the version, SAPI, integer size, extension booleans, presence of `proc_open` and executability of the chosen ImageMagick binary. Delete the probe after recording results. Keep `phpinfo()`, configuration and secrets out of probe output. Verify the ImageMagick path and effective restrictions by making an actual upload through the website. Unavailable safe processing blocks product-image features. Preserve sanitization and tenant checks.

## 3. Restrict access and select the web root

Apply cPanel Directory Privacy or an authenticated provider proxy to the entire preproduction web root including assets. Use separate credentials and keep Laravel's sign-in and authorization. Configure HTTP-to-HTTPS before authentication or deny plaintext HTTP. Verify that behavior from a clean browser before sending credentials. Treat crawling directives as informational only. [Directory Privacy](https://docs.cpanel.net/cpanel/files/directory-privacy/)

**Preferred layout.** Extract the archive outside `public_html` and all other roots. Point only the dedicated domain at the extracted Laravel `public/` directory. Preserve Laravel's rewrite rules and the provider's PHP handler and auth blocks in that directory. Laravel reads `public/build/manifest.json` there.

**Fixed document root.** Extract the private application outside all web roots. Keep its canonical `public/index.php` and `public/build/` intact. Copy only the contents of its public directory into the designated web root. Merge the bundled `.htaccess` rewrites with the provider's PHP handler and access blocks. Use this shim as the *web* copy of `index.php` with the actual private path:

~~~php
<?php

require '/home/ACCOUNT/private/ethionext-preprod/public/index.php';
~~~

The canonical index bootstraps Laravel in the private application directory. Laravel resolves Vite's manifest under the private app's default `public_path()`. HTTP serves the matching copied `/build/` assets. Deploy both copies from the same archive and gate access while they are being switched. Avoid web mappings or storage symlinks to the release root or private files.

If the root sits below another site's public root, ask the provider to reject that parent path and alternative virtual hosts. Keep Directory Privacy on the physical directory. The following is an extra Apache hostname guard to put **before** the Laravel rewrites. Substitute the real hostname and verify it with the provider:

~~~apache
RewriteEngine On
RewriteCond %{HTTP_HOST} !^shop-preprod\.example\.com(:443)?$ [NC]
RewriteRule ^ - [F,L]
~~~

Test the parent site's URL path, parked domains and aliases with and without directory credentials, including assets and redirects. Any access to preproduction through an alternate mapping is a release blocker. Retain provider-generated authentication and PHP handler blocks on every release.

## 4. Configure and bootstrap the authorized target

Use a private mode-0600 `.env`. Adapt the placeholders and store real values through the approved secret handling process.

~~~dotenv
APP_NAME="EthioNext Shop Preproduction"
APP_ENV=preproduction
APP_DEBUG=false
APP_URL=https://shop-preprod.example.com
APP_KEY=

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=ACCOUNT_shop_preprod
DB_USERNAME=ACCOUNT_shop_app
DB_PASSWORD=

SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_COOKIE=ethionext_preprod_session
SESSION_DOMAIN=null
SESSION_PATH=/
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
CATALOG_IMAGE_BINARY=/verified/absolute/magick
LOG_CHANNEL=daily
LOG_LEVEL=warning
INERTIA_SSR_ENABLED=false

MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_REQUIRE_TLS=true
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=shop-preprod@example.com
MAIL_FROM_NAME="EthioNext Shop Preproduction"
~~~

Use the provider's authenticated TLS settings. For STARTTLS use the verified port (often 587), `MAIL_SCHEME=smtp` and `MAIL_REQUIRE_TLS=true`. Leave `MAIL_URL` and `DB_URL` unset unless intentionally using a vetted connection URL. Leave `ASSET_URL` unset for same-origin assets. Review host permissions and selected database before continuing. Account messages send synchronously and track delivery state. The repository has no application jobs implementing `ShouldQueue` and no scheduled application tasks. cPanel needs no queue worker, Redis or cron for Phase 0. If a scheduled task is later required, record the exact PHP and Artisan paths, introduce an overlap lock and verify it on the host.

1. Confirm the gated HTTPS host, target database, CLI and private write paths. For an existing database use the separately authorized [migration procedure](DATABASE_MIGRATIONS.md).
2. On a new environment with a confirmed blank `APP_KEY`, run `"$PHP" "$APP/artisan" key:generate --no-interaction` once. Preserve the key on every redeploy and protect a backup.
3. Clear configuration cache if present. Review migration status. A fresh schema may say its migrations table is missing. Apply the authorized target migration and review plans before loading the reference data:

~~~bash
"$PHP" "$APP/artisan" config:clear --no-interaction
"$PHP" "$APP/artisan" migrate:status --no-interaction
"$PHP" "$APP/artisan" migrate --force --no-interaction
"$PHP" "$APP/artisan" migrate:status --no-interaction
"$PHP" "$APP/artisan" db:seed --class=SubscriptionPlanSeeder --force --no-interaction
~~~

4. Bootstrap from the trusted interactive console using `"$PHP" "$APP/artisan" platform:bootstrap-admin 'operator@example.com' 'Platform Operator' --confirm-new-platform`. Substitute the authorized mailbox and name. Enter the password at the hidden prompts. Complete email verification, provision a synthetic shop, assign an eligible plan, invite its owner and activate it through the platform UI.
5. Without Terminal or SSH, request provider-run platform checks, migration and reference seed on the named target. Obtain a trusted interactive CLI for the bootstrap operator. If the provider cannot supply that CLI path, migrations/admin access remain blocked. Keep those operations off web routes. Configuration caching is optional and can be generated on the target only after final settings are confirmed.

For this storefront and workspace upgrade, the schema is unchanged. In **Platform overview → Plans**, check that Basic, Standard and Business appear. The reference seeder creates missing canonical slugs and preserves existing configuration. If a tier is unavailable after seeding, compare its active flag, name, monthly price, limits and features to the matching definition in `SubscriptionPlan::TIERS`. Review the difference before correcting the plan record. Existing assignments retain their snapshots. A shop with a historical tier can continue with that assignment or an administrator can explicitly assign an offered tier on its detail page.

In **Shops → Create shop**, review the shop, owner email and tier before confirming with the signed-in administrator’s password. Verify delivery to a controlled owner mailbox, acceptance, verification and activation. For shelf labels, set the canonical HTTPS origin for this environment before testing. Print one A4 page at actual size (100%), measure the 62 mm label and scan with a separate phone. Confirm the browser trusts the domain and the product page opens with the correct shop. Use a confirmed public business phone to test dialing and composing a text message on each target device.

## 5. Run and record host smoke checks

- Confirm valid TLS and that unauthenticated requests for `/`, `/up`, a deep link and a hashed asset hit the access gate. Check plaintext HTTP, alternate hostnames or parent paths, and absence of HTTP mapping for `/.env`, `/vendor/autoload.php`, backup and private-media files. After passing the gate, `/up` must return 200. Check a database-dependent page separately.
- Use a fresh browser, verify secure HttpOnly session cookies and correct domain scope, and sign in. At 360 px, browse the catalog and use Inventory → Receive stock. Save and post a synthetic receipt with fractional quantity and purchase, transport and labor costs. Confirm exact balances and corresponding movement records. Complete a count review and confirm stock is unchanged. Check a restricted staff role and a tenant-denied resource.
- Upload controlled PNG, JPEG and WebP samples, verify sanitized PNG output through the authorized routes, and confirm a malformed or oversized upload is rejected. Record the applicable coder policy, limits, permissions and process execution result. Check that private media has no direct public storage URL.
- Check actual invitation, verification and reset delivery into controlled inboxes, the approved sender, HTTPS link origin and single-use behavior. Keep only redacted evidence. Record local sink acceptance and provider outcomes separately.

Keep access restricted for Phase 0. A successful smoke run requires all applicable matrix rows and the restore exercise below.

## 6. Backup, restore and recover

Quiesce application writes before taking a coordinated backup. Use provider backup tools or a trusted DB CLI. Keep a DB dump, private media archive and an encrypted copy of configuration with the original app key outside every web root. Record backup checksums and the release commit in the private operations record. Example for MariaDB, using a protected mode-0600 client defaults file:

~~~bash
umask 077
mariadb-dump --defaults-extra-file="$BACKUP_CLIENT_CONFIG" --single-transaction --quick --skip-lock-tables "$SOURCE_DB" > "$PRIVATE_BACKUP/database.sql"
tar -czf "$PRIVATE_BACKUP/private-media.tgz" -C "$APP/storage/app" private
sha256sum "$PRIVATE_BACKUP/database.sql" "$PRIVATE_BACKUP/private-media.tgz"
~~~

Rehearse on a **different** empty database, a separate private storage/application directory and a restricted test domain. Deploy the same release. Use the original secret key and adjust DB credentials, app URL, host-only cookie name and controlled mail for this target. Verify the DB destination before importing. Restore the private-media paths and app user permissions.

~~~bash
mariadb --defaults-extra-file="$RESTORE_CLIENT_CONFIG" "$RESTORE_DB" < "$PRIVATE_BACKUP/database.sql"
tar -xzf "$PRIVATE_BACKUP/private-media.tgz" -C "$RESTORE_APP/storage/app"
"$PHP" "$RESTORE_APP/artisan" config:clear --no-interaction
"$PHP" "$RESTORE_APP/artisan" migrate:status --no-interaction
~~~

In a fresh browser context, sign in as a controlled owner, read a restored private product image and compare representative receipt, batch and stock movement quantities and values against the source. Verify recoverable encrypted data with the restored key. Record evidence and elapsed time. For real-data incident recovery, handle session and account-link revocation as explicit operational decisions.

Keep access gated if a deploy or smoke check fails. Recover matching code and assets together. For schema or data failure use an approved forward repair or verified whole-environment restore. Preserve original rows, conversion audits and P-04 arithmetic. [Migration recovery](DATABASE_MIGRATIONS.md) · [Legacy cutover](LEGACY_INVENTORY_CUTOVER.md)

## Public catalogs and shelf labels

Apply the additive `publish_working_hours` and `public_shop_contacts` migrations using the private CLI procedure above. A publisher must confirm the current business phone and email in shop settings before they appear. Editing either contact requires renewed confirmation. This records the shop’s attestation, without an SMS or inbox challenge. Existing hours remain private until an authorized publisher selects the new option in shop settings. Product links use the existing immutable shop and product IDs already exposed by the directory. Renaming products and shops preserves existing labels.

Before printing, confirm that `APP_URL` is the correct HTTPS origin for this particular deployment. Rebuild the configuration cache after changing it. Open a published product from an anonymous phone, check the displayed shop, price and unit, print a test label, and compare its decoded destination with the intended hostname. Keep preproduction labels with test fixtures. Print operational shelf labels only after the public production domain is verified and authorized. QR encoding happens inside the compiled app.

Public availability uses the approved status-only P-03 policy. Unresolved legacy stock shows “Ask the shop”. P-08 remains open. The interface offers the three existing languages and displays the shop’s own catalog text as entered.

## Cash retail release

Take a coordinated database, protected configuration/key and private media backup before the authorized migration window. With writes paused, inspect the migration plan using the verified CLI. The three additive migrations introduce tills and immutable checkout snapshots, the return ledger and grant history, and expense reversals, customer versions and line discount snapshots. Preserve every historical migration and conversion audit. Run the existing migration, cache and compiled-asset steps above. This release adds no workers or scheduled jobs.

In a restricted synthetic shop, receive two lots and sign in at a funded till. Sell across the lots and compare the receipt, payment, movements and close variance. Verify that a fresh shop starts in Two-person return mode. An owner can choose One person and grant a named shopkeeper in Shop Settings → Returns. Test revocation before funding a refund. Check Today in Addis Ababa, expense reversal, and the exported date interval. Only return valuation has P-05 approval. Stock-correction valuation and opening stock still need decisions. Preserve the original legacy records and audit gate.

Rehearse recovery on a separate target using the same application release, restored database, protected key and private files. Compare original sales, allocations, cash, returns, expense entries and stock balances before enabling writes. Sign in using an authorized synthetic account, read an authenticated private photo and reconcile a closed drawer. Keep the provider checks and release approval in the deployment record.

The Basic reference entitlement migration updates future assignments only. Verify one existing assignment retains its recorded snapshot and provision a disposable Basic shop to receive stock and complete a first cash sale.
