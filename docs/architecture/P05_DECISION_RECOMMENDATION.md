# P-05 — Return and inventory-adjustment valuation

**Status: RECOMMENDED — AWAITING PRODUCT OWNER APPROVAL**

**Proposed contract:** `p05-2026-11-16-v1` (P-05 v1). **Proposed adoption date:** 2026-11-16. It becomes effective only through a separate, dated approval by **Mahi Zeki Mukhtar — EthioNext Shop Product Owner**, recorded in the ADR register. If approved later, record the actual approval date; do not backdate it. This proposal neither changes P-04 (`p04-2026-11-15`) nor authorizes implementation or persistent migrations today.

## 1. Recommendation and alternatives

Use **original sale-allocation valuation for customer returns, independently evidenced reconciliation lots for positive gains, and exact batch-component depletion for negative losses**. Preserve original sales and receipts. Every posting produces new, linked evidence; nothing rewrites history.

| Alternative | Assessment | Proposed use |
| --- | --- | --- |
| A — Original allocation | Reverses the actual cost previously consumed, including transport/labor and the original posted COGS share. Requires complete allocation snapshots and return caps. | All eligible customer returns. |
| B — Current product/latest cost | Easy to calculate, but a cost change after sale would change the refund's inventory economics and leave original COGS unreconciled. | Never authoritative for a return or loss. Not a substitute for gain evidence. |
| C — Current weighted-average stock cost | A legitimate alternative inventory costing system in other designs, but switching only returns to it conflicts with this application's approved FIFO/component pools. Results vary with unrelated receipts and sales. | No return/loss valuation; optional informational metric later. |
| D — Explicit valued reconciliation lot | Records genuinely additional, owned stock with its own evidence and current posting timestamp, without inflating an unrelated receipt. | Approved count gains/recovered stock; never a shortcut around a missing sale allocation or legacy reconciliation. |

For negative adjustments, identified batch depletion is preferable. Blocking every unidentifiable shortage would make ordinary counts of fungible goods impractical. Therefore permit **explicit owner-approved FIFO attribution** only for verified shortages of interchangeable stock with complete valuation and an unambiguous stock-status population. Record that physical batch identity is unknown. Block nonfungible, mixed-condition, quarantine-ambiguous or legacy cases until identified. No arbitrary selection of the cheapest/latest batch.

## 2. Verified foundation and compatibility gaps

Repository reviewed: `main`, HEAD `30dfe30729514485b5007a74c78c44b918977c36`, including the uncommitted inventory error-navigation fix. `A:` below means this repository; `B:` means the read-only sibling `Shope_Market`. Some architecture documents retain historical Phase 0 observations; the following describes current code.

| Evidence | Consequence for P-05 |
| --- | --- |
| P-04 approval and unchanged Q-01/M-01/L-01/S-01/X-01: `A:docs/architecture/ARCHITECTURE_DECISIONS.md:49`; proposed returns: `A:docs/architecture/DOMAIN_CONTRACTS.md:192` | P-05 supplies the remaining operational valuation rules; it does not choose new scales, tax formulas or FIFO chronology. |
| `A:app/Support/Exact.php:11`, `:60`, `:94`, `:102`, `:168`; `A:app/Services/ReceiptCalculator.php:11` | Reuse checked arithmetic, half-up division, residual allocation and the cent/cost4 bridge. Money ceiling 9,999,999,999 minor; quantity ceiling 1,000,000,000 milli; cost ceiling 999,999,999,999 cost4 remain unchanged. |
| `A:app/Services/InventoryService.php:79`, `:122`; `A:app/Services/InventoryQuery.php:16`, `:61` | Receiving already has atomic batches/movements, tenant-key replay and pool reconciliation. Its operation helper is private and receipt-specific; it cannot simply execute returns. |
| `A:app/Support/FifoAllocation.php:7`; `A:app/Services/InventoryQuery.php:22` | FIFO planning is pure; eligibility excludes quarantine and empty lots. An empty original lot may nevertheless be a valid return destination: return lookup must not require positive current stock. |
| `A:app/Models/SaleLine.php:75` | The legacy `fifoAllocations()` helper sorts by **supplier received date**, not immutable posting order. Do not use it for new FIFO or reverse-return selection. New sales need a persisted allocation sequence. |
| `A:app/Models/SaleBatchAllocation.php:15`; `A:app/Services/LegacyNumericConversion.php:25` | Existing/scaled unit-cost fields do not supply consumed component totals, posted allocation COGS shares or immutable allocation sequence. New POS must write these before returns ship. |
| `A:app/Models/Sale.php:17`; `A:app/Models/SaleLine.php:17` | Legacy models remain mutable and use decimal snapshots; model existence is not a posted-sale workflow. New posted sales/allocations need explicit immutability and exact snapshots. |
| `A:app/Models/InventoryBatchItem.php:44`; `A:app/Models/InventoryBatch.php:44`; `A:app/Models/StockMovement.php:16` | Ordinary updates of new batch items and posted batches are blocked. Future controlled stock services must mutate only remaining pools under locks, preserving model guardrails, original receipt values and append-only movements. |
| `A:app/Services/InventoryQuery.php:64` | Remaining quantity/components cannot exceed the lot's original budgets. Correct original-allocation restoration fits these limits. Gains and unsuitable-lot returns require new lots, not relaxed ceilings or overwritten original values. |
| `A:database/migrations/2026_11_15_210059_add_receipt_movements_and_stock_counts.php:89` | One movement per `(tenant, operation, batch item)` is enforced. Aggregate same-item deltas after valuing each return allocation; retain allocation-level links separately. Do not drop uniqueness to make a return fit. |
| `A:app/Services/StockCountService.php:71`; `A:tests/Feature/StockCountTest.php:38` | Review only records `reviewed`; it does not post stock and currently permits the same owner to submit/review. A reviewed count is **not** an independent posting approval. Existing counts require fresh approval/snapshot checks before any future posting. |
| `A:app/Support/Capabilities.php:116`; E-01 in `A:docs/architecture/DOMAIN_CONTRACTS.md:251` | Code currently grants only selected expired-plan reads. Approved P-06's narrow prior-sale-return/cash-reconciliation exception is not implemented; do not globally enable expired-plan writes. |

