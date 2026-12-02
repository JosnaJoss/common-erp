# Common ERP – Manufacturing Wastage, Labour, Costing & Accounting Audit

**Audit Type:** Read-Only Source-Code & Ledger Posting Audit  
**Date:** 2026-12-02  
**Primary Source Files:** [`DailyOperationService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php), [`DailyOperationController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php), [`PayrollController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PayrollController.php), [`AccountingService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/AccountingService.php), [`ReportController.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php)

---

## Section 8: Wastage Recording & Material Reconciliation

### 8.1 How Each Loss Type Works in Existing Code (500 KG Whole Chilli Example)
1. **Actual Consumption (`daily_operation_materials.consumed_quantity`):**
   - Users enter `opening_quantity`, `consumed_quantity`, `returned_quantity`, and `wastage_quantity` per material row in [`create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L406-L417).
   - **CRITICAL CHECK:** Only `consumed_quantity` triggers [`InventoryService::recordOutward()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L137) inside [`DailyOperationService::postOperationStock()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L351-L364)! `returned_quantity` and `wastage_quantity` on `daily_operation_materials` are **informational-only fields** — they do **not** return stock to store or adjust `stock_batches`.
2. **Cleaning Loss, Grinding Loss, Moisture Loss & Packing Rejection (`daily_operation_wastages`):**
   - Section 5 (`wastages[]`) captures `wastage_name`, `quantity`, `unit`, `estimated_cost`, `recoverable_quantity`, `reason`, and **`wastage_type`**:
     - `process_loss` (use for Cleaning Loss / Moisture evaporation)
     - `scrap_trimming` (use for Stems / Sweeping / Reusable leftovers)
     - `spillage` (use for Grinding / Packing spillage)
     - `burnt_defective` (use for Burnt chilli / QC rejections)
     - `packaging_damage` (use for torn 500g pouches/cartons)
     - `handling_loss`, `other`
3. **Reusable By-Products & Rejected Outputs:**
   - `daily_operation_wastages.recoverable_quantity` and `daily_operation_outputs.rejected_quantity` are **recorded as columns only**:
     - `postOperationStock()` does **not** add `recoverable_quantity` back into a `StockBatch` (to stock a recoverable by-product, you must add a second row in `outputs[]`).
     - `postOperationStock()` adds only `produced_quantity` to `stock_batches` ([line 373](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L373)); `rejected_quantity` does **not** create a `quarantined` `StockBatch` (unlike transfer discrepancy receipts).
4. **Approval, Stock Reduction & Adjustment Entries:**
   - Wastage records save inside `DailyOperation` and follow `DailyOperation`'s approval workflow (`draft` -> `submitted` -> `department_head_approved` / `admin_approved`).
   - Wastage **does NOT automatically reduce `stock_batches`** or generate `StockAdjustment` entries (`stock_adjustments` table stays untouched). Instead, the raw material stock must already be included inside `materials[].consumed_quantity`, and `wastages[].estimated_cost` only splits the GL capitalization credit away from `Finished Goods Inventory` into `Production Scrap & Wastage` (`Expenses`).
5. **Expected vs. Actual Reconciliation:** No automated formula validates `Consumed == Produced + Wastage + Returned`, nor compares actual yield against a BOM/standard yield. Users must reconcile manually.

### Sample Chilli Powder Material Reconciliation Table (500 KG Input)

