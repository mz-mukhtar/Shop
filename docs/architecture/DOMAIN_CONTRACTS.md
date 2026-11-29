# Domain contracts

Date: 2026-11-15. These contracts describe implementation requirements, not completed functionality. P-01/P-02/P-06/P-07 were **approved 2026-11-15** by the EthioNext Shop Product Owner using their recommended contracts. The dated [ADR register](ARCHITECTURE_DECISIONS.md) owns approval status and supersedes older provisional wording below. P-04 was explicitly approved 2026-11-15 by Mahi Zeki Mukhtar, adopting Q-01/M-01/L-01/S-01/X-01 unchanged; policy `p04-2026-11-15`. P-03 status-only availability and P-05 customer returns are approved; stock corrections, opening stock and P-08 remain pending. Source-prefix conventions: [overview](ARCHITECTURE_OVERVIEW.md).

## T-01 — Tenant context and ownership

Technical isolation is accepted; one-account/one-shop membership is provisional P-01.

| Boundary | Contract |
| --- | --- |
| Account lookup | Global identity lookup by normalized verified-email identity; no tenant access follows from an email match alone |
| Private shop request | Authenticate actor, validate assigned tenant/role/status, bind scoped context, then resolve tenant-owned resources and authorize the action |
| Context lifecycle | Clear at entry and in `finally`, including redirects/errors; scoped object, no process-static state |
| Missing private context | Required accessor/scope/write guard raises an explicit invariant exception; no unrestricted SQL or implicit fallback |
| Cross-tenant URL/body parent | 404 for a resource probe; generic validation rejection for an invalid submitted relationship; do not confirm another tenant's record |
| Own-tenant permission/lifecycle denial | 403, with safe localized explanation where appropriate |
| Platform account | Separate platform policies and audited reads/writes; no ordinary shop context derived from `super_admin` alone |
| Public request | Explicit public-query boundary can read multiple published shops even when visitor is logged into a private shop; never inherits/sets a private tenant implicitly |
| Command/job | Explicit tenant and actor/system authority, fresh lifecycle validation, scoped execution and cleanup; no blanket CLI bypass |
| Cache/files/export | Tenant ID in cache and storage ownership; authorized download/export queries; no shared singleton shop content |

Private middleware order must establish session/authentication and context **before** tenant-owned route binding, followed by authorization/handler. A reset wrapper surrounds the entire relevant request pipeline, including binding failures. Merely appending resolver middleware after `SubstituteBindings` is insufficient.

Keep the existing `TenantResolver::fromSlug()` public-only; correct its enum import. Later private resolution must not call it, because public visibility is not a requirement for managing a private shop. A tenant-owned scope does not apply to global identity or global plan/tenant lookup, but staff-list queries explicitly restrict assigned ownership.

Creation derives `tenant_id` from context. Reject a conflicting supplied value; tenant ownership is immutable afterward. For each parent relation verify matching tenant and business identity: product/category, batch/supplier, batch-item/product/batch, sale/customer/cashier, line/sale/product, allocation/line/batch-item, return/original allocation, count/product, cash session/till/cashier. An allocation must also match the line's product. Composite FKs supplement these checks; matching tenant alone is insufficient.

Raw query-builder writes, bulk updates, upserts and scope removals must be confined to reviewed named services with explicit tenant predicates. Eloquent events cannot enforce raw writes. Seeders/factories use explicit trusted tenant fixture/provisioning boundaries, not an "all console requests are trusted" switch.

Current gaps: `A:app/Models/Concerns/BelongsToTenant.php:16`, `A:app/Support/TenantContext.php:5`, `A:app/Support/TenantResolver.php:13`, `A:bootstrap/app.php:14`.

## I-01 — Identity and verification

Accepted direction: password/session authentication, one email verification implementation, email-based recovery. Provisioning is P-07.

