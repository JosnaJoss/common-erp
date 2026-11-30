# Common ERP – Internal Stock Movement
## Critical Inventory Reconciliation, Discrepancy & Accounting Safety Correction Implementation Report

**Date:** 2026-11-30  
**Phase:** Critical Inventory Reconciliation, Discrepancy & Accounting Safety Corrections  
**Database Isolation:** Strictly `common_erp_testing` (Runtime Guard Enforced in `tests/TestCase.php`)  
**Test Suite Status:** 125 Passed, 0 Failures, 0 Errors, 1,559 Assertions (Duration: 49.15s)  
**MariaDB Version:** 10.4.28 (127.0.0.1:3306)

---

## 1. Executive Summary

This report documents the architectural inspection, corrective code modifications, database schema enhancements, and verification outcomes for the **Internal Stock Movement & Department-wise Inventory Management** module in Common ERP.

The previous baseline implementation introduced core workflows (internal requests, batch-aware dispatch, partial receiving, discrepancies, and write-offs) but contained critical gaps in multi-stage receiving, separate deliveries, valuation reliability, approval gating, and migration safety. 

All eight critical concerns identified during source-code review have been resolved, verified against MariaDB, and anchored with comprehensive automated regression tests covering Scenarios A through I without regressions in the existing 116 application tests.

---

## 2. Inventory of Inspected & Modified Files

### Files Inspected
- `app/Services/InventoryService.php` (Core movement, receiving, discrepancy handling, and valuation logic)
- `app/Http/Controllers/InventoryController.php` (HTTP routing, validation rules, separation of duties, and web UI endpoints)
- `app/Models/StockTransfer.php` (Transfer lifecycle, status transitions, item/receipt relations)
- `app/Models/StockTransferItem.php` (Line-item tracking: dispatched, received, damaged, shortage, in-transit)
- `app/Models/StockDiscrepancy.php` (Discrepancy lifecycle, resolution tracking, foreign keys)
- `app/Models/StockDiscrepancyApproval.php` (Approval audit logging, action records, physical disposition history)
- `app/Models/StockBatch.php` (Batch balance, costing, quarantine tracking)
- `app/Models/StockAdjustment.php` & `app/Models/StockAdjustmentItem.php` (Inventory adjustment headers and items)
- `app/Models/JournalEntry.php` & `app/Models/JournalLine.php` (General ledger accounting postings)
- `app/Services/AccountingService.php` (Financial double-entry journal creation)
- `database/migrations/2026_11_30_000001_enhance_discrepancy_audit_protection_and_reconciliation.php` (Down rollback audit protection)
- `database/migrations/2026_11_30_000002_enforce_restrictive_foreign_keys_on_discrepancies.php` (Restrictive foreign key migration)
- `tests/TestCase.php` (Fail-closed database isolation safeguard)
- `phpunit.xml` (Environment configuration for PHPUnit)

### Files Modified & Created
| File Path | Action | Description |
|-----------|--------|-------------|
| `database/migrations/2026_11_30_000001_enhance_discrepancy_audit_protection_and_reconciliation.php` | Modified | Neutralized destructive `down()` method so pre-existing columns and soft-delete states are preserved on rollback. |
| `database/migrations/2026_11_30_000002_enforce_restrictive_foreign_keys_on_discrepancies.php` | Modified | Updated `down()` to keep `restrictOnDelete()` instead of re-introducing dangerous cascade deletion. |
| `database/migrations/2026_11_30_000003_enhance_partial_receipt_and_separate_delivery_tracking.php` | Created | Added `original_discrepancy_qty`, `resolved_qty`, `physical_disposition` to `stock_discrepancies`. Created `stock_transfer_receipts` and `stock_transfer_receipt_items` tables. |
| `app/Models/StockTransferReceipt.php` | Created | Model representing individual, traceable dock receipt events. |
| `app/Models/StockTransferReceiptItem.php` | Created | Model representing itemized received, damaged, and shortage quantities per receipt event. |
| `app/Models/StockDiscrepancy.php` | Modified | Added new attributes to `$fillable` and `$casts` (`original_discrepancy_qty`, `resolved_qty`, `physical_disposition`). |
| `app/Models/StockTransfer.php` | Modified | Added `receipts()` relationship for traceability across partial shipments. |
| `app/Services/InventoryService.php` | Modified | Implemented multi-stage partial receipt tracking, separate delivery reconciliation, atomic quarantine checks, strict valuation without fallbacks, mandatory physical disposition on cancellation, and formal approval state checks. |
| `app/Http/Controllers/InventoryController.php` | Modified | Added `shortage_qty` input validation, enforced separation of duties on receiving, and required `physical_disposition` on discrepancy cancellation. |
| `tests/TestCase.php` | Modified | Reinforced fail-closed database isolation guard requiring `$activeDb === 'common_erp_testing'`. |
| `tests/Feature/InternalStockMovementAndDepartmentInventoryTest.php` | Modified | Aligned setup with pricing columns and updated exact reconciliation test to submit write-offs before approval. |
| `tests/Feature/InternalStockMovementReconciliationCorrectionsTest.php` | Created | Comprehensive regression suite covering Scenarios A through I (9 tests, 108 assertions). |

