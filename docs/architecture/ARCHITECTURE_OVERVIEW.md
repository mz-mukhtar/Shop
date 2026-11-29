# EthioNext Shop architecture

Current implementation baseline: account, shop administration, catalog and approved inventory scope through Phase 4. This document describes the working tree, not only the original skeleton commit. Historical investigation/implementation reports are archived outside the repository; their durable requirements are consolidated here and in the operational guides.

## Documentation authority

| Document | Responsibility |
| --- | --- |
| [Decisions](ARCHITECTURE_DECISIONS.md) | ADRs, approval status, named approvals, adopted fingerprints |
| [Domain contracts](DOMAIN_CONTRACTS.md) | Tenant, exact quantity/money, landed costs, FIFO, replay and entitlement rules |
| [Role matrix](ROLE_PERMISSION_MATRIX.md) | Approved capability ceilings, ownership and deny restrictions |
| [Database compatibility](DATABASE_COMPATIBILITY.md) | Entity mapping, staged evolution and preservation contracts |
| [MVP scope](MVP_SCOPE.md) | Product boundaries and deferred work |
| [Reference reuse](SHOPE_MARKET_REUSE_MATRIX.md) | Historical source locations and adaptation guidance, not a second runtime dependency |
| [Testing](../development/TESTING.md) | Reproducible isolated verification and limitations |
| [Migration operations](../operations/DATABASE_MIGRATIONS.md) | Safe upgrades, bootstrap and forward repair |
| [Legacy cutover](../operations/LEGACY_INVENTORY_CUTOVER.md) | Unresolved precision/provenance cases and reconciliation gates |

In older contracts, `A:` identifies this repository and `B:` the read-only Shope_Market reference. Original line references and proposed destinations describe their review snapshot; current source and this overview describe implemented locations. Approval records remain authoritative: a proposed rule is not approval.

## Application boundaries

One Laravel monolith uses server-side named routes and Inertia/React. There is no separate public frontend API, microservice layer or second live shop application.

```mermaid
flowchart TD
    Public[Public directory] --> Published[PublicDirectoryQuery and allowlisted DTOs]
    Account[Account pages] --> Identity[Session, OTP and AccountLinks]
    Shop[Private shop portal] --> Guards[Identity, tenant context, capabilities, plan]
    Guards --> Services[Catalog, administration, inventory services]
    Services --> Transaction[Tenant coordination and operation replay]
    Platform[Platform pages] --> PlatformGuard[Explicit platform authorization]
    PlatformGuard --> Administration[ShopAdministration and audit events]
    Published --> DB[(Shared relational database)]
    Identity --> DB
    Transaction --> DB
    Administration --> DB
```

- **Public:** active, public, published, eligible shops/products; bounded queries and safe availability-only DTOs. No exact quantities, costs, private specifications, staff or supplier records.
- **Account:** global login identity, verification, invitation acceptance and recovery. Successful authentication alone does not confer private shop access.
- **Shop:** one tenant/shop and one assigned ordinary account membership. Enabled/verified account, authorized context, current shop lifecycle, capabilities and entitlement checks precede business actions. Hidden active shops may operate privately.
- **Platform:** explicit platform flag plus platform role and account requirements. Provisioning, owner invitations, activation, suspension and manual plan assignment have dedicated routes/audits. No implicit tenant model bypass or shop impersonation.

## Current components

| Area | Main source |
| --- | --- |
| HTTP boundaries | `routes/web.php`, `bootstrap/app.php`, `app/Http/Middleware/{AccountSession,ResetTenantContext,ResolveTenantContext,RequirePlatformAccess}.php` |
| Tenant isolation | Scoped `app/Support/TenantContext.php`, `TenantResolver.php`, `TenantOwnership.php`, `app/Models/Concerns/BelongsToTenant.php` |
| Authorization | `app/Support/Capabilities.php`, `PlanEligibility.php`, `app/Policies/` |
| Account credentials | `app/Services/OtpService.php`, `app/Services/Auth/AccountLinks.php`, `app/Http/Controllers/Auth/` |
| Shop/staff/platform | `app/Services/ShopAdministration.php`, platform/shop controllers, `app/Console/Commands/BootstrapPlatformAdmin.php` |
| Catalog/media/import | `CatalogService`, `CatalogPayload`, `CatalogCsv`, `ProductMedia` in `app/Services/` |
| Inventory | `Exact`, `FifoAllocation` in `app/Support/`; `ReceiptCalculator`, `InventoryService`, `InventoryQuery`, `StockCountService`, `LegacyNumericConversion` in `app/Services/` |
| React | `resources/js/app.jsx`; `Pages/{Auth,Platform,Shop}/`, `Pages/Welcome.jsx`; shared `Components/AccountLayout.jsx` and focused UI components |
| Localization | `resources/js/hooks/useTranslation.js` and `resources/js/lang/{en,am,om}.json` |

Controllers validate/authorize and construct explicit DTOs. Services own transactional operations and repeated current-state checks. Laravel policies/gates enforce capability and resource ownership; hidden navigation is not authorization. Eloquent global scopes fail closed without tenant context. Explicit public queries select only approved published fields. Raw reporting joins require explicit tenant predicates.

## Stock, numbers and migration boundaries

P-04 adopts exact scaled integers and policy `p04-2026-11-15`. Quantities use thousandths, money hundredths and inventory unit/component values ten-thousandths. Decimal strings cross input/output boundaries; authoritative arithmetic avoids binary floats.

Posted batch remaining quantities and purchase/transport/labor pools are authoritative. Append-only movements reconcile to them. Tenant-scoped operation keys bind actor, kind and payload. FIFO uses immutable availability time, batch ID and item ID; supplier document dates cannot reorder it. Rounded landed-unit costs are informative snapshots, not substitutes for exact pools.

Count drafts capture stock snapshots; submission/review detect staleness. Review does not post an adjustment. POS is not implemented. Legacy batches without proven basis stay outside new authoritative FIFO; no historical sales, allocations, supplier invoices or movements are reconstructed speculatively.

The existing database is deliberately behind source: six additive migrations are pending on the preserved local demo. New tables have selected composite tenant constraints; old relationships are not universally protected by composite FKs or immutable-ledger triggers. Model/service protections do not authorize arbitrary raw SQL. See the operational guides before any upgrade.

## Implementation status and open work

P-01/P-02/P-04/P-06/P-07 are approved; P-03 status-only availability and P-05 customer returns are approved; stock corrections, opening stock and P-08 remain pending. Authentication, administration, catalog, safe imports/media and new-stock receiving/count-review flows have isolated test/browser coverage. Legacy operational cutover is partial. POS, adjustment/return posting, financial reports, public checkout, recurring billing and multi-shop switching are not working features.

Do not reorganize the existing service classes into speculative module layers. Keep the standard Laravel folders and existing React component/layout convention. Shope_Market remains a read-only behavioral reference, never an imported database or deployment dependency. Production readiness requires the checks in [DEPLOYMENT_READINESS.md](../operations/DEPLOYMENT_READINESS.md).
