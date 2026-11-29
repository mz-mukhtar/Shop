# MVP scope and implementation boundaries

Status: MVP contract and historical phase plan. The [architecture overview](ARCHITECTURE_OVERVIEW.md) describes current implementation; the [ADR register](ARCHITECTURE_DECISIONS.md) governs approvals. The table below mixes implemented scope with outstanding acceptance and is not a blanket completion claim.

## Product outcome

One maintainable Laravel/Inertia/React application serves multiple independent Ethiopian shops. Public visitors discover published shops/products and contact physical shops. Assigned shop users manage stock and cash sales. Platform administrators provision/activate tenants and manage plans without making tenant owners platform administrators.

One shop per tenant and one assigned shop per ordinary account is the P-01 default. One stock location per shop initially; multiple warehouses/branches, cross-shop account switching and transfers are deferred.

## Must work for the first usable release

| Interface | MVP capability | Acceptance |
| --- | --- | --- |
| Public | Shop directory/profile, product browsing/search/filter, advertised price/unit, availability and contact | Only active/public tenants and published products; no cost/customer/staff leakage; paginated, responsive en/am/om UI |
| Accounts | Owner/staff password login/logout, email verification, recovery/invitation activation and session revocation | No role escalation, expired/failed/replayed credential access or disabled-user sessions |
| Shop setup | Platform-provisioned pending shop and owner invitation, activation, profile/settings | Tenant owner cannot change platform plans/status or global SMTP/deployment settings |
| Staff | Six-role capability enforcement and owner-managed assigned accounts | Every endpoint and DTO enforces capability/tenant boundaries; last-owner protection |
| Catalog | Products/categories, SKU/barcode, suppliers, selling prices, public controls, private cost fields | Valid ownership and identifier uniqueness; historical units immutable |
| Inventory | Posted supplier receipts/opening lots, landed transport/labor costs, FIFO batches, movements, adjustments/count approval | Quantity/value reconciliation, exact depletion and no independent product stock authority |
| POS | Catalog cash sales, server quotes, stock validation, multi-batch allocation and printed receipt | Atomic/idempotent sale, payment, cost and stock records; concurrent last-unit protection |
| Returns/cash | Authorized original-sale returns, batch/value restoration, tills, paid-in/out, close/review | Partial/full return caps and rounding reconcile; expected retained cash matches entries |
| Customers | Tenant-owned offline contact records and optional sale association | No public login required; cross-tenant customer attachment denied |
| Expenses | Tenant operating expense entry and traceable correction/reversal | Paid-out cash not mistaken for expense; inventory overhead not double-expensed |
| Reports | Stock, sales, refunds, tax, posted COGS/gross profit, expenses/net-after-expense, cash reconciliation and safe export | Totals reconcile with posted records; timezone/event-period rules explicit |
| Plans | Manual platform assignment, active entitlement/limit enforcement, audited status/plan changes | No missing-plan unlimited access; quota races and expiry behavior tested |

### Public price comparison

Visitors may compare advertised prices for comparable products manually and through basic directory filters. Do not claim automatic equivalence across different brands, specifications, packaging or units. A canonical cross-shop product matching/ranking engine is deferred; show shop/product/unit clearly. Stock availability is current information, not a reservation or purchase guarantee. P-03 approved status-only availability; exact public quantities remain private.

### Localization

UI and primary validation messages support English, Amharic and Afaan Oromo. Interface key completeness is a testable requirement; linguistic quality needs speaker review. Product/shop text fallback is P-08, and must be clear rather than silently inventing translations. Existing source translations are reusable material (`B:lang/{en,am,om}/`); target already has dictionaries/hook (`A:resources/js/hooks/useTranslation.js:3`).

## Explicitly deferred

- Online checkout, delivery, reservations, shipping and public order placement.
- Public customer authentication, loyalty, reviews or social features.
- Customer debt/credit sales/repayment ledger. Existing `credit_balance` is not an implemented ledger; cash-only MVP must not expose a functioning credit tender option merely because `A:app/PaymentMethod.php` lists it.
- Card/mobile-money gateways, split payments, FX/multi-currency and automated recurring billing.
- Purchase orders/payables/general ledger and statutory/fiscal invoice certification.
- Multiple warehouses/branches, stock transfers, packaging/unit conversion, manufacturing and variants without a separate requirement.
- Global SMTP and deployment controls in tenant UI. Fresh cPanel installation has a guarded browser wizard outside the tenant workspace.
- Custom/ad-hoc non-stock POS lines for new sales; preserve legacy records and their schema meaning without enabling the workflow.
- Advanced offers, invoice-wide discounts, predictive analytics, real-time push infrastructure and microservices.

