# EthioNext Shop

EthioNext Shop is a multi-tenant retail management application for Ethiopian shops, with a public shop and product discovery directory. Purchases take place at the physical shop; online checkout and delivery are not implemented.

## Current capabilities

- Password authentication, email verification, single-use recovery and invitations.
- Platform-provisioned shops, activation/suspension, staff administration and six-role authorization.
- Tenant-isolated catalog, categories, suppliers, private product images and metadata-only CSV imports/exports.
- Manual subscription assignment, staff/product limits and publication eligibility.
- Exact quantity/money utilities, supplier receiving, landed-cost component pools, batch stock, movement history and stock-count preparation/review.
- React shop portal and public directory with English, Amharic and Afaan Oromo interface strings.

**This is a verified development baseline, not a production-ready deployment.** Existing inventory conversion is partially blocked: the tested legacy clone has 83 validated scalar conversions and 56 blocked audit cases (48 precision cases and eight batch-provenance cases). The original database has not been migrated. Counts cannot post adjustments; POS, returns/refunds, financial reporting and automated billing remain later work.

P-01/P-02/P-04/P-06/P-07 are approved. P-03 public-stock privacy, P-05 adjustment/return valuation and P-08 catalog-content translation remain unresolved. Public responses expose availability, not exact stock or costs. See the [decision register](docs/architecture/ARCHITECTURE_DECISIONS.md) and [legacy cutover procedure](docs/operations/LEGACY_INVENTORY_CUTOVER.md).

## Stack and requirements

Laravel 13, Inertia 3, React 19, Tailwind CSS 4 and Vite 8. Use the committed Composer/npm lockfiles. Verified locally with 64-bit PHP 8.5.11, Node.js 24.21.0, SQLite 3.53.4 and MariaDB 11.4. Exact arithmetic requires 64-bit PHP. Product image sanitization requires the configured ImageMagick CLI. Python 3, Docker and Chromium are needed for the optional production-engine/browser test runners.

## Development

Follow [SETUP.md](docs/development/SETUP.md) before running database commands. Use a new, explicitly selected local database; preserve any existing `.env`, app key and data. Do not use `composer setup`, default demo seeding or `migrate:fresh` on an existing checkout's database.

With dependencies installed and your isolated development environment configured:

```bash
npm run dev
```

Run `php artisan serve` in another terminal, or use the existing `composer run dev` workflow. `npm run build` produces frontend assets. Configuration comes from `.env.example` and `config/`; never commit actual environment files or credentials. Account mail deliberately fails closed with the default log mailer: configure a private SMTP sink or a verified provider.

## Verification

From the repository root, with installed dependencies:

```bash
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' ETHIONEXT_TEST_MYSQL=0 php vendor/bin/phpunit --do-not-cache-result
python3 tests/run-mariadb.py --order-by=random --random-order-seed=261115
npm run build
python3 tests/run-browser.py
```

The MariaDB runner requires an already available `mariadb:11.4` image; it never pulls an image. Both runners create disposable environments and stop their own services. The browser runner uses synthetic fixtures and private loopback SMTP; its captured credentials/artifacts must remain outside Git. Full prerequisites and safety guards are in [TESTING.md](docs/development/TESTING.md).

Verified baseline: SQLite **209 passed / 21 MariaDB-only skips / 2,025 assertions**; MariaDB **230 passed / 2,244 assertions**, including independent-process races. Five Chromium suites cover account, administration, catalog, inventory and public flows in three languages at 360/768/1440 pixels. These checks do not prove production deliverability, restore capability, translation quality or legal tax compliance.

## Engineering and operations

- [Architecture overview](docs/architecture/ARCHITECTURE_OVERVIEW.md): current components and boundaries.
- [Decisions](docs/architecture/ARCHITECTURE_DECISIONS.md), [domain contracts](docs/architecture/DOMAIN_CONTRACTS.md), [role matrix](docs/architecture/ROLE_PERMISSION_MATRIX.md): authoritative approvals and invariants.
- [Database compatibility](docs/architecture/DATABASE_COMPATIBILITY.md), [MVP scope](docs/architecture/MVP_SCOPE.md), [reference reuse](docs/architecture/SHOPE_MARKET_REUSE_MATRIX.md).
- [Migration runbook](docs/operations/DATABASE_MIGRATIONS.md), [legacy inventory cutover](docs/operations/LEGACY_INVENTORY_CUTOVER.md), [deployment readiness](docs/operations/DEPLOYMENT_READINESS.md).

Private operations require current enabled/verified identity, authorized tenant context, capability and plan checks. Platform privileges do not imply shop impersonation. Inventory values use exact component pools; no independent product stock counter is permitted. Raw SQL and bulk writes can bypass application safeguards and are not supported business entry points. Report suspected vulnerabilities privately to the project maintainers without posting tokens or customer data.
