# Yegara cPanel database qualification

> This is the local qualification record made before the operator's 2026-11-30 report that Yegara deployment works. Its statements that host acceptance was pending describe the time of qualification. The [current host evidence matrix](../../../docs/operations/CPANEL_PREPRODUCTION.md) remains open until redacted checks and a restore result are filed.

Release base `c18cfaae2d7c0c5bfefb890a56e448a4ad2d0405`. Candidate `d394e58f4bf00a5373d4b21073483c018f1d28a2` on local branch `feature/yegara-mariadb-qualification`. The ZIP contains production PHP dependencies, compiled assets and the one-time browser installer. No migration or business-ledger changes.

**Upload artifact** `ethionext-shop-d394e58f4bf0-cpanel.zip`, SHA-256 `27054acff5c32daf097e00e9303e1c839366a237f7abe8e281bd9273be85b35d`. Verify on your computer with `sha256sum -c ethionext-shop-d394e58f4bf0-cpanel.zip.sha256`.

## Replace the current uninstalled copy

1. Keep Directory Privacy on. Retain the old extraction. Check that it has no installed `.env`, `.shop-settings.json` or setup in progress and that the target database is empty. An existing claim, partial migration or private progress file needs the recovery procedure before switching releases.
2. Upload and extract the verified ZIP into a **new private directory** in File Manager. Set the HTTPS subdomain root to the new `ethionext-shop/public`. With a fixed root, copy the new public contents including hidden files and point the web `index.php` shim to the new private application's `public/index.php`. Preserve the host PHP handler, rewrites and Directory Privacy. See [File Manager guide](../../../docs/operations/WEB_INSTALLER.md).
3. Create a new private `storage/app/setup-secret` with a random secret of at least 32 characters and permissions 0600. Open the HTTPS wizard. Enter the full cPanel-prefixed database and dedicated user. If the installer verifies emptiness and reports utf8mb3, select the same database in phpMyAdmin, run **the exact ALTER DATABASE statement displayed**, and retest. Leave global SQL mode and server charset alone.
4. Confirm the test message arrived, finish initial admin setup, sign in and use the delivered verification code. Check that opening setup again returns 404. Keep the host restricted until host acceptance.

## Local environments and test scope

| Check | Result |
| --- | --- |
| Upstream `10.11.19-MariaDB-ubu2204`, InnoDB | Full MariaDB PHPUnit suite, **313 passed, 0 skipped, 4,308 assertions** |
| Upstream `11.4.13-MariaDB-ubu2404`, InnoDB | Full MariaDB PHPUnit suite, **313 passed, 0 skipped, 4,308 assertions** |
| SQLite in memory | **282 passed, 31 engine-specific skips, 3,959 assertions** |
| Production build | Locked Composer install without dev dependencies, strict manifest validation, production platform check, npm ci, Vite build, release-manifest verification, ZIP integrity and SHA-256 passed |
| Provider `10.11.19-MariaDB-cll-lve` | Operator reported this version, InnoDB, phpMyAdmin session `NO_ENGINE_SUBSTITUTION` and initial utf8mb3. The version string passes the installer parser. Actual provider install and runtime acceptance are pending manual upload. |

Ran with PHP 8.5.11, PDO MySQL and Chromium 153.0.8010.52. Local databases, mailboxes and product data were disposable. Both MariaDB test servers began with `NO_ENGINE_SUBSTITUTION`. Browser fixtures additionally started with utf8mb3 as the server and fresh database default. The test harness provisions these defaults before the application runs.

## Database configuration and review

The installer sets its PDO session mode, reads it back and checks all six modes. Laravel uses the same modes when its MySQL and MariaDB connectors open or reopen a connection. The required modes are `ONLY_FULL_GROUP_BY`, `STRICT_TRANS_TABLES`, `NO_ZERO_IN_DATE`, `NO_ZERO_DATE`, `ERROR_FOR_DIVISION_BY_ZERO` and `NO_ENGINE_SUBSTITUTION`. The installed application uses utf8mb4. phpMyAdmin may retain its original session setting.