- `email_verified_at` is the verification authority. Keep `is_otp_verified` synchronized only for backward compatibility, then remove it in a later explicit migration if unused.
- Ordinary users must have an assigned tenant before business access. `super_admin` is separate. Future account disabling/session-version fields are not currently present in A and must be added before those flows ship. Explicitly check the current verification timestamp in the Phase 1 boundary; Laravel's `verified` middleware only applies the email contract check to users implementing `MustVerifyEmail` (`A:vendor/laravel/framework/src/Illuminate/Auth/Middleware/EnsureEmailIsVerified.php:34`), which the current A User does not implement (`A:app/Models/User.php:14`). Do not assume adding the middleware name alone enforces verification.
- Passwords use Laravel's configured hasher; never return password/remember-token fields. Only safe profile fields are mass assignable; role, tenant, verification, status and permissions are set by authorized services.
- Login rotates the session; logout invalidates it and rotates CSRF state. Password/email/role/status changes revoke other sessions through a persisted version and invalidate active credentials.
- Platform-provisioned pending owners can verify email and set a password, but cannot trade until tenant activation and entitlement checks pass. Public visitors do not need accounts.

Evidence: `A:app/Models/User.php:19`; `B:app/Models/User.php:13`; `B:app/Http/Controllers/AuthController.php:14`; `B:app/Http/Middleware/AccountSession.php:14`.

### OTP state and abuse controls

One target `OtpService` and `OtpCode` path, adapted from source behavior. Retain `Hash::make/check`; digest storage is VARCHAR(255), hidden from serialization. No plaintext fallback or parallel HMAC token service. Six-digit string input must match digits exactly, preserving leading zeros.

Defaults: TTL 10 minutes; cooldown 60 seconds; max 3 sends in rolling 10 minutes; max 10 sends in rolling 24 hours; max 5 wrong attempts per challenge. All are config-driven, including the currently ignored `max_attempts`. Existing `max_per_target_per_day` is explicitly interpreted as a rolling 24-hour cap, not a calendar-day reset; document the config semantics when implementing. Add rolling-window settings rather than burying hardcoded numbers.

Use a durable budget keyed by a keyed hash of normalized subject and purpose. Serialize first-use creation and subsequent updates. Retain recent send timestamps/window state independent of challenge replacement; failed deliveries count. Unknown-account requests consume equivalent subject/IP budgets and receive the same accepted response. Separate IP send and verification limits protect expensive hash checks; proposed defaults are 10 sends per 10 minutes/IP and 15 verify attempts per 10 minutes/IP, tunable for shared shop networks. Subject wrong-attempt state survives independent requests; alternate casing does not create another budget.

1. Normalize/validate email and purpose; select the existing account safely. Phase 1 supports `verify_email` only and never creates accounts.
2. Serialize budget, then account/challenge in one documented account-global lock order. Prune only budget history older than the longest active window, check cooldown/all caps, reserve the send attempt and invalidate prior active challenge. All send/verify paths use the same order for overlapping rows.
3. Persist account/email/purpose-bound digest as `pending`, expiration and zero failed attempts. Keep plaintext only in transient mail preparation memory.
4. Send mail after commit, outside automatic DB retries. Mark only the matching challenge `sent` or `failed`; a late callback cannot revive a replaced challenge. Mail status is acceptance by the transport, not proof of inbox delivery.
5. Verify inside a transaction using fresh locked account/current challenge. Require current email/purpose, `sent`, not invalidated/used, `now < expires_at`, and attempts below limit. Wrong code consumes an attempt atomically. Return an expected failure result from the transaction, commit the attempt update, and only then translate it into an HTTP validation error; throwing inside the transaction must not roll back the failed-attempt counter. Failure responses are uniform; successful consumption and account verification commit together exactly once.
6. Failed delivery cannot verify; retry follows the same cooldown/budgets. Do not reset budgets when challenge expires, succeeds, is replaced or fails delivery.

Generic send response: accepted with safe explanatory text, no account ID/challenge digest/code/development code. Verification returns only a safe result, not user IDs or internal challenge details. No SMS claim, plaintext application log, or local JSON reveal. Existing reset/recover-email OTP purposes fail uniform validation until real link-based flows replace them. Expired challenge cleanup must not erase unexpired send budgets.

Source reference: `B:app/EmailOtpService.php:24`, `:79`, `:84`; target defects: `A:app/Services/OtpService.php:43`, `:89`, `:139`; `A:config/ethionext.php:14`.