Read-only inspection confirmed the persistent SQLite database still has **17 applied migrations**, two sales, two sale lines, two allocations and eight batch items; it does not yet have the new movement schema. Migration files describe the future upgraded schema, not this database's current deployment state. No migration or conversion was run for this proposal.

**Reference reuse:** `B:app/Services/SaleService.php:155` has original-charge refund caps, cash sufficiency, preview/replay and resellable handling; `B:app/Services/CountService.php:58` checks stale counts; `B:app/Services/TillService.php:16` checks an open authorized drawer; `B:tests/Feature/SalesTest.php:115`, `:141` and `SalesConcurrencyTest.php:63` provide useful scenarios. However, B restores a product counter (`SaleService.php:238`), apportions line-level COGS by resellable quantity (`:183`), calculates losses from current cost (`StockService.php:52`) and locks the till before stock/sale (`SaleService.php:160`). Adapt scenarios and safeguards, not those accounting or locking implementations.

## 3. Proposed binding business rules

### Returns and original-cost restoration

1. Accept only a tenant-owned, completed, cash sale with validated immutable quantity, unit, currency, price/discount, gross/net/tax and original allocation snapshots. No receiptless refund, credit tender, exchange shortcut or fabricated replacement sale. Unsupported legacy/custom lines remain blocked for automated returns.
2. Cap cumulative returned quantities at **both line and allocation** levels, including damaged/nonresellable returns and zero-money returns. Cap cumulative refunds at original line gross/net/tax and total cash collected, excluding change. A new operation key cannot evade these caps.
3. Prefer an identified original allocation when evidence establishes physical provenance. Otherwise select remaining return capacity in **reverse stored original allocation sequence**, with allocation ID as a stable tie-breaker. Store `identified` versus `reverse_original` attribution. This is valuation attribution for fungible goods, not a claim to know the physical batch.
4. Prorate each original allocation's purchase, transport, labor and **posted COGS-cent share** by cumulative returned quantity. Compute each incremental slice as the new cumulative amount minus the amount assigned to all previous slices, including nonresellable slices. Never redistribute a damaged slice's assigned value to later resellable returns. Within a mixed-disposition request, require explicit allocation/quantity splits; use stable original-allocation order and nonresellable-before-resellable order within an allocation, and persist that sequence.
5. Only an inspected, eligible resellable slice restores its assigned quantity/components and reverses its assigned posted COGS. Restore to the original posted, saleable lot, including a fully depleted lot, without changing its availability timestamp, original receipt budget or supplier provenance.
6. If the original lot cannot safely accept the goods, use a **new inspected linked-return lot** with the original allocation's assigned values and the current immutable posting timestamp. Record original allocation, original lot, destination lot, inspector and reason. It is not a supplier receipt. Never bypass a recall, expiry/safety concern or product/unit mismatch by changing lot identity. No automatic product unarchive/publication.
7. Inspect before final classification. Ambiguous goods stay in a **pending inspection/custody record**, excluded from inventory quantity/value and public availability; the final return/refund remains unposted. Partially recoverable goods needing an impairment estimate remain under review, not silently valued at full cost or zero. No automatic later restocking of a finalized nonresellable slice in this MVP.
8. A finalized nonresellable return records refund, consumed return capacity, assigned-but-not-restored components/COGS share, reason and physical disposition. It adds **no inventory**, reverses **no sold COGS**, and creates **no second stock-loss expense**. If held for disposal, its custody quantity is not an owned batch balance. A later change of classification needs a separately specified compensating policy, not record editing.
9. No automatic refund deadline or restocking fee. A reason and human approval are still mandatory. Any commercial/legal obligation is assessed separately; absence of an automated deadline is not a claim about Ethiopian consumer law.

