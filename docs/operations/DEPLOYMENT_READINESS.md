# Deployment readiness and known limitations

The cPanel candidate is locally qualified, and the operator reports a working Yegara deployment. This page tracks remaining evidence and product boundaries; a working host report does not by itself prove every acceptance and recovery check. Passing isolated tests does not authorize migrations on existing business data or resolve open product policies.

The [cPanel runbook](CPANEL_PREPRODUCTION.md) owns the package procedure, host acceptance matrix and restore checklist. Keep local verification, the reported host outcome and filed host evidence separate. The exact package and local qualification are in [releases/cpanel/d394e58](../../releases/cpanel/d394e58/).

## Release gates

- **Legacy inventory:** 83 validated scalar conversions and 56 blocked audit cases remain the tested clone outcome. Resolve precision/provenance using [LEGACY_INVENTORY_CUTOVER.md](LEGACY_INVENTORY_CUTOVER.md); preserve historical sales and unknown provenance.
- **Schema and identity:** inspect `php artisan migrate:status` on the actual target. The historical preserved demo had unapplied migrations at its last recorded inspection; current source contains later retail and installer migrations. Existing-business upgrades require an authorized, backed-up plan. Legacy accounts remain disabled pending review; use explicit platform bootstrap or the fresh browser installer as applicable. Never use demo passwords or factory activation as production provisioning.
- **Approvals:** Use the dated architecture register. P-03 publishes stock status only and shows “Ask the shop” for unresolved legacy holdings. P-05 enables original-sale customer returns under recorded authorization. Correction and opening valuation and P-08 catalog language remain pending.
- **Mail:** validate actual provider credentials, TLS, sender/domain, delivery, application URLs and failure behavior. Local SMTP browser tests are not real-provider evidence. OTP/account links refuse log or inappropriate compound transports; do not weaken this to make delivery appear successful.
- **Runtime:** maintain 64-bit PHP 8.4.1+ within PHP 8 and locked packages; the candidate was locally qualified on MariaDB 10.11 and 11.4. Verify the selected host PHP, database sessions, writable private storage, shared cache/rate limits/session handling and secure HTTPS/proxy/cookie configuration. Test negative CSRF/origin cases, session lifetime and revocation in the actual topology.
- **Media:** verify patched ImageMagick, restrictive coder/security policy, command execution/timeouts, PNG/JPEG/WebP support and private image routes. The configured executable can be `magick` or `convert`; the host installer checks it. No untrusted client MIME bypass is allowed.
- **Recovery:** take consistent database/media/configuration backups, including `.shop-settings.json` on browser-installed sites; protect the app key and secrets, and prove restoration on a separate target. Additive migrations favor forward repair; do not assume `migrate:rollback` is a safe business-data recovery plan.
- **Database defense:** selected new composite tenant FKs exist; legacy relationship/deletion hardening remains partial. Model immutability and audit events are not tamper-proof against unrestricted SQL access. Restrict database privileges and operational tooling accordingly.
- **Retention:** plan bounded cleanup for expired credentials/import previews and orphaned media without erasing active abuse budgets. Image cleanup is best effort after commit. No global purge command is provided.
- **UX:** Receiving supports paginated search, draft edit and cancellation. CSV imports catalog metadata only. Physical printing, owner usability and native-language review require field acceptance.
- **Inventory error navigation — resolved:** [BusinessErrorRedirect](../../app/Support/BusinessErrorRedirect.php) maps known inventory failures to authorized receiving, receipt, count or stock pages using named routes. It rechecks current account/capability and tenant ownership, including unbound IDs when throttling precedes binding. Lost destination access falls back to the account page; a revoked account/session receives the existing forbidden response. Unknown routes do not fall back to staff. Ordinary HTML uses redirects; Inertia mutations use 303 with operation errors. Inventory messages and rate-limit headers, including `Retry-After`, survive; the shared layout displays translated errors/retry guidance with keyboard focus. JSON retains actual 409/429 statuses and Inertia asset-version/location 409 responses remain untouched. [Regression tests](../../tests/Feature/InventoryErrorNavigationTest.php) cover conflicts, throttling, unchanged rejected operations, authorization and existing catalog/staff/platform behavior. [Chromium coverage](../../tests/browser/inventory-smoke.mjs) verifies stale receipt/count flows and storekeeper throttling at 360/768/1440 pixels in all three UI languages. This fix does not resolve any other release gate.
- **Scale:** high-load behavior, deployment process limits and multi-instance topology have not been certified. Existing independent-process tests cover specified races, not every operational failure.

## Security and integration invariants

Keep scoped tenant context fail-closed and clear it reliably. Recheck current enabled/verified accounts, ownership, role ceilings, deny restrictions, shop lifecycle and plan entitlement on writes. A platform identity is never an implicit shop employee. Missing/unknown entitlements do not mean unlimited access. Quota admissions and inventory operations share tenant coordination.

Keep hashed, single-use, purpose/account/target-bound OTP and account-link lifecycles, delivery state, throttles and session-version revocation. Public and private DTOs must not serialize unrestricted models. Production logs must not contain raw OTPs, reset/invitation tokens or personal request payloads.

Quantities and financial values retain approved integer scales and bounds. Batch pools are authoritative; movements are append-only application history; FIFO uses availability posting time. Tax configuration is customizable and has not been certified for legal compliance.

## Deferred business functionality

Cash POS, tills, original-sale refunds, expenses, customers and reports have local acceptance coverage. Opening stock, valued count corrections, customer credit, automated recurring billing, public checkout/delivery and multi-shop switching remain outside the approved release.

For actual verification commands and scope see [TESTING.md](../development/TESTING.md). Dated audits and design plans are identified in the [documentation map](../README.md); they are not runtime dependencies.