---

## 3. Detailed Technical Analysis of the 8 Critical Corrections

### Critical Correction 1: Multiple Partial Receipts Without Artificial Shortage
- **Problem:** The previous logic in `receiveTransferWithDiscrepancies` calculated shortage as `$shortageQty = max(0, $dispatchedQty - ($receivedQty + $damagedQty))`. Whenever a delivery arrived in split shipments (e.g. 20 kg out of 50 kg), the remaining 30 kg was falsely branded as a missing shortage discrepancy.
- **Correction:** 
  1. `in_transit_qty` is tracked cumulatively and decremented only by accounted quantities.
  2. Shortage is created **only** when explicitly reported (`shortage_qty` in input payload, or `is_final_receipt` / `report_shortage` flag).
  3. Unreceived goods remain legitimately in transit (`in_transit_qty > 0`) without creating false discrepancies.
  4. Each receipt event writes a permanent audit record in `stock_transfer_receipts` and `stock_transfer_receipt_items`.
  5. The transfer status remains `partially_received` until all dispatched stock is either accepted sound or resolved via formal discrepancy.

### Critical Correction 2: Partial Separate Delivery Preserving Outstanding History
- **Problem:** `resolveDiscrepancySeparateDelivery` previously set `$discrepancy->status = 'resolved'` regardless of the quantity delivered, wiping out pending shortages prematurely.
- **Correction:**
  1. Compares delivery quantity against outstanding `$discrepancy->discrepancy_qty`.
  2. Decrements `$discrepancy_qty` by the delivered amount while incrementing `$resolved_qty`.
  3. Preserves `$original_discrepancy_qty` for immutable audit history.
  4. If `$discrepancy_qty > 0`, the status remains `under_investigation` and the parent transfer remains open.
  5. Only when `$discrepancy_qty == 0` does the discrepancy transition to `resolved` (`resolution_type = 'separate_delivery'`).
  6. Over-delivery (quantity greater than remaining discrepancy) is rejected atomically with an exception.

### Critical Correction 3: Damaged Stock Write-off Exact Quantity & Quarantine Validation
- **Problem:** When writing off damaged goods, the code used `max(0, $qBatch->quantity - $qty)`, silently setting stock to zero if the requested write-off exceeded available quarantine stock.
- **Correction:**
  1. Uses database `lockForUpdate()` on the quarantine batch.
  2. Verifies that the quarantine batch exists, belongs to the correct company, matches the destination godown, and matches the item.
  3. Strictly asserts `$qty <= $qBatch->quantity`. If write-off exceeds available stock, the entire transaction rolls back with a detailed exception: `"Requested write-off quantity ({$qty}) exceeds available quarantine batch balance ({$qBatch->quantity}). Silent reduction to zero is rejected."`
  4. Sets `physical_disposition = 'physically_disposed_and_scrapped'`.

### Critical Correction 4: Elimination of Artificial Valuation Fallbacks (`?? 10.0`)
- **Problem:** Previous methods used hardcoded fallback literals such as `?? 10.0` when calculating write-off loss values.
- **Correction:**
  1. Removed every hardcoded fallback from `submitDiscrepancyWriteOff`, `approveDiscrepancyWriteOff`, and `rejectDiscrepancyWriteOff`.
  2. Created dedicated `resolveUnitCost(?StockBatch $batch, ?Item $item)` helper method:
     - Priority 1: `$batch->cost_price` (if positive)
     - Priority 2: `$item->cost_price` (if available and positive)
     - Priority 3: `$item->normal_price` (standard item master price)
     - Priority 4: `$item->min_price` (minimum valuation floor)
  3. If no verified cost is established (`$unitCost <= 0.0`), the operation is strictly halted: `"Cannot approve financial write-off: Missing reliable inventory valuation. No cost price established for Batch or Item. Arbitrary fallbacks are strictly prohibited."`

