# Database compatibility and migration plan

Status: historical migration plan and entity mapping. **M4–M6 were approved under P-04 on 2026-11-15 by Mahi Zeki Mukhtar**; the customer-return portion of P-05 was approved on 2026-11-29 and is implemented. Stock-correction and opening valuation remain gated. This plan's proposed schema/phase descriptions are not an inventory of current migration files. Current upgrade/cutover status is maintained in the [migration runbook](../operations/DATABASE_MIGRATIONS.md) and [legacy cutover guide](../operations/LEGACY_INVENTORY_CUTOVER.md); current components are in the [architecture overview](ARCHITECTURE_OVERVIEW.md).

## Preserve the target domain

Keep A's tenant, supplier, product/specification, batch, allocation, offline customer, expense and plan concepts. Extend their schema rather than replacing it with B's single-store schema. Reuse B's records for missing capabilities only after adapting ownership/numeric meaning.

Current target evidence: `A:database/migrations/2026_10_14_144303_create_tenants_table.php:14`, `2026_10_14_144349_create_products_table.php:14`, `2026_10_14_144350_create_inventory_batches_table.php:14`, `2026_10_14_144358_create_sale_batch_allocations_table.php:14`. Source entities are declared in `B:database/migrations/2026_11_04_000003_create_catalog_and_stock.php`, `000004_create_sales_and_tills.php`, `000005_create_orders.php` and following review/history migrations.

## Entity and field mapping

| Existing target entity | Source equivalent | Preserve/extend/new capability | Numeric/ownership difference |
| --- | --- | --- | --- |
| `tenants` | Singleton `shop_settings` | Preserve; add timezone, translated public settings and later plan-assignment snapshots | Source `id=1` becomes tenant-owned settings, never global shared content |
| `users` | `users` | Preserve six roles; add enabled state/session version and account lifecycle later | Source owner/staff/customer role values require explicit mapping; global email identity remains distinct from tenant business access |
| `otp_codes` | `email_otp_tokens` | Preserve one target store, widen digest and add lifecycle/budget support | Target uses password hashes; source HMAC digests are not directly imported |
| No dedicated account-link entity | `account_links` | Add later for reset/invitation links | Global account/email/purpose credentials, not tenant-owned business rows |
| `categories` | `categories` | Preserve; add translations and chosen active/public lifecycle | Source global code uniqueness must become tenant-scoped if adopted |
| `suppliers` | None | Preserve; build receiving linkage | Required tenant-owned supplier for normal receiving, explicit non-supplier lot sources |
| `products` | `products`, `product_identifiers`, offers | Preserve specs and public flag; add lifecycle/media/translations and exact price/threshold columns | `selling_price` decimal2 → minor integer; source `item` → target `pcs`; no source balance counters as independent authority |
| `inventory_batches` | Receipt movements only | Preserve; add posting/source/status/cost-policy metadata | Source receipt has no complete supplier/transport/labor batch equivalent |
| `inventory_batch_items` | Product balance + receipt cost snapshot | Preserve; scaled quantities and original/remaining component values | Quantity ×1000 for A only; preserve four-decimal cost meaning |
| No movement ledger | `stock_movements`, `movement_costs` | Add batch-linked quantity/component-value movement ledger | Tenant/product/batch linkage and signed exact deltas; source records alone cannot reconstruct FIFO |
| No stocktake workflow | `stock_counts`, `stock_count_lines` | Add adapted count lifecycle/version records | Apply approved differences to batches; never overwrite an independent product counter |
| `sales` | `sales` | Preserve; add monetary/policy/shop/currency snapshots and payment associations | Existing `total_cogs` is cent-level posted history, not evidence of exact batch cost pools |
| `sale_lines` | `sale_lines`, `sale_line_costs` | Preserve; add milli qty, unit/name/price/tax snapshots, high-precision allocated cost and posted cents | Existing custom-item capability is deferred for MVP; do not misclassify legacy custom lines as stock sales |
| `sale_batch_allocations` | No batch equivalent | Preserve/extend with component cost4 totals and posted COGS share | Source cost snapshots are current-cost, not batch provenance |
| No payment/till workflow | `payments`, `tills`, `till_sessions`, `cash_entries` | Add adapted tenant-owned records | Cash-only MVP; split/card/mobile/credit settlement deferred; one-payment assumption documented |
| No return records | `sale_returns`, `sale_return_lines`, `return_line_costs` | Add return headers/lines plus original-allocation links | Restore original batch values and posted cost shares; do not use current cost |
| `customers` | Customer-role `users`, customer directory queries | Preserve offline customer/contact entity | Do not merge account IDs with customer IDs; no automatic contact/email identity match |
| `expenses` | Cash paid-out only | Preserve; add immutable posted/reversal workflow as needed | Paid-out cash is not expense recognition; avoid double-expensing capitalized inventory costs |
| `subscription_plans`, tenant `plan_id` | None | Preserve; correct inverse; later snapshot/date fields and plan audit events | `0` quota not unlimited; expiry is distinct from tenant status |
| No idempotency entity | `retail_operations`, `stock_operations` | Add one tenant-bound operation registry for retail writes | Unique tenant/key, canonical payload hash, authorized result references |
| No catalog import entity | `product_imports` | Add when import workflow ships | Private tenant-owned files, preview rows, actor/version and atomic commit |
| No platform/management audit | `management_events` | Add scoped management and platform audit records | Platform events separate from ordinary tenant audit privileges |
| No reviews/internal orders | Source reviews/orders/challenges | Deferred | Do not import unused checkout/delivery tables in MVP |