Setup checks the server version and InnoDB, database privileges, visible tables/views, routines/events and database default charset. It reports version, engine, privilege, SQL-mode and charset failures separately. On an empty database the wizard prints an identifier-quoted, schema-specific charset correction. A populated schema is refused before the wizard offers this SQL. The application issues no global configuration or privilege changes. The fixture user had zero global privileges and used schema-level SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, EVENT and EXECUTE. The latter two make events and routines visible during the fresh-install check.

The review included installer metadata queries and advisory locks, Laravel's two PDO connectors, the existing migration sequence and MariaDB-specific ledger and concurrency coverage in the full suite. The two added unit tests cover approved series and rejection of unqualified server/version strings, including the supplied Yegara spelling.

## Evidence from the extracted ZIP

- **10.11.19 preferred document root.** Completed browser setup with a dedicated database user, then verified three seeded tiers and one initial administrator. The operator submitted the displayed SQL as that user on an empty utf8mb3 database. The nonempty fixture retained its original table and received no charset correction. A SELECT-only account received the dedicated privilege error. Wrong database credentials, invalid SMTP credentials, missing operator access and an incorrect public root produced the appropriate failure.
- **Mail and closure.** A real local authenticated TLS SMTP inbox received the test message, administrator verification code, owner invitation, owner verification and administrator recovery message. The recipients used the received code and links. An SMTP failure was followed by successful resend after the configured cooldown. Setup GET and POST returned 404 after installation. The original key remained intact and no duplicate initial admin appeared.
- **Database sessions.** Seven samples covered two new installer PDO sessions, a live Laravel web request and its reconnect, CLI migration execution, and CLI before and after reconnect. All seven reported utf8mb4 and all six SQL modes. The web and CLI reconnects had distinct MariaDB connection IDs. The global mode was still `NO_ENGINE_SUBSTITUTION`; an ordinary client's initial session also used only that mode.
- **Unicode and money.** Created an Ethiopic product name containing a supplementary-plane character and read back the exact text through product lookup. Created an Ethiopic supplier, posted two FIFO receipts (2 units at ETB 40 and 3 at ETB 50) and sold 3 at ETB 100 with ETB 350 tender. The original COGS was ETB 130. A one-unit resellable refund of ETB 100 reversed ETB 50 COGS. With ETB 100 opening cash and a closing count of ETB 300, the report returned ETB 200 net sales, ETB 80 net COGS, ETB 120 gross profit and zero drawer variance. This check used authenticated application endpoints in the browser and compared report totals with stored ledger values.
- **Interruption and split public root.** On both 10.11.19 and 11.4.13, setup paused after the first committed migration and resumed from a fresh browser session with the original secret and key. Both split-root installations finished, seeded one initial administrator, closed setup and delivered a working OTP. On a separate 10.11.19 installation, a deliberate DDL collision left a migration without a completion record. The wizard refused further migration, preserved the sentinel data and original key, and left the application uninstalled.
- **Host follow-up.** On the restricted Yegara hostname, verify the provider build, schema assignment and grants, selected web PHP, strict sessions, canonical HTTPS/document-root isolation, private media processing, actual SMTP receipt and backup/restore. Upload and deployment remain manual.

## Reproduce locally

Use only disposable targets. The MariaDB images must be available locally. The browser runner requires PHP, Chromium/ChromeDriver, Docker, Node and its local TLS SMTP fixture.

```sh
vendor/bin/phpunit --do-not-cache-result
python3 tests/run-mariadb.py --mariadb 10.11.19
python3 tests/run-mariadb.py --mariadb 11.4
python3 docs/operations/build-cpanel-release.py --commit d394e58f4bf00a5373d4b21073483c018f1d28a2 --output /tmp/yegara-final-release
python3 tests/run-installer.py /tmp/yegara-final-release/ethionext-shop-d394e58f4bf0-cpanel.zip --mariadb 10.11.19
python3 tests/run-installer.py /tmp/yegara-final-release/ethionext-shop-d394e58f4bf0-cpanel.zip --mariadb 11.4 --layout split
```

## Test output

[MariaDB 10.11 PHPUnit](evidence/mariadb-10.11.19.txt) · [MariaDB 11.4 PHPUnit](evidence/mariadb-11.4.txt) · [SQLite PHPUnit](evidence/sqlite.txt) · [Extracted ZIP on 10.11](evidence/zip-10.11.txt) · [Extracted ZIP on 11.4](evidence/zip-11.4.txt).
