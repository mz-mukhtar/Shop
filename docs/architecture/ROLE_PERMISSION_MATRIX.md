# Role and permission matrix

This matrix records approved role ceilings. A listed capability does not itself prove that a screen or workflow exists; use the [architecture overview](ARCHITECTURE_OVERVIEW.md) and [routes](../../routes/web.php) for current implementation. Customer-return authorization also follows the later [P-05 decision](ARCHITECTURE_DECISIONS.md#p-05-customer-returns-decision--2026-11-29).

Status: **P-02 approved 2026-11-15** by the EthioNext Shop Product Owner; see the dated approval record in `ARCHITECTURE_DECISIONS.md`. Matrix cells are unchanged from the approved proposal. Technical enforcement rules below are accepted. Source prefixes are defined in [overview](ARCHITECTURE_OVERVIEW.md); decisions belong to ADR-003.

## Current evidence and account types

A defines `super_admin`, `owner`, `manager`, `cashier`, `storekeeper`, `accountant` in `A:app/UserRole.php:5`. `permissions_json` is storage without a functioning permission engine (`A:app/Models/User.php:19`). B enforces owner/staff/customer roles with middleware and inline service checks (`B:app/Http/Middleware/PortalAccess.php:20`, `B:app/Services/SaleService.php:50`, `B:app/Services/CountService.php:60`). Its `staff` role is not equivalent to all four target employee roles.

`super_admin` is a platform identity, initially with no tenant assignment. Ordinary users are assigned to one shop under P-01. Anonymous public visitors need no account. A's offline `Customer` (`A:app/Models/Customer.php:14`) is a tenant-owned record, not an authentication role. Future public customer accounts are deferred and must not be merged with offline customers by email/phone alone.

## Default capabilities

Legend: **Y** allowed within the assigned tenant and all other checks; **Own** only the actor's session/sales scope described below; **P** platform operation only; **—** denied. Every Y remains subject to enabled/verified user, tenant lifecycle, plan, parent ownership and operation-specific invariants. No cell grants a scope bypass.

| Capability | super_admin | owner | manager | cashier | storekeeper | accountant |
| --- | --- | --- | --- | --- | --- | --- |
| `shop.view` private profile | P | Y | Y | Y | Y | Y |
| `shop.settings.update` | — | Y | — | — | — | — |
| `shop.publish` directory visibility | — | Y | — | — | — | — |
| `staff.view` | — | Y | Y | — | — | — |
| `staff.manage` invitations/disable | — | Y | — | — | — | — |
| `staff.roles.manage` / deny restrictions | — | Y | — | — | — | — |
| `catalog.view` internal catalog | — | Y | Y | Y | Y | Y |
| `catalog.manage` products/categories | — | Y | Y | — | — | — |
| `catalog.publish` product visibility | — | Y | Y | — | — | — |
| `catalog.import` | — | Y | Y | — | — | — |
| `costs.view` unit costs/margins | — | Y | Y | — | Y | Y |
| `suppliers.view` | — | Y | Y | — | Y | Y |
| `suppliers.manage` | — | Y | Y | — | Y | — |
| `inventory.view` quantities/batches | — | Y | Y | Y | Y | Y |
| `inventory.receive` quantity + purchase cost | — | Y | Y | — | Y | — |
| `inventory.adjust.propose` / count draft | — | Y | Y | — | Y | — |
| `inventory.adjust.approve` / count approve | — | Y | Y | — | — | — |
| `costs.correct` historical adjustment operation | — | Y | — | — | — | — |
| `sales.create` cash POS | — | Y | Y | Y | — | — |
| `sales.view` receipt/history | — | Y | Y | Own | — | Y |
| `sales.override` price reduction/increase | — | Y | Y | — | — | — |
| `sales.below_cost` explicit acknowledgement | — | Y | — | — | — | — |
| `sales.refund` request/approve/post | — | Y | Y | — | — | — |
| `cash.session.open_close` | — | Y | Y | Own | — | — |
| `cash.entries.view` | — | Y | Y | Own | — | Y |
| `cash.tills.manage` | — | Y | — | — | — | — |
| `cash.move` paid-in/out | — | Y | Y | — | — | — |
| `cash.review` closed session | — | Y | — | — | — | Y |
| `customers.view` offline contacts | — | Y | Y | Y | — | Y |
| `customers.manage` offline contacts | — | Y | Y | Y | — | Y |
| `customers.export` bulk personal data | — | Y | — | — | — | Y |
| `expenses.view` | — | Y | Y | — | — | Y |
| `expenses.record` | — | Y | Y | — | — | Y |
| `expenses.reverse` corrections, no destructive edit | — | Y | — | — | — | Y |
| `reports.sales` gross profit/COGS | — | Y | Y | — | — | Y |
| `reports.financial` expenses/net-after-expense | — | Y | — | — | — | Y |
| `reports.inventory` private stock reports | — | Y | Y | — | Y | Y |
| `reports.export` permitted financial/stock data | — | Y | Y | — | — | Y |
| `plans.view_assignment` current shop plan | P | Y | — | — | — | — |
| `platform.tenants.manage` provision/status | P | — | — | — | — | — |
| `platform.plans.manage` assignment/limits | P | — | — | — | — | — |
| `platform.config.manage` global mail/operations | P | — | — | — | — | — |
| `platform.audit.view` authorized oversight | P | — | — | — | — | — |

Storekeepers need cost visibility to enter supplier receipts; that is an explicit business permission, not an assumption that stock access always implies cost access. P-02 approves these role ceilings, including manager refunds and accountant reversals. Implemented retail workflows also require P-04/P-05 rules and their own acceptance; this role matrix alone approves no stock or accounting policy.

## Enforcement contract

1. Evaluate account status/verification, current tenant, role defaults, deny restrictions, resource ownership, tenant/subscription lifecycle, then operation-specific rules. Denial at any layer wins.
2. Use policies for resources and gates for capabilities not attached to a resource. Feature endpoints must invoke authorization. Services invoked outside HTTP receive explicit actor authority and cannot trust hidden navigation or a caller-supplied role.
3. `Own` means the user's own cashier session/history. Opening/closing requires an eligible enabled assigned cashier and an open/available till. Owner/manager access to other sessions must be explicit; neither can silently attribute a sale to another cashier. Refunds reference the original sale and record the executing actor.
4. A cashier can see prices, quantities and permitted receipt data, not purchase costs, allocation costs, profit, margin, other cashiers' personal session details or bulk customer exports. Construct separate DTOs; hiding React fields is insufficient.
5. A manager cannot discount below cost merely because `sales.override` is allowed. Evaluate actual allocated/quoted cost server-side; below-cost authorization is distinct. Reject if costs are unknown. Quote DTOs must not reveal costs to unauthorized roles.
6. Staff management never assigns `super_admin`, changes tenant ownership, elevates oneself, disables the last eligible owner or clears the last owner assignment. Lock the tenant and relevant users consistently. Ownership transfer/additional owner is a separate owner-authenticated operation, not generic profile update.
7. Proposed initial `permissions_json` schema is a deny list of recognized tenant capability keys, versioned as `schema_version=1` plus `denied` values. Null means role defaults. No grants or platform keys. Existing unrecognized JSON is reviewed/quarantined before activation, not auto-trusted. Client input cannot directly persist it.
8. Role/capability changes revoke sessions and invalidate cached capabilities. Protected writes recheck fresh authority inside their transaction. Cache keys include tenant and permission/session version.
9. No global "super admin can everything" authorization hook. Platform tenant drill-down is a named, audited platform read operation. It does not generate an ordinary tenant session or access private files by bypassing their authorization.
10. Cost corrections after posting use linked adjustment records and preserve original sale/receipt snapshots. The capability name does not authorize rewriting historical rows.

## Source-role adaptation

| Source role | Target treatment |
| --- | --- |
| owner | Candidate tenant owner after explicit tenant assignment; installation/platform powers removed |
| staff | No automatic privileged mapping; assign cashier/storekeeper/manager/accountant deliberately |
| customer | Do not import into the six-role staff enum; future separate identity design or explicitly linked offline record |

## Required tests

- Parameterize policy coverage across all six roles, deny-list cases and same/other tenant resources.
- One HTTP wiring test for each meaningful boundary, plus validation and permitted persistence cases.
- Entire staff/cost/financial DTO key sets, including error payloads and Inertia shared props.
- Last-owner and concurrent owner-disable safeguards; user cannot self-grant role/tenant/capabilities.
- Other-cashier receipt/till access, platform role versus retail action, status/expiry exceptions.
- Session/capability revocation after role or restriction changes.

These tests are planned; none was added in Phase 0. Preserve `A:tests/Feature/ExampleTest.php` and use existing PHPUnit infrastructure rather than adding a permission package or browser dependency by default.

The sales.refund row describes baseline eligibility. Approval also requires the recorded shop mode. P-05 return authorization (2026-11-29) gives named shopkeepers exact receipt lookup and funded settlement for the approved return. The owner alone changes grants. Revocation applies at posting. Two-person approvals require distinct eligible identities. General drawer administration retains its existing role ceiling.