Later reset/invitation links use random high-entropy secrets, only a digest stored, 60-minute expiry, email/account/purpose binding, atomic consumption, generic recovery responses and no automatic login. A disabled account cannot use them. A separate email-change workflow requires the current password, new-address verification and old credential/session invalidation.

## Q-01 — Quantities and units

Representation and bounds approved under P-04 on 2026-11-15.

| Concept | Approved representation |
| --- | --- |
| Canonical unit | `pcs` or `kg` |
| Quantity | Signed BIGINT integer thousandths, suffix `_milli` |
| One piece | `1000`; any piece operation/balance must be divisible by 1000 |
| One eighth kg | `125` |
| Operation input | Positive decimal string; pieces whole-only, kg maximum 3 decimals |
| Balances | Nonnegative; receiving/allocating quantities strictly positive |
| Movement delta | Signed; reason/source required; zero movements omitted |
| Initial ceiling | 1,000,000,000 milli per batch balance/product aggregate/request line (1,000,000 base units) |
| Line count ceiling | 200 sale lines; bounded receiving/import previews specified per feature |

Check request, aggregate and intermediate bounds **before** arithmetic/database mutation. Reject exponent/float/NaN/infinity, grouping separators, comma decimals, implicit trimming beyond the agreed input normalizer, unsupported units and excess precision. Use string parsing to integers; signed negatives are internal ledger values only. Preserve original unit snapshots and prohibit changing unit after stock/history exists.

Migration rule: target legacy quantity `n` becomes `n × 1000`; source milli quantity is already scaled. Convert `products.low_stock_threshold`, batch received/remaining, sale-line qty, allocation qty and all new return/count fields. Never multiply a converted column a second time. New names distinguish legacy and scaled representation during a temporary staged cutover.

No unit conversion between kg and pieces, packaging ratios, liters/meters or manufacturing in MVP. Adding a unit later requires a scale/validation/migration decision.

Evidence: `A:database/migrations/2026_10_14_144351_create_inventory_batch_items_table.php:19`; `A:database/migrations/2026_10_14_144357_create_sale_lines_table.php:20`; `B:app/Services/Exact.php:32`.

## M-01 — Money and exact arithmetic

Exact arithmetic and accounting policy approved under P-04 on 2026-11-15.

| Value | Representation | Example |
| --- | --- | --- |
| Currency | `ETB` immutable transaction snapshot | No FX conversions |
| Selling/unit advertised price | BIGINT minor units, 2 decimals | ETB 12.34 → 1234 |
| Cash/payment/sale/refund/expense posted value | BIGINT minor units, 2 decimals | Same scale |
| Purchase/landed unit cost | BIGINT cost units, 4 decimals, suffix `_cost4` | ETB 1.2345 → 12345 |
| Inventory component total/remaining value | BIGINT cost units, 4 decimals | Not reconstructed from rounded unit price |
| Tax percentage | Integer percentage × 10000, suffix `_percent4` | 15.0000% → 150000 |
| Authoritative PHP numeric type | Checked 64-bit integer | Require 64-bit runtime |
| Wire values | Decimal/scaled integer strings, with named scale/unit | Browser calculations are estimates |

Initial bounds: nonnegative money operation/price values ≤ 9,999,999,999 minor units; cost/unit-cost/component/aggregate values ≤ 999,999,999,999 cost units; percentage between 0 and 100.0000 for this contract. Signed deltas use the same absolute bounds. Validate every line **and aggregate**; a bound is not permission to multiply unchecked values. Reject a computation that cannot fit the agreed result/64-bit intermediary; use overflow-safe multiply/divide and apportionment, not PHP's float promotion. Broader commercial ranges require explicit tests/configuration review.

`roundHalfUpNonnegative(n/d)` means exact nearest-integer division, ties upward. Internal signed rounding uses a documented symmetric sign wrapper; most accounting flows keep magnitudes positive and carry a direction field. `floorDivRem(a×b,d)` must produce exact quotient/remainder without an overflowing raw product. B's `RetailOperation::allocate()` is useful reference for bounded exact multiply/divide; its existing caller limits and two-decimal assumptions are not adopted blindly.

### Tax, discounts and sales

Let `q` be milli quantity, `p` effective price in minor units, `r` tax percentage scaled by 10000, `D=1000000`:

