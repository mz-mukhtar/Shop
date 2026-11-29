# Testing and verification

The current cPanel candidate is `d394e58f4bf00a5373d4b21073483c018f1d28a2`. Its [qualification record](../../releases/cpanel/d394e58/QUALIFICATION.md) reports 313/313 PHPUnit passes on MariaDB 10.11 and 11.4, 282 SQLite passes with 31 engine-specific skips, production ZIP integrity and extracted-installer browser checks. These are local results; the operator separately reports a working Yegara deployment. The older phase baselines below are dated comparisons, not current pass counts.

Run from the repository root with locked dependencies. Use fresh test runtimes only. `tests/bootstrap.php` refuses persistent SQLite paths, cached application configuration and non-allowlisted MariaDB configurations. Keep any legacy database and archived Shop.zip contents separate.

## Dependency, setup and CI checks

```bash
composer validate --strict --no-check-publish
composer install --no-interaction --prefer-dist
composer check-platform-reqs --lock
composer audit --locked
npm ci
npm audit
```

An unreachable audit registry is an incomplete check. Keep its error evidence and rerun when connectivity is restored. Verify server-only requirements with the [cPanel runtime checklist](../operations/CPANEL_PREPRODUCTION.md). Run `composer test -- --filter=PhaseZeroSetupTest` for the environment and seeder regression checks, or follow the [setup guide](SETUP.md) from a fresh checkout for the complete installation and repeat exercise.

[GitHub Actions](../../.github/workflows/phase-zero.yml) runs the locked dependency checks and both database suites on PHP 8.4 and 8.5, then a separate build, packaging and Chromium job. It provisions no persistent environment and performs no deployment.

## Isolated SQLite

```bash
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' ETHIONEXT_TEST_MYSQL=0 php vendor/bin/phpunit --order-by=random --random-order-seed=261115 --do-not-cache-result
```

For focused work append a test path or `--filter`. `composer test` selects the same in-memory environment without changing existing caches. The bootstrap isolates runtime files, views, caches, sessions, mail, logs and the app key. If the repository has a generated `bootstrap/cache/config.php`, use a separate checkout without that cache. PHPUnit provides a stable Inertia asset version and bypasses Vite asset rendering, so the PHP suite can run before any frontend build. Chromium verifies the real output.

## Disposable MariaDB 10.11 and 11.4

Prerequisites: working Docker access, the **already installed** official image for the selected series and PHP PDO MySQL. Nothing is downloaded by this runner.

```bash
python3 tests/run-mariadb.py --order-by=random --random-order-seed=261115
```

Run `python3 tests/run-mariadb.py --mariadb 10.11.19` and `python3 tests/run-mariadb.py --mariadb 11.4`. Both runners print the actual server build and start the server with `NO_ENGINE_SUBSTITUTION`. For the packaged acceptance run `python3 tests/run-installer.py /absolute/path/to/release.zip --mariadb 10.11.19`. It uses new databases with the reported utf8mb3 default, corrects only a verified empty schema as the ordinary user, checks strict sessions through reconnects and runs the received-mail and reconciled shop-day journeys.

The runner generates credentials, binds an ephemeral loopback port, creates `ethionext_phase1_test_<8 hex>` with user `ethionext_test`, and opts into the existing strict bootstrap. Data resides on a container tmpfs. Only its own uniquely named container is stopped afterward; the temporary credential file is removed. PHPUnit output remains in the printed temporary path. If interrupted by an uncatchable process kill, identify the uniquely named container and stop that container only; never perform a broad Docker prune.

Independent PHP workers under `tests/fixtures/` test OTP, recovery, provisioning/invitations/last-owner rules, catalog quotas/identifiers/imports and inventory replay/conservation/lifecycle races. Preserve the workers: they are executed through Symfony Process, not normal PHPUnit discovery. The full suite includes migration upgrade tests which drop tables **only in the allowlisted disposable test database**.

## Frontend and browser acceptance

```bash
npm ci
npm run build
python3 tests/run-browser.py
python3 tests/run-browser.py --split-document-root
```

