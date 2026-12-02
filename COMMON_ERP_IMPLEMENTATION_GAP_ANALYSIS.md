# Common ERP – Purchase, Inventory, Manufacturing & Accounting Gap Analysis
## Implementation Matrix, Key Questions Answered & Prioritized Roadmap

**Audit Type:** Read-Only Architectural Gap Analysis  
**Date:** 2026-12-02  
**Evaluated Scope:** Reusable multi-industry Common ERP across 12+ industries (manufacturing, food processing, garments, beverages, wholesale, construction, etc.)

---

## Section 16: Consolidated Feature Implementation Matrix

| Module / Capability | Fully Implemented | Partially Implemented | Missing | Verified Evidence |
| --- | :---: | :---: | :---: | --- |
| **GRN stock posting** | | | **X** | [`PurchaseController::grnStore`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L260-L334) only inserts GRN rows; never calls `InventoryService::recordInward`. |
| **Purchase Bill stock posting** | **X** | | | [`PurchaseController::entryStore`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L558-L562) posts `recordInward` under `DB::transaction`. |
| **Duplicate GRN billing prevention** | | | **X** | `entryStore()` does not link `goods_receipt_note_id`, check `billed_qty`, or enforce unique supplier invoice numbers. |
| **Batch-level purchase cost** | | **X** | | Computes landed unit cost per base unit (`rate + allocated charges`), **but** overwrites `cost_price` if same `batch_no` is purchased again; `stock_batches` lacks `supplier_id`/`purchase_entry_id` FKs. |
| **Supplier ledger reconciliation** | | **X** | | GL `ledgers.current_balance` updates accurately, **but** `suppliers.current_balance` stays stale, breaking [`ReportController::supplierOutstanding()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L432-L442). |
| **Payment outstanding validation** | | **X** | | Clamped on immediate bill pay (`entryStore` line 485), **missing** on standalone [`paymentStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L1118-L1200) (allows overpayment & lacks `DB::transaction`). |
| **GST accounting** | | **X** | | Calculates line GST and posts balanced `GST Input Tax Credit (Receivable)` / `GST Output Tax Liability (Payable)`, **but** does not split CGST/SGST/IGST or re-proportion tax on header-level bill discounts. |
| **Internal stock requests** | **X** | | | Full create/approve/reject/dispatch pipeline with SoD & branch/department authority (`InventoryService`). |
| **Department-wise inventory** | **X** | | | Centralized vs. multi-location branch & department configuration with independent `(godown_id, item_id, batch_no)` stock (`StockBatch`). |
| **Interdepartmental transfers** | **X** | | | Two-step in-transit dispatch, multi-receipt partial receiving, quarantine, discrepancy resolution, physical disposal tracking & restrictive FKs. |
| **Batch traceability** | | **X** | | Strong within Inventory & Transfers (`batch_no`, `cost_price`, `expiry_date`, `stock_movements`); broken across `GRN -> Bill` and `Raw Batch -> FG Batch` genealogy. |
| **Daily Operations templates** | | **X** | | `industry_process_templates` (46 seeded rows) populate `process_name` text only; no CRUD UI, no BOM inputs/outputs, no standard yields. |
| **Multi-stage manufacturing** | | **X** | | Multiple `DailyOperation` runs + intermediate Items work operationally, **but** dormant `boms`/`production_orders` are unwired and Stage 2 double-counts GL `Finished Goods Inventory`. |
| **Intermediate inventory / WIP** | | | **X** | No `Work-in-Progress Inventory` posting (`AccountingService` defines ledger name only); intermediate goods must be standard `Item` SKUs. |
| **Same-department packing** | **X** *(single-run)* / **Partially** *(multi-op)* | **X** | | Single op (`Whole Chilli + Pouches -> Packets`) works cleanly; multi-op intermediate flow hits GL misclassification & zero UI output cost. |
| **Separate-department packing** | | **X** | | Godown transfers & batch balances work fully, **but** zero UI output `unit_cost`, no automated intermediate WIP accounting, and no FG genealogy link. |
| **Actual material consumption** | **X** | | | `daily_operation_materials.consumed_quantity` deducts actual stock via `recordOutward()` with `lockForUpdate()`. |
| **Wastage reconciliation** | | **X** | | `DailyOperationWastage` classifies loss types and deducts `estimated_cost` from capitalized FG GL, **but** no mass-balance validation, no stock recovery of `recoverable_quantity`, and no quarantine for `rejected_quantity`. |
| **Labour allocation** | **X** | | | Employee participation per operation (`salaried`, `daily_wage`, `hourly`, `piece_rate`, `contract`) with hours & units completed. |
| **Labour costing** | | **X** | | Service calculates operation wage and Payroll settles `Manufacturing Labor Payable` for salaried staff, **but** monthly `PayrollController::generate()` ignores piece-rate/hourly DailyOp wages and Attendance is disconnected. |
| **Manufacturing cost calculation** | | **X** | | Backend computes `material + labor + overhead - scrap`, **but** UI lacks overhead inputs & output `unit_cost` fields, and service never divides cost onto output `StockBatch.cost_price`. |
| **Finished goods batch creation** | | **X** | | Creates active `StockBatch` on approval (`stock_posted`), **but** web-created FG batches get `cost_price = 0.00` and lack `expiry_date` input fields. |
| **Manufacturing accounting** | | **X** | | Single-stage balanced voucher posts cleanly, **but** conflicts with `Purchase Account` Expense debits on purchase and lacks WIP & Sales COGS journals. |
| **Production reports** | | **X** | | Location Stock, Movement Ledger, Material Consumption & Daily Operations Executive Report exist; missing WIP, Batch Profitability, Yield Variance & COGM reports. |
| **End-to-end batch traceability** | | **X** | | Broken between `PurchaseEntry <-> GRN` and between multi-stage `DailyOperation` input and output batches. |

