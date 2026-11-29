# Shope_Market reuse matrix

> Historical source comparison and adaptation plan. Shope_Market is a read-only reference, not a deployed dependency. Use the [architecture overview](ARCHITECTURE_OVERVIEW.md) for current EthioNext Shop components.

Date: 2026-11-15. **Shope_Market remains strictly read-only. No code/assets/tests were copied.** A/B source prefixes are defined in [overview](ARCHITECTURE_OVERVIEW.md).

Destinations below are **proposed target paths** unless explicitly called existing. Their spelling describes integration intent, not generated scaffolding. Keep one implementation per concern; use the target dependency set and Laravel 13 APIs confirmed at implementation time.

Categories: **Directly reusable**, **Adapt with changes**, **Reference design/behavior**, **Exclude**. Direct compatibility does not waive license preservation, authorization at callers, or tests.

| Source location | Value/category | Destination | Required changes and tests | Phase/risk |
| --- | --- | --- | --- | --- |
| `B:app/Models/User.php:13` | Safe class attributes; reference behavior | Existing `A:app/Models/User.php` | Correct placement; whitelist profile fields; never import source customer role; test serialization/mass assignment | 1 / low |
| `B:app/EmailOtpService.php:24` | Locking, binding, delivery failure; adapt | Existing `A:app/Services/OtpService.php`, `OtpCode` | Keep target hash format/store; durable budgets, configured cooldown/caps, atomic consumption; adapt AccountFeatureTest scenarios | 1 / medium |
| `B:app/Services/AccountLinks.php:14` | Hashed reset/invite links; adapt | `app/Services/Auth/AccountLinks.php` | Target roles/email/session version, generic responses, single-use delivery/recovery behavior | Accounts / medium |
| `B:app/Http/Controllers/AuthController.php:14` | Login/logout safeguards; adapt | `app/Http/Controllers/Auth/` | Disabled/verified/tenant lifecycle, session regeneration, rate keys; no single-store redirects | Accounts / medium |
| `B:app/Http/Middleware/AccountSession.php:14` | Session revocation; adapt | `app/Http/Middleware/AccountSession.php` | Add target enabled/version schema and account-area exceptions; test other-session invalidation | Accounts / medium |
| `B:app/Http/Controllers/StaffController.php:19` | Invitations/last-owner protection; adapt | Shop staff service/controller | Tenant coordination and six-role matrix; strip installation permissions; test cross-shop/last-owner races | Accounts / high |
| `B:app/Services/Exact.php:9` | Decimal parsing/formatting; adapt | `app/Support/Exact.php` | Canonical `pcs`, quantity scale3, cost scale4, percent scale4, checked bounds; map translations | Numeric phase / medium |
| `B:app/Services/RetailOperation.php:37` | Pure proportional-allocation algorithm; directly reusable concept/algorithm | Proposed exact numeric helper | Preserve preconditions, extend floor/remainder form for overhead allocation, overflow tests; algorithm only, not global DB wrapper | Numeric phase / medium |
| `B:app/Services/RetailOperation.php:11` | Payload-bound operation replay; adapt | `app/Services/TenantOperation.php` | Tenant-key uniqueness, canonical hash, current actor authorization and owned result; independent-process tests | Inventory/POS / high |
| `B:app/Services/CatalogService.php:18` | Identifier/unit/publishing validation; adapt | `app/Services/Catalog/` | Tenant ownership/uniqueness, target specs/lifecycle, deny mass assignment and invalid parents | Catalog / medium |
| `B:app/Services/CatalogContent.php:13` | Translation readiness; adapt | Catalog content validation | P-08 fallback rather than blindly requiring source's full locale copy; test same-locale/fallback privacy | Catalog / medium |
| `B:app/Services/ProductImage.php:12` | Decode/re-encode private images; adapt | Catalog image service | Tenant storage paths/quotas/ownership; image type/size/dimension and access tests | Catalog / medium |
| `B:app/Services/ProductCsv.php:15` | Preview/revalidate/atomic import; adapt | Catalog import service | Target format, tenant category/identifier resolution, opening batches rather than product balances; rollback/replay tests | Catalog/receiving / high |
| `B:app/Services/SafeCsv.php:7` | Formula-safe cells/stream download; directly reusable | `app/Services/SafeCsv.php` | Laravel helper compatibility; enforce authorization and explicit field schema before helper call | Reports / low |
| `B:app/Services/StockService.php:14` | Quantity guards, movements and request replay; adapt | Inventory movement service | Batch authority/cost pools; no independent product on-hand counter; quantity/value reconciliation tests | Inventory / high |
| `B:app/Services/CountService.php:15` | Snapshot, submit and stale review; adapt | Inventory count services | Batch reconciliation/gain valuation, role matrix, tenant-aware snapshot/version checks | Inventory / high |
| `B:app/Services/SaleService.php:71` | Quote/revalidation/atomic sale; adapt | Sales service + target batch allocator | Replace current cost with exact FIFO pools; raw quote is private; tenant, payment and operation contracts | POS / high |
| `B:app/Services/SaleService.php:155` | Return caps/original-value reversal; adapt | Sales return service | Original allocation links, original component values and posted COGS, return disposition; tiny partial tax/refund tests | POS/returns / high |
| `B:app/Services/TillService.php:16` | Session ownership, expected cash, close/review; adapt | Cash services | Tenant/till ownership, common lock order, real open-session FK and capability checks | Cash / high |
| `B:app/Services/PricingService.php:14` | Offers/date/override behavior; adapt selectively | Sales/catalog pricing service | Initial MVP can use explicit overrides only; target rate scale and per-tenant settings; snapshot tests | POS/later offers / medium |
| `B:app/Services/ReportPeriod.php:23` | Local-time boundaries/comparisons; adapt | Reporting period helper | Per-tenant timezone, UTC storage, tested range limits; freeze time | Reports / medium |
| `B:app/Services/OwnerReports.php:61` | Event-based sales/refund metrics; adapt | Reporting services | Rewrite raw joins with tenant predicates and target posted costs; prevent aggregate re-rounding drift | Reports / high |
| `B:app/Services/OperationsReports.php:11` | Stock/cash/activity reporting; adapt | Operational report services | Batch values, quota/role/privacy, bounded aggregation and explicit tenant filters | Reports / high |
| `B:app/Services/Storefront.php:11`, `:51` | Publication query/public DTO; adapt | Proposed `app/Services/PublicDirectoryQuery.php`, existing HomeController | Active/public tenant + published product filters, child tenant equality, safe decimal prices, bounded pagination | 1 then directory / high value |
| `B:app/Services/CustomerDirectory.php:12` | Registered-account history/state; reference/adapt later | Future account directory only | Not equivalent to offline customers/credit; explicit linkage/PII/export policies | Deferred extension / medium |
| `B:resources/views/layout.blade.php`, `navigation/sidebar.blade.php`, `portal.blade.php` | Functional shell/design; reference | React Layouts/Components/Shop dashboard | JSX conversion, capabilities/tenant/locale props, lifecycle cleanup, keyboard/mobile tests | Portal / medium |
| `B:resources/views/catalog/` | Catalog/count/import screens; reference | React Shop catalog/inventory pages | Inertia forms, target fields, safe costs, batch receiving additions; no Blade copy | Catalog/inventory / medium |
| `B:resources/views/sales/` | POS/till/receipt/return screens; reference | React Shop POS/Cash pages | Exact value strings, accessible scanner/quantity/tender flow, safe quote props and print styling | POS / high |
| `B:public/app.css`, `experience.css`, `experience.js` | Tokens/responsive/focus patterns; reference/adapt | Target CSS/components | Scope selectors against Tailwind, replace DOM scans with React behavior, observer/event cleanup | Portal / medium |
| `B:public/reports.js`, `resources/views/reports/chart.blade.php` | Lightweight SVG chart interaction; adapt | React report charts | Explicit data contract, ResizeObserver cleanup, accessibility; display estimates only | Reports / medium |
| `B:resources/views/navigation/icon.blade.php` | SVG geometry; directly reusable asset | React icon components | Convert markup/attributes, preserve provenance; Blade wrapper itself is reference | Portal / low |
| `B:public/fonts/NotoSansEthiopic-Regular.ttf`, `LICENSE.txt:7` | Ethiopic font; directly reusable asset | Target public/build font asset | Preserve OFL-1.1 notice and font naming obligations | Public/portal / low |
| `B:lang/{en,am,om}/` | Existing UI text; adapt | Existing target JS dictionaries + backend language resources | Merge semantic keys; remove installer/checkout-only text; P-08; native-language review, not key parity alone | Throughout / medium |
| `B:tests/Feature/AccountFeatureTest.php`, `CatalogTest.php`, `SalesTest.php`, `ReportTest.php` | Behavior regression specifications; adapt | Target PHPUnit feature/unit tests | Target factories/routes/roles, new tenant and cost semantics; do not copy source expected current-cost results | Throughout / high value |
| `B:tests/Feature/*ConcurrencyTest.php`, `tests/fixtures/` | Independent-process race scenarios; adapt | Target disposable MariaDB tests | Tenant-bound workers, safe credentials/storage/DB allowlist; final DB state assertions | Inventory/POS release gate / high |
| `B:docs/BACKUP_AND_UPDATES.md`, `RELEASE_ACCEPTANCE.md` | Operational lessons; reference | Future target runbooks | SaaS-specific backup/restore/deploy authority; historical checks are not fresh evidence | Hardening / medium |

