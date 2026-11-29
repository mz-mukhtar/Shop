# Architecture decision records

Date: 2026-11-15, updated through 2026-11-29. See [overview](ARCHITECTURE_OVERVIEW.md) for source-prefix conventions. This register began in Phase 0; its original source observations and dated superseded status statements are historical. The latest P-03 and P-05 entries below govern their current approval scope. The [architecture overview](ARCHITECTURE_OVERVIEW.md) describes current code.

## Status and approval rules

- **Accepted:** technical direction supported by the stated product scope; still requires implementation and verification.
- **Provisionally selected:** recommended technical choice; validate its stated assumptions before the dependent implementation.
- **Needs product approval:** a business/accounting choice is proposed, not approved. Do not silently resolve it during coding.
- **Deferred:** outside the initial implementation or MVP as specified.

Where an ADR has an accepted technical core and an open business policy, both are identified. [Domain contracts](DOMAIN_CONTRACTS.md) give exact proposed rules and examples; they do not override this register.

### Approval register

| ID | Approval needed | Recommended default | Blocks |
| --- | --- | --- | --- |
| P-01 | Tenant/account membership | One shop per tenant; each ordinary account, including an owner, assigned to one shop; globally unique login email. No shop switcher or membership pivot | Later account provisioning and staff flows; Phase 1 may implement/test this provisional boundary |
| P-02 | Role privileges | Matrix in `ROLE_PERMISSION_MATRIX.md`; owner-only staff/privilege changes; manager can approve counts/refunds; accountant sees costs but cannot sell | Exposing later private capabilities |
| P-03 | Status-only public availability approved 2026-11-29 | Publish advertised price, unit and in/out-of-stock status; hide exact quantities, thresholds, costs, private specifications and internal aggregates | Phase 1 Welcome payload review and later directory UX |
| P-04 | **APPROVED 2026-11-15 — Mahi Zeki Mukhtar**; accounting/stock policy | Scaled quantities, value-weighted overhead, FIFO by availability posting time, four-decimal inventory value with explicit cent posting/rounding bridge; technical bounds in contracts | Numeric migration, receiving, allocation, reports |
| P-05 | **Partially approved 2026-11-29**. Customer returns only. Stock corrections and opening stock await a separate decision. | Restore eligible goods to original allocation batches, deterministic reverse-allocation order; linked return lot if unsuitable; no automatic refund deadline initially; owner/manager authorization | Returns, stock adjustments and financial reporting |
| P-06 | Plan and expiry policy | Manual assignment snapshots; count all persisted products and active/invited staff including owner; expired read/export plus prior-sale returns, no new trading; hide expired shops publicly | Entitlements, provisioning UI and expiry behavior |
| P-07 | Owner onboarding | Platform provisions a pending shop and invites its owner; self-service shop registration/request flow deferred | Later account/provisioning work |
| P-08 | Catalog translation readiness | UI supports all three languages; product/shop text falls back to the shop's default language with no automatic translation; publication need not await three complete descriptions | Later catalog/public content UX |

Approval should record date, approver and any changed contract/tests here before dependent implementation. No approval was supplied during Phase 0. See the later P-03 approval below; all private publication filters are required regardless.

### Product approvals — 2026-11-15

**Approver:** EthioNext Shop Product Owner, by explicit approval in this conversation. The supplied personal-name field was literally `[Your name]`; no personal name has been inferred.

| Decision | Status | Approved contract |
| --- | --- | --- |
| P-01 | Approved 2026-11-15 | Recommended one-shop/one-assigned-account model and corresponding tenant/account contracts |
| P-02 | Approved 2026-11-15 | Six-role capability matrix, deny restrictions, ownership and authorization safeguards |
| P-06 | Approved 2026-11-15 | Manual assignment snapshots, quota counting, entitlement and expiry rules in ADR-012/E-01 |
| P-07 | Approved 2026-11-15 | Platform-provisioned pending shops and secure owner invitations; self-service deferred |