---

## Section 17: Direct Answers to the 12 Core Questions

1. **Is our existing Daily Operations module a complete manufacturing execution system (MES), or primarily an operational activity recording module?**  
   **Primarily a costed operational activity & single-stage stock-conversion recording module.** While it supports approvals, stock outward/inward, and double-entry capitalization, it lacks live `ProductionOrder` scheduling, `BOM` explosion, multi-stage routing, WIP tracking, mass-balance validation, and UI output unit-cost allocation.
2. **Does it automatically update inventory when production is completed?**  
   **Yes — upon approval (`department_head_approved` or `admin_approved`),** `DailyOperationService::postOperationStock()` atomically consumes `materials[].consumed_quantity` via `recordOutward()` and creates/adds `outputs[].produced_quantity` via `recordInward()`.
3. **Does it calculate actual material consumption?**  
   **No automatic consumption formula.** Users manually enter `consumed_quantity`; the system multiplies it by `StockBatch.cost_price` to calculate `total_material_cost`.
4. **Does it calculate and record wastage?**  
   **Recorded manually, not calculated.** Wastage rows store user-typed quantities and `estimated_cost`; there is no automatic `Input - Output = Loss` calculation or yield variance check.
5. **Does it calculate complete manufacturing costs?**  
   **Partially (backend header only).** The service computes `total_material_cost + total_labor_cost + total_overhead_cost` on `DailyOperation`, **but** the Blade creation form omits Overheads inputs altogether and does not calculate per-unit finished goods cost.
6. **Does it capitalize manufacturing costs into finished goods inventory?**  
   **In General Ledger: Yes (single-stage). In Physical Stock Batches from UI: No!** `postOperationStock()` debits `Finished Goods Inventory` GL for `totalIncurred - wasteCost`, **but** passes manual `$out->unit_cost` (`0.00` from the web UI!) into `StockBatch.cost_price`.
7. **Does it automatically generate manufacturing accounting journals?**  
   **Yes, one combined capitalization voucher per approved `DailyOperation` (`postOperationStock()`), plus full reversal vouchers (`reverseOperation()`).**
8. **Can it handle intermediate products and Work in Progress (WIP)?**  
   **Physically via workaround, financially No.** You can define an intermediate SKU (`Loose Chilli Powder`) as a normal `Item`, but there is no `Work-in-Progress Inventory` GL flow — running Stage 2 credits `Raw Materials Inventory` again and debits `Finished Goods Inventory` a second time.
