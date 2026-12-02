# Internal Stock Movement & Department-wise Inventory Management
## Final Database & Migration Safety Verification Report

**Audit Date:** 2026-12-02  
**Engine Verified:** MySQL / MariaDB (`127.0.0.1:3306`, `mysql` driver)  
**Test Database:** `common_erp_testing` (all tests isolated exclusively to `common_erp_testing`)  
**Development Database:** `common_erp` (untouched during test execution and verification)

---

## Summary Classifications

| Area | Classification | Notes |
| --- | --- | --- |
| Historical migration immutability | **VERIFIED** | Prior migrations (`2026_11_27_000002` through `2026_11_30_000003`) were not modified or reset |
| Forward schema & FK hardening (`2026_12_02_000001`) | **RESOLVED** | Additive columns & `ON DELETE RESTRICT` FKs verified live in `common_erp_testing` |
| Rollback protection (`down()`) | **RESOLVED** | Throws `\RuntimeException` whenever receipt/discrepancy/approval rows exist |
| Fail-closed PHPUnit DB isolation | **RESOLVED** | Blocks `common_erp` and any non-`common_erp_testing` DB; ignores `ALLOW_TESTS_ON_DEV_DB` |
| Development database (`common_erp`) safety | **VERIFIED** | Read-only inspection confirms `common_erp` untouched; Batch 12 pending for pre-manual forward `migrate` |

---

## 1. Forward Migration Architecture (`2026_12_02_000001`)

