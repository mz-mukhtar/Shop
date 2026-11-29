# Database migrations and account bootstrap

## Current state and migration sequence

At its earlier recorded inspection, the preserved local demo had **17 applied migrations**. That is a historical database snapshot, not a claim about Yegara or the current checkout. This source now contains **29 migration files**. Run `php artisan migrate:status` against the selected target before planning an upgrade. The following six migrations were the first additive group after that historical snapshot:

1. `2026_11_14_231549_secure_otp_challenges_and_create_send_budgets.php`
2. `2026_11_15_000052_add_account_security_and_recovery_links.php`
3. `2026_11_15_004222_add_shop_administration_and_invitation_state.php`
4. `2026_11_15_182932_add_catalog_lifecycle_and_import_previews.php`
5. `2026_11_15_210058_expand_exact_inventory_and_financial_columns.php`
6. `2026_11_15_210059_add_receipt_movements_and_stock_counts.php`

Later source additions cover shop visibility/contact, cash checkout and tills, customer returns, expense reversals and Basic-plan receiving:

1. `2026_11_29_024604_add_publish_working_hours_to_tenants_table.php`
2. `2026_11_29_025429_create_public_shop_contacts_table.php`
3. `2026_11_29_033913_add_cash_checkout_and_tills.php`
4. `2026_11_29_034757_create_customer_return_ledger.php`
5. `2026_11_29_035358_add_posting_and_reversal_history_to_expenses.php`
6. `2026_11_29_055933_enable_receiving_on_basic_reference_plan.php`

All live under `database/migrations/`. Preserve their filenames, ordering and original migrations. Do not squash them, rewrite historical columns or assume a successful fresh install proves a safe legacy cutover. See [database compatibility](../architecture/DATABASE_COMPATIBILITY.md) and [legacy inventory cutover](LEGACY_INVENTORY_CUTOVER.md).

## Authorized upgrade procedure

1. Obtain authorization for the specific target environment and maintenance window. Confirm the effective connection, database, app key, storage and mail settings without exposing secrets. Repository cleanup or test authorization is not persistent-migration authorization.
2. Take a consistent engine-appropriate backup of the database and private media; protect keys/configuration separately. Record schema/migration versions and integrity summaries. Rehearse restore into a disposable destination; a backup file alone is not restore evidence.
3. Rehearse the complete upgrade on a verified disposable clone, preserving original users, tenant/plan associations, sales, lines, allocations and all quantity/value snapshots. Inspect conversion audits, foreign keys, constraints and ownership before cutover. Use MariaDB 11.4 for production-engine concurrency verification.
4. Resolve or explicitly block ambiguous inventory under the cutover runbook. Do not manufacture historical FIFO/pools or silently accept incomplete conversion because migrations exited successfully.
5. Quiesce conflicting application writes and apply the reviewed ordered migrations only after the preceding checks. Validate original-record preservation and current access boundaries. `composer setup` installs dependencies only. Follow the [cPanel procedure](CPANEL_PREPRODUCTION.md) for a new, authorized restricted target.
6. Review existing accounts individually before activation. Upgrades preserve IDs/password hashes/verified timestamps/tenancy but deliberately default legacy accounts to disabled and do not grant platform administration. Current eligible plan snapshots and owner assignment require audited administrative review.
7. Verify invitations, email, session revocation, private media, public filters and tenant isolation in the target topology before opening access. Retain an auditable deployment/reconciliation record without credentials.

Do not use `migrate:fresh`, `db:wipe`, demo reseeding or a destructive rollback on business data. Additive migrations refuse lossy down paths; use an audited forward fix or a verified whole-environment restore. Numeric backfill is restartable and detects conflicting partial conversion. Automatic recovery from every possible interrupted DDL step is not implemented; inspect partial schema before choosing a forward repair.

## Initial platform identity

After an authorized migration on an appropriate environment, use the trusted interactive console:

```bash
php artisan platform:bootstrap-admin 'operator@example.test' 'Platform Operator' --confirm-new-platform
```

Replace the synthetic identity with the authorized operator. Do not add `--no-interaction`: this command intentionally requires interactive password entry and confirmation, never a password argument. It serializes the bootstrap operation, refuses an existing email or existing explicit platform identity, and never promotes/enables a demo account. The new account must sign in and verify email before platform access. See `app/Console/Commands/BootstrapPlatformAdmin.php`.

`DatabaseSeeder` now inserts missing reference plans only. Bootstrap a real administrator using the interactive command above. Manual plan assignment and shop activation occur through the platform boundary, and legacy account activation requires a separate review.

## Constraints and recovery limits

New inventory tables use selected restrictive composite ownership FKs. Some original product/batch/supplier/sales relationships still rely on service/model validation and original FKs. Raw SQL can bypass model hooks; historical deletion is not generally safe. Staff/product quotas and inventory writes rely on tenant coordination and fresh authorization. Preserve transaction ordering and exact numeric types during future changes.

Keep migration audit records and original columns until a reviewed reconciliation/cutover permits further evolution. Production migration readiness is conditional, not established by green isolated tests alone.