## Historical delivery phases and reuse plan

| Phase | Goal | Existing material to adapt | Gate |
| --- | --- | --- | --- |
| 0 — this package | Contracts/ADRs/mapping/implementation scope | Audits plus verified source | Review and record open approvals |
| 1 — correctness | Metadata, context, public safety/rendering, inverse relation, existing OTP/factories/tests | B metadata, public query and OTP behavior | Foundation security regression suite; [testing guide](../development/TESTING.md) |
| 2 — accounts/provisioning | Secure account access, tenant owner/staff capabilities | B account/session/link/staff patterns | P-01/P-02/P-07, isolated authorization/session tests |
| 3 — portal/catalog | React shell, localization, product/category/supplier/media/imports | B interface/workflow/catalog validators | P-08, DTO/media/tenant tests |
| 4 — inventory | Exact numeric cutover, batch receiving/movements/counts | A batches + B exact/stock/count patterns | P-04, migration and value/quantity reconciliation |
| 5 — cash retail | POS/FIFO/receipts/returns/tills | B transaction/cash/return rules and tests | P-05, MariaDB concurrency/rollback acceptance |
| 6 — oversight | Customers/expenses/reports/public directory/manual plan enforcement | A customer/expense/plan model + B reports/public rules | P-03/P-06, metrics/privacy/limits acceptance |
| 7 — release hardening | Deployment/restore/performance/browser acceptance | B operational lessons and race scenarios | Tested target environment and recovery runbook |

Manual plan provisioning/eligibility prerequisites are implemented with accounts before trading opens, even if broader plan administration/reporting ships in phase 6. Later features must enforce applicable limits when first exposed; do not operate an unprotected trading release while waiting for a dedicated subscription phase. Numeric schema conversion happens before operational stock, not after sales have started.

## End-to-end release scenario

1. Platform administrator provisions a pending tenant on a manual plan and invites an owner.
2. Owner verifies email/sets password, then platform activates the shop; owner invites a cashier and storekeeper under approved capabilities/limits.
3. Owner creates categories/products/supplier; storekeeper posts a supplier receipt with exact landed-cost allocation.
4. Authorized staff approve a count/adjustment; batch and movement quantities/values reconcile.
5. Cashier opens a till, scans/selects items (including fractional kg), obtains a server quote and completes a cash sale that spans batches.
6. Retrying a lost response returns the same receipt; competing sale cannot oversell. Cash, quantities and COGS match the posted transaction.
7. Authorized return restores correct original batch valuation and refunds original money; closing cash session reconciles expected/count/variance.
8. Owner/accountant records operating expenses and verifies stock/sales/refund/profit/cash reports against posted records.
9. Public visitor browses published shop/products in the three-language interface; hidden shops/items/private fields never enter public payloads.
10. Attempted cross-tenant access, quota overflow, suspended account/tenant and expired assignment follow the approved denied/exception behavior with preserved history.

This scenario is partly operational: account provisioning, staff, catalog, public discovery, supplier receiving, cash checkout, tills, original-sale returns, expenses and reports have working local flows. Count adjustment posting and an opening-stock valuation workflow remain unavailable. Review current routes in `routes/web.php` and the release-specific test record; the original home/OTP-only snapshot is obsolete.

## Readiness and unresolved gates

P-01/P-02/P-03/P-04/P-06/P-07 and the customer-return portion of P-05 are approved in the dated register. Opening/correction valuation and P-08 remain open. New-stock retail is verified in isolated environments, but legacy precision/provenance reconciliation remains blocked for affected data pending evidence and separate operational authorization. Counts can be reviewed but cannot post valuation changes. The operator reports a working Yegara deployment; recorded host checks and a restore exercise remain separate evidence. See [deployment readiness](../operations/DEPLOYMENT_READINESS.md) and [legacy cutover](../operations/LEGACY_INVENTORY_CUTOVER.md). No additional business policy is approved by this document.