File: [`database/migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php)

### Additive Schema Extensions (`up()`)
1. `stock_discrepancies`:
   - `financial_approved_by` (`BIGINT UNSIGNED`, nullable FK -> `users.id ON DELETE RESTRICT`)
   - `financial_approved_at` (`TIMESTAMP`, nullable)
   - `disposed_qty` (`DECIMAL(15,3)`, NOT NULL, default `0`)
   - `disposal_type` (`VARCHAR(50)`, nullable)
   - `disposed_by` (`BIGINT UNSIGNED`, nullable FK -> `users.id ON DELETE RESTRICT`)
   - `disposed_at` (`TIMESTAMP`, nullable)
   - `disposal_remarks` (`TEXT`, nullable)
   - `disposal_evidence_ref` (`VARCHAR(255)`, nullable)
2. `stock_transfers`:
   - `resolves_discrepancy_id` (`BIGINT UNSIGNED`, nullable FK -> `stock_discrepancies.id ON DELETE RESTRICT`)

### Foreign Keys Upgraded to `ON DELETE RESTRICT` (`up()`)
Previously unsafe `ON DELETE CASCADE` / `ON DELETE SET NULL` foreign keys on historical movement/receipt/discrepancy chains were dynamically looked up via `information_schema.KEY_COLUMN_USAGE` and replaced with `ON DELETE RESTRICT`:
- `stock_transfer_receipt_items.stock_transfer_receipt_id` -> `stock_transfer_receipts.id`
- `stock_transfer_receipt_items.batch_id` -> `stock_batches.id`
- `stock_discrepancies.batch_id` -> `stock_batches.id`
- `stock_discrepancies.quarantine_batch_id` -> `stock_batches.id`
- `stock_discrepancies.stock_transfer_item_id` -> `stock_transfer_items.id`
- `stock_transfer_items.stock_transfer_id` -> `stock_transfers.id`
- `stock_transfer_items.batch_id` -> `stock_batches.id`

### Live `information_schema.REFERENTIAL_CONSTRAINTS` Comparison

| Constraint | `common_erp` (Pre-Batch 12) | `common_erp_testing` (Batch 12 Applied) |
| --- | --- | --- |
| `stock_transfer_receipt_items_stock_transfer_receipt_id_foreign` | `ON DELETE CASCADE` | `ON DELETE RESTRICT` |
| `stock_transfer_receipt_items_batch_id_foreign` | `ON DELETE SET NULL` | `ON DELETE RESTRICT` |
| `stock_transfer_receipt_items_item_id_foreign` | `ON DELETE RESTRICT` | `ON DELETE RESTRICT` |
| `stock_transfer_receipt_items_stock_transfer_item_id_foreign` | `ON DELETE RESTRICT` | `ON DELETE RESTRICT` |
| `stock_discrepancies_batch_id_foreign` | `ON DELETE SET NULL` | `ON DELETE RESTRICT` |
| `stock_discrepancies_quarantine_batch_id_foreign` | `ON DELETE SET NULL` | `ON DELETE RESTRICT` |
| `stock_discrepancies_stock_transfer_item_id_foreign` | `ON DELETE SET NULL` | `ON DELETE RESTRICT` |
| `stock_discrepancies_financial_approved_by_foreign` | *(Pending Batch 12)* | `ON DELETE RESTRICT` |
| `stock_discrepancies_disposed_by_foreign` | *(Pending Batch 12)* | `ON DELETE RESTRICT` |
| `stock_transfer_items_stock_transfer_id_foreign` | `ON DELETE CASCADE` | `ON DELETE RESTRICT` |
| `stock_transfer_items_batch_id_foreign` | `ON DELETE SET NULL` | `ON DELETE RESTRICT` |
| `stock_transfers_resolves_discrepancy_id_foreign` | *(Pending Batch 12)* | `ON DELETE RESTRICT` |

---

## 2. Safe Rollback Behavior (`down()`)

[`down()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php#L106-L161) inspects:
- `stock_transfer_receipts`
- `stock_transfer_receipt_items`
- `stock_discrepancies`
- `stock_discrepancy_approvals`

If any row exists in any of these tables, `down()` refuses with `\RuntimeException`:
`"SAFE ROLLBACK REFUSED: Historical stock transfer receipt, discrepancy, or physical disposal audit records exist..."`  
When zero historical rows exist, `down()` drops only the new Batch 12 additive columns and leaves `ON DELETE RESTRICT` historical protections intact. Verified in [`test_c_receipt_history_restrictive_fks_and_safe_rollback_refusal`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L461).

---

## 3. Application-Level Model Delete Guards

In addition to DB `ON DELETE RESTRICT` constraints, `deleting` event guards prevent deletion on:
- [`StockTransfer`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockTransfer.php) (blocks deletion when receipts, discrepancies, or transfer items exist)
- [`StockTransferReceipt`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockTransferReceipt.php)
- [`StockTransferReceiptItem`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockTransferReceiptItem.php)
- [`StockBatch`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockBatch.php) (blocks deletion when referenced by transfer items, receipt items, or discrepancies)
- [`StockDiscrepancy`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockDiscrepancy.php)

---

## 4. Database State Snapshot (Post-Final Test Run)

Observed read-only via PHP PDO & `php artisan migrate:status`:

- **`common_erp_testing`:** Migrations `[1]`–`[12]` all `Ran` (including `[12] 2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking`). Row counts post-suite: `companies=15`, `items=77`, `stock_batches=72`, `stock_transfers=66`, `stock_transfer_items=66`, `stock_transfer_receipts=7`, `stock_transfer_receipt_items=7`, `stock_discrepancies=0`, `stock_discrepancy_approvals=0`, `stock_requests=0`, `stock_adjustments=0`, `journal_entries=37`.
- **`common_erp`:** Migrations `[1]`–`[11]` `Ran`; `2026_12_02_000001_...` is `Pending` (not run during testing per DB safety boundary). Business data untouched: `companies=15`, `users=73`, `roles=175`, `permissions=396`, `items=77`, `stock_batches=54`, `stock_transfers=48`, `stock_transfer_items=48`, `stock_transfer_receipts=0`, `stock_discrepancies=0`, `journal_entries=28`.

---

## 5. Test Isolation Enforcement (Fail-Closed)

- [`phpunit.xml`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/phpunit.xml#L24-L25) sets `<env name="DB_CONNECTION" value="mysql" force="true"/>` and `<env name="DB_DATABASE" value="common_erp_testing" force="true"/>`.
- [`TestCase::assertIsolatedTestDatabase()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/TestCase.php#L24-L42) unconditionally throws `\RuntimeException` for `common_erp` or any connection other than `mysql` + `common_erp_testing`. Any prior `ALLOW_TESTS_ON_DEV_DB` bypass was removed. Verified by [`test_i_database_isolation_fail_closed_and_ignores_allow_bypass`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L1121).