## Exclusions and deliberate differences

| Source item | Treatment/reason |
| --- | --- |
| Global `CatalogMutex` row and `ShopSettings::get()` singleton (`B:app/Services/CatalogMutex.php:9`, `ShopSettings.php:24`) | Exclude unchanged. Use per-tenant coordination/settings |
| Manual current-product cost engine as authoritative POS cost (`B:app/Services/CostService.php:33`) | Exclude for new batch sales. Preserve real historical snapshots if data migration is separately authorized |
| Product `on_hand_milli/reserved_milli/dispatched_milli` as second stock authority (`B:app/Models/Product.php:13`) | Exclude unchanged. Batch authority with movement reconciliation; reservations/delivery deferred |
| Raw global report queries/role checks | Exclude unchanged. Explicit tenant joins and capability policies are mandatory |
| Guest email checkout and retained challenges (`B:routes/web.php:188`) | Exclude. Retired source path; target public checkout is out of scope |
| Internal delivery orders/reviews/shopping-list state | Defer. Useful reference but not required for discovery-only cash retail MVP |
| Browser installer/global SMTP/owner migration controls (`B:app/Http/Controllers/MaintenanceController.php:20`) | Exclude from tenant portal. Platform deployment authority is separate |
| Source Composer lockfile/dependency set and Blade runtime | Do not replace target stack or operate two apps. Adapt compatible PHP behavior, port interface |
| Demo/preview DBs, local credentials, developer contact pages | Do not import. Not product requirements or migration evidence |

## Reuse gates

Before adapting each item: read current source and relevant tests, confirm installed target APIs, define its tenant/numeric/authorization/DTO boundary, implement in the target only, and add target regression cases. Preserve original historical meaning rather than changing expected numbers until tests pass. Source remains a reference, not an editable staging branch.

The source Composer manifest declares MIT (`B:composer.json:10`); the bundled font includes OFL-1.1. Preserve notices and confirm rights/provenance for business logos/images/custom assets before copying. No comprehensive license certification is claimed by this phase.
