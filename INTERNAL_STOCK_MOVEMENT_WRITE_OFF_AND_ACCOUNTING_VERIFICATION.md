# Common ERP – Internal Stock Movement
## Damaged Stock Write-Off, Valuation & Accounting Verification Report

**Date:** 2026-11-30  
**Phase:** Critical Valuation & Accounting Safety Verification  
**Database Connection:** `common_erp_testing` (MariaDB 10.4.28)  
**Verification Suite:** `Tests\Feature\InternalStockMovementReconciliationCorrectionsTest`  
**Test Results:** Scenarios C, D, and F – 100% Passed (45 Assertions)

---

## 1. Executive Summary

This report documents the rigorous financial and physical verification of damaged goods write-offs, quarantine inventory controls, costing resolution semantics, and general ledger journal postings within the Common ERP Internal Stock Movement module.

In financial accounting, inventory write-offs directly impact the Balance Sheet (Current Assets) and the Profit & Loss Statement (Operating Expenses). The system enforces:
1. Exact physical quarantine batch balance verification before approval.
2. Complete elimination of artificial valuation literals (`?? 10.0`).
3. Strict fail-closed stoppage when costing information is unestablished.
4. Formal multi-tier submission and approval controls with segregation of duties.
5. Balanced double-entry General Ledger journal vouchers with net-zero variance.

---

## 2. Damaged Stock Quarantine Validation & Write-Off (Scenario C)

### Benchmark Test Scenario
- **Item:** Raw Red Chilli Powder Grade A (`CORR-ITEM-CHILLI`)
- **Unit Cost:** \$150.00 / KG
- **Physical Event:** 50.000 KG dispatched; 45.000 KG accepted sound; 5.000 KG received damaged due to water ingress during road transit.
- **Quarantine Allocation:** 5.000 KG isolated into destination godown quarantined batch (`BAT-CORR-001`, `status = 'quarantined'`).
- **Discrepancy Record:** Discrepancy ID linked to `quarantine_batch_id`.

### Quarantine Balance Guard & Atomic Rollback Verification
Before approving write-off, the service acquires a row-level `lockForUpdate()` on the quarantine batch and asserts that `$qty <= $qBatch->quantity`.

1. **Attempted Over-Reduction Test:**
   - Quarantine batch balance artificially reduced to 4.000 KG.
   - Attempted write-off approval for 5.000 KG.
   - **System Outcome:** The write-off was rejected atomically with:
     ```
     Exception: "Requested write-off quantity (5) exceeds available quarantine batch balance (4) for Quarantine Batch #1254. Silent reduction to zero is rejected."
     ```
   - **Financial Invariance Proof:**
     - Quarantine batch quantity remained exactly 4.000 KG.
     - Zero `StockAdjustment` records were created.
     - Zero `JournalEntry` records were posted.
     - Zero General Ledger accounts were affected.

2. **Valid Authorized Write-Off Test:**
   - Quarantine batch restored to 5.000 KG.
   - Authorized manager approved write-off with remarks: `"Authorized write-off of verified transit water damage"`.
   - **Physical Outcome:**
     - Quarantine batch reduced to exactly `0.000 KG`.
     - `StockMovement` logged with `movement_type = 'adjustment_sub'`, `quantity = -5.000`, `unit_cost = 150.00`.
     - `StockDiscrepancy.physical_disposition` updated to `'physically_disposed_and_scrapped'`.
     - `StockDiscrepancy.status` updated to `'resolved'` (`resolution_type = 'loss_write_off'`).
     - Parent transfer automatically completed as all 50.000 KG was formally accounted.

---

## 3. Financial Accounting & General Ledger Double-Entry Balancing

Upon approved write-off, the service generates a formal `StockAdjustment` and posts a balanced double-entry `JournalEntry` via `AccountingService`.

### Journal Voucher Audit Details
- **Voucher Type:** `Journal` (Voucher No: `JV-20261130-0001`)
- **Reference:** `StockDiscrepancy` #399 (Adjustment: `ADJ-20261130-4102`)
- **Narration:** `"Discrepancy Write-off ADJ-20261130-4102 on Raw Red Chilli Powder Grade A (5 units)"`
- **Valuation Calculation:** `5.000 KG * $150.00 / KG = $750.00`