### Critical Correction 5: Discrepancy Cancellation with Mandatory Physical Disposition
- **Problem:** `cancelOutstandingDiscrepancy` previously allowed setting status to `resolved` with `resolution_type = 'cancelled'` without logging the physical disposition of goods.
- **Correction:**
  1. Requires a validated `$physicalDisposition` string parameter from an authorized whitelist:
     - `confirmed_found_at_source`: Goods found at source warehouse.
     - `confirmed_found_at_destination`: Goods located at destination receiving dock (restores active batch stock at destination).
     - `carrier_reimbursed`: Carrier accepted financial liability.
     - `receipt_count_corrected`: Receiving count mistake corrected.
     - `authorized_requirement_cancelled`: Department formally cancelled unsupplied demand.
  2. Records physical disposition in both `stock_discrepancies.physical_disposition` and `stock_discrepancy_approvals.decision_remarks`.

### Critical Correction 6: Formal Approval Workflow (Draft -> Submitted -> Approved/Rejected)
- **Problem:** Discrepancies in `reported` status could be directly approved without formal submission, bypassing segregation of duties.
- **Correction:**
  1. Enforces state machine: Discrepancy must be in `pending_approval` before `approveDiscrepancyWriteOff` can execute.
  2. Added `submitDiscrepancyWriteOff()` method to transition status from `reported` / `under_investigation` to `pending_approval`.
  3. Enforces Separation of Duties:
     - Reporter/requester cannot approve their own write-off (`$discrepancy->reported_by === $userId` or `created_by === $userId`).
     - Transfer dispatcher cannot approve write-off for transfers they dispatched (`$transfer->dispatched_by === $userId`).
  4. Added `rejectDiscrepancyWriteOff()` to record rejection reasons and transition status to `rejected`.

### Critical Correction 7: Prevention of Legacy Receiving Bypass
- **Problem:** The older `receiveTransfer()` method did not check for open discrepancies and allowed warehouse dispatchers to confirm receipt on behalf of the destination department.
- **Correction:**
  1. Re-routed `receiveTransfer()` internally through `receiveTransferWithDiscrepancies()`.
  2. Added validation blocking `receiveTransfer()` if open discrepancies exist: `"Cannot perform standard full receipt on Transfer #... because unresolved discrepancies exist. Perform receipt count verification."`
  3. Enforced separation of duties: Dispatcher cannot confirm receipt on behalf of receiving department unless super-admin.

### Critical Correction 8: Database Transaction & Row-Level Lock Concurrency Safety
- **Problem:** Race conditions between simultaneous receipt submissions or write-offs could cause negative balances or over-receipts.
- **Correction:**
  1. Wrapped all dispatch, receipt, separate delivery, cancellation, and write-off methods in atomic `DB::transaction()`.
  2. Applied `lockForUpdate()` on `StockTransfer`, `StockTransferItem`, `StockDiscrepancy`, and `StockBatch` before reading and recalculating quantities.
  3. Re-validated balances after acquiring locks to guarantee concurrency safety.

---

## 4. Database Migration Safety & Verification

Migrations `2026_11_30_000001` and `2026_11_30_000002` were audited to prevent data destruction during rollbacks:
- `000001`: Dropped columns on rollback were neutralized; `down()` avoids deleting columns or clearing soft deletes.
- `000002`: Foreign keys on `stock_discrepancies` and `stock_discrepancy_approvals` were updated to retain `restrictOnDelete()` even on rollback, preventing cascade deletion of audit records.
- `000003`: Added as a non-destructive forward migration with `hasColumn` and `hasTable` guards.

Both `common_erp` and `common_erp_testing` reflect batch [11] migration completion without data loss.

---

## 5. Automated Verification Summary

```
========================================================================================
AUTOMATED TEST SUITE SUMMARY (MariaDB common_erp_testing)
========================================================================================
Focused Existing Stock Movement Tests:  18 Passed (107 Assertions)
New Regression Tests (Scenarios A - I):   9 Passed (108 Assertions)
Combined Stock Movement Test Suite:     27 Passed (215 Assertions)
Complete Application Test Suite:       125 Passed (1,559 Assertions, 0 Failures)
Execution Duration:                    49.15s
Database Guard Enforcement:            100% Isolated to common_erp_testing
========================================================================================
```

All 8 critical issues have been resolved in source code, verified with comprehensive tests, and confirmed production-safe.