These explicit approvals supersede the earlier unapproved status of these four decisions only. At that earlier approval P-03/P-04/P-05/P-08 remained unchanged; the later P-04 approval below supersedes its status only. Phase 2B implementation is authorized subject to security, data preservation and acceptance requirements. Original Phase 0 statements below remain historical context.

Reviewed contract content at approval:

- `DOMAIN_CONTRACTS.md` SHA-256 `8e6f405c0cc7461296dde14cbead9682583e3a57b677aea618b4260b4fc4bfc2`
- `ROLE_PERMISSION_MATRIX.md` SHA-256 `8a8e718aa6d60333dd41fe837ef3b5e000b8689fb4a970c58c0ef71070573fd4`

### P-04 formal product approval — 2026-11-15

**Status: APPROVED. Approver: Mahi Zeki Mukhtar — EthioNext Shop Product Owner.** The Product Owner explicitly approved the complete recommended P-04 contracts in this conversation and subsequently supplied the actual approver identity. This record does not infer approval from an implementation request.

Adopted unchanged: **Q-01, M-01, L-01, S-01 and X-01** in `DOMAIN_CONTRACTS.md`, and **M4–M6** in `DATABASE_COMPATIBILITY.md`. Includes documented quantity/money bounds, exact tax/rounding formulas, component pools, value-weighted largest-remainder overhead allocation, immutable availability-time FIFO, conservation and tenant-bound transaction/replay safeguards. Policy identifier for new inventory records: `p04-2026-11-15`.

Legacy conversion is additive and restartable: preserve original quantities, posted amounts and provenance; validate SQLite REAL/decimal precision; block ambiguous rows rather than invent exact pools, supplier documents or historical FIFO dates. No retroactive accounting recalculation. Persistent development/production migrations still require separate authorization; this phase uses disposable databases/clones only.

**Historical status on 2026-11-15:** P-03, P-05 and P-08 were then unapproved. Public availability-only behavior stayed unchanged; returns/refunds, valuation-dependent count posting, gains/losses and write-offs were then unavailable; catalog-content translation remained deferred. P-01/P-02/P-06/P-07 remained approved and unchanged. Later P-03 and customer-return P-05 approvals appear below.

Adopted pre-annotation documentation SHA-256 fingerprints (the approval/status annotations below do not change numeric contracts):

- `ARCHITECTURE_DECISIONS.md`: `06458ffa893a2174367508c8cee5ab27b57183e5b3f195d8424b64225613ca85`
- `DOMAIN_CONTRACTS.md`: `7bda4ed4c9b93fdae4e3a450a22b4991a6e5eec7562d44a4e669fd9154e16426`
- `DATABASE_COMPATIBILITY.md`: `df436bb7eae954a34ed941af0d3c6741b78295027b695accea828e39cfc94259`

## ADR-001 — Application architecture

**Status:** Accepted.

**Evidence:** A already uses Laravel/Inertia with React resolution (`A:resources/js/app.jsx:8`, `A:bootstrap/app.php:8`). B demonstrates useful service boundaries (`B:app/Services/SaleService.php:71`) but uses Blade (`B:resources/views/layout.blade.php:1`).

**Decision:** One Laravel monolith, one relational application database, server-side named routes, Inertia/React pages, focused services and authorization policies. Separate public, account, shop and platform route groups/controllers. Keep core models and the target framework stack. Do not add an independent frontend API or microservices without a concrete integration need.

Controllers coordinate validation/authorization, call services and return redirects/DTOs. Substantial validation belongs in Form Requests. Services own transaction invariants and can be called from HTTP/CLI/jobs with explicit actor/tenant identity. Normal access uses scoped Eloquent. Reviewed reporting queries can use the query builder with explicit tenant ownership. Do not serialize whole models or internal service arrays to Inertia.

