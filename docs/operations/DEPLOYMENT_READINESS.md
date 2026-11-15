# Deployment readiness and known limitations

This repository is ready for continued reviewed engineering, not an automatic production deployment. Passing isolated tests does not authorize migrations, activate demo accounts or resolve product policies.

## Release gates

- **Legacy inventory:** 83 validated scalar conversions and 56 blocked audit cases remain the tested clone outcome. Resolve precision/provenance using [LEGACY_INVENTORY_CUTOVER.md](LEGACY_INVENTORY_CUTOVER.md); preserve historical sales and unknown provenance.
- **Schema and identity:** six pending additive migrations require an authorized, backed-up upgrade. Legacy accounts remain disabled pending review; use explicit platform bootstrap and eligible plan snapshots. Never use demo passwords or factory activation as production provisioning.
- **Approvals:** P-01/P-02/P-04/P-06/P-07 remain approved with their existing dates/records. P-03/P-05/P-08 remain unresolved. No exact public stock; no valuation-dependent count posting/returns/refunds; no new catalog fallback or automatic translation.
- **Mail:** validate actual provider credentials, TLS, sender/domain, delivery, application URLs and failure behavior. Local SMTP browser tests are not real-provider evidence. OTP/account links refuse log or inappropriate compound transports; do not weaken this to make delivery appear successful.
- **Runtime:** maintain 64-bit PHP and locked packages; verify MariaDB 11.4 behavior, writable private storage, shared cache/rate limits/session handling and secure HTTPS/proxy/cookie configuration. Test negative CSRF/origin cases, session lifetime and revocation in the actual topology.
- **Media:** verify patched ImageMagick, restrictive coder/security policy, command execution/timeouts, PNG/JPEG/WebP support and private image routes. The default executable is `/usr/bin/magick`; no untrusted client MIME bypass is allowed.
- **Recovery:** take consistent database/media backups, protect the app key and secrets, and prove restoration. Additive migrations favor forward repair; do not assume `migrate:rollback` is a safe business-data recovery plan.
- **Database defense:** selected new composite tenant FKs exist; legacy relationship/deletion hardening remains partial. Model immutability and audit events are not tamper-proof against unrestricted SQL access. Restrict database privileges and operational tooling accordingly.
- **Retention:** plan bounded cleanup for expired credentials/import previews and orphaned media without erasing active abuse budgets. Image cleanup is best effort after commit. No global purge command is provided.
- **UX:** human Amharic/Afaan Oromo and accessibility review remain needed. Product/category/receipt selectors bounded at 500 candidates need searchable pagination for larger shops. Receipt drafts cannot currently be edited/cancelled. CSV creates catalog metadata only; no stock, costs, image or publication import.
- **Inventory error navigation:** the existing 409/429 HTML exception handler in `bootstrap/app.php` has catalog-specific redirects but defaults other shop routes to the staff page. An inventory conflict/throttle can therefore lead a storekeeper to a forbidden staff screen and lose the inventory-specific message. Add explicit inventory return destinations and regression coverage in a separate behavior change; maintenance did not alter the handler.
- **Scale:** high-load behavior, deployment process limits and multi-instance topology have not been certified. Existing independent-process tests cover specified races, not every operational failure.

## Security and integration invariants

Keep scoped tenant context fail-closed and clear it reliably. Recheck current enabled/verified accounts, ownership, role ceilings, deny restrictions, shop lifecycle and plan entitlement on writes. A platform identity is never an implicit shop employee. Missing/unknown entitlements do not mean unlimited access. Quota admissions and inventory operations share tenant coordination.

Keep hashed, single-use, purpose/account/target-bound OTP and account-link lifecycles, delivery state, throttles and session-version revocation. Public and private DTOs must not serialize unrestricted models. Production logs must not contain raw OTPs, reset/invitation tokens or personal request payloads.

Quantities and financial values retain approved integer scales and bounds. Batch pools are authoritative; movements are append-only application history; FIFO uses availability posting time. Tax configuration is customizable and has not been certified for legal compliance.

## Deferred business functionality

POS/payment/till operations, return/refund valuation, stock adjustment posting, expenses entry, financial reporting, customer credit workflows, automated recurring billing, public checkout/delivery and multi-shop switching are not completed product features. Preserve reusable schemas and historical data rather than removing them as apparently unused code.

For actual verification commands and scope see [TESTING.md](../development/TESTING.md). Historical reports were archived externally after consolidating these outstanding requirements; they are not runtime dependencies.