Prerequisites include Chromium or Chrome, Node.js with native WebSocket support (verified Node 24), Python 3 and ImageMagick for image acceptance. Stop any Vite development server before the run. The browser runner rejects a `public/hot` marker.

The runner starts loopback PHP, a private SMTP capture and headless Chromium, uses a new `/tmp/ethionext-phase3-*` SQLite/storage/profile directory, and invokes the existing guarded catalog plus inventory fixture. The legacy prefix is required by the fixture allowlist; it does not indicate an old schema. A generated two-pixel PNG is synthetic test input, not a product asset. The SMTP sink never relays email. Services stop on normal completion/failure; private artifacts remain available for diagnosis. Captured OTPs, links, cookies and test databases must not be committed or copied into public reports.

The PHP HTTP process explicitly uses `variables_order=EGPCS` so Laravel's `LARAVEL_STORAGE_PATH` lookup sees the temporary path. Merely setting that environment variable under a `GPCS` HTTP configuration is insufficient. The runner hashes repository storage, bootstrap caches, `.env` and the persistent database before/after, and fails on changes rather than restoring or deleting them. Stop other local processes that mutate those files while running this guard.

All five suites run by default. A targeted run may name `inventory`, `account`, `administration`, `catalog` or `homepage`, each at most once. Every invocation creates fresh fixtures. Do not rerun a write-heavy suite manually against an already used fixture database and interpret identifier collisions as application failures.

Chromium runs with `--no-sandbox` only in this dedicated local synthetic test context. Use the supplied loopback server and synthetic profile. In direct mode PHP serves `public/`. Split mode copies only the public files with a small index shim that invokes the original entry point. It checks the same compiled asset and route behavior with separate directories. These local runs do not emulate the provider's Apache/LiteSpeed directives, PHP handler, gate or TLS.

To exercise production vendors and compiled-only pages, extract the candidate from the [package procedure](../operations/CPANEL_PREPRODUCTION.md) to a fresh temporary directory. Run the same browser suites with `python3 tests/run-browser.py --runtime-root "$release_dir/ethionext-shop" --split-document-root` from its matching source checkout. The runner prepares synthetic fixtures using the development checkout and serves requests from the archive in a separate preproduction PHP process. Inertia checks for original JSX files in local/testing environments. The preproduction archive resolves components through the compiled client.

## Phase 0 verification baseline

The starting checkout at `30dfe30729514485b5007a74c78c44b918977c36`, including the pending inventory patch, independently reproduced **242 SQLite passes, 21 skips and 2,704 assertions**, **263 MariaDB passes and 2,923 assertions**, a passing build and five passing Chromium suites. The first in-place browser invocation reached all five suites but flagged a checkout-state change. A private copy passed its full file-isolation guard. This is the comparison baseline, separate from the patched results.

| Phase 0 cleanup candidate | Local result |
| --- | --- |
| PHPUnit on PHP 8.5.11 and PHP 8.4.28 | SQLite **247 passed, 21 skipped, 2,728 assertions** per runtime. The 21 skips are MariaDB-specific and ran on MariaDB. Cleanup removed one placeholder test and its single assertion. |
| MariaDB 11.4 PHPUnit on both PHP versions | **268 passed, zero skipped, 2,947 assertions** per runtime, including migration coverage and independent-process concurrency. |
| Setup lifecycle | A clean copy installed with `composer setup`, initialized `.env` against an explicit empty SQLite file, migrated and seeded reference plans. The repeat retained the exact environment and database hashes. Forced preproduction demo seeding was rejected. The six setup regressions passed. |
| Clean frontend build | `npm ci` and `npm run build` passed on Node.js 24.21.0. Vite emitted an optional Fontaine fallback warning. |
| Browser acceptance | **Five passed in direct mode and five in split mode**, with zero JavaScript exceptions, no skipped suites, and local SMTP invitation/verification/recovery acceptance. |
| Platform and workflow | Composer strict validation and lockfile platform checks passed, including PHP 8.4.28. `composer prohibits php 8.4.0 --locked` identified Symfony's **8.4.1** floor. GitHub Actions syntax passed actionlint locally. Hosted Actions execution is pending a push or pull request. |