9. **Can the same production process operate across multiple departments?**  
   **Yes, operationally,** by configuring each department's stock location (`Stock Mode Config`), transferring batches between departments (`StockRequest` -> `StockTransfer`), and recording one `DailyOperation` per stage/department.
10. **Can packing happen in the same department or another department?**  
    **Yes, both are configurable via `departments.maintains_stock` & `default_godown_id`.** Same-department works cleanly as 1 combined DailyOp (or 2 ops with careful manual GL awareness); separate-department works for physical stock & transfers, subject to the UI `unit_cost = 0` and WIP GL gaps.
11. **Can finished goods be traced back to their original raw material purchase batches?**  
    **Partially / Manually.** Using `stock_movements` + `daily_operations` + `stock_transfers`, you can trace `FG Batch -> Packing Op -> Intermediate Batch -> Grinding Op -> Raw Batch -> Purchase Bill -> Supplier` **if unique batch numbers were used at every stage**. Traceability breaks if `'DEFAULT'` batches are mixed, if an op outputs multiple items, or at **`Purchase Bill -> GRN`** (which is never linked).
12. **Are Purchase, Inventory, Manufacturing, and Accounting properly integrated?**  
    **Each module is transactional and double-entry balanced internally, but end-to-end financial alignment is inconsistent** because Purchase Bills use Periodic Expense accounting (`Purchase Account`), Opening Stock / Adjustments use `Stock on Hand` (`Assets`), Manufacturing uses Perpetual `Raw Materials Inventory` / `Finished Goods Inventory` (`Assets`), and Sales Invoices omit COGS altogether.

---

## Section 18: Detailed Gap Analysis & Prioritized Recommendations *(Audit Only — Do Not Implement Yet)*

### 1. Verified Existing Capabilities
- Atomic DB-transacted `PurchaseEntry` inward stock + landed cost allocation + balanced AP/GST voucher + bill edit reversal (`PurchaseController`).
- Multi-branch (`centralized` vs `multiple_locations`), multi-department configurable stock locations (`InventoryService`).
- Audited two-step Internal Stock Requests & Transfers with in-transit tracking, partial receipts, quarantine isolation, separated financial write-off vs. physical disposal, restrictive FKs, and concurrency row locking (`InventoryService`).
- Atomic `DailyOperation` approval, stock consumption/production, reversal guards (period lock & unconsumed output validation), and Payroll direct-labor settlement anti-double-counting (`DailyOperationService`, `PayrollController`).

### 2. Partially Implemented & Missing Capabilities
- `GRN -> PurchaseEntry` 3-way match (`goods_receipt_note_id`, `billed_qty`, PO completion status updates).
- `QualityCheck`, `Bom`/`BomItem`, `ProductionOrder`, `PaymentAllocation` workflows (schema & models exist; 0 runtime wiring).
- Overheads UI & auto-calculation of finished goods `unit_cost` (`(Mat + Labor + Overhead - AbnormalScrap) / GoodQty`).
- Intermediate / WIP inventory accounting (`Work-in-Progress Inventory`), CGST/SGST/IGST split, piece-rate/hourly payroll aggregation, Sales COGS posting, and FG-to-Raw batch genealogy.

### 3. Critical Financial, Inventory & Duplicate Risks Identified
1. **GL vs. Stock Reconciliation Drift:** Purchase Bills debit Expense (`Purchase Account`), DailyOps credit `Raw Materials Inventory` and debit `Finished Goods Inventory` while web FG `StockBatch.cost_price = 0.00`, and Sales never credits Inventory Asset — causing persistent variance in `Inventory Reconciliation` (`reports/inventory/reconciliation`).
2. **Stale `Supplier Outstanding` Report:** `ReportController::supplierOutstanding()` filters `suppliers.current_balance > 0`, which is never updated after supplier creation (`ledgers.current_balance` is updated instead).
3. **Supplier Payment Risks (`PurchaseController::paymentStore`):** Missing `DB::transaction()`, missing `payment_amount <= balance_amount` validation, and missing duplicate `transaction_reference` guard.
4. **Silent Accounting Skip on Purchase/Sales:** If `$supplier->ledger` is null, `PurchaseController::entryStore()` still creates the `PurchaseEntry` and inward stock without posting a Journal Entry (`if ($supplier && $supplier->ledger)`).
5. **Two-Step Transit Bypass in Daily Operations:** Section 6 (`distributions[]`) creates an auto-`completed` `StockTransfer`, bypassing `in_transit` and destination physical receipt verification.
6. **Silent Overwrite of `StockBatch.cost_price`:** Receiving two different Purchase Bills into the same `(godown_id, item_id, batch_no)` overwrites the earlier batch cost rather than averaging or enforcing unique batch numbers.