Every row marked add/extend is a proposal, not an existing target capability.

## Proposed field groups

Final migration names are generated with Artisan during the authorized phase. The names below describe planned fields/tables, not generated migrations.

### Phase 1 authentication safety only

- `otp_codes.code`: widen VARCHAR(6) to VARCHAR(255); keep the existing hash algorithm. Hide the field on the model, not merely through the controller.
- Add `delivery_status` (`pending/sent/failed`), `sent_at`, and `invalidated_at` where needed for a single lifecycle; index current subject/purpose/status/expiry access without retaining a useless digest-search index. `attempts` remains checked/config bounded.
- Add `otp_send_budgets`: keyed subject/purpose digest, retained send-time window state and timestamps, unique budget key. A bounded JSON list of recent send timestamps under row lock is sufficient for the small configured rolling caps; validate cap bounds and prune safely. Alternative physical storage must preserve identical rolling-window semantics and race tests.
- Backfill legacy challenges as invalidated, because delivery outcome/plaintext factory records cannot safely be inferred. This is a future documented credential cutover, not a Phase 0 database change. No plaintext-to-hash guess or fallback.

Phase 1 does not add staff/account lifecycle, cash, inventory or subscription schema. It does not claim complete account recovery. See its implementation plan for reviewed scope and public endpoint compatibility changes.

### Account/provisioning phase

- `users`: `is_active`, `session_version`, optional `last_login_at`; typed casts and safe defaults/backfill after inspection. Enforce ordinary assigned users versus platform users; no silent reassignment of orphaned records.
- Account reset/invitation links: account ID, email snapshot, purpose, token digest, expiry and consumption/rotation state, unique active account/purpose as designed.
- Add staff lifecycle audit and invitation state/capacity reservation. Invitation failure must not create an active account that can log in with a generated password.

### Quantity and money conversion phase

| Existing field/group | Proposed exact successor | Backfill rule |
| --- | --- | --- |
| `products.low_stock_threshold` | `low_stock_threshold_milli` BIGINT | Existing whole quantity ×1000 |
| `inventory_batch_items.qty_received/qty_remaining` | `qty_received_milli/qty_remaining_milli` BIGINT | Existing whole quantity ×1000 |
| `sale_lines.qty` | `qty_milli` BIGINT | Existing whole quantity ×1000; retain unit provenance |
| `sale_batch_allocations.qty_allocated` | `qty_allocated_milli` BIGINT | Existing whole quantity ×1000 |
| Product/line selling price, sale/expense/plan totals | Named `_minor` BIGINT fields | Exact decimal-string ×100, reject excess/nonfinite precision |
| Purchase/landed unit-cost decimal4 fields | Named `_cost4` BIGINT fields | Exact decimal-string ×10000 |
| Tax decimal percentage | `_percent4` integer | Exact decimal-string ×10000; source percent2 integer ×100 |
| Receipt/batch cost budgets | Original and remaining purchase/transport/labor `_cost4` totals | Reconstruct only if evidence supports it; separate legacy reconciliation |
| Allocation/sale cost metadata | Consumed component `_cost4` totals, posted COGS `_minor`, rounding bridge | Preserve existing posted history; no automatic recalculation |

