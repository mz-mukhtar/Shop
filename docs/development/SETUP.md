# Local development setup

For a disposable MariaDB and local SMTP environment built from the committed lockfiles, use the [Docker Compose setup](../../deploy/docker/README.md). The manual steps below are for a direct host installation and must not be run against an existing business database.

## Requirements

Use 64-bit PHP 8.4.1 or later within PHP 8 and Composer 2. The PHP version floor is set by the locked Symfony 8.1 packages. Use Node.js 24 for frontend and browser work. Install PDO SQLite for local development and PDO MySQL for the MariaDB suite. Composer checks the locked packages' other platform dependencies. The [testing guide](TESTING.md) records verified runtime versions.

Product images require a maintained ImageMagick CLI with PNG, JPEG and WebP support and a restrictive coder policy. Set `CATALOG_IMAGE_BINARY` to the actual executable if it differs from `/usr/bin/magick`. Python 3, Chromium or Chrome, and Docker are tools for the applicable local test runners. [cPanel runtime checks](../operations/CPANEL_PREPRODUCTION.md)

## Install dependencies

```bash
composer install --no-interaction --prefer-dist
npm ci
```

`composer setup` is a shortcut for dependency installation only. It never initializes the environment, generates a key, migrates or seeds a database. Keep the checked-in lockfiles. Keep archived `Shop.zip` contents, databases, media, and credentials outside disposable test runtimes.

## Initialize a fresh local environment

Use these steps only in a checkout that needs a new local environment. For an existing checkout, keep its `.env`, key and data. Use the [authorized migration process](../operations/DATABASE_MIGRATIONS.md) for an existing database.

```bash
local_shop_db="$(mktemp /tmp/ethionext-local.XXXXXXXX)"
APP_ENV=local php artisan shop:init-local --fresh --database="$local_shop_db" --no-interaction
```

The initializer needs an explicitly selected, empty, writable SQLite file. It creates a private `.env` and app key once, with the selected absolute path. A repeat preserves an existing `.env` byte for byte. If a fresh init reports that the file already exists, use the existing configured path or start from a separate checkout. A missing key in an existing deployment needs the original backup. Rotate an existing key only through a deliberate key-management procedure.

Before migrating, confirm that the effective environment is local and the displayed database is the file you just selected. Clear any inherited database overrides from the shell if they conflict with the new environment.

```bash
php artisan env --no-interaction
php artisan config:show database.default --no-interaction
php artisan config:show database.connections.sqlite --no-interaction
php artisan migrate --no-interaction
```

Migration is a separate operation. It creates schema and preserves already-applied migrations on repeat. A different database needs its own authorization and checks.

### Reference plans, administrator and optional demo

- Review plan values, then run `php artisan db:seed --class=SubscriptionPlanSeeder --no-interaction` if the local database needs reference plans. It inserts missing slugs and preserves existing rows. The default `DatabaseSeeder` calls the same reference seeder.
- Configure a private SMTP sink for invitation, verification and recovery mail. The log transport deliberately refuses credential delivery. If the sink uses plaintext SMTP on loopback, leave `MAIL_REQUIRE_TLS=false` locally. The cPanel procedure requires TLS.
- Bootstrap the first administrator from a trusted interactive console. Verify email, provision a pending shop, assign an eligible plan, and activate the shop through the platform interface. [Bootstrap command and migration procedure](../operations/DATABASE_MIGRATIONS.md)
- For a historical demo dataset, explicitly run `php artisan db:seed --class=DemoShopSeeder --no-interaction` in a fully migrated, disposable local or testing database with no shops or users. This dataset illustrates legacy stock and sales records. Use the browser fixtures or the normal platform workflow for current-feature acceptance. The demo seeder rejects other environments and databases that already contain shops or users. The cPanel runtime archive excludes it.

## Start and test

Use `npm run dev` and `php artisan serve` in separate terminals, or run `npm run build` for compiled assets and then start Artisan. Use `composer test` for the guarded in-memory SQLite test command. Tests create their own runtime files and data. [Verification commands](TESTING.md)

Keep product images in `storage/app/private`, where the app can enforce tenant access through its routes. Keep the public directory free of private media symlinks, backups and environment files. [cPanel deployment layout](../operations/CPANEL_PREPRODUCTION.md)