### Refund arithmetic and cash

Let `H(a,b,d)` be `Exact::rounded(a,b,d)` with the relevant approved bound. For original line quantity `Q`, gross cents `G`, tax cents `T` and cumulative returned quantity `q`:

```text
gross(q) = H(G, q, Q)
tax(q)   = G == 0 ? 0 : H(T, gross(q), G)
net(q)   = gross(q) - tax(q)
increment = cumulative(new q) - cumulative(previous q)
```

Require `0 <= T <= G`, original net `= G-T`, `0 < Q`, and `0 <= q <= Q`. If `G=0`, both net and tax must be zero. Refund original posted snapshots, never today's price/rate or separately recalculated tax. This adopts R-01's **tax-from-cumulative-gross** rule, not B's independent net allocation at tie boundaries. Nondecreasing gross and tax increments bounded by gross increments keep net/tax/gross nonnegative.

For original allocation quantity `Qa` and each original component or posted COGS budget `V`, assigned cumulative value is `H(V, returned_milli, Qa)`. Restore/reverse only the slices marked eligible. Persist both assigned and actually reversed values. The return's rounding bridge is `reversed_cogs_minor * 100 - restored_component_cost4`; never reround restored components into a replacement COGS amount.

Every **positive cash refund requires an open authorized same-tenant drawer session** and enough expected retained cash under lock. Record refund, negative cash entry, stock effects and operation result atomically. A different currently open drawer may be used; do not reopen or alter the original closed session. Record the executing actor rather than impersonating its cashier. Reject insufficient cash until a legitimate, separately authorized paid-in/transfer exists. Never insert balancing cash automatically. A zero-money return records zero refund and any eligible inventory/COGS effects, but requires no drawer and produces no zero cash entry.

### Positive gains

- Require an independently verified count/recovery, ownership evidence, source/reason, quantity/unit, component valuation basis, private evidence references, preparer and independent owner approval. Check for an omitted receipt, duplicate count, already-recorded return or outstanding legacy basis first; use the real receiving workflow for an unrecorded purchase.
- Use a new `reconciliation_gain` lot with current availability time. Exact purchase/transport/labor budgets must be supported; a documented zero component is different from an unknown component. Require positive total supported value in this MVP. Unsupported or genuinely zero-value gain cases remain under review; this restriction does not change P-04's acknowledged zero-cost supplier-receipt rules.
- Do not use current retail price, a guessed current product cost, an unrelated batch or a fabricated supplier invoice. Recovered previously written-off goods link the original loss and cannot exceed its unrecovered quantity/value basis. Other gains require independently attributable evidence, not a blanket "management estimate" field.
- Record a separate inventory gain event. It is neither sales revenue nor negative sales COGS. Round the operation's total gain cost4 once to minor units, retain the bridge and apportion posted shares by exact gain values/stable line order. No automatic cash/payable/expense entry follows from the gain.

### Negative losses and quarantine

- For identified goods, specify affected batch items and stock status. Consume each selected lot's **current remaining** purchase/transport/labor pools by S-01 proportional depletion; take every remaining component on full depletion. Persist exact negative quantity/value movements and a loss record. Do not charge retail price or edit earlier sold COGS.
- **Unknown physical batch:** allow `fifo_unidentified` only after a fresh independently checked count confirms a fungible shortage, the complete candidate population has proven values/units, and its saleable-versus-quarantined attribution is clear. The independent approver must be an owner. Preview and approve the exact FIFO candidate allocations, values and snapshot fingerprint. Use P-04 availability time, batch ID, item ID. A stale candidate set invalidates approval; it must not silently change which costs are lost.
- Block unknown-batch posting for nonfungible/serial-specific goods, uncertain status/condition, unmatched units, unproven legacy inventory or an unbounded candidate population. Identified quarantine losses can consume quarantine pools; a saleable-stock allocator must not silently include them.
- Damage to goods already owned in stock is distinct from an unusable customer return: the former consumes an owned inventory asset and recognizes its loss; the latter leaves sold COGS unreversed. Never use both treatments for the same units.
- Quarantining existing owned goods is a value-neutral, linked transfer, not disposal: remove exact quantity/components from an identified source lot and add them to a quarantined lot, with paired movements and no profit/cash entry. Release requires independent inspection/approval and a linked saleable lot with current availability time. Do not rewrite old FIFO timestamps or convert a quarantine flag through generic model editing. Partial impairment/revaluation is deferred.
- Never post a count by assigning the product balance to `actual`. Snapshot, observation, approval and posting are distinct. Retain original counts; reject stale posting and prepare a new count/amendment for review. Zero discrepancy closes the review without a stock movement. Multi-line corrections commit all approved lines or none.