```text
amount = roundHalfUp(p × q / 1000)
tax off:      net = amount; tax = 0; total = amount
tax added:    net = amount; tax = roundHalfUp(amount × r / D); total = net + tax
tax included: tax = roundHalfUp(amount × r / (D+r)); net = amount-tax; total = amount
```

Apply a permitted offer or explicit authorized price override at unit-price level before line rounding. Snapshot normal/offered/effective prices, discount/adjustment, reason, policy version and tax settings. Do not apply the same discount again at sale-header level. Invoice-wide discount allocation and stacked offers are deferred.

The sale header sums **posted line** net/tax/total; it does not recompute tax on the invoice aggregate. Included/excluded tax interpretation is explicit in advertised prices. The configured named modes in `A:app/TaxMode.php` remain editable policy labels/rates; no statutory tax/fiscal-invoice compliance is asserted.

### COGS, profit and the rounding bridge

Allocate inventory cost values at scale four. A sale line stores:

```text
allocated_cost4 = sum(batch allocation component cost4 values)
posted_cogs_minor = roundHalfUp(allocated_cost4 / 100)
rounding_bridge_cost4 = posted_cogs_minor × 100 − allocated_cost4
gross_profit_minor = net_minor − posted_cogs_minor
```

Apportion `posted_cogs_minor` across that line's batch allocations by their exact allocated cost values using largest remainder, stable allocation order. Zero-cost allocations receive zero share; if the line cost is zero then all shares are zero. Allocation posted shares must sum to line posted COGS. This supports original-allocation return reversals.

Example: actual inventory cost ETB 1.0050 (`10050 cost4`) posts ETB 1.01 (`101 minor`), bridge `50 cost4`. A net ETB 10.00 sale posts ETB 8.99 gross profit. Do not round the raw ETB 8.9950 margin separately and display ETB 9.00 as the posted profit. Reports sum posted line values; keep the high-precision stock ledger and rounding bridge available for reconciliation.

Gross profit excludes operating expenses. A simple net-after-expense management report is gross profit minus recognized operating expenses and explicitly included losses; label it as management reporting, not a full accounting ledger. Stock purchases/capitalized receiving overhead are not also expensed without a deliberate accounting adjustment. Drawer paid-out is not automatically an expense.

No edits to product prices/current settings may alter historical snapshots. Legacy stored totals remain legacy posted figures even if new formulas differ.

## L-01 — Receiving and landed cost

Approved under P-04 on 2026-11-15. Current fields are at `A:database/migrations/2026_10_14_144350_create_inventory_batches_table.php:18` and `2026_10_14_144351_create_inventory_batch_items_table.php:21`; current seeder allocation at `A:database/seeders/DemoShopSeeder.php:386` is reference/demo only.

1. Validate authorized tenant/actor, supplier ownership, products/units, positive quantities, purchase unit costs and overheads. Ordinary supplier receipt requires a supplier; opening/reconciliation/linked-return lots use explicit source/reason exceptions. Explicit zero purchase cost needs acknowledgement.
2. Compute each line's purchase budget: `roundHalfUp(unit_purchase_cost4 × qty_milli / 1000)`. This four-decimal line total, not a floating multiplication or a repeatedly rounded unit value, is the inventory purchase-value authority. Supplier invoice cash/payables reconciliation is deferred; retain references/documents rather than inventing payable entries.
3. Convert each transport/labor total from cents to cost units by ×100. Allocate transport and labor **independently** by each line's purchase budget. This works across pieces and kg.
4. For each budget use floor shares and distribute the remaining single cost units by descending fractional remainder, ties by stable input-line position. Shares sum exactly to the original budget. A zero-weight line gets zero automatic share. If all weights are zero and overhead is nonzero, reject automatic allocation and require owner-approved explicit shares summing exactly to each budget.
5. Persist original and remaining purchase/transport/labor values, received/remaining quantities, immutable availability posting time, source, policy version and unit-cost displays. `landed_value_cost4 = purchase + transport + labor`.
6. Suggested/landed unit cost is `roundHalfUp(line_value_cost4 × 1000 / received_milli)`. It is an informative four-decimal unit figure; consuming `rounded_unit_cost × quantity` does not replace the preserved total budget.
7. Atomically post batch/items and opening receipt movements; operation result commits with them. Draft receipts are not available stock. Posted receipts are immutable; corrections are linked adjustments.

