# Common ERP – Purchase, GRN, Purchase Bill & Accounting Integration Audit

**Audit Type:** Read-Only Source-Code & Database Execution Audit  
**Date:** 2026-12-02  
**Primary Files Audited:** [`PurchaseController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php), [`SupplierController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SupplierController.php), [`InventoryService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php), [`AccountingService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/AccountingService.php), [`UnitConversionService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/UnitConversionService.php), [`ReportController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php), [`2024_01_01_000009_create_purchase_tables.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2024_01_01_000009_create_purchase_tables.php)

---

## Executive Verdict on Purchase-to-Payment

In this Common ERP codebase, **the Purchase Bill (`PurchaseEntry`), NOT the GRN (`GoodsReceiptNote`), drives both physical stock batch creation and financial accounting**.

However, inspection of [`PurchaseController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php) reveals two major architectural discontinuities:
1. **Disconnected GRN-to-Bill Execution:** Although `purchase_entries.goods_receipt_note_id` and `purchase_entries.purchase_order_id` columns exist in the database schema, `PurchaseController::entryCreate()` and `PurchaseController::entryStore()` **never accept, validate, or link** a PO or GRN (`stock_batches` is updated directly from user-entered Purchase Bill lines).
2. **Expense-Style Purchase Accounting vs. Asset-Style Reconciliation:** `PurchaseController::entryStore()` debits `'Purchase Account'` (`Expenses`) rather than an inventory asset ledger (`Stock on Hand` or `Raw Materials Inventory`), while simultaneously creating valued `StockBatch` rows (`Assets` subledger). This creates an inherent structural mismatch in `ReportController::inventoryReconciliation()`.

---

## 2.1 GRN and Purchase Bill Integration (12 Verification Points)