**Alternatives:** Starting from B preserves Blade immediately but requires pervasive tenancy/batch/role changes; running both apps creates duplicate stock/accounting authorities. Neither better fits the stated target.

**Consequences/tests:** One frontend and business logic path; port behavior selectively. Verify routes invoke policies, services preserve transactions, and DTOs exclude private fields. No speculative generic repository/event-bus layer.

## ADR-002 — Multi-tenancy

**Status:** Accepted isolation principles; P-01 membership model approved 2026-11-15.

**Evidence:** `A:app/Models/Tenant.php:61`, `A:app/Models/User.php:46`, `A:app/Support/TenantContext.php:5`, `A:app/Support/TenantResolver.php:9`, `A:app/Models/Concerns/BelongsToTenant.php:16`. The current context is static; the scope returns unrestricted rows without context; the resolver couples public visibility with slug lookup and misses the enum import. None is sufficient authorization.

**Decision:** Shared-schema tenancy with mandatory `tenant_id` on shop-owned records. One tenant is one shop; ordinary users have one assigned tenant initially. `super_admin` has no ordinary shop membership. Resolve private tenant identity from the authenticated account, not headers, form fields, query strings or public slug resolution. Optional shop IDs in future routes must equal the authorized assignment.

Use the existing `TenantContext` path but replace process-static storage with a container-scoped instance. Context exposes an explicit required accessor that fails when absent. A request reset/cleanup wrapper runs at entry and in `finally`; private resolution runs after authentication and before tenant-owned route binding/authorization. Middleware priority is part of the implementation, not an assumption about append order.

The tenant Eloquent scope must throw a specific missing-context exception when ordinary scoped business queries are evaluated without context. HTTP private boundaries return the appropriate authentication/forbidden response; a missing context inside a supposedly initialized service is an invariant failure and produces no query/result. No automatic bypass for console, tests, seeders, platform administrators or public requests.

Public queries live in an explicit directory query boundary. They may remove only the tenant scope on narrowly selected read queries, while supplying active/public/published predicates and safe DTOs. Never use a global "public mode" that disables isolation. Identity lookup and global plans/tenant catalog are intentionally distinct from tenant-owned business queries.

Writes assign ownership from context and reject mismatched supplied ownership, immutable tenant reassignment, or cross-shop parents. Add model-level create/update guardrails plus service checks and later composite FKs. Raw query writes bypass model hooks and are restricted to reviewed internal services. A scope alone does not secure writes.

Jobs/commands carry explicit tenant ID, actor/system authority and operation key; resolve/recheck tenant lifecycle and authority on execution; initialize/clear context in `try/finally` even after failure. No implicit previous-job context. Cross-tenant platform jobs iterate explicit tenant operations; platform analytics use a dedicated authorized query, not a silent scope removal everywhere.

Pending/suspended shops are excluded from public discovery and ordinary business access. Account verification/recovery can still operate independently. Expiry policy is separate (ADR-012). Platform access is explicit and audited; no automatic owner impersonation.

**Consequences/tests:** Missing-context reads/writes, A→B IDs, foreign-key mismatches, public access during an authenticated A session, failed requests, bindings, sequential jobs/requests and platform boundaries need regression tests. Cross-tenant resource probes return 404; an assigned tenant lifecycle denial returns 403. See contract T-01.

## ADR-003 — Users, roles and permissions

**Status:** Accepted server authorization/customer separation; P-02 role defaults approved 2026-11-15.

**Evidence:** A defines six roles and unused permission JSON (`A:app/UserRole.php:5`, `A:app/Models/User.php:19`). B enforces coarse roles (`B:app/Http/Middleware/PortalAccess.php:20`, `B:app/Http/Controllers/StaffController.php:24`). A's offline customers are tenant-owned and have a balance field (`A:app/Models/Customer.php:14`); B customer-role users are login accounts (`B:app/Models/User.php:17`).