Example: purchase weights ETB 100 and ETB 200, transport ETB 0.01 = 100 cost units. Shares are 33 and 67 cost units (ETB 0.0033 and 0.0067), preserving ETB 0.01 exactly. All largest-remainder sums and intermediate bounds require tests.

## S-01 — Batch authority and FIFO consumption

Architecture accepted; P-04 batch/FIFO policy approved 2026-11-15. The customer-return portion of P-05 was approved 2026-11-29; valued stock corrections and opening stock remain unapproved.

Available stock is the sum of positive remaining quantities on eligible, posted, saleable batch items for the same tenant/product. Quarantined stock remains on hand but cannot be sold. Reservations, delivery dispatch and negative stock are excluded from MVP.

FIFO order: immutable `available_at` UTC, then batch ID, then batch-item ID. `received_date` remains supplier/document business date; backdating it does not insert inventory into already completed sales. Select candidates with locked/current reads after the product/tenant coordination lock, not a stale pre-transaction snapshot.

```text
remaining_to_allocate = requested_milli
for each eligible batch item in FIFO order:
    take = min(remaining_to_allocate, item.remaining_milli)
    for purchase, transport, labor independently:
        if take == item.remaining_milli: consume all remaining component value
        else: consume roundHalfUp(component_remaining_cost4 × take / item.remaining_milli)
    persist allocation snapshot and matching quantity/value movement
    decrement remaining quantity and component values
    remaining_to_allocate -= take
reject/rollback unless remaining_to_allocate == 0
```

The pool rule intentionally guarantees exact depletion and conservation at cost scale four. Sub-unit rounding can differ by at most the specified precision across differently partitioned operations; the versioned allocation record is authoritative. Never recompute old allocations from today's remaining pool or a display unit cost.

Each allocation stores tenant, sale line, batch item, quantity, unit snapshot, purchase/transport/labor consumed values, derived unit displays, posted COGS cents share and policy version. Lock/update all batches in the same sale transaction. A line may consume many batches. `>=` permits selling the last exact unit; a single-batch coverage requirement is forbidden.

Per-batch invariants:

```text
remaining_milli >= 0
sum(quantity movement deltas) = remaining_milli
sum(component value movement deltas) = component_remaining_cost4
remaining_milli == 0 implies every component_remaining_cost4 == 0
```

Original received quantity/value plus documented adjustment/return changes reconcile to remaining quantity/value and outbound sale/loss values. A positive count gain creates an approved valued reconciliation lot, rather than inflating an old receipt beyond its received quantity. A negative adjustment identifies batch depletion/value loss without rewriting sold COGS.

## R-01 — Returns and refunds

Customer returns approved 2026-11-29 under `p05-2026-11-29-returns`. Source reference: `B:app/Services/SaleService.php:155`; source has no batch restoration, so new allocation-aware logic is required.

- A posted sale is immutable. Return headers/lines/allocation links are new records. Cumulative returned quantity cannot exceed the original line or allocation, including nonresellable returns. No free-text replacement sale creates stock.
- Validate the request’s recorded one-person or two-person mode, current staff grants and actor permissions, original tenant, open authorized cash session, refund capacity and prior return version under transaction locks.
- If the physical batch is known, validate it belongs to an original allocation. Otherwise restore from original allocations in reverse original allocation order; this is an explicit proposed valuation convention for fungible goods.
- For each original allocation, prorate purchase/transport/labor values and its posted COGS-cent share cumulatively by returned quantity. Each increment is the new cumulative amount minus amounts assigned to previous returned quantities, including damaged/nonresellable slices. Full eligible return exhausts the original allocation budgets exactly.
- Resellable goods restore the exact assigned original component values/quantity and reverse their original posted COGS shares. Return to the original eligible lot, preserving FIFO timestamp. If that lot is unsuitable/expired/quarantined, use a linked inspected return lot with original valuation/provenance and current availability posting time after approval.
- Nonresellable returns refund the customer but do not increase saleable quantity or reverse sold COGS. Do not also book the same cost as an additional stock loss. Record disposition/reason separately; quarantine handling must not accidentally expose stock publicly.