## 4. Roles, approval and lifecycle defaults

These are proposed operation-specific restrictions **within** the approved P-02 ceilings (`ROLE_PERMISSION_MATRIX.md:31`, `:39`, `:65`), not new grants.

| Operation | Prepare/request | Approve and execute posting |
| --- | --- | --- |
| Identified loss; quarantine transfer/release | Owner, manager, storekeeper: `inventory.adjust.propose` | Different owner/manager: `inventory.adjust.approve`; inspect evidence and costs |
| Positive valued gain; unknown-batch FIFO loss | Owner, manager, storekeeper | Different **owner**, also holding adjustment approval; higher-evidence exception |
| Customer return/refund, including zero-money | Owner or manager: `sales.refund` | Different owner/manager with `sales.refund`, required cost inspection and authorized drawer access where cash moves |
| Read costs and reconciliation | Existing permitted owner/manager/storekeeper/accountant scopes | Does not imply posting permission |
| Cashier; accountant; platform administrator | No adjustment/refund approval through their roles | No implicit role escalation, owner impersonation or emergency bypass |

**No self-approval.** Recheck requester and approver as enabled, verified, same-tenant and currently authorized at posting. If either loses authority, require reassignment and fresh approval. Approvals bind an immutable proposal version, evidence, allocation/disposition, quote and stock/return-cap fingerprint; edits invalidate them. The approver executes the atomic posting, which records requester, inspector, approver and executing actor. Inspector and approver may be the same person; requester and approver may not.

This is deliberately stricter than current review-only counts and the source application's owner-only refund. It requires two appropriately authorized employees; returns need two owner/manager identities, and gains/unidentified losses need a different owner approver. A sole eligible owner cannot self-approve. Staff provisioning and plan capacity must accommodate this before launching the workflows; do not create shared accounts or a platform override to avoid that operational cost.

Use controlled reason codes plus a required explanation/evidence reference: `count_shortage`, `count_gain`, `recovered_loss`, `damage`, `expired_goods`, `customer_return_resellable`, `customer_return_nonresellable`, `quarantine_hold`, `inspection_release`. An unrecognized code rejects; a generic "other" code cannot bypass valuation. Descriptions are management evidence, not permission to rewrite posted history.

**Expired plans:** implement E-01's already approved exception through a narrow original-sale return/cash-reconciliation authorization path. Owners/managers retain their refund ceiling for proven prior completed sales; supporting original-sale/cost reads and necessary return-only drawer open/funding/refund/close actions are bounded to that obligation. Accountants retain only their existing read/review ceiling. Bypass only the relevant expiry/trading-feature restriction, never missing/invalid assignment snapshots, tenant suspension, account state, deny restrictions, resource ownership, independent approval or cash sufficiency. The exception must not enable ordinary POS, receipts, stock adjustments, catalog growth or general manager browsing. An expired owner may read inventory but cannot post a count correction. Suspended/pending tenants remain denied, including refund exceptions. Missing plan/snapshot is never unlimited access.

## 5. Worked exact examples

All examples are synthetic. `milli = quantity * 1000`; `minor = ETB * 100`; `cost4 = ETB * 10000`. Integers below are authoritative; formatted ETB is explanatory. The illustrative tax rates do not assert local statutory applicability.

### 1 — Multi-batch return

Original allocation A: `2000 milli`, purchase `80000 cost4` (two pieces at ETB 4). Allocation B: `1000 milli`, purchase `60000 cost4` (one piece at ETB 6). Transport/labor are documented zero. Total cost `140000 cost4`; posted COGS shares `800` and `600 minor`.

One piece identified as allocation B restores `+1000 milli`, `+60000 purchase_cost4` and reverses `600 cogs_minor`. It does **not** restore the average `46667 cost4` (ETB 4.6667), which would understate restoration by `13333 cost4`. The refund price still comes from the original sale-line money snapshots. If provenance is unknown, reverse original allocation order also selects B first. A later eligible two-piece return restores A's `80000 cost4`; a fourth piece is rejected.

### 2 — Partial refund rounding and COGS bridge