The fresh Composer lockfile audit returned **zero advisories and zero abandoned packages**, down from **15 advisory matches across seven packages**. The full npm dependency audit returned **zero advisories before and after**. The npm lockfile stayed unchanged. Composer resolved exactly seven upgrades with zero dependency additions or removals.

| PHP package | Before | Patched |
| --- | --- | --- |
| `laravel/framework` | 13.36.0 | 13.40.0 |
| `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` | 8.1.9 | 8.1.12 |
| `symfony/mailer`, `symfony/mime` | 8.1.7 | 8.1.12 |
| `symfony/yaml` | 8.1.8 | 8.1.12 |

Updates stay within the Laravel 13 and Symfony 8.1 lines. The Composer resolver is pinned to PHP 8.4.1 so future lockfile resolution preserves this version floor. Check the real runtime separately with `composer check-platform-reqs`. [Laravel security release](https://github.com/laravel/framework/security/advisories/GHSA-63hm-g96r-2m2q) · [Symfony security release](https://symfony.com/blog/symfony-8-1-12-released)

Five Chromium suites cover account recovery/verification, platform-to-owner-to-staff onboarding, catalog/media/CSV, receiving/count review and the public directory. They check English/Amharic/Afaan Oromo and 360/768/1440-pixel layouts, with no JavaScript exceptions in the verified runs. Successful HTTP 200 or compilation alone is not browser acceptance.

Pure numeric tests cover bounds, exact parsing, overflow, rounding, mixed units, largest remainder and FIFO depletion. Feature tests cover tenant/role/plan enforcement, DTO privacy, migration preservation, atomic receipt posting, replay, movement conservation and stale counts.

## Quality and limitations

Use `php -l` for changed PHP and Pint scoped to files owned by the current task. Pint's `--dirty` selection can override explicit file arguments; inspect its finder/configuration before formatting an already dirty checkout. Never format unrelated accumulated changes indiscriminately. Run `git diff --check` and review staged secrets/generated output before committing.

Native-language quality, full assistive-technology testing, real outbound mail, provider topology/load, secure cookies and TLS, provider ImageMagick policy and host restore require separate evidence. See the [cPanel compatibility matrix](../operations/CPANEL_PREPRODUCTION.md#compatibility-matrix). Legacy-data conversion remains blocked for affected inventory. [Legacy inventory cutover](../operations/LEGACY_INVENTORY_CUTOVER.md)

## Receiving, catalog search and shelf labels

The inventory suite searches beyond 500 items, edits and cancels saved drafts, posts a mixed-unit receipt and reads saleable stock. The MariaDB suite races edit, cancellation and posting using independent connections. The homepage suite searches a fifteen-product synthetic catalog and follows a paginated shop profile at 360 px.

For shelf-label acceptance install OpenSSL, Poppler (`pdftoppm`) and ZBar (`zbarimg`) on the test machine. Run `python3 tests/run-browser.py --shelf-label`. The option also works with `--split-document-root` and `--runtime-root`. It creates a disposable loopback TLS certificate, prints a PDF, rasterizes and decodes its QR, then opens the exact URL anonymously before and after changing the price and name. The PDF and raster are written under the reported disposable screenshots directory. Verify separately with printed stock and physical phones.

## Historical cash retail checkpoint

Use the same isolated SQLite, MariaDB 11.4 and Chromium commands above. The inventory browser suite now prints and decodes the counter product label when `--shelf-label` is selected, posts two supplier receipts, associates an offline customer, sells across both lots, approves and posts a return, reconciles the till, reverses an expense and reads the report. The account and catalog browser suites continue to exercise invitation, recovery, onboarding, product photos and publication. Use `--split-document-root` and then `--runtime-root PATH --split-document-root --shelf-label` with the extracted candidate.

The pre-installer cash retail checkpoint contained 300 PHP tests. SQLite passed 270 and skipped 30 engine-specific tests. MariaDB passed 300, including independent-process receipt, checkout and refund races. `CashCheckoutTest`, `CustomerReturnsTest`, `OwnerReportsTest` and `InventoryConcurrencyTest` cover the ledger and authorization regressions. The later `d394e58` candidate's 313-test result is recorded at the top of this page and in its qualification record.