Refund sale money from original snapshots, independently of batch cost. For original line quantity `Q`, gross cents `G`, tax cents `T`, and cumulative returned quantity `q`:

```text
cumulative_gross = roundHalfUp(G × q / Q)
cumulative_tax = G == 0 ? 0 : roundHalfUp(T × cumulative_gross / G)
cumulative_net = cumulative_gross − cumulative_tax
this_refund = new cumulative amounts − previously assigned cumulative amounts
```

This two-step proportional rule keeps incremental tax/net/gross nonnegative and reconciles the full original charge. Independently rounding cumulative net and gross by quantity can produce a negative incremental tax for tiny partial returns; prohibit that shortcut. Zero-money quantity returns can still restore stock/cost and must be handled explicitly. Preserve original tax rates, discounts and rounding policy; do not price refunds using current settings.

Example: sell 3 pieces, first 2 costing ETB 4 each and last 1 costing ETB 6; total original COGS ETB 14. A 1-piece return from the last allocation restores ETB 6, not an averaged ETB 4.6667. Subsequent eligible returns restore the remaining ETB 8. Refund sale price is separately prorated from the original line charge.

No automatic return deadline in the proposed MVP; owner/manager judgment and reason are required. A configurable policy is a later approved feature. Insufficient drawer cash rejects the refund until a legitimate paid-in/transfer is recorded; do not silently permit negative expected cash.

## X-01 — Transactions, locks and replay

Accepted technical safeguards, proposed lock/coordinator implementation to verify on MariaDB. Source: `B:app/Services/RetailOperation.php:11`, `B:app/Services/StockService.php:19`, `B:app/Services/TillService.php:16`.

Use the existing tenant row as the initial per-shop coordination lock for all stock/financial/quota/status changes, including disabling staff and changing plans/status. This is a deliberately simple MVP concurrency boundary; unrelated tenants do not share it. No source singleton mutex. Product and candidate batch locks still make invariants explicit and allow later narrowing.

Order: tenant row → tenant operation row → actor/ownership rows → product IDs ascending → batch items FIFO → sale/return/count rows in stable order → tills/session rows in stable order. Count approval/return/till-close services follow the same order, not whichever order their old source functions used. Re-read mutable state with locking/current queries after acquiring coordination. Do not mix stale snapshot reads with later current locks.

Account-global verification/recovery takes budget/account/challenge locks in its own documented order and never then acquires tenant coordination. A tenant operation that needs to send an invitation finishes its tenant transaction before the account-mail operation; no reverse lock graph or network work in transaction retries.

Proposed `tenant_operations` has unique `(tenant_id, operation_key)` and records actor/system authority, operation kind, canonical request hash, committed result reference and timestamps. Canonicalization includes tenant, actor, kind, normalized values, business IDs and relevant versions; omit ephemeral presentation-only fields. Same key and same meaning replays; changed payload/actor/kind conflicts. A committed replay still requires current access to its tenant/result; disabled users do not regain access through a key. Results and keys persist as long as financial retry/history requirements demand, not short cache-only TTLs.

The transaction commits sale, lines, allocations, batch changes, movements, posted costs, cash payment, cash entry and operation result together. Return and receiving operations have equivalent all-or-nothing boundaries. Tender is cash received; revenue/collection is sale total; change is tender minus total. Drawer balance uses retained cash, not tender plus sale revenue.

Retry transient deadlock/serialization errors initially at most three times, with bounded backoff; never retry validation/conflicts as if transient. External mail, printer actions, uploads and payment-provider calls stay outside retried transactions. A failed transaction leaves no committed incomplete sale/result. A client with an uncertain response reuses the same operation key rather than generating another sale.

### Required production-engine tests

Independent MariaDB processes/connections must test: last available unit, multi-batch overlap, duplicate keys, same UUID in different tenants, changed-payload conflict, simultaneous receiving/return/count, till close versus sale, suspension/role disable versus sale, capacity races and forced payment/cash failure rollback. Assert final quantities, cost pools, allocations, cash/payment totals and exactly one committed result, not merely HTTP statuses. SQLite feature passes do not satisfy this gate.