**Decision:** Policies/gates enforce a capability matrix with resource ownership, lifecycle and actor status. Navigation consumes sanitized effective capabilities; it is not enforcement. No universal `super_admin` policy-before grant for retail actions. Platform and tenant capabilities are disjoint.

Start with role defaults, plus an owner-managed deny-only subset in existing `permissions_json` if restriction customization is required. Unknown keys reject; no JSON can grant platform permissions or exceed a role's ceiling. A richer grant system is deferred rather than interpreting arbitrary existing JSON as trusted authority. Privileged role/ownership fields are never request mass-assigned.

Do not introduce source `customer` as a seventh staff role. Public accounts are unnecessary for discovery MVP. Preserve offline customers separately; future public identities require a separate identity/membership decision and explicit optional linkage, not email-based merging. See the permission matrix for every default and audit requirement.

**Tests:** Complete policy matrix, role escalation, deny overrides, own/other cashier till access, private cost DTOs and cross-shop customer records.

## ADR-004 — Authentication and OTP

**Status:** Accepted single implementation/email-first direction; provisionally selected security defaults; P-07 provisioning approved 2026-11-15.

**Evidence:** Target `OtpService` hashes a code (`A:app/Services/OtpService.php:52`) into a six-character column (`A:database/migrations/2026_10_14_144305_create_otp_codes_table.php:18`); configured cooldown/day controls are unused (`A:config/ethionext.php:14`). B has tested locking, delivery state, invitations and session revocation (`B:app/EmailOtpService.php:24`, `B:app/Services/AccountLinks.php:37`, `B:app/Http/Middleware/AccountSession.php:14`, `B:tests/Feature/AccountFeatureTest.php:34`).

**Decision:** Refactor the existing target `OtpService` in place using B's lifecycle/test patterns. Retain one `OtpCode` store and Laravel `Hash::make/check`, with a 255-character digest column. Do not add B's parallel `EmailOtpService`/token table or alternate HMAC verification path. B uses keyed HMAC; this is a deliberate behavior adaptation, not a digest-format copy.

Use session/password authentication, hashed passwords, generic recovery responses, session regeneration at login, invalidation at logout, and account `session_version` revocation later. Email verification is not passwordless login and does not provision an owner. `email_verified_at` is the verification authority; synchronize the existing redundant OTP flag temporarily, never authorize on it alone.

Default OTP policy: six digits including leading zeros; ten-minute TTL; sixty-second resend cooldown; three send attempts per rolling ten minutes; ten per rolling twenty-four hours; five wrong attempts per challenge. Use config for all limits, durable normalized-subject budgets and separate IP/verification throttles. Resending rotates the challenge but does not erase send budgets. Failed delivery consumes send budget and cannot be verified. Defaults are tunable security policy, not statutory requirements.

Bind a challenge to the current account, normalized email and purpose. Generation/rotation/verification are serialized and success consumed once. Mail is outside the retried DB transaction; mark sent/failed only for the matching current challenge. Never log or return plaintext codes/digests, including local API responses; local email inspection uses a safe mail transport. No SMS promise or phone recovery in MVP.

Phase 1 secures the existing verification endpoints only, with generic accepted send responses for existing/unknown emails. Unsupported reset-password/recover-email OTP purposes are rejected uniformly until replaced by implemented link flows. Password reset and invitation activation later use high-entropy, hashed, expiring single-use links, bound to email/account/purpose. Initial link TTL is sixty minutes with resend; no automatic login after password reset. Disabled users are denied and their sessions/credentials revoked; pending tenant owners may complete account verification but not trade.

**Consequences:** Additive OTP schema/budget migration in Phase 1; account/session/link fields later. Existing pending legacy challenges are invalidated at the controlled migration/cutover because delivery state is unknown. Preserve account/business history. Do not disguise a verification API as complete recovery.

