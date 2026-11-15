# Testing and verification

Run from the repository root with existing locked dependencies. Never use the persistent demo for tests. `tests/bootstrap.php` refuses ordinary SQLite paths, cached application configuration and non-allowlisted MariaDB configurations; do not remove these guards to make a test run.

## Isolated SQLite

```bash
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' ETHIONEXT_TEST_MYSQL=0 php vendor/bin/phpunit --order-by=random --random-order-seed=261115 --do-not-cache-result
```

For focused work append a test path or `--filter`. The bootstrap isolates runtime files, views, caches, sessions, mail, logs and app key. A cached `bootstrap/cache/config.php` must be addressed deliberately; the runner does not delete it. Do not substitute `migrate:fresh`, persistent SQLite, demo seeding or production connection variables.

## Disposable MariaDB 11.4

Prerequisites: working Docker access, an **already installed** `mariadb:11.4` image and PHP PDO MySQL. Nothing is downloaded by this runner.

```bash
python3 tests/run-mariadb.py --order-by=random --random-order-seed=261115
```

The runner generates credentials, binds an ephemeral loopback port, creates `ethionext_phase1_test_<8 hex>` with user `ethionext_test`, and opts into the existing strict bootstrap. Data resides on a container tmpfs. Only its own uniquely named container is stopped afterward; the temporary credential file is removed. PHPUnit output remains in the printed temporary path. If interrupted by an uncatchable process kill, identify the uniquely named container and stop that container only; never perform a broad Docker prune.

Independent PHP workers under `tests/fixtures/` test OTP, recovery, provisioning/invitations/last-owner rules, catalog quotas/identifiers/imports and inventory replay/conservation/lifecycle races. Preserve the workers: they are executed through Symfony Process, not normal PHPUnit discovery. The full suite includes migration upgrade tests which drop tables **only in the allowlisted disposable test database**.

## Frontend and browser acceptance

```bash
npm run build
python3 tests/run-browser.py
```

Prerequisites: installed Chromium, Node.js with native WebSocket support (verified Node 24), Python 3 and ImageMagick for image acceptance. Stop a Vite development server before this run; the runner refuses a `public/hot` marker instead of silently connecting to a different frontend.

The runner starts loopback PHP, a private SMTP capture and headless Chromium, uses a new `/tmp/ethionext-phase3-*` SQLite/storage/profile directory, and invokes the existing guarded catalog plus inventory fixture. The legacy prefix is required by the fixture allowlist; it does not indicate an old schema. A generated two-pixel PNG is synthetic test input, not a product asset. The SMTP sink never relays email. Services stop on normal completion/failure; private artifacts remain available for diagnosis. Captured OTPs, links, cookies and test databases must not be committed or copied into public reports.

The PHP HTTP process explicitly uses `variables_order=EGPCS` so Laravel's `LARAVEL_STORAGE_PATH` lookup sees the temporary path. Merely setting that environment variable under a `GPCS` HTTP configuration is insufficient. The runner hashes repository storage, bootstrap caches, `.env` and the persistent database before/after, and fails on changes rather than restoring or deleting them. Stop other local processes that mutate those files while running this guard.

All five suites run by default. A targeted run may name `inventory`, `account`, `administration`, `catalog` or `homepage`, each at most once. Every invocation creates fresh fixtures. Do not rerun a write-heavy suite manually against an already used fixture database and interpret identifier collisions as application failures.

Chromium runs with `--no-sandbox` only in this dedicated local synthetic test context. Do not point it at arbitrary sites or use the profile as an ordinary browser. PHP serves from `public/`; generated assets must exist. No browser dependency is installed by the scripts.

## Verified baseline and scope

Maintenance revalidation: **230 discovered tests; SQLite 209 passed / 21 skipped / 2,025 assertions; MariaDB 230 passed / 2,244 assertions.** All SQLite skips are engine-specific tests exercised on MariaDB. Seven inventory races are included, not a separate invented assertion count.

Five Chromium suites cover account recovery/verification, platform-to-owner-to-staff onboarding, catalog/media/CSV, receiving/count review and the public directory. They check English/Amharic/Afaan Oromo and 360/768/1440-pixel layouts, with no JavaScript exceptions in the verified runs. Successful HTTP 200 or compilation alone is not browser acceptance.

Pure numeric tests cover bounds, exact parsing, overflow, rounding, mixed units, largest remainder and FIFO depletion. Feature tests cover tenant/role/plan enforcement, DTO privacy, migration preservation, atomic receipt posting, replay, movement conservation and stale counts. The retained `tests/Unit/ExampleTest.php` is a scaffold assertion, not evidence of feature coverage; do not count it as an inventory/security guarantee.

## Quality and limitations

Use `php -l` for changed PHP and Pint scoped to files owned by the current task. Pint's `--dirty` selection can override explicit file arguments; inspect its finder/configuration before formatting an already dirty checkout. Never format unrelated accumulated changes indiscriminately. Run `git diff --check` and review staged secrets/generated output before committing.

The optional `fontaine` fallback warning does not fail the frontend build. Native-language quality, full assistive-technology testing, real outbound mail, deployment topology/load, distributed sessions, production ImageMagick policy and backup restoration require separate verification. SQLite does not prove lock correctness. Existing-data conversion remains blocked as documented in [LEGACY_INVENTORY_CUTOVER.md](../operations/LEGACY_INVENTORY_CUTOVER.md).