## P-01 — Public publication and frontend payloads

Isolation filters accepted; P-03 public status decisions were approved on 2026-11-29; catalog content fallback still needs P-08.

- Shop must be active and `is_public_in_directory=true`; later also eligible for directory entitlement/expiry policy. Product must belong to that shop and `is_published_publicly=true`; later add product/category active/public readiness when those lifecycle fields exist.
- Scope removal is limited to the explicit public query. Joins/aggregates constrain both parent and child tenant equality, so corrupted cross-shop FKs cannot leak another shop's stock/specifications.
- DTO allowlist: public shop identifier/slug/name/description/category/contact/address/hours/logo; product identifier/name/description/unit/advertised price/image and availability. Only intentionally public specifications. P-03 default hides exact quantities/low-stock thresholds, purchasing/batches/allocations, costs/margins, employee/customer/account data and private aggregate statistics.
- Return prices as exact decimal strings. Public availability is informative at observation time, not a reservation or guaranteed in-store quantity.
- Pagination and deterministic ordering are mandatory. Counts must describe the public filtered population; remove private/global batch and unit totals from Welcome. Public plan advertising includes only active advertised plans and safe price/features, not tenant assignments or billing history.
- A logged-in staff user visiting `/` sees the same public publication restrictions, not extra private props. Private fields must not be in initial HTML, Inertia JSON, deferred props, validation errors or download endpoints.

Current violations: `A:app/Http/Controllers/HomeController.php:22`, `:39`, `:57`. Useful source: `B:app/Services/Storefront.php:11`, `:51`. B's private quote contains costs (`B:app/Services/SaleService.php:60`); it must never be copied wholesale into React props.

## E-01 — Plans and lifecycle

Manual management accepted; counts/expiry exceptions need P-06.

Current assignment authority remains tenant plan fields: `plan_id`, proposed assignment dates and a validated snapshot of limits/features. Proposed immutable `tenant_plan_events` records changes and actor/reason. It is not a second current subscription engine. Inactive plans cannot be assigned newly; existing assignment snapshots remain until explicit reassignment. Missing plan/snapshot is not unlimited access.

Under tenant coordination, count all persisted catalog products (including archived/unpublished) for product quota; count enabled assigned users and reserved pending invitation slots including owners, excluding platform/disabled accounts. Enforce on create, reactivation/import/invitation, not just UI. Quota `0` is zero; explicit null can mean unlimited only after the nullable schema/validation is deliberately implemented. Over-limit downgrades preserve data and block growth; no history deletion.

| State | Account access | Shop operations | Public directory |
| --- | --- | --- | --- |
| Tenant pending | Verification/recovery/status | No trading; provisioning operations only | Hidden |
| Tenant active + valid assignment | Normal for eligible user | Capability/feature checks | Only explicit published content |
| Assignment expired | Normal for eligible user | Owner/accountant read/export; authorized prior-sale returns and cash reconciliation only; no new sales/receipts/catalog growth | Hidden by proposed default |
| Tenant suspended | Account/recovery/status only | All ordinary tenant operations denied, including expired-state exceptions; platform recovery is separate | Hidden |
| User disabled | Login/session/credentials denied | None | Public anonymous access unaffected |

Refund/cash-reconciliation exceptions on expiry bypass only the relevant expiry/feature restriction, never account/tenant/resource/cash authorization. No other write is inferred from a read permission. Expiry is an evaluated timestamp boundary (`now >= ends_at`), not dependent on a scheduler having run. Manual no-end-date assignment is allowed. Automated billing, trials and grace periods are deferred.

## Contract acceptance and change control

P-04 was approved 2026-11-15; validate its implementation and obtain separate P-05 approval with worked cases for mixed units, overhead residuals, full depletion, multi-batch return, cost rounding and expense recognition. Version numeric/valuation policies in posted records. Changes are new policy versions for future operations; legacy historical records retain their original interpretation.

Do not equate these contracts with a general ledger, statutory fiscal receipt, tax certification, or completed implementation. They define the narrow retail management MVP and its required reconciliation evidence.