| Category / Loss Classification | Physical Qty (KG) | ERP Accounting / ERP Table Representation | Stock & Cost Impact |
| --- | ---: | --- | --- |
| **Gross Raw Material Consumed** | `500.000 KG` | `daily_operation_materials.consumed_quantity = 500` | Deducts `500 KG` from Raw Chilli `StockBatch`. |
| **Normal Process Loss — Cleaning (Stems/Dust)** | `4.000 KG` | `wastages[]` (`wastage_type = 'process_loss'`, `estimated_cost = ₹0` if absorbed into normal FG cost) | Recorded for operational tracking; normal cost stays absorbed in good output. |
| **Normal Process Loss — Drying / Moisture Loss** | `3.500 KG` | `wastages[]` (`wastage_type = 'process_loss'`, `estimated_cost = ₹0`) | Weight shrinkage during roasting/grinding; cost absorbed in good packets. |
| **Abnormal Loss — Burnt / Packing Spillage** | `1.500 KG` | `wastages[]` (`wastage_type = 'burnt_defective'` / `'spillage'`, `estimated_cost = ₹300`) | Expensed to GL **`Production Scrap & Wastage`** (`₹300` excluded from FG capitalization). |
| **Reusable By-Product / Sweepings** | `1.000 KG` | Record `recoverable_quantity = 1` **AND** add 2nd row in `outputs[]` (`Chilli Dust By-Product`) if tracked in stock | Without a 2nd `outputs[]` row, `recoverable_quantity` does not enter `stock_batches`! |
| **Net Good Finished Output** | `490.000 KG` (`980 × 500g`) | `daily_operation_outputs.produced_quantity = 980 PKT` | Credited into FG Warehouse `StockBatch` (`980 PKT`). |
| **Unexplained Variance** | `0.000 KG` *(if balanced)* | Must be investigated via physical count / `inventory.adjustments` (`Inventory Shortage & Loss`) if physical floor stock differs. | Adjusts `stock_batches` + GL `Stock on Hand` vs `Inventory Shortage & Loss`. |

---

## Section 9: Employee Labour Allocation Audit