**Tests:** Frozen-time boundaries, normalized targets, independent requests/workers, missing account, wrong purpose/email, leading zeros, attempts, cooldown/window/day caps, concurrent sends, single-use success, mail failure and stale delivery callback.

## ADR-005 — Inventory authority

**Status:** Accepted architecture; P-04 approved 2026-11-15. Customer-return valuation was later approved under P-05 on 2026-11-29; adjustment and opening valuation remain unapproved.

**Evidence:** A uses batch remaining quantities (`A:database/migrations/2026_10_14_144351_create_inventory_batch_items_table.php:19`); B mutates product counters with movements (`B:app/Services/StockService.php:48`).

**Decision:** Batch quantities are authoritative. Movements provide an append-only, batch-linked quantity/value history. Product summaries are derived initially; add a cache only if measurements justify it, maintained in the same transaction and reconciled. No independently writable B product on-hand/reserved/dispatched counters. Reservations/internal delivery are deferred.

Every receipt, sale, resellable return, loss, count adjustment and opening balance changes a batch and writes matching movement(s). Positive unexplained counts require an approved valued reconciliation lot; they do not silently change unit cost or create free stock. Quarantined stock is on hand but unavailable. No negative available stock.

**Tests:** Per-batch movement sum equals remaining quantity; value conservation; summaries versus batches; transaction rollback; returns/losses/dispositions.

## ADR-006 — Quantity and unit precision

**Status:** P-04 representation and commercial bounds approved 2026-11-15.

**Evidence:** Target batch/sale/allocation quantities are unsigned integers (`A:database/migrations/2026_10_14_144357_create_sale_lines_table.php:20`). B uses integer thousandths (`B:app/Services/Exact.php:32`). Target data already contains `kg` and `pcs`; whole-only storage cannot represent fractional kg.

**Decision:** Signed BIGINT scaled integers in thousandths for quantity storage/ledger, with nonnegative balance and positive operation constraints. Canonical units are `pcs` and `kg`; source `item` maps to `pcs`. `pcs` quantities must be multiples of 1000; `kg` supports up to three fractional digits. No implicit unit conversion, scientific notation, commas, negative user input or float parsing. No post-history unit changes.

Legacy target quantities multiply by 1000 in new columns; source quantities do not. Convert low-stock thresholds, sale/return/count/allocation quantities consistently. Use checked arithmetic and explicit maximums; send numeric values to the client as decimal strings. Full conversions and constraints are later migrations, not Phase 1.

**Alternative:** Fixed decimal quantities can work but SQLite affinity and PHP float coercion make one scaled-integer contract easier to test and reuse from B. This choice does not remove four-decimal cost precision.

**Tests:** `pcs=1→1000`, `kg=0.125→125`, unsupported precision, exact-stock sale, migration x1000 once, overflow and stale unit snapshots.

## ADR-007 — Money, taxes and cost precision

**Status:** Exact arithmetic and P-04 accounting/rounding contract approved 2026-11-15.

**Evidence:** Target has two-decimal totals/four-decimal unit costs and float tax helpers (`A:app/Models/Tenant.php:109`, `:125`). B's exact helpers support cents but not target four-decimal unit costs (`B:app/Services/Exact.php:27`, `B:app/Services/RetailOperation.php:37`).

**Decision:** ETB only initially. Selling prices, cash, payments, refunds and posted sales totals use integer hundredths. Purchase/unit landed costs and inventory cost-value pools use integer ten-thousandths. Tax rates use four decimal places of percentage (`15.0000→150000`, denominator 1000000), preserving target custom precision. Never use binary float for authoritative calculations.

Retain exact receipt component budgets and remaining component values at cost scale four; a rounded unit cost is a display/snapshot, not a substitute for the total budget. Allocation consumes exact component value with deterministic residual handling. Post line COGS to cents once, apportion those cents to its allocations, retain cost-scale-four values and a rounding bridge. Reports sum posted values; they must not repeatedly round aggregate high-precision totals into a different accounting result.