Original line: `Q=300 milli` (0.300 kg), `G=100 minor`, `T=13 minor`, `N=87 minor`. These snapshots are consistent, for example, with a rounded ETB 1.00 charge under an illustrative 15% included-tax setting. Return three successive `100 milli` slices:

| Cumulative returned milli | Cumulative gross / tax / net minor | This refund gross / tax / net minor |
| --- | --- | --- |
| 100 | 33 / 4 / 29 | 33 / 4 / 29 |
| 200 | 67 / 9 / 58 | 34 / 5 / 29 |
| 300 | 100 / 13 / 87 | 33 / 4 / 29 |

Refunds total exactly `100/13/87`; no negative incremental tax. Tax is computed from cumulative gross, not independently by returned quantity.

Tiny boundary: `Q=4 milli`, `G=2`, `T=1`, `N=1`. At cumulative quantities `1,2,3,4`, correct gross is `1,1,2,2`, tax `1,1,1,1`, net `0,0,1,1`. Independently rounding net by quantity would give net `0,1,1,1`, making derived cumulative tax fall from 1 to 0 on the second return. That prohibited shortcut creates negative incremental tax.

Cost rounding is separate: an allocation of `2000 milli` with `10050 cost4` and posted share `101 minor` assigns the first half `5025 cost4 / 51 minor` and the second half `5025 / 50`. If the first is nonresellable, it consumes return capacity but reverses nothing. The second resellable half restores `5025 cost4`, reverses `50 minor` and records bridge `5000-5025 = -25 cost4`. Remaining sold COGS is `51 minor`; neither slice is recalculated using today's cost or independently rounded into a new COGS share.

### 3 — Evidenced gain

A count finds three pieces recovered from a documented earlier loss. Evidence establishes ownership, the unrecovered loss quantity and attributable purchase `375000`, transport `12000`, labor `3000 cost4` (ETB 37.50 + 1.20 + 0.30). A different owner approves the evidence, count and supported values.

Create a new reconciliation lot: received/remaining `3000 milli`, original/remaining pools `375000/12000/3000`, total `390000 cost4` (ETB 39.0000). Informational unit cost is `130000 cost4`. The movement is `(+3000, +375000, +12000, +3000)`. Recognized management gain is `3900 minor`, bridge zero, separate from revenue. Record the actual new posting time and original loss/evidence links; do not fabricate a historical receipt or change the old depleted lot. Missing evidence blocks posting rather than producing a zero-cost lot. A forgotten supplier purchase instead follows receiving.

### 4 — Loss across batches

Before loss:

| Lot | Remaining milli | Purchase / transport / labor cost4 | Total cost4 |
| --- | --- | --- | --- |
| A, older | 2000 | 80000 / 10000 / 2000 | 92000 |
| B, newer | 3000 | 180000 / 20000 / 10000 | 210000 |

An identified loss of one piece from A and two from B consumes A's `40000/5000/1000` and B's `120000/13333/6667`. Negative movements total `-3000 milli` and `-160000/-18333/-7667 cost4`, total loss `186000 cost4` (ETB 18.60). Remaining A is `1000 milli, 40000/5000/1000`; remaining B is `1000 milli, 60000/6667/3333`. Components reconcile independently; remaining total is `116000 cost4`, and `186000+116000=302000`, the original total. Historical sales/COGS do not change. Full later depletion consumes the remaining residuals exactly.

If physical attribution is unknown but the explicit fungible-shortage rule qualifies, FIFO would consume **all A plus one B**, giving loss `162000 cost4` and remaining `140000 cost4`. The ETB 2.40 difference shows why the owner must approve the declared attribution and cost preview, not pretend it proves which physical lot disappeared. Loss recognition rounds the operation's total cost4 once to minor units, stores its bridge and apportions posted shares by exact loss values/stable item order; it is separate from sales COGS.

### 5 — Unusable customer return

Original sale of one piece: gross `1150`, tax `150`, net `1000 minor`; original cost `60000 cost4`, posted COGS `600 minor`. After inspection and independent approval, refund `1150 minor` from sufficient retained drawer cash. Record `1000 returned milli`, original allocation and nonresellable disposition, but **no batch movement and no COGS reversal**.

Across the sale and return, net revenue becomes zero, sold COGS remains ETB 6, and gross profit becomes **-ETB 6**. Charging another ETB 6 stock loss would incorrectly produce -ETB 12. The return-period revenue reduction is recorded now; the original sale period/record remains intact. Repeating the same key returns the original result; a new key requesting those units again fails the return cap.

### 6 — Competing operations