Do not use SQL float casts or PHP float arithmetic for authoritative backfills. SQLite may already have stored NUMERIC values through affinity; inspect and quarantine ambiguous values before assigning a claimed exact high-precision history. Retain original columns/provenance until verified cutover and backup retention are approved.

There must be one live write authority at cutover. A short compatibility window can read old/new columns and transactionally populate both, but it must have a dated removal gate; indefinite dual writing is not a stock architecture. No quantity migration belongs in Phase 1.

### Receiving/ledger/POS phase additions

- Batch posting/source fields: immutable `available_at` UTC, posted/draft/quarantine lifecycle as appropriate, source kind, receiving actor, policy version and source-document reference. Drafts do not affect available stock.
- Batch item original/remaining purchase/transport/labor cost-value pools and display unit snapshots. Use domain pool rules for consumption; `qty × rounded_unit_cost` is not a replacement authority.
- `stock_movements`: tenant, product, batch item, operation, actor/system authority, signed milli delta, signed component cost4 deltas, source/reason/time and relevant sale/return allocation link. Receipt/adjustment/sale/return records are immutable after posting.
- `stock_counts`/lines: tenant, product/unit, captured version/balance, actual quantity, submit/review status, actor/reviewer, reason and resulting movement links. Positive gains create approved valued reconciliation lots.
- `tenant_operations`: unique `(tenant_id, operation_key)`, actor/kind/canonical payload hash/result reference. Ordinary business actors must match tenant; platform provisioning uses its own authorized audit operation.
- Cash payment/till/session/entry records with tenant ownership, retained-cash amounts, original source links and reconciliation state. Add an actual FK for till open-session pointer where the final schema uses it; validate same till/tenant and enforce one active session under lock.
- Return lines/allocation links: original sale/line/allocation, cumulative quantities/amounts, disposition, exact component reversal and posted COGS share. Preserve immutable original cost snapshots.

### Subscription phase

Keep current `tenants.plan_id` as authority. Add assignment start/end and validated limits/features snapshot, plus append-only `tenant_plan_events` with actor/reason/prior/new snapshot. Avoid introducing an unused competing `subscriptions` current-state table. A later paid billing system requires its own ADR/migration.

## Tenant-aware relationships and indexes

Current FKs validate ID existence, not tenant equality. Examples: `A:database/migrations/2026_10_14_144351_create_inventory_batch_items_table.php:16` and `2026_10_14_144358_create_sale_batch_allocations_table.php:16`.

Proposed sequence:

1. Preflight every relationship for missing/cross-tenant parents and invalid domain links. Produce counts/repair proposals, not silent fixes.
2. Add supporting parent unique keys `(tenant_id,id)` for referenced tenant-owned entities; preserve existing primary IDs.
3. Add composite child relations such as batch-item `(tenant_id,batch_id)`→batch and `(tenant_id,product_id)`→product; line→sale/product; allocation→line/batch-item; batch→supplier; sale→customer/cashier where the identity model permits it; return/count/cash relationships similarly.
4. For nullable references use restrictive deletion and explicit parent-ID clearing in an authorized operation if allowed. Do not configure composite `SET NULL` that attempts to null a required `tenant_id`.
5. Tenant equality does not guarantee allocation product equality or line type validity. Keep service/model guards and their tests. Platform/system actors need explicit nullable/system authority rules rather than a fake tenant membership.

Query-oriented candidate indexes (confirm with real query plans, avoid duplicates):

| Access | Candidate |
| --- | --- |
| Private catalog | `(tenant_id, publication/active state, id)` plus existing tenant/SKU unique key |
| Barcode/SKU namespace | `(tenant_id, normalized_identifier)` unique, if shared namespace adopted |
| FIFO eligibility | Batch `(tenant_id, available_at, id)` and item `(tenant_id, product_id, status, batch_id, id)`; inspect join plan rather than assume one cross-table index |
| Movement/history | `(tenant_id, product_id, created_at, id)` and batch-item history key |
| Sales reports | `(tenant_id, sold_at, id)` plus tested cashier/product/category access paths |
| Operation replay | Unique `(tenant_id, operation_key)` |
| Counts/tills/returns | Tenant, status/parent and stable ordering based on actual screens |
| OTP budget/current credential | Unique hashed budget key; subject/purpose/current lifecycle lookup |