Taxes/discounts/refunds follow versioned formulas in contracts. Preserve original policy and amounts; later settings do not rewrite history. Custom tax names/rates remain configurable. Existing Ethiopian named modes are configuration labels, not a legal compliance assertion. Separate professional/legal validation is outside this phase.

**Tests:** Tax-inclusive/exclusive/off, partial kg, four-decimal costs, largest-remainder allocation, negative display/rounding bridge, partial/full refunds, grouped report reconciliation and bounds.

## ADR-008 — Landed costs and FIFO

**Status:** P-04 receiving/FIFO contract approved 2026-11-15; the later P-05 decision approves customer returns only.

**Evidence:** A has supplier/batch/overhead/allocation fields (`A:database/migrations/2026_10_14_144350_create_inventory_batches_table.php:18`, `A:database/migrations/2026_10_14_144358_create_sale_batch_allocations_table.php:18`). Seed receiving divides overhead by mixed unit counts (`A:database/seeders/DemoShopSeeder.php:386`); demo sale selects one qualifying item with strict greater-than (`A:database/seeders/DemoShopSeeder.php:473`). This is not the production allocator. B has no FIFO/batch cost engine (`B:app/Services/CostService.php:33`).

**Decision:** Ordinary receiving references a tenant-owned supplier; documented opening/reconciliation/return lots may omit supplier with a source/reason. Allocate transport and labor independently by purchase value using largest remainder and stable line order. Quantity-based allocation is inappropriate across kg and pieces. Zero-value lines receive zero default weight; nonzero overhead with all-zero weights requires explicit owner-entered allocations summing to the budget.

FIFO orders eligible lots by immutable availability posting timestamp then batch/item ID. Supplier document date is separate and backdating it does not rewrite prior allocations. Permit multiple lots per sale line and exact depletion with `remaining >= requested`; never require a single lot to cover the whole sale.

Store consumed quantity, original batch, component cost values, posted COGS share and policy version per allocation. Return links reference those allocations and prevent excess restoration. Preserve original historical costs; do not use today's product cost. Proposed return selection is reverse original allocation order when the physical batch cannot be identified; owner/manager inspection decides resellable/quarantine status. A linked return lot may be needed if the original lot is unsuitable.

**Tests:** Mixed units, zero weights, allocation residuals, equal FIFO timestamps, multi-batch and last-unit sales, repeated partial returns, quarantined lots, cost conservation and unchanged historical reports.

## ADR-009 — Transactions and idempotency

**Status:** Accepted technical direction.

**Evidence:** B's operation guard binds actor/kind/payload and returns prior results (`B:app/Services/RetailOperation.php:11`); stock operations and POS use transactions and locks (`B:app/Services/StockService.php:19`, `B:app/Services/SaleService.php:75`). Its mutex is a global singleton (`B:app/Services/CatalogMutex.php:9`).

**Decision:** Every inventory/financial operation has one transaction containing authorization recheck, lifecycle/entitlement checks, idempotency, stock/cost mutations, sale/payment/cash rows, movement records and final result. Adapt a tenant-bound UUID operation guard. Same key/actor/kind/canonical payload replays the same result; conflicting reuse returns 409; another tenant never retrieves that result.

Initial lock order is tenant coordination row → operation row → actor/ownership rows as needed → product IDs ascending → batch items in FIFO order → sale/return/count rows in stable ID order → tills/sessions in stable ID order. All relevant services must follow the same order. A tenant coordination row deliberately serializes financial/stock writes within one shop initially; it must not be the source's global mutex. Optimize only after contention is measured and equivalent concurrency tests pass. Account-global operations use their separate account/budget lock ordering and must not acquire tenant locks afterward; no cross-order invocation.