Two authorized returns each request the last `1000 milli` of an allocation. Return A locks the tenant, then the operation/actors, products/batches, original sale/allocation/return records and drawer; it posts the refund/restoration/cap consumption atomically. B waits for the tenant lock, then rereads current caps and sees zero capacity. A different key fails without stock/cash changes; the identical key/actor/payload returns A's result after current authorization checks. A different tenant's same UUID can never retrieve it.

A sale and approved loss compete for the last unit: whichever holds tenant coordination first can commit. The loser rereads locked stock; the sale fails for insufficient stock, or the adjustment fails its approved snapshot and requires recount/reapproval. No negative balance, double COGS or partial cash record is allowed. An external network response lost after commit changes none of these rules.

## 6. Required implementation design after approval

Preserve X-01 lock order: **tenant → tenant operation → actor/reviewer/ownership rows → products ascending → batch items in P-04 FIFO order → sale/allocation/return/count/approval rows in stable order → tills/sessions**. Include depleted source lots and any original allocation references needed for a return, not only saleable candidates. Discover IDs under tenant coordination, then use locking/current reads and revalidate; do not promote an earlier ordinary SELECT snapshot to authority. All stock, status, role, quota, sale and cash services must participate. Independent requester/reviewer identities are locked in deterministic ID order.

Keep one tenant-bound registry with unique `(tenant_id, operation_key)`. Canonical payload includes actor, kind, original references, quantities, disposition/attribution, proposal/approval version, valuation and chosen cash session. Same meaning replays, conflicting meaning fails. Also constrain proposal posting/original return caps so a *new* key cannot double-post. Lock and check authorization before returning a committed result. Approval does not reserve stock or cash; both are checked again at commit. Recheck P-04 bounds on restored lot pools, product-wide quantities/values and monetary totals; additional receipts since the sale do not exempt a return from aggregate bounds.

Reuse the current bounded transient-conflict retry pattern (`InventoryService.php:42`); validation, stale approval, insufficient stock/cash and replay conflicts are not retryable. No network, email, uploads, printing or physical cash handover inside retried database closures. Persist a receipt/disbursement reference; retries must not instruct a second cash handover. Physical custody/cash handling still needs shop procedure and audit review.

### Additive schema requirements — proposed, not existing files

| Preserve/extend | Required addition |
| --- | --- |
| `sales`, `sale_lines`, `sale_batch_allocations` | New-sale posted lifecycle and numeric/valuation policy, immutable currency/unit/name/effective price/discount/tax/net/gross snapshots; consumed purchase/transport/labor cost4 budgets; line allocated cost4 and posted COGS/bridge; allocation posted COGS share and stable sequence. Reuse existing exact columns where their meaning matches. |
| Proposed `sale_returns`, `sale_return_lines`, `sale_return_allocations` | Tenant/original sale-line-allocation links, proposal/approval/operation, money increments, quantity before/after caps, attribution order, disposition, assigned versus restored components, assigned versus reversed COGS, bridge, source/destination lot and posting time. One line per original sale line per return; stable child slices permit multiple allocations/dispositions. |
| Existing counts plus proposed adjustment headers/lines/allocation records | Count/version and stock fingerprints, observed difference, explicit lot/status selection, evidence, value basis, requester/reviewer/executor, reason, approval payload hash, posted loss/gain minor and bridge, resulting operation/movement links. Preserve reviewed history and separate posting state. |
| Existing batches/items/movements | Reuse source kind and exact pools; add normalized return/adjustment provenance links. Aggregate ledger movement per operation/item; link all contributing child allocations. Add linked quarantine/custody provenance without treating uninspected customer goods as valued inventory. |
| Existing `tenant_operations` | Keep the registry; dispatch committed result by a validated operation kind. Do not build another stock/refund key table. Add typed result constraints where appropriate; no arbitrary client-supplied model/result dispatch. |
| Proposed payments/tills/sessions/cash entries (Phase 5 dependency) | Same-tenant original-sale collection, refund settlement, unique operation/source entries, current retained cash and immutable closed-session history. Cash-only; no gateway/payables/general ledger. |

Keep append-only posted evidence, restrictive deletion and private evidence access. Add composite tenant references in reviewed dependency order; ensure allocation product/unit also matches its line and destination item. Validate nonnegative remaining pools and original/cumulative caps in services and database constraints where practical. The existing sale/allocation cascading deletes need hardening before real POS (`A:database/migrations/2026_10_14_144358_create_sale_batch_allocations_table.php:16`). Do not silently remove history or assume model hooks prevent unrestricted SQL.

Use focused future adjustment/return services, reusing `Exact`, `InventoryQuery`, `FifoAllocation` and tenant coordination. Preserve ordinary model immutability; a narrowly reviewed, tenant-scoped, locked balance-write primitive may update only remaining quantities/components and must reconcile matching movements before commit. Do not globally disable events or rewrite original pools. Keep public DTOs availability-only and cashier DTOs free of costs, evidence and private allocation data, including failures/exports.