| # | Verification Question | Actual Behavior in Code | Evidence |
|---|---|---|---|
| 1 | **Does creating a GRN increase available inventory immediately?** | **No.** `PurchaseController::grnStore()` only inserts `GoodsReceiptNote` (`status = 'qc_passed'`) and `GrnItem`, and increments `PurchaseOrderItem.received_quantity`. It never calls `InventoryService::recordInward()` and never writes to `stock_batches` or `stock_movements`. | [`PurchaseController::grnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L260-L334) |
| 2 | **Does the Purchase Bill increase inventory instead?** | **Yes.** `PurchaseController::entryStore()` creates `PurchaseEntry` with `stock_updated => true` and invokes `InventoryService::recordInward()` inside a `DB::transaction()` for each line item, creating/incrementing `StockBatch` and writing `StockMovement` (`reference_type = 'PurchaseEntry'`). | [`PurchaseController::entryStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L512-L563) |
| 3 | **If GRN increases stock, does Purchase Bill avoid increasing it again?** | **Not applicable (reverse pattern),** because GRN never posts stock; Purchase Bill always posts inward stock directly. Consequently, there is no double-stock risk *between GRN and Bill*, **except** if someone manually enters Stock Inward (`inventory.inward.store`) and also creates a Purchase Bill. | [`PurchaseController::entryStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L557-L562) |
| 4 | **Can the same GRN accidentally be linked to multiple Purchase Bills?** | **The Bill form/controller does not link GRNs at all.** `purchase_entries.goods_receipt_note_id` exists in [`2024_01_01_000009`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2024_01_01_000009_create_purchase_tables.php#L148), without a `UNIQUE` constraint, and neither `entryCreate()`, [`entries/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/purchase/entries/create.blade.php), nor `entryStore()` accepts `goods_receipt_note_id` or `purchase_order_id`. Because `PurchaseEntry` validates `invoice_number` only as `'required|string|max:100'` (no uniqueness rule per supplier), the same vendor invoice can also be entered multiple times. | [`PurchaseController::entryStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L378-L420) |
| 5 | **Does the system prevent billing the same accepted quantity twice?** | **No.** There is no `billed_quantity` tracking on `grn_items` or `purchase_order_items`, and no check preventing multiple Purchase Bills for the same delivery. | [`PurchaseController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L295-L563) |
| 6 | **Does the Purchase Bill use actual accepted GRN quantity rather than PO quantity?** | **No.** `entryStore()` uses whatever free-form `items.*.quantity` is submitted on the Purchase Bill screen; it never reads `GrnItem.accepted_quantity` or `PurchaseOrderItem.quantity`. | [`PurchaseController::entryStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L451-L463) |
| 7 | **How are partial deliveries and multiple GRNs against one PO handled?** | **Partially tracked on PO items only.** Creating multiple GRNs with `po_id` increments `PurchaseOrderItem->received_quantity += $it['received_quantity']` ([line 326](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L326)). In [`grn/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/purchase/grn/create.blade.php#L109), remaining qty defaults to `$pi->quantity - $pi->received_quantity`. However: (a) there is no validation blocking over-receiving (`received > ordered - received`), and (b) PO header `status` (`partial_received` / `received`) is never updated when GRNs are saved (PO stays `'approved'`). | [`PurchaseController::grnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L320-L329), [`grn/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/purchase/grn/create.blade.php#L109) |
| 8 | **What happens when supplier invoice quantity differs from accepted GRN quantity?** | **No 3-way match exists.** Because GRN is not linked to `PurchaseEntry`, no variance alert, warning, or block occurs. Whatever quantity is typed on the Purchase Bill updates stock and Supplier AP. | [`PurchaseController::entryStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L375-L563) |
| 9 | **How are rejected, damaged and short-delivered quantities handled?** | **Hardcoded as zero rejected during GRN.** `grnStore()` sets `accepted_quantity => $it['received_quantity']` and `rejected_quantity => 0` ([lines 314-315](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L314-L315)). `QualityCheck` model/table (`quality_checks`) exists (`0` live rows) and is imported on line 20 of `PurchaseController`, but has **no controller methods, routes, or UI**. | [`PurchaseController::grnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L309-L318) |
| 10 | **Are rejected or damaged quantities excluded from usable inventory?** | At **GRN**, yes in the sense that GRN doesn't post inventory at all; at **Purchase Bill**, there is no accepted vs. rejected split (`all billed qty -> active StockBatch`). Purchase returns (`returnStore`) allow returning defective goods via `recordOutward`. | [`PurchaseController::returnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L942-L1053) |
| 11 | **Can rejected goods be returned to the supplier?** | **Yes, as a Purchase Return / Debit Note**, provided the goods are already in an active `StockBatch`. `returnStore()` creates `PurchaseReturn` + `PurchaseReturnItem`, deducts stock via `recordOutward()`, posts a Debit Note `JournalEntry`, and reduces linked `PurchaseEntry.balance_amount`. It does **not** link directly to `grn_items.rejected_quantity`. | [`PurchaseController::returnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L942-L1090) |
| 12 | **Is there a proper audit trail for every purchase-related stock movement?** | **For Purchase Bills and Purchase Returns: Yes.** Both write `stock_movements` rows (`reference_type = 'PurchaseEntry'` or `'PurchaseReturn'`) and `AuditLog` entries. `PurchaseEntryUpdate` also logs `revertInward` + new `recordInward` under `DB::transaction()`. **For GRNs: No stock movement exists.** | [`InventoryService::recordInward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L30-L120) |

---

## 2.2 Stock Batch and Purchase Cost Verification

1. **When and where the batch is created:**
   - Created in [`InventoryService::recordInward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L30-L105) when `PurchaseController::entryStore()` (or `entryUpdate()`) runs.
   - Normalized unique key: `(godown_id, item_id, batch_no)` where empty batch defaults to `'DEFAULT'` (while the Purchase Bill Blade form pre-fills `BATCH-YYYYMMDD`).
2. **Does each batch retain original purchase cost?**
   - **Yes, initially, with an important overwrite caveat.** `PurchaseController::entryStore()` ([line 539](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L539)) computes **landed unit cost per base unit**:
     $$\text{landedUnitCost} = \frac{\text{taxableLineValue} + \text{allocatedAdditionalCharges}}{\text{base\_quantity}}$$
     and stores it in `stock_batches.cost_price`.
   - **Caveat:** If a second Purchase Bill receives the **same** `(godown_id, item_id, batch_no)` at a different rate, [`InventoryService::recordInward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L101-L103) **overwrites** `$batch->cost_price = $unitCost` rather than computing a weighted average for that batch.
3. **Is the batch linked to Supplier, PO, GRN, and Purchase Bill?**
   - **Not directly on `stock_batches`.** Per [`2024_01_01_000008_create_stock_and_inventory_tables.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2024_01_01_000008_create_stock_and_inventory_tables.php#L12-L28), `stock_batches` only stores: `company_id`, `branch_id`, `godown_id`, `item_id`, `batch_no`, `batch_name`, `quantity`, `cost_price`, `added_date`, `expiry_date`, `status`.
   - It has **no** `supplier_id`, `purchase_order_id`, `grn_id`, or `purchase_entry_id` columns.
4. **Can the system identify which supplier supplied a particular batch?**
   - **Indirectly only via `stock_movements`** (`WHERE batch_id = ? AND movement_type = 'inward' AND reference_type = 'PurchaseEntry'`) -> `purchase_entries.supplier_id`. If two suppliers ever used `'DEFAULT'` or identical `batch_no` in the same godown, batch ownership mixes into a single `stock_batches` row.
5. **Does stock consumption preserve batch-level traceability?**
   - **Only when callers specify `batch_no`.** `InventoryService::recordOutward()` takes `$batchNo = 'DEFAULT'` and deducts from that specific batch if `$batchNo` is supplied. When omitted or `'DEFAULT'`, FIFO auto-fallback takes over.
6. **Costing method implemented:**
   - **Specific Batch Identification (`stock_batches.cost_price`) with FIFO Auto-Fallback on Outward Issuance:**
     - **Specific Identification:** Each inward creates/updates a batch carrying its `cost_price`; outward/transfers specifying `batch_no` use that exact batch's `cost_price`.
     - **FIFO Fallback:** In [`InventoryService::recordOutward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L137-L220), if `'DEFAULT'` is requested and unavailable or insufficient, it deducts across active batches ordered by `expiry_date` (`IS NULL`, ascending) then `id` ascending.
     - It is **not** weighted average or moving average.
7. **Is the costing method consistently applied across purchase, inventory, and manufacturing?**
   - **Partially / Inconsistently:**
     - **Purchase -> Inventory:** Uses landed base-unit cost (`taxable + allocated charges`). Note: if user enters a bill in an alternate unit (e.g., 1 Quintal = 100 KG) at rate ₹10,000, `UnitConversionService::convertToBaseQuantity()` converts `1` to `100 KG` and `landedUnitCost = 10000 / 100 = ₹100/KG`, which is accurate. (Wait: **Tax/Line Gross** uses `enteredQty * rate`, so `rate` on Purchase Bill is per *entered unit*, properly divided by `base_quantity`!).
     - **Inventory Adjustments & Discrepancy Write-offs:** Strictly use `stock_batches.cost_price` (`resolveUnitCost()`).
     - **Manufacturing (`DailyOperationService`):** Reads `StockBatch.cost_price` for raw materials consumed, **but** [`daily_operations/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L432-L475) omits `outputs.*.unit_cost`, causing `DailyOperationOutput.unit_cost` (and newly created finished `StockBatch.cost_price`) to save as `0.00` unless explicitly submitted via API/tests!

---

## 2.3 Supplier Ledger and Accounts Payable Verification

1. **Automatic Accounts Payable posting:**
   - **Yes.** When a supplier is created via [`SupplierController::store()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SupplierController.php#L59-L83), an individual Ledger account (`name = $supplier->name`) is created under Account Group `'Sundry Creditors (Suppliers)'` (`nature = 'Liabilities'`, `code = 'SC-01'`). `PurchaseController::entryStore()` credits `$supplier->ledger->id` for `grandTotal`.
2. **Is the supplier ledger updated correctly?**
   - **Ledger (`ledgers.current_balance`) is updated accurately** by `AccountingService::createJournalEntry()` calling `$ledger->recalculateBalance()`.
   - **HOWEVER, `suppliers.current_balance` is NEVER updated** after supplier creation! Neither `entryStore()`, `entryUpdate()`, `paymentStore()`, nor `returnStore()` updates `suppliers.current_balance`.
3. **Does the Accounts Payable control account reconcile with supplier subledger?**
   - **Broken in `Supplier Outstanding` report (`ReportController::supplierOutstanding()`).**
   - Notice: Common ERP does **not** use a single "Accounts Payable Control Account" plus separate subledger; instead, each supplier has its **own GL Ledger** directly under `'Sundry Creditors (Suppliers)'`, which automatically equals the Trial Balance / Balance Sheet Creditors total.
   - **Bug Found:** [`ReportController::supplierOutstanding()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L432-L442) queries `Supplier::where('current_balance', '>', 0)` instead of checking `$supplier->ledger->current_balance` or `PurchaseEntry.balance_amount`! Therefore, a supplier created with `opening_balance = 0` who later receives credit Purchase Bills of ₹52,500 still has `suppliers.current_balance = 0` and **will not appear in the Supplier Outstanding report**, even though their GL Ledger and Trial Balance show ₹52,500 Cr!
4. **Advance payments and supplier credit notes:**
   - **Supplier Credit/Debit Notes:** `PurchaseReturn` creates a **Debit Note** (`Supplier Ledger Dr / Purchase Returns & Allowances Cr / GST Input Tax Credit Cr`).
   - **Advance Payments:** `SupplierPayment` allows `purchase_entry_id => null` (`on-account` payment, `Supplier Ledger Dr / Bank Cr`). However, `payment_allocations` table (`0` rows) is **never used** to knock off prior unlinked advances against later bills!
5. **Partial supplier payments:**
   - Supported in both immediate bill payment (`amount_paid < grandTotal` -> `payment_status = 'partial'`) and `paymentStore()` (`$pe->paid_amount += $data['payment_amount']`, `$pe->balance_amount = max(0, $pe->grand_total - $pe->paid_amount)`).
6. **Does the Payment Voucher prevent paying more than the outstanding balance?**
   - **NO.** [`PurchaseController::paymentStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L1118-L1200) has **no validation** checking `$data['payment_amount'] <= $pe->balance_amount`. If a bill is ₹50,000 and someone pays ₹60,000, the GL debits the Supplier ₹60,000 (flipping to ₹10,000 Dr advance), `paid_amount` becomes ₹60,000, and `balance_amount` clamps at `0`. (By contrast, immediate payment in `entryStore()` line 485 does clamp `min($grandTotal, $amount_paid)`).
7. **Can duplicate payment vouchers be created for the same transaction?**
   - **Yes.** `paymentStore()` is **not wrapped in `DB::transaction()`** and performs **no uniqueness or idempotency check** on `transaction_reference` or `(purchase_entry_id, payment_date, payment_amount)`. Double-clicking can create two `SupplierPayment` records and two Journal Entries.
8. **Cancelled or reversed purchase bills and payments:**
   - **Purchase Bill Editing (`entryUpdate`):** Implemented ([lines 669-900](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L669-L900)): reverts prior stock via `revertInward()`, deletes old `PurchaseEntryItem` rows, re-inwards new quantities, and calls `AccountingService::updateJournalEntry()`. Risk: no check prevents editing a bill whose batch stock was already consumed/transferred (`revertInward()` can throw or fail, or `paid_amount` could exceed new `grandTotal`).
   - **Cancellation / Deletion:** There is **no delete/cancel route or reversal method** for `PurchaseEntry` or `SupplierPayment` (`routes/web.php` lines 260-273).

---

## 2.4 GST and Accounting Verification

1. **How input GST is calculated:**
   - Calculated **per line item** in `entryStore()` ([lines 454-458](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L454-L458)):
     `taxable = max(0, (quantity * rate) - line_discount_amount)`
     `lineTax = taxable * (tax_percentage / 100)`
2. **Are CGST, SGST, and IGST handled separately?**
   - **No.** Neither line items (`purchase_entry_items`), supplier/company state codes, nor GL posting splits GST into CGST, SGST, and IGST. All GST posts to **one consolidated ledger**: `'GST Input Tax Credit (Receivable)'` (`Current Assets`).
3. **Is GST calculated on the correct taxable amount?**
   - **Partially:** Line discounts are deducted before calculating `lineTax`. **However:**
     - **Bill-level `discount_amount`** ([line 477](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L477)) is subtracted **after** summing `taxTotal`, meaning bill-level header discounts do **not** proportionally reduce `taxTotal`!
     - **Additional charges** (`freight_charges`, `packaging_charges`, `loading_charges`, `other_charges`) are added **after** `taxTotal` with no GST charged on freight/packaging.
4. **Are purchase discounts and additional charges included correctly?**
   - Additional charges (`freight`, `packaging`, `loading`, `other`) are capitalized into `StockBatch.cost_price` according to `charge_allocation_method` (`value`, `quantity`, `equal`, `none`) **AND** debited in the GL to separate Direct Expense ledgers (`Freight & Cartage Inward`, `Packaging & Forwarding Expenses`, etc.) alongside `Purchase Account`.
   - Because `netItemsPurchases = subtotal - (totalItemDiscount + billDiscount)` reduces the debit to `Purchase Account`, the **Journal Entry balances** mathematically (`netItemsPurchases + taxTotal + freight + packaging + loading + other +/- roundOff == grandTotal`), even with bill-level discounts!
5. **Correct ledgers & balanced journal entry?**
   - `AccountingService::createJournalEntry()` enforces `abs(totalDebit - totalCredit) <= 0.05` ([line 53](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/AccountingService.php#L53)), so every posted Purchase Bill voucher is guaranteed balanced.
   - **Critical Condition:** If `$supplier->ledger` is missing (`if ($supplier && $supplier->ledger)` on [line 571](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L571)), `entryStore()` silently skips the entire GL Journal Entry while still updating stock and `PurchaseEntry`!
6. **Are duplicate journal entries prevented?**
   - `entryStore()` posts inside a single transaction; `entryUpdate()` mutates the existing `$entry->journalEntry` rather than inserting a second JV. However, there is no DB unique index on `journal_entries(reference_type, reference_id)`.
7. **What happens if posting fails halfway through a transaction?**
   - `entryStore()`, `entryUpdate()`, and `returnStore()` wrap stock + SQL + journal writes inside `DB::transaction()`, so any exception rolls back stock and accounting together.
   - **Exception:** `paymentStore()` ([lines 1118-1200](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L1118-L1200)) does **NOT** wrap `SupplierPayment::create`, `createJournalEntry`, and `$pe->save()` in `DB::transaction()`. If `createJournalEntry()` throws (e.g., voucher failure), an orphaned `SupplierPayment` row remains saved without a journal entry or bill balance reduction!
8. **Are reversals and cancellations reflected in accounting?**
   - Only `PurchaseReturn` (Debit Note JV) and `entryUpdate` (updates existing JV) modify accounting; there is no `PurchaseEntry` cancel/void or `SupplierPayment` reversal feature.

---

## 2.5 Expected vs. Actual Purchase Accounting Flow

Given the prompt's example (**Materials: ₹50,000, Input GST: ₹2,500, Supplier Invoice: ₹52,500**):

### What the Actual Code Generates (`PurchaseController::entryStore` lines 566–612)

| Account (Ledger Name) | Account Group (Nature) | Debit (₹) | Credit (₹) |
| --- | --- | ---: | ---: |
| **Purchase Account** | Direct Expenses & Purchases (`Expenses`) | ₹50,000 | |
| **GST Input Tax Credit (Receivable)** | Current Assets (`Assets`) | ₹2,500 | |
| **{Supplier Name}** *(e.g., Spice Agro Traders)* | Sundry Creditors (Suppliers) (`Liabilities`) | | ₹52,500 |

If Freight = ₹1,000 is also on the bill (Total Invoice = ₹53,500):
- Debit `Purchase Account` ₹50,000
- Debit `Freight & Cartage Inward` (`Expenses`) ₹1,000
- Debit `GST Input Tax Credit (Receivable)` (`Assets`) ₹2,500
- Credit `{Supplier Name}` (`Liabilities`) ₹53,500
- *Simultaneously in Inventory Subledger:* `StockBatch.cost_price` stores `(50,000 + 1,000) / Qty`!

### Why Each Account Is Debited/Credited & Critical Architectural Finding
- **Why `Purchase Account` is debited instead of `Stock on Hand`:** The Purchase module uses a **Periodic / Expense-based purchase accounting model** (`Purchase Account` increases Expenses immediately when buying goods, and [`SalesController::invoiceStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php#L330-L346) does NOT post COGS when selling).
- **Important Conflict with Inventory Reconciliation & Manufacturing:**
  1. [`InventoryController::openingStockStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php#L621-L654) and `adjustmentStore()` post to **`Stock on Hand` (`Assets`)**.
  2. [`ReportController::inventoryReconciliation()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L265-L329) compares **`SUM(stock_batches.quantity * cost_price)`** against **`Assets` ledgers marked `is_inventory = true`** (`Stock on Hand`, `Raw Materials Inventory`, `Finished Goods Inventory`, `Work-in-Progress Inventory`).
  3. Because a Purchase Bill increases `stock_batches` valuation by ₹50,000 while debiting **Expense (`Purchase Account`)** instead of an **`Assets` inventory ledger**, every Purchase Bill immediately creates a ₹50,000 positive **Stock Reconciliation variance** (`Physical Valuation > GL Inventory Valuation`), and consuming those purchased raw materials in Manufacturing credits `Raw Materials Inventory` (`Assets`) which never received the purchase debit!