Restrict destructive deletion of posted financial/inventory records. A currently has cascading tenant/product/batch/allocation deletion paths; review and replace unsafe paths before real transactions. Prefer tenant suspension and catalog archive, with a separate retention/deletion policy. Do not claim that a new composite FK alone establishes a complete retention policy.

## Migration sequence and release gates

| Step | When | Proposed work | Gate before proceeding |
| --- | --- | --- | --- |
| M0 | Phase 0 | Documentation and read-only preflight | Complete; no generated migration |
| M1 | Phase 1 | OTP digest/lifecycle/budget additive migration; no retail conversion | Review API/credential cutover, backup rehearsal, fresh + upgrade tests on SQLite/MariaDB |
| M2 | Accounts | Enabled/session/link/audit fields and membership validation | P-01/P-07, orphan/account review; owner invitation tests |
| M3 | Catalog | Translation/lifecycle/media/identifier extensions | Tenant uniqueness and publishing decisions; safe catalog DTOs |
| M4 | Before inventory/POS | Expand exact quantity/money/cost columns; restartable backfill on a disposable clone first | P-04; unit inventory, precision/overflow audit and documented legacy reconciliation |
| M5 | Before operational writes | Composite ownership constraints and restrictive history deletes, in feasible dependency order | No mismatches; SQLite/MariaDB FK and upgrade tests |
| M6 | Inventory | Posting/cost pools, operations, movements/count structures | Approved overhead/adjustment policy, value/quantity conservation tests |
| M7 | POS/cash | Sale/allocation snapshots, payments/tills/returns | P-05, concurrency/rollback/refund reconciliation |
| M8 | Reporting/plans | Expense/reversal details, plan snapshots/events and quota enforcement | P-06, reports reconcile with posted history |
| M9 | After verified cutover | Retire compatibility columns/readers and obsolete digest index | Proven backup/restore, audit signoff, no remaining consumers |

Some M5 constraints can precede M4 where types are unchanged; split migrations according to dependency/locking evidence. Do not delay tenant service enforcement until M5. For each migration: inspect actual engine/schema first; use additive expand/backfill/validate/constrain/cutover, with restartable backfills where needed. MariaDB DDL is not assumed transactionally reversible. A syntactic `down()` that loses exact/history data is not a safe rollback; prefer matched restore or forward fix after writes begin.

## Historical accounting and migration hazards

- Source sale cost snapshots are valid records of its manual current-cost policy. Preserve them as legacy snapshots, not invented FIFO allocations.
- Target demo allocations contain unit cost snapshots but not the proposed exact total pools. Preserve posted line/sale totals; any derived opening cost basis needs a documented reconciliation entry and approval.
- Source customer-role IDs are not target offline customer IDs. Preserve import ID maps and explicit relationships; do not match by email/phone as proof of identity.
- Preserve original tax/rounding policy, currency, sale/return dates and business references. Refunds affect the refund period; do not rewrite the original month's sale.
- Opening/reconciliation stock needs its own source record. Do not fabricate supplier invoices, transport/labor allocations or receipt dates.
- No automatic import of `B:.local/ux-preview.sqlite` or either demo database. Reusing code does not imply migrating those records.

## Database and test strategy

MariaDB 11.4/InnoDB is provisionally selected for production compatibility because B already targets it (`B:compose.yaml:39`). Choose a supported patch/configuration during deployment planning. SQLite remains useful for fast feature tests, with FK enforcement. Add disposable MariaDB schema/upgrade/exact-numeric/concurrency jobs; never point them at `shop`, the target local database or another valuable DB. Use engine-specific connection safeguards stronger than a name alone, isolated credentials/storage, and clear test setup ownership.

Before any future migration: verified backup of database + uploads/private configuration, restore rehearsal into isolation, row/relationship/numeric reconciliation inventory, release/version markers and recovery plan. Afterward: exact totals/quantity/cost checks, FK checks and rollback/forward-fix decision. Keep secrets out of diagnostic output. No backup export, migration, seeding or restore was executed in Phase 0.

### Phase 0 read-only preflight

Inspected A local SQLite schema and checked: batch→supplier tenant, product→category tenant, batch-item→batch/product tenants, allocation→line/batch tenants and line/batch product identity, unassigned non-platform users, stock outside received bounds, and FK violations. All queried anomaly counts were zero. Products included `pcs` and `kg`. This limited demo-data result is not a clean bill for every future constraint or legacy financial reconstruction.
