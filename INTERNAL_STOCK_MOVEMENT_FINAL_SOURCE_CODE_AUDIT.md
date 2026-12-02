# Internal Stock Movement & Department-wise Inventory Management
## Final Source-Code Audit Report

**Audit Date:** 2026-12-02  
**Scope:** Final source-code corrections across inventory valuation, physical disposal separation, migration/rollback safety, input validation, discrepancy cancellation/authorization, separate delivery/replacement workflows, concurrency/locking, controller/route hardening, and test DB isolation.

---

## Executive Summary of Issue Resolutions

| Problem Area | Requirement | Classification | Primary Evidence |
| --- | --- | --- | --- |
| 1 | Remove selling-price valuation fallbacks (`normal_price`, `min_price`, `max_price`, hardcoded `10.0`) | **RESOLVED** | [`InventoryService::resolveUnitCost()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L2193-L2213), [`InventoryController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) |
| 2 | Separate financial write-off approval from physical disposal & quarantine custody | **RESOLVED** | [`InventoryService::approveDiscrepancyWriteOff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1288), [`InventoryService::confirmPhysicalDisposal()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1524), [discrepancies/show.blade.php](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/inventory/discrepancies/show.blade.php) |
| 3 | Forward-only migration, restrictive FKs on receipts/batches, and safe rollback refusal | **RESOLVED** | [`2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php) |
| 4 | Reject negative / non-numeric receipt & dispatch inputs before casting/normalization | **RESOLVED** | [`InventoryService::dispatchStockRequest()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L644), [`InventoryService::receiveTransferWithDiscrepancies()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L787) |
| 5 | Mandatory explicit disposition on cancellation & strict `discrepancies` approval authorization + SoD | **RESOLVED** | [`InventoryService::cancelOutstandingDiscrepancy()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1995), [`InventoryService::rejectDiscrepancyWriteOff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1668) |
| 6 | Separate delivery authorization, lifecycle checks, duplicate ref protection & replacement receipt | **RESOLVED** | [`InventoryService::resolveDiscrepancyAdditionalDispatch()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1729), [`InventoryService::resolveDiscrepancySeparateDelivery()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1848) |
| 7 | Concurrency safety (`lockForUpdate`, `INSERT IGNORE`, ordered locks, multi-process tests) | **RESOLVED** | [`InventoryService::recordInward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L30-L120), [`InventoryService::recordOutward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L137), [`InventoryService::transferStock()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L224) |
| 8 | Route/controller permissions, no `auth()->id() ?? 1`, block legacy completed bypass, exclude quarantined batches | **RESOLVED** | [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php#L184-L242), [`InventoryController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php), [`DailyOperationController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php) |
| 9 | Fail-closed PHPUnit isolation against `common_erp` (no bypass env var) | **RESOLVED** | [`tests/TestCase.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/TestCase.php#L24-L42), [`phpunit.xml`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/phpunit.xml#L24-L25) |

---

## Modified & Created Files Inventory

Observed via `git status --short` and `git diff --stat`:

- **Modified (16 functional files + `.phpunit.result.cache`):**
  - [`app/Services/InventoryService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php)
  - [`app/Http/Controllers/InventoryController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php)
  - [`app/Http/Controllers/DailyOperationController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php)
  - [`app/Models/StockBatch.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockBatch.php)
  - [`app/Models/StockDiscrepancy.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockDiscrepancy.php)
  - [`app/Models/StockTransfer.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockTransfer.php)
  - [`app/Models/StockTransferReceipt.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockTransferReceipt.php)
  - [`app/Models/StockTransferReceiptItem.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/StockTransferReceiptItem.php)
  - [`app/Models/User.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/User.php)
  - [`database/seeders/RoleAndPermissionSeeder.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/seeders/RoleAndPermissionSeeder.php)
  - [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php)
  - [`resources/views/inventory/discrepancies/show.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/inventory/discrepancies/show.blade.php)
  - [`phpunit.xml`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/phpunit.xml)
  - [`tests/TestCase.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/TestCase.php)
  - [`tests/Feature/InternalStockMovementAndDepartmentInventoryTest.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/InternalStockMovementAndDepartmentInventoryTest.php)
  - [`tests/Feature/InternalStockMovementReconciliationCorrectionsTest.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/InternalStockMovementReconciliationCorrectionsTest.php)
  - [`tests/Feature/FinancialAndInventoryIntegrityTest.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinancialAndInventoryIntegrityTest.php) (assigned existing `super-admin` role in test `setUp()` to satisfy newly enforced `permission:inward,add` and `permission:adjustments,add` middleware)
- **Created:**
  - [`database/migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php)
  - [`tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php)

---

## Detailed Code-Level Verification Findings

### 1. Valuation & Selling Price Fallback Removal — **RESOLVED**
- `items` does not have `cost_price` or `purchase_price` columns in schema (`min_price`, `normal_price`, `max_price` are selling tiers).
- [`InventoryService::resolveUnitCost()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L2193-L2213) resolves unit cost strictly from verified batch cost (`$batch->cost_price > 0` or `$quarantineBatch->cost_price > 0`, plus optional cost properties if ever present) and returns `0.0` otherwise — never `normal_price`, `min_price`, or `max_price`.
- Hardcoded `?: 10.0` fallbacks in [`InventoryController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) were removed.
- Financial write-off submission and approval throw exceptions if unit cost resolves to `<= 0`.

### 2. Separation of Financial Write-Off & Physical Disposal — **RESOLVED**
- [`approveDiscrepancyWriteOff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1288) records financial approval (`financial_approved_by`, `financial_approved_at`, `StockAdjustment`, balanced GL `JournalEntry`) and writes down the carrying cost (`cost_price = 0.00`) on the quarantine batch without erasing physical quarantine custody. Damaged discrepancies transition to `pending_physical_disposal`.
- [`confirmPhysicalDisposal()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1524) supports partial and full physical disposal (`disposed_qty`, `disposal_type`, `disposed_by`, `disposed_at`, `disposal_remarks`, `disposal_evidence_ref`), deducting only the confirmed disposed quantity from the quarantine batch and closing to `resolved` once remaining quarantined quantity reaches `0`.
- Quarantine batches (`status !== 'active'`) cannot be issued via [`recordOutward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L137) and are filtered out of dispatch and daily-operation stock pickers.

### 3. Input Validation Prior to Normalization — **RESOLVED**
- [`dispatchStockRequest()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L644) and [`receiveTransferWithDiscrepancies()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L787) validate raw quantity fields with `is_numeric()` and `< 0` checks prior to `(float)` or `round()` casting.

### 4. Discrepancy Cancellation, Write-Off Review & Separation of Duties — **RESOLVED**
- [`cancelOutstandingDiscrepancy()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1995) requires an explicit `physical_disposition` (`receipt_count_corrected` or `returned_damaged_to_source`) — no default parameter value remains in the service, controller, or Blade modal ([discrepancies/show.blade.php](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/inventory/discrepancies/show.blade.php)).
- Write-off `approveDiscrepancyWriteOff()` and `rejectDiscrepancyWriteOff()` query **all** `'submitted'` `approver_id` records via `pluck('approver_id')` (fixing an ordering bug where same-second `created_at` timestamps could bypass SoD checks) and block the reporter, submitter(s), dispatcher, and receiver.

### 5. Controller & Route Hardening — **RESOLVED**
- All inventory routes in [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php#L184-L242) carry explicit `permission:` middleware (`stock_overview`, `inward`, `outward`, `transfers`, `adjustments`, `alerts`, `requests`, `discrepancies`, `branch_stock_config`, `stock_reports`).
- [`InventoryController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) uses `requireAuthorizedUser()` rather than `auth()->id() ?? 1`, and [`InventoryController::transferStore`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) validates legacy `mode=completed` super-admin restriction **before** the `try/catch` block so HTTP `403` is returned cleanly rather than caught into a `302` redirect.

### 6. Multi-Process Concurrency & Deadlock Fix — **RESOLVED**
- Concurrent `recordInward()` calls on new `(godown_id, item_id, batch_no)` tuples on MySQL/MariaDB use `DB::table('stock_batches')->insertOrIgnore(...)` ([lines 59-75](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L59-L75)) prior to acquiring `lockForUpdate()`, eliminating InnoDB gap-lock + insert-intention deadlocks verified under real multi-process execution (`proc_open`).
- [`transferStock()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L224) locks source/destination rows deterministically.