### 4. Prioritized Improvement Roadmap

#### A. Critical Financial & Inventory Correctness
1. Standardize accounting model across all modules: either route Purchases & Purchase Returns through `Stock on Hand` / `Raw Materials Inventory` (`Assets`) and post COGS on Sales (`SalesController::invoiceStore`), or convert Inventory Reconciliation to account for Periodic Purchases (`Purchase Account`).
2. Fix `ReportController::supplierOutstanding()` to read live `ledgers.current_balance` (or sum unpaid `PurchaseEntry.balance_amount`).
3. Wrap `PurchaseController::paymentStore()` in `DB::transaction()`, enforce `payment_amount <= balance_amount` (or explicit advance flag), and enforce unique supplier invoice / payment reference checks.
4. Make `$supplier->ledger` mandatory (auto-provision if missing) before posting `PurchaseEntry`.

#### B. Manufacturing Workflow Improvements
1. Expose `ManufacturingOverheadAllocation` and `expiry_date` / calculated `unit_cost` in `daily_operations/create.blade.php` (configurable per company/industry).
2. Wire `IndustryProcessTemplate` -> `Bom` / `ProductionOrder` -> `DailyOperation` so any business can define reusable multi-stage recipes (expected inputs, standard yields, normal loss tolerances) without hardcoding specific products.
3. Optional toggle or routing of `DailyOperation` Distributions through two-step `in_transit` transfers when moving FG to external warehouses/branches.
4. Wire `QualityCheck` to both GRN (`pending_qc` -> `accepted` / `rejected`) and Production Output (`DailyOperationOutput.quality_status`).

#### C. Costing & Accounting Improvements
1. Auto-compute Output `unit_cost` inside `DailyOperationService::postOperationStock()` using configurable cost allocation across co-outputs (`(material + labor + overhead - abnormal_scrap) / net_produced_qty`) so `StockBatch.cost_price` matches GL `Finished Goods Inventory`.
2. Distinguish **Intermediate/WIP** operations vs. **Final FG** operations in `DailyOperation` so intermediate outputs post to `Work-in-Progress Inventory` (`inventory_type = 'wip'`) and subsequent stages consume from `Work-in-Progress Inventory` rather than double-crediting `Raw Materials Inventory`.
3. Aggregate `piece_rate` and `hourly` earnings from posted `DailyOperationEmployee` records into `PayrollController::generate()` alongside Attendance & Overtime.
4. Add CGST/SGST/IGST split ledgers based on Company vs. Supplier/Customer state GSTIN rules.

#### D. Reporting & Traceability Improvements
1. Wire `PurchaseController::entryCreate()` / `entryStore()` to select unbilled GRNs (`goods_receipt_note_id`) with `billed_quantity` tracking and 3-way variance checks (`PO == GRN == Bill`), or cleanly decouple GRN-based stock inward from Bill-based accrual (`GRN/IR Clearing`).
2. Add a lightweight batch genealogy link (`stock_batch_lineage`: `output_batch_id`, `input_batch_id`, `daily_operation_id`, `consumed_qty`) plus `source_reference` metadata on `stock_batches` for 1-click forward/backward recall tracing.
3. Build **Yield Variance & Wastage Breakdown**, **WIP Valuation**, **Cost of Goods Manufactured (COGM)**, and **Batch-wise Margin** reports inside the `ERP Reports` module.