### Phase 5 sequencing

The repository currently specifies Phase 5 as one cash-retail phase (`MVP_SCOPE.md:57`); these subdivisions are **proposed planning labels**:

| Stage | P-05 impact and acceptance boundary |
| --- | --- |
| 5A — Exact POS transaction foundation | Finalize immutable sale/allocation snapshots, sequences, original COGS shares, caps and quote/stock-lock primitives. Test data model and pure quotes; do not expose partially posted cash sales before cash integration. |
| 5B — Cash POS and drawers | Implement sale + FIFO depletion + payment + retained-cash entry atomically, with sessions and closing. Establish original-sale evidence that 5C can reverse. Test refunds' future cash limits in design; do not advertise returns before 5C acceptance. |
| 5C — Returns and inventory corrections | Implement independent approvals, original-allocation returns, valued gains/losses, explicit unknown-batch FIFO, quarantine disposition and narrow expired-plan exceptions. Ship only after conservation, cross-tenant and independent-process cash/stock race tests pass. Full financial reporting remains later scope. |

## 7. Reports, legacy safety and acceptance tests

Keep three management quantities separate: **sales net of refunds**, **sold COGS net of eligible return reversals**, and **inventory gains/losses**. Returns/losses affect their own posting period, never mutate the original month. Gross profit uses net sales minus net sold COGS; show adjustment gains/losses separately before any net-after-adjustments/expenses subtotal. Do not also book the same inventory loss as an operating expense or treat a drawer paid-out as automatic expense recognition. Keep four-decimal values and signed rounding bridges available for reconciliation. This is management reporting, not a general ledger.

The [legacy cutover gate](../operations/LEGACY_INVENTORY_CUTOVER.md) remains unchanged: **83 validated scalar conversions; 48 blocked SQLite REAL precision audit cases; eight unproven batch-item component/availability cases; 56 blocked cases total, not necessarily 56 unique records**. Original sales/allocations remain preserved; unproven legacy batches remain outside new authoritative FIFO. No P-05 gain, refund or linked lot may launder these cases into proved inventory, invent old movements or silently mark them reconciled. Additive migrations require fresh/upgrade tests on disposable SQLite/MariaDB, originals comparison, restart/conflict tests, verified backups/restoration and separate persistent-execution authorization.

Required acceptance before enabling posting:

- Exact examples above, full/partial/fractional and zero-money returns, cumulative cap exhaustion, mixed dispositions, stable tie order, overflow and all-component/COGS/bridge conservation. Change current prices/tax/costs after sale and prove returns stay unchanged.
- Identified and reverse-allocation returns; fully depleted original lot restoration; linked lots with current FIFO time; no restoration above source capacity; resale then return cycles; quarantine excluded from saleable/public availability. Unknown-batch loss approval must bind the exact candidate set and reject ambiguous or stale populations.
- Gains require complete evidence and supported components; reject missing valuation, duplicates, legacy substitutions and unsupported zero-value gains. Negative losses deplete residuals exactly. Count posting never overwrites stock; stale submissions/reviews/approvals and previously self-reviewed counts cannot authorize posting.
- All six roles, deny restrictions, requester/reviewer independence, owner-only exceptions, cost/evidence DTO privacy, account/session revocation, tenant/plan status, cross-tenant sale/line/allocation/lot/drawer/evidence references and expired-plan exception containment. P-03/P-08 remain unchanged.
- Independent MariaDB processes: last return capacity, duplicate/new-key duplicate posting, return versus sale/loss/receipt, count approval versus changed stock, return versus till close/cash withdrawal, role disable/suspension/plan change versus posting, and forced cash/movement failure. Assert quantities, each component, posted COGS, refunds, cash and one committed result—not only status codes. SQLite does not establish InnoDB locking behavior.
- Fresh/additive upgrade preservation, restrictive historical deletion, same-item movement aggregation and FK/product matching. Browser preview/approval/post flows must show real failures, retain the existing 409/429 navigation safeguards and work in en/am/om at mobile/desktop widths.

For this decision review only, the existing isolated **ExactNumericTest** suite was rerun: **20 passed, 144 assertions**. Worked tables were independently checked with integer arithmetic. Existing receiving/count/migration/concurrency and reference tests were inspected; no new P-05 tests, migration, operational write or full-suite revalidation is claimed.

## 8. Changes from the current defaults and remaining boundaries

R-01's original-allocation selection, component restoration, cumulative refund formula, damaged-return treatment and no automatic deadline are retained. S-01/P-04 quantity scales, current-pool depletion, chronology and conservation are unchanged. This version adds the following explicit P-05 choices, all requiring approval:

1. Independent requester/approver for posting, with no self-approval; owner-only approval of gains and unknown-batch losses.
2. Explicit FIFO attribution for qualifying unknown-batch fungible shortages; otherwise block. Reverse original allocation order remains the separate **return** convention.
3. Positive, evidenced component valuation for gain lots; no guessed or unsupported zero-value gains.
4. Stable mixed-disposition slice ordering; pending inspection outside valued inventory; no later automatic restocking of finalized nonresellable returns; value-neutral quarantine transfer/release with audit links.
5. No drawer for a **zero-money** return; every positive cash refund needs an open authorized funded drawer, which need not be the original one.
6. Operation-bound supporting reads/cash actions for P-06's prior-sale return exception, without opening general expired-plan trading access; separate posted loss/gain rounding bridge and period reporting.

These defaults resolve the essential MVP choices. Optional later policies include single-person approval exceptions, value thresholds, configurable return windows, receiptless goodwill refunds, reclassification after finalized nonresellable return, partial impairment/revaluation, exchanges, supplier returns, credit tenders and automated fraud analysis. None is authorized by this proposal; owner-only `costs.correct` also remains a capability ceiling rather than permission to edit historical snapshots.

**Financial/compliance limits:** original cost is the traceable restoration basis, not proof that damaged goods retain that value. IAS 2 describes lower-of-cost-and-net-realisable-value measurement and recognition of losses; a fully valued restoration requires credible recoverability. [IFRS Foundation, IAS 2](https://www.ifrs.org/issued-standards/list-of-standards/ias-2-inventories/). The return-asset discussion in IFRS 15 B25 likewise refers to former carrying amount adjusted for recovery costs/value decreases. [XRB, NZ IFRS 15 B25](https://standards.xrb.govt.nz/standards-navigator/nz-ifrs-15/). These sources support the caution; they do not certify this MVP or establish which reporting framework applies to a particular Ethiopian shop. Partial impairment, expected-return provisions, statutory tax-credit/fiscal-receipt rules, retention requirements and legally required customer remedies need separate local accounting/legal validation. Do not silently introduce them through a stock adjustment or claim that cost preservation alone is statutory compliance.

## 9. Version record and proposed approval text

Reviewed contract fingerprints below identify the **current inputs** to this proposal; they do not replace the historical fingerprints recorded with P-04 approval.

| Document | SHA-256 at this review |
| --- | --- |
| `ARCHITECTURE_DECISIONS.md` | `2fb57f2e6eb37f46c31ec9ffcc75fe273c86ba51eee33d3f03da7fc1e61ae9d5` |
| `DOMAIN_CONTRACTS.md` | `170c5133461ff280ba21f044669a8a596338ce287dcfeebd0a5519847dd9cc97` |
| `DATABASE_COMPATIBILITY.md` | `3b5c2cb6baabc9f0ef1e4cd5282b2d6fdcb389e3e8a0bd21db86cb6f333393ff` |
| `ROLE_PERMISSION_MATRIX.md` | `3f68289854aeca711f3a97f6724dfc524b6326bbe7a4f5714387c52c040706e1` |

**For the Product Owner to issue separately; the following is proposed wording, not an approval record:**

> I, Mahi Zeki Mukhtar, EthioNext Shop Product Owner, approve P-05 contract `p05-2026-11-16-v1` in `docs/architecture/P05_DECISION_RECOMMENDATION.md`, with an approval date of November 16, 2026. I approve its original-allocation return valuation and cumulative money/COGS rules; no inventory or COGS reversal for nonresellable returns; evidenced valued reconciliation gains; identified batch losses and explicit owner-approved FIFO attribution for qualifying unknown-batch shortages; linked return/quarantine lots; two-person posting with no self-approval; owner-only gain/unknown-batch-loss approval; open funded drawers for positive cash refunds and the zero-money exception; and the narrowly bounded P-06 expired-plan return/cash-reconciliation behavior. I accept the staffing implications and the deferred exceptions described in the proposal. Preserve approved P-04 numeric/accounting rules, immutable history and all 56 unresolved legacy audit cases. This authorizes the corresponding future implementation once this approval is recorded; operational use requires the stated acceptance tests to pass. It does not authorize persistent migrations, legacy fabrication, deployment, or any P-03/P-08 policy change.

If approval occurs on another date, the Product Owner must substitute that actual date. After explicit approval, record the approver/date/proposal fingerprint in `ARCHITECTURE_DECISIONS.md`, update only P-05 annotations and incorporate these refinements into R-01/S-01 and the compatibility plan without changing approved P-04 rules. **Until then P-05 remains unapproved and all dependent posting remains unavailable.**