1. **Department Assignment (`staff.department_id`):** Staff belong to departments; [`DailyOperationController::getDepartmentStaff()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php#L344-L367) provides AJAX lookup of department staff, head, and supervisor.
2. **Operation-Level Allocation (`daily_operation_employees`):** **Fully supported.** Each `DailyOperation` accepts multiple employees with `employment_type`, `hours_worked`, `units_completed`, and `rate_per_unit`.
3. **Attendance & Working Hours Connection:** **Not connected.** `Attendance` (`staff/attendance`) and `DailyOperationEmployee.hours_worked` are **completely independent**. Logging `8` hours in Daily Operations does not mark daily attendance, and marking attendance absent/half-day does not block Daily Operation entry.
4. **Supported Wage Types (`DailyOperationService::calculateEmployeeWage` [lines 690-722](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L690-L722)):**
   - `piece_rate`: `units_completed * rate_per_unit` (fallback `staff.piece_rate`)
   - `hourly`: `hours_worked * rate_per_unit` (fallback `staff.hourly_rate`)
   - `daily_wage`: `hours_worked >= 8 ? staff.salary_amount : (staff.salary_amount / 8) * hours_worked`
   - `salaried` *(and fallback `contract`)*: `(staff.salary_amount / 26 / 8) * hours_worked`
5. **Overtime Calculation:** `AttendanceController::overtimeStore()` stores approved `Overtime` (`overtime_hours * overtime_rate`), which [`PayrollController::generate()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PayrollController.php#L125-L129) sums into monthly payroll `overtime_amount`. Overtime is **not** automatically added to `DailyOperation.total_labor_cost`.
6. **Can Labour Cost Be Double-Counted Between Manufacturing & Payroll?**
   - **Protected for Salaried Staff, Incomplete for Piece-Rate/Hourly Staff!**
   - Look at [`PayrollController::disburseSinglePayroll()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PayrollController.php#L365-L410):
     - Daily Operation posts `Manufacturing Labor Payable Cr` (`Liabilities`).
     - When Monthly Payroll is paid, `PayrollController` queries `DailyOperationEmployee` wages earned on `stock_posted = true` ops in that `salary_month`, debits **`Manufacturing Labor Payable`** up to `min(totalSalaryExpenditure, mfgAccruedWage)`, and debits **`Salaries & Staff Wages`** (Expense) only for the unallocated balance!
     - **Gap:** `PayrollController::generate()` computes `gross_salary = basic_salary + hra + other_allowances + overtime_amount`. It does **NOT** add `piece_rate` or `hourly` earnings from `DailyOperationEmployee` to payroll net pay! Also, if a salaried worker's Daily Operations accrued wage exceeds `totalSalaryExpenditure`, the leftover credit remains sitting in `Manufacturing Labor Payable`.

### Illustrative Labour Example (Hypothetical Rates vs. System Behavior)
*Hypothetical:* 2 workers in Grinding (`hourly` @ ₹100/hr × 6 hrs = ₹1,200) and 2 workers in Packing (`piece_rate` @ ₹1.50/pkt × 980 pkts = ₹1,470 -> wait: `DailyOperationEmployee` stores `units_completed` per worker row, e.g. 490 pkts each × ₹1.50 = ₹1,470).
- **Actual System Behavior:** `DailyOperationService` correctly computes ₹1,200 (Grinding) + ₹1,470 (Packing) into `total_labor_cost` and posts `Manufacturing Labor Payable Cr`. **However**, monthly `PayrollController::generate()` will pay ₹0 unless those workers also have `basic_salary` configured on `staff`, because payroll generation ignores `DailyOperationEmployee.wage_earned`!

---

## Section 10: Complete Manufacturing Cost Calculation

Assuming `500 KG` Whole Chilli @ `₹200/KG` = `₹1,00,000`, Packaging (980 pouches + cartons) = `₹4,900`, Cleaning Labor = `₹800`, Grinding Labor = `₹1,200`, Packing Labor = `₹1,470`, Electricity = `₹600`, Machine Maint = `₹300`, Abnormal Burnt Scrap = `₹300`.

### Illustrative Complete Cost Calculation
- Raw Material + Packaging = ₹1,00,000 + ₹4,900 = **₹1,04,900**
- Direct Labor (Cleaning + Grinding + Packing) = ₹800 + ₹1,200 + ₹1,470 = **₹3,470**
- Overheads (Electricity + Machine Maint) = ₹600 + ₹300 = **₹900**
- Total Manufacturing Incurred = **₹1,09,270**
- Less Abnormal Scrap/Wastage (`Production Scrap & Wastage` Expense) = **-₹300**
- Net Capitalized Cost of 980 Good Packets = **₹1,08,970** -> **Cost per 500g Packet = ₹111.19** (`108,970 / 980`)

### What Existing Code Actually Computes vs. What Is Missing

| Cost Component | Status in Code | Exact Implementation Behavior |
|---|---|---|
| **1. Raw Material Cost** | **Calculated by Service** | Reads `unit_cost` or looks up `StockBatch.cost_price` (`DailyOperationService:96-104`). |
| **2–4. Cleaning / Grinding / Packing Labour** | **Calculated by Service** | `calculateEmployeeWage()` totals participating employee rows into `total_labor_cost`. |
| **5. Packaging Material Cost** | **Calculated if entered as Materials** | Treated as additional `daily_operation_materials[]` items (`recordOutward` + `total_material_cost`). |
| **6–8. Electricity, Machine & Overheads** | **Backend Only (Missing in Blade UI!)** | `DailyOperationService` accepts `$overheads[]` (`electricity`, `machinery_maintenance`, etc.) and writes `manufacturing_overhead_allocations`, **but [`daily_operations/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php) has ZERO form fields for `overheads[]`!** Live count in `common_erp`: `0` rows. |
| **9. Normal Wastage Cost** | **Implicitly Absorbed (If `estimated_cost = 0`)** | No automatic normal vs. abnormal classification; normal yield shrinkage stays in `fgValue` only if user leaves `wastages[].estimated_cost = 0`. |
| **10. Abnormal Wastage Treatment** | **Manual Entry (`estimated_cost`)** | User must manually type `estimated_cost`; service subtracts it from `fgValue = totalIncurred - wasteCost` and debits `Production Scrap & Wastage`. |
| **Unit Cost Per Finished Packet (`₹111.19`)** | **NOT CALCULATED!** | **CRITICAL GAP:** `DailyOperationService` computes total `$fgValue` (`₹1,08,970`) for GL posting, **but NEVER divides `$fgValue / produced_quantity` to populate `DailyOperationOutput.unit_cost` or `StockBatch.cost_price`!** Because `create.blade.php` also omits output `unit_cost`, web-created finished batches are stored with **`cost_price = 0.00`**! |

---

## Section 12: Manufacturing Accounting Integration Verification

Inspection of [`DailyOperationService::postOperationStock()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L436-L565):

### What Happens for Each Conceptual Manufacturing Event

1. **Raw Material Issue to Production (`Dr Work in Progress / Cr Raw Material Inventory`):**
   - **NOT implemented as a WIP stage.** No `Work-in-Progress Inventory` journal is created when transferring materials to production or issuing to floor. Instead, all GL movement occurs in **one combined voucher** at `postOperationStock()` approval!
2. **Additional Manufacturing Costs (`Dr WIP / Cr Labor Payable / Expense`):**
   - Combined inside the single completion voucher by crediting:
     - `Manufacturing Labor Payable` (`Current Liabilities`) for `total_labor_cost`
     - `Manufacturing Overhead Absorbed` (`Direct Expenses & Purchases`) for `total_overhead_cost` *(Note: ignores `ManufacturingOverheadAllocation.expense_ledger_id`!)*
3. **Finished Goods Completion (`Dr Finished Goods Inventory / Cr WIP`):**
   - Actually posts a single combined voucher:
     - **Debit:** `Finished Goods Inventory` (`Assets`) = `$totalIncurred - $wasteCost`
     - **Debit:** `Production Scrap & Wastage` (`Expenses`) = `$wasteCost` *(if > 0)*
     - **Credit:** `Raw Materials Inventory` (`Assets`) = `$matCost`
     - **Credit:** `Manufacturing Labor Payable` (`Liabilities`) = `$laborCost`
     - **Credit:** `Manufacturing Overhead Absorbed` (`Expenses`) = `$overheadCost`
4. **Reversal & Duplicate Protection:**
   - **Duplicate prevention:** Uses `lockForUpdate()` on `DailyOperation` and returns immediately if `$op->stock_posted` is already `true` ([line 341-344](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L341-L344)).
   - **Reversal (`reverseOperation`):** Validates Financial Year is not closed, confirms downstream output batch still has `>= produced_quantity` unconsumed, reverses output & input stock via `recordOutward`/`recordInward`, creates a balanced reversing `JournalEntry` (`DailyOperationReversal`), and marks original JV `is_reversed = true`.

### Does Inventory Valuation Reconcile with the General Ledger? — **NO (3 Verified Breaks)**
1. **Purchase Bill vs. Manufacturing GL Disconnection:** Buying raw chillies debits **`Purchase Account` (`Expenses`)** instead of **`Raw Materials Inventory` (`Assets`)**, yet manufacturing credits **`Raw Materials Inventory` (`Assets`)** — driving `Raw Materials Inventory` negative and causing `inventoryReconciliation()` to mismatch by the full purchase amount!
2. **UI Output `unit_cost = 0` Disconnection:** `postOperationStock()` debits `Finished Goods Inventory` (`Assets`) for `fgValue` (e.g., ₹1,08,970), **but** creates the finished `StockBatch` with `unit_cost = 0.00` when saved from the web form! So GL Asset increases by ₹1,08,970 while `SUM(stock_batches.quantity * cost_price)` increases by ₹0!
3. **Sales Invoice Missing COGS:** [`SalesController::invoiceStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php#L330-L349) reduces `StockBatch.quantity` on sale **without** crediting `Finished Goods Inventory` or `Stock on Hand` in the GL — leaving GL Asset overstated after every sale!
