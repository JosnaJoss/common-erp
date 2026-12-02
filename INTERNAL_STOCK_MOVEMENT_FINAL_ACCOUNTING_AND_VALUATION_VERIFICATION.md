# Internal Stock Movement & Department-wise Inventory Management
## Final Accounting & Valuation Verification Report

**Audit Date:** 2026-12-02  
**Scope:** Batch cost valuation integrity, selling-price fallback removal, financial write-off vs. physical disposal reconciliation, and GL balancing across transfers, receipts, discrepancies, write-offs, and manufacturing consumption.

---

## Summary Classifications

| Control | Classification | Evidence |
| --- | --- | --- |
| Removal of `normal_price` / `min_price` / `10.0` valuation fallbacks | **RESOLVED** | [`InventoryService::resolveUnitCost()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L2193-L2213), [`test_a_*`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L248-L347) |
| Fail-closed blocking of write-offs without reliable inventory cost | **RESOLVED** | `submitDiscrepancyWriteOff()`, `approveDiscrepancyWriteOff()`, [`test_a_selling_prices_cannot_become_inventory_cost_when_batch_cost_missing`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L277) |
| Financial approval vs. physical disposal accounting reconciliation | **RESOLVED** | [`approveDiscrepancyWriteOff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1288), [`confirmPhysicalDisposal()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L1524), [`test_b_financial_approval_separated_from_physical_disposal_and_partial_disposal`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/Feature/FinalStockMovementSecurityAndSafetyCorrectionsTest.php#L348) |
| End-to-end GL (`Stock on Hand`) vs. subledger (`SUM(qty * cost_price)`) reconciliation | **VERIFIED** | `test_exact_reconciliation_scenario_with_damaged_and_missing_goods`, `FinancialAndInventoryIntegrityTest` |

---

## 1. Inventory Costing & Valuation Rules

1. **Authoritative Source:** The ERP stores inventory unit cost at batch level (`stock_batches.cost_price`). The `items` master table stores only selling tiers (`min_price`, `normal_price`, `max_price`).
2. **Enforced Resolution Order (`resolveUnitCost`):**
   - Check `$batch->cost_price` (`> 0`).
   - Otherwise check `$quarantineBatch->cost_price` (`> 0`).
   - Otherwise check optional `$item->cost_price` / `$item->purchase_price` only if present and `> 0`.
   - Otherwise return `0.0` — never reading selling prices (`normal_price`, `min_price`, `max_price`) and never substituting hardcoded constants (e.g., `10.0`).
3. **Zero-Cost Blocking:**
   - Both `submitDiscrepancyWriteOff()` and `approveDiscrepancyWriteOff()` throw an exception when `resolveUnitCost()` returns `<= 0`, preventing unvalued or mis-valued write-off GL entries.

---

## 2. Two-Stage Financial Write-Off & Physical Disposal Accounting

When damaged goods are quarantined upon receipt (`quarantine_batch_id`, `status = 'quarantined'`, carrying batch `cost_price = C` and damaged quantity `Q`):

### Stage 1: Financial Write-Off Approval (`approveDiscrepancyWriteOff`)
1. Validates lifecycle (`under_investigation` / `pending_approval`) and Separation of Duties.
2. Locks discrepancy row (`lockForUpdate()`) and creates:
   - `StockAdjustment` (`adjustment_type = 'damage'`, `quantity = Q`, `unit_cost = C`, `total_value = Q * C`).
   - Balanced `JournalEntry`:
     - **Debit:** `Inventory Shortage & Loss` (`Q * C`)
     - **Credit:** `Stock on Hand` (`Q * C`)
3. For **damaged** discrepancies:
   - Sets quarantine batch `cost_price = 0.00` (writing carrying value down to zero so `SUM(quantity * cost_price)` matches the credited `Stock on Hand` GL account immediately with `0.00` reconciliation variance).
   - Preserves quarantine batch `quantity = Q` physically so physical custody remains tracked on hand until disposal.
   - Records `financial_approved_by`, `financial_approved_at`, `stock_adjustment_id`, and sets discrepancy `status = 'pending_physical_disposal'`.
4. For **shortage / missing** discrepancies:
   - Reduces `StockTransferItem.in_transit_qty` by discrepancy quantity and marks `status = 'resolved'` (no physical quarantine custody exists).

### Stage 2: Physical Disposal Confirmation (`confirmPhysicalDisposal`)
1. Authorized warehouse/inventory actor confirms disposal of `disposalQty` (`> 0` and `<= remainingQuarantinedQty`), specifying `disposal_type` (`scrap`, `destroy`, `recycle`, `vendor_return_scrap`), `remarks`, and optional `evidence_ref`.
2. Locks quarantine batch and deducts `disposalQty` from `quantity` cleanly without creating a second financial write-off journal entry.
3. Supports partial disposal (e.g., disposing `4` of `10` leaves `6` physically in quarantine and keeps `status = 'pending_physical_disposal'`; disposing the remaining `6` reduces quarantine batch `quantity = 0` and transitions discrepancy `status = 'resolved'`).
4. Logs `StockMovement` (`movement_type = 'outward'`, `reference_type = 'DiscrepancyPhysicalDisposal'`) and immutable `StockDiscrepancyApproval` (`action = 'physically_disposed'`) + `AuditLog`.

---

## 3. Quarantine Stock Protection & Replacement Accounting

- Quarantined batches (`status !== 'active'`) are blocked from normal issuance in [`recordOutward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L137) and hidden from transfer dispatch and production consumption batch selectors.
- Discrepancy resolution via `resolveDiscrepancyAdditionalDispatch()` creates a linked replacement transfer (`resolves_discrepancy_id = discrepancy->id`) while keeping the discrepancy in `under_investigation` / `pending_approval` with `resolved_by = null`; resolution is recorded only when `receiveTransferWithDiscrepancies()` confirms physical arrival of the replacement stock.
- Discrepancy resolution via `resolveDiscrepancySeparateDelivery()` transfers actual goods from source godown under lock, creates an active receipt + `StockMovement` + batch cost preservation, and forbids duplicate delivery references.
- Reversing/cancelling an outstanding discrepancy via `cancelOutstandingDiscrepancy()` requires explicit `physical_disposition`:
  - `receipt_count_corrected`: returns unreceived in-transit qty back to destination active stock.
  - `returned_damaged_to_source`: moves quarantined damaged stock from destination quarantine back to active source stock (when physically salvageable/returned) and clears in-transit qty.
