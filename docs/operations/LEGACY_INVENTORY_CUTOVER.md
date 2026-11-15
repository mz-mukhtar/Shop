# Legacy inventory cutover

**Status: unresolved, operational cutover blocked for affected inventory.** P-04 is approved; it explicitly requires evidence instead of guessed conversions. Approval does not authorize discarding records, resetting data, inventing component values or running migrations on persistent databases.

## Verified disposable-clone findings

The Phase 4 verification created a SQLite backup through a read-only source connection and migrated only that disposable clone. The source remained unchanged. Original columns were compared across users, tenants, products, batches/items, sales/lines/allocations, expenses, customers and plans.

| Finding | Result |
| --- | --- |
| Validated scalar conversions | **83** |
| Blocked SQLite REAL precision audit cases | **48** |
| Batch items lacking proven component-value/availability provenance | **8** |
| Total blocked audit cases | **56**, not necessarily 56 separate business records |
| Historical sales and allocations | Preserved, including original posted values and quantities |
| Fabricated historical stock/FIFO movements | None; the upgraded clone created zero stock movements |
| Unknown original provenance | Remained null/legacy; no invented supplier invoice, currency or availability timestamp |
| SQLite foreign-key check | No violations in that clone; not proof of universal composite tenant constraints |

Eight legacy items remain outside new authoritative FIFO and component valuation where provenance is insufficient. Products with remaining unproven legacy stock cannot receive new authoritative stock or enter count snapshots. Private UI flags this state; new-basis balances are not a reconstruction of old stock. Public availability compatibility exposes no exact quantities or costs.

The preserved demo contains two sales/two allocation records and remaining quantities of **126 pieces and 25 kg**, separately. Do not combine different units into a single meaningful stock total.

## Required reconciliation process

1. Work from a verified disposable clone and immutable backup, with separately authorized access. Inventory every source field, unit, historical relation and migration audit case. `LegacyNumericConversion` stores source text/fingerprints and reasons; a successful migration exit can coexist with blocked audit rows.
2. Establish the original exact decimal basis for SQLite REAL values from reliable business evidence. A cast or visually rounded value is not sufficient proof of historical precision. Preserve original values when evidence is missing.
3. Establish original/remaining purchase, transport and labor pools and availability provenance for each affected batch. Do not infer historical FIFO from supplier document dates, present product costs or invented receipt timestamps.
4. Validate quantity scaling exactly once, current ownership, bounds, posted monetary snapshots and component conservation. Compare original sale/line/allocation records before and after. Do not create imaginary old allocations to fit the new model.
5. Design/review any permitted reconciliation record explicitly. There is no automatic reconciliation tool or approved value-free opening balance. Unsupported assumptions keep the affected conversion blocked. Positive gains, valued losses and return/correction posting additionally require P-05 approval.
6. Rehearse restart, conflict handling and restoration on disposable SQLite and MariaDB. Preserve source fingerprints and originals until validated cutover, then seek separate authorization for persistent execution.

## What must not change during maintenance

Do not mark the 56 cases resolved, silently convert floats, recalculate old sale COGS, replace the batch model with product counters, overwrite original columns or fabricate movements. New-stock receiving and exact FIFO planning can be tested independently; that does not certify legacy inventory for sale.

The durable contract remains [Q-01/M-01/L-01/S-01/X-01](../architecture/DOMAIN_CONTRACTS.md), with approvals in [the decision register](../architecture/ARCHITECTURE_DECISIONS.md). Follow [the migration runbook](DATABASE_MIGRATIONS.md) before any authorized upgrade.