Use locking/current reads when validating mutable state, including before first stock observation under repeatable-read isolation. Retry only transient deadlock/serialization failures, bounded initially to three attempts. No mail, external payments, printing or file replacement inside retried closures. Failed business validation rolls back all business changes; no partial sale/payment/stock/cash state. Keys remain valid after lost responses; clients reuse the key for the same attempt.

**Tests:** Independent MariaDB connections/processes, duplicate/lost-response replay, different payload, cross-tenant key isolation, last unit, concurrent receipt/return/count, till close versus sale, suspension/limit change versus write, forced rollback and deadlock retry.

## ADR-010 — Database strategy

**Status:** Provisionally selected MariaDB 11.4 production baseline; infrastructure not changed.

**Evidence:** A local SQLite and existing migrations; B targets MariaDB 11.4 (`B:compose.yaml:39`) and has dedicated concurrency tests (`B:tests/Feature/SalesConcurrencyTest.php:31`). A ordinary FKs reference IDs without tenant equality constraints, and many business FKs cascade (`A:database/migrations/2026_10_14_144358_create_sale_batch_allocations_table.php:16`).

**Decision:** Retain SQLite for fast local/unit/feature work; use MariaDB 11.4 with InnoDB/strict configuration as the initial production compatibility target. Validate the chosen maintained patch/support posture when provisioning. It is not a deployment recommendation based on live hosting evidence. Require disposable MariaDB integration/concurrency/migration-upgrade tests before transactional features ship.

Use additive migrations with audit/backfill/constraint/cutover stages. Keep already applied migrations unchanged. Add matching `(tenant_id,id)` parent unique keys and composite tenant FKs where supported/appropriate; nullable parent relations must clear only the parent ID through a controlled operation rather than nulling tenant ownership. Preserve accounting history with restrictive deletes/archive policy. Model/service checks remain necessary for parent status, product identity, immutability and DB-bypassing operations.

Back up database/uploads together, test restore and preserve migration/version provenance before future changes. Do not rewrite historical amounts or blindly import demo data. Tests must refuse a valuable/default DB, use isolated storage/mail/cache, and never treat SQLite as proof of row-lock safety. See migration sequence and abort gates.

## ADR-011 — Frontend architecture

**Status:** Accepted structure/stack; content fallback needs P-08.

**Evidence:** A resolves `Pages/**/*.jsx` (`A:resources/js/app.jsx:10`), shares no tenant/auth props yet (`A:app/Http/Middleware/HandleInertiaRequests.php:36`), and has a local-storage translation hook (`A:resources/js/hooks/useTranslation.js:14`). B supplies a functional Blade layout/navigation and DOM scripts (`B:resources/views/layout.blade.php:1`, `B:resources/views/navigation/sidebar.blade.php:3`).

**Decision:** Separate Public/Auth/Shop/Platform pages and layouts, with reusable accessible form/table/dialog components. Phase 1 creates only `Welcome.jsx` and the needed minimal public/error states. Follow existing JSX/JS conventions; do not introduce TypeScript, a router package, a UI framework or a second frontend without need.

Server routes, policies and Form Requests remain authoritative. Use installed Inertia form/navigation facilities; validate exact version syntax during implementation. Server shares an explicit safe actor/tenant/capability/locale DTO, never whole models or cost-bearing internal quotes. Financial completion is server-confirmed, not optimistic. Paginate tables, allowlist sort/filter input, show errors/empty/loading/disabled states, and preserve keyboard/focus/print behavior while porting designs.

Consolidate en/am/om UI resources and backend validation keys. Later locale persistence uses a validated session/account preference with initial compatibility for the existing local preference. Avoid page-by-page locale authorities. Do not claim translation language quality from key parity alone. Catalog fallback is the separately approved P-08 policy.

**Tests:** HTTP Inertia component/props plus actual JS page resolution/build; browser smoke when an existing permitted browser facility is available; keyboard/mobile forms; no new browser package installation by default. Never accept HTTP 200 alone as client-rendering proof.

## ADR-012 — Subscription architecture

