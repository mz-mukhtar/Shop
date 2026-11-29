# EthioNext Shop

EthioNext Shop is a multi-tenant retail management application for Ethiopian shops, with a public shop and product discovery directory. Purchases take place at the physical shop; online checkout and delivery are not implemented. This repository's current local `main` includes the qualified cPanel source at `d394e58f4bf00a5373d4b21073483c018f1d28a2`.

## Current capabilities

- Password authentication, email verification, single-use recovery and invitations.
- Platform-provisioned shops, activation/suspension, staff administration and six-role authorization.
- Tenant-isolated catalog, categories, suppliers, private product images and metadata-only CSV imports/exports.
- Manual subscription assignment, staff/product limits and publication eligibility.
- Exact quantity/money utilities, supplier receiving, landed-cost component pools, batch stock, movement history and stock-count preparation/review.
- Cash checkout, FIFO cost allocation, original-sale returns and refunds, till reconciliation, customer and operating-expense records, and owner reports/exports.
- Platform Overview, Shops, Plans and Activity; role-specific shop and cashier workspaces; public shop/product contact actions and shelf labels.
- React shop portal and public directory with English, Amharic and Afaan Oromo interface strings.

**The current source and cPanel artifact are locally qualified.** The operator reports that the Yegara deployment works; the repository does not yet contain a completed, redacted host acceptance matrix or restore record. Existing inventory conversion remains partially blocked. The tested legacy clone has 83 validated scalar conversions and 56 blocked audit cases (48 precision and eight batch-provenance cases). Counts can be reviewed but cannot post valued adjustments. Automated billing is deferred.

P-01/P-02/P-03/P-04/P-06/P-07 are approved; P-05 is approved for customer returns only. Stock-correction/opening valuation and P-08 catalog-content translation remain unresolved. Public responses expose availability, not exact stock or costs. See the [decision register](docs/architecture/ARCHITECTURE_DECISIONS.md) and [legacy cutover procedure](docs/operations/LEGACY_INVENTORY_CUTOVER.md).

## Stack and requirements

Laravel 13, Inertia 3, React 19, Tailwind CSS 4 and Vite 8. Use the committed Composer/npm lockfiles. The locked PHP minimum is 64-bit PHP 8.4.1 within PHP 8. Product image sanitization requires the configured ImageMagick CLI. Python 3, Docker and Chromium or Chrome serve the local test runners. [Local setup and runtime requirements](docs/development/SETUP.md)

## Development

Follow [SETUP.md](docs/development/SETUP.md) before running database commands. `composer setup` is dependency installation only. The explicit local initializer creates the environment and key for a new installation. Migration is separate. Preserve any existing `.env`, app key and data.

For an isolated local MariaDB and SMTP environment, use [the checked-in Docker Compose setup](deploy/docker/README.md). It builds from the lockfiles and binds the site and inbox to localhost.

With dependencies installed and your isolated development environment configured, run:

```bash
npm run dev
```

Run `php artisan serve` in another terminal, or use the existing `composer run dev` workflow. `npm run build` produces frontend assets. Configuration comes from `.env.example` and `config/`; never commit actual environment files or credentials. Account mail deliberately fails closed with the default log mailer: configure a private SMTP sink or a verified provider.

## Verification

From the repository root, with installed dependencies:

```bash
composer test
python3 tests/run-mariadb.py --order-by=random --random-order-seed=261115
npm ci
npm run build
python3 tests/run-browser.py
python3 tests/run-browser.py --split-document-root
```

The MariaDB runner requires an already available `mariadb:11.4` image; it never pulls an image. Both runners create disposable environments and stop their own services. The browser runner uses synthetic fixtures and private loopback SMTP; its captured credentials/artifacts must remain outside Git. Full prerequisites and safety guards are in [TESTING.md](docs/development/TESTING.md).

See the [verification guide](docs/development/TESTING.md) for release-specific pass/skip counts and historical comparisons. The [GitHub Actions workflow](.github/workflows/phase-zero.yml) runs checks after push or on pull requests. The [cPanel runbook](docs/operations/CPANEL_PREPRODUCTION.md) covers packaging, restricted hosting and restore acceptance. The [documentation index](docs/README.md) identifies current guides and historical records; [versioned deliverables](releases/README.md) include the qualified cPanel ZIP and the earlier walkthrough.

## Engineering and operations

- [Architecture overview](docs/architecture/ARCHITECTURE_OVERVIEW.md): current components and boundaries.
- [Decisions](docs/architecture/ARCHITECTURE_DECISIONS.md), [domain contracts](docs/architecture/DOMAIN_CONTRACTS.md), [role matrix](docs/architecture/ROLE_PERMISSION_MATRIX.md): authoritative approvals and invariants.
- [Database compatibility](docs/architecture/DATABASE_COMPATIBILITY.md), [MVP scope](docs/architecture/MVP_SCOPE.md), [reference reuse](docs/architecture/SHOPE_MARKET_REUSE_MATRIX.md).
- [Migration runbook](docs/operations/DATABASE_MIGRATIONS.md), [legacy inventory cutover](docs/operations/LEGACY_INVENTORY_CUTOVER.md), [deployment readiness](docs/operations/DEPLOYMENT_READINESS.md).

Private operations require current enabled/verified identity, authorized tenant context, capability and plan checks. Platform privileges do not imply shop impersonation. Inventory values use exact component pools; no independent product stock counter is permitted. Raw SQL and bulk writes can bypass application safeguards and are not supported business entry points. Report suspected vulnerabilities privately to the project maintainers without posting tokens or customer data.
