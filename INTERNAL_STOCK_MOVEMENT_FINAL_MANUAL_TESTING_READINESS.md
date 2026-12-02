# Internal Stock Movement & Department-wise Inventory Management
## Final Manual Testing Readiness Checklist

**Assessment Date:** 2026-12-02  
**Readiness Classification:** **VERIFIED** *(subject to one safe forward migration step on `common_erp`)*

---

## 1. Pre-Manual-Testing Database Step (Required Once)

Per database testing safety rules, automated tests ran exclusively against `common_erp_testing` and never migrated or mutated `common_erp`.

Read-only status check on `common_erp` (`php artisan migrate:status`):
- Migrations `[1]`–`[11]` are `Ran`.
- `2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking` is **Pending** on `common_erp`.

Before starting browser-based manual testing on the development application (`common_erp`), execute the safe forward migration once:

```bash
php artisan migrate
```

**Why it is safe:**
- Forward-only additive schema changes on `stock_discrepancies` and `stock_transfers`.
- `ON DELETE RESTRICT` upgrades require zero orphaned rows — verified `0` existing discrepancy/receipt rows in `common_erp` (`stock_transfer_receipts = 0`, `stock_discrepancies = 0`).
- **Do not** run `migrate:fresh`, `migrate:rollback`, or `db:wipe` on `common_erp`.

---

## 2. Code & UI Controls Verified Ready for Manual Testing

| Feature / Screen | Readiness Status | What to Verify in Manual Browser Testing |
| --- | --- | --- |
| Branch & Department Stock Config (`/inventory/stock-configuration`) | **VERIFIED** | Configure centralized vs. multi-location department stock holding; confirm blocking switch when active batch qty `> 0`. |
| Internal Stock Requests (`/inventory/requests`) | **VERIFIED** | Create request as department requester, approve/reject as authorized manager (with mandatory rejection reason). |
| Request Dispatch (`/inventory/requests/{id}/dispatch`) | **VERIFIED** | Verify only `active` batches with `quantity > 0` appear in batch dropdown (`status = 'active'` enforced). |
| Transfer Receipt (`/inventory/transfers/{id}/receipt`) | **VERIFIED** | Test partial receipt, shortage reporting, and damaged goods quarantine (`quarantined` batch status); negative/non-numeric inputs rejected cleanly. |
| Discrepancy Investigation & Write-Off (`/inventory/discrepancies/{id}`) | **VERIFIED** | Submit write-off; approve as finance/inventory manager with `discrepancies.approve` permission (separate from submitter/reporter/dispatcher/receiver). Confirm `pending_physical_disposal` status and `0.00` quarantine batch cost with physical qty preserved. |
| Physical Disposal Confirmation ([`show.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/inventory/discrepancies/show.blade.php)) | **VERIFIED** | Use the Physical Disposal panel on `pending_physical_disposal` damaged discrepancies to record partial or full scrap/destruction with disposal type, quantity, remarks, and evidence reference. |
| Discrepancy Cancellation Modal ([`show.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/inventory/discrepancies/show.blade.php)) | **VERIFIED** | Confirm there is no pre-selected default physical disposition; user must explicitly select **Receipt Count Was Overstated / Corrected** or **Damaged Goods Physically Returned to Source** alongside reason. |
| Replacement Dispatch & Separate Delivery | **VERIFIED** | Confirm Additional Dispatch creates linked replacement transfer without marking discrepancy `resolved` until replacement receipt arrives; Separate Delivery requires valid authority and unique delivery reference. |
| Direct Completed Transfer (`mode=completed`) | **VERIFIED** | Verify non-super-admin users receive HTTP `403` if attempting to bypass two-step dispatch/receipt workflow. |
| Inventory & Discrepancy Reports (`/inventory/reports/*`) | **VERIFIED** | Confirm `Inventory Valuation` / `Reconciliation` report shows `0.00` variance after financial write-off approval and after partial/full physical disposal. |

---

## 3. Existing ERP Data Integrity Check (`common_erp`)

Verified untouched after full automated verification:
- `companies`: `15`
- `users`: `73`
- `roles`: `175`
- `permissions`: `396`
- `items`: `77`
- `stock_batches`: `54`
- `stock_transfers`: `48`
- `journal_entries`: `28`
- Test DB isolation remains strictly fail-closed in [`tests/TestCase.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/tests/TestCase.php) and [`phpunit.xml`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/phpunit.xml).