### Ledger Line Postings
```
========================================================================================================
JOURNAL VOUCHER GENERAL LEDGER POSTING MATRIX (5.000 KG WRITE-OFF)
========================================================================================================
Line  Account Name                       Debit ($)      Credit ($)   Accounting Statement Impact
--------------------------------------------------------------------------------------------------------
1.    Damaged & Expired Stock Expense      $750.00           $0.00   P&L Operating Loss (Debit)
2.    Stock on Hand Asset                    $0.00         $750.00   Balance Sheet Asset Reduction (Credit)
--------------------------------------------------------------------------------------------------------
TOTAL GENERAL LEDGER POSTINGS:             $750.00         $750.00   NET VARIANCE: $0.00 (EXACT BALANCE)
========================================================================================================
```

Both debits and credits were asserted to equal exactly \$750.00, confirming zero financial discrepancy.

---

## 4. Elimination of Artificial Valuation Fallbacks (Scenario D)

### Audit of Source Code Prior to Corrections
In earlier code, loss calculations included fallback operators such as:
```php
// DANGEROUS FALLBACK IN PRIOR CODE:
$unitCost = $batch->cost_price ?? $item->cost_price ?? 10.0;
```
This allowed unpriced items to be written off using an arbitrary \$10.00 value, contaminating financial reporting.

### Corrected Valuation Logic (`resolveUnitCost`)
The corrected helper enforces deterministic costing and completely eliminates arbitrary fallbacks:
```php
protected function resolveUnitCost(?StockBatch $batch, ?Item $item): float
{
    if ($batch && (float)$batch->cost_price > 0.0) {
        return (float)$batch->cost_price;
    }
    if ($item) {
        if (isset($item->cost_price) && (float)$item->cost_price > 0.0) {
            return (float)$item->cost_price;
        }
        if (isset($item->normal_price) && (float)$item->normal_price > 0.0) {
            return (float)$item->normal_price;
        }
        if (isset($item->min_price) && (float)$item->min_price > 0.0) {
            return (float)$item->min_price;
        }
    }
    return 0.0;
}
```

### Empirical Test Verification
- **Test Item:** `CORR-ZERO-VAL-ITEM` (Unpriced Experimental Chemical, prices set to 0.00).
- **Test Discrepancy:** 2.000 KG transit shortage.
- **Action:** Attempted `submitDiscrepancyWriteOff`.
- **System Outcome:** Operation halted immediately:
  ```
  Exception: "Cannot submit write-off request: Missing reliable inventory valuation for Item 'Unpriced Experimental Chemical'. Establish an authorized cost in item master or batch before submitting."
  ```
- **Proof:** Zero arbitrary numbers used, discrepancy retained status `reported`, and no journal was generated.

---

## 5. Formal Approval Workflow & Separation of Duties (Scenario F)

### Lifecycle State Machine
```
[ reported ] 
     |
     v (submitDiscrepancyWriteOff)
[ pending_approval ] 
     |-----------------------------------+
     v (approveDiscrepancyWriteOff)      v (rejectDiscrepancyWriteOff)
[ resolved (loss_write_off) ]      [ rejected ]
```

### Verification Checks Executed
1. **Premature Approval Blocked:** Attempting to call `approveDiscrepancyWriteOff` while discrepancy is in `reported` status threw:
   `"Discrepancy #... must be formally submitted for approval before it can be approved."`
2. **Reporter Self-Approval Blocked:** The user who logged the dock receipt attempted to approve their own write-off request:
   `"Separation of duties violation: The reporter/requester cannot approve their own write-off request."`
3. **Dispatcher Approval Blocked:** The warehouse dispatcher who shipped the transfer attempted to approve the write-off:
   `"Separation of duties violation: The dispatcher cannot approve write-off for transfers they dispatched."`
4. **Independent Approver Authorization:** An independent finance manager approved the write-off, successfully logging the approval action in `stock_discrepancy_approvals`.
5. **Rejection Audit Trail:** Rejections log the rejecting user ID, timestamp, and mandatory rejection reason in `stock_discrepancy_approvals`, transitioning status to `rejected`.

---

## 6. Financial Verification Conclusion

All write-off validation rules, costing lookups, segregation-of-duty controls, and balanced GL postings have been verified against MariaDB with 100% assertion pass rates.