**Status:** Manual management and P-06 entitlement/expiry policy approved 2026-11-15. Automated billing deferred.

**Evidence:** `A:app/Models/SubscriptionPlan.php:14`, `:38`; `A:database/migrations/2026_10_14_144303_create_tenants_table.php:16`; `A:database/migrations/2026_10_14_144302_create_subscription_plans_table.php:19`. The inverse relation uses a mismatched implicit FK. No entitlement enforcement exists in these routes/services.

**Decision:** A tenant owns the assignment, not individual users. Keep `tenants.plan_id` as the MVP current-plan authority. Add assignment start/end, a validated limits/features snapshot and immutable plan-assignment events later. The event history is an audit log, not a competing current subscription record. Plan edits affect new assignments; existing shops change only through explicit audited reassignment.

Manual platform provisioning/assignment only. No payment gateway, recurring invoice engine, webhook lifecycle or automatic card collection. No plan/null assignment means no active trading entitlement. `0` means zero capacity, not unlimited; unlimited, if offered, uses explicit nullable limits in the future schema.

Enforce quotas and feature flags server-side under the tenant coordination lock. Count all persisted products, including unpublished/archived records; count enabled assigned accounts and pending invitation slots, including owners, excluding disabled accounts and platform users. React visibility is only a reflection of entitlement. Downgrade overages preserve history and block additional capacity rather than deleting data. Unknown feature keys deny by default.

Tenant pending/suspended status and plan expiry are separate concerns. Proposed expired behavior is owner/accountant read/export and authorized prior-sale returns/cash reconciliation, with no new sales/receiving/catalog growth; public listing hidden. Pending/suspended tenants cannot trade or appear publicly. Trial periods and grace periods are deferred; a free/manual plan can have no end date. The capability/operation exception list is explicit in contracts, never a general bypass.

**Tests:** Boundary/concurrent quota use, invitations/activation, downgrade, inactive plan versus existing snapshot, expiry instant, suspended tenant, unknown feature, audited assignment and absence of automated billing assumptions.

## P-05 customer returns decision · 2026-11-29

The EthioNext Shop Product Owner approved the customer return portions of `p05-2026-11-16-v1`. The posting version is `p05-2026-11-29-returns`. This entry supersedes earlier open-status statements for customer returns.

Refund against the original immutable charge using cumulative gross and tax. Assign original component values and posted COGS using cumulative allocation quantities. Inspected resellable goods restore those values. For nonresellable goods record the refund and physical disposition with zero stock restoration and zero COGS reversal.

Each owner chooses One person or Two people. Two people is the default. Under One person, the owner and individually designated eligible same-shop staff, including shopkeepers, can request, approve and post independently. Under Two people, an eligible requester and a different eligible approver sign even when the requester owns the shop. The approver posts the approved version. Each request retains its mode. Current authority and grants are checked again at posting. Audit the grantor, changes, requester, approver and poster.

Stock-correction valuation, gains, losses, disposal of existing owned stock and opening-stock evidence and valuation await separate approvals. Counts remain observations.

## Retail plan and public availability decisions · 2026-11-29

The Product Owner approved batch receiving for new Basic cash-retail assignments. The reference plan gains the existing inventory_batches feature. Existing tenant snapshots retain their recorded entitlements until an authorized reassignment. Other plan features, prices and quotas retain their values.

The Product Owner approved P-03 status-only availability. Report “Ask the shop” when positive unresolved legacy stock blocks confirming a saleable balance, including mixed holdings. Otherwise report in stock for proven saleable stock and out of stock when none remains. Quarantined stock does not contribute. Apply this to all anonymous product representations without publishing quantities, costs or the internal reason.

P-05 customer returns retain the 2026-11-29 approval above. Opening lots and stock corrections still need decisions on admissible evidence, valuation and approving authority. P-08 remains open; preserve owner-entered content in all three interfaces.
