# Common ERP – Complete Manufacturing & Department Inventory Workflow Guide
## End-to-End Traceability Using the Chilli Powder 500g (500 KG) Example

**Audit Type:** Read-Only Technical & Operational Analysis  
**Date:** 2026-12-02  
**Example Scenario:** Whole Dried Red Chilli (**500 KG**) -> **980 packets × 500g** of **Chilli Powder 500g** (**490 KG** output + **10 KG** difference)

---

## Section 3: How Common ERP Handles the Complete Chilli Powder Process Today

In the current codebase, manufacturing from raw material procurement through warehouse finished goods spans **three separate modules** that operate reliably individually, with specific manual handoffs between them:
1. **Procurement ([`PurchaseController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php)):** Buys Whole Dried Red Chilli via Purchase Bill into `Main Raw Material Store` godown, creating a `StockBatch` (e.g., `CHILLI-B01`, `500.000 KG`, `cost_price = ₹200/KG`).
2. **Internal Stock Movement ([`InventoryController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php), [`InventoryService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php)):** Manages centralized vs. multi-location department stock, internal stock requests, batch-wise transfers, in-transit tracking, partial receipts, and transit discrepancies.
3. **Production Execution ([`DailyOperationController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php), [`DailyOperationService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php)):** Records operational runs per department (employees, consumed materials, produced outputs, wastages, distributions) and posts inventory consumption/output + a single-stage GL capitalization voucher on approval.

### Clarifying the 10 KG Material Difference (500 KG Issued vs. 490 KG Output)
The 10 KG difference between `500 KG` whole dried red chilli issued and `490 KG` (980 × 500g packets) finished chilli powder **must not be treated as a single generic "wastage" bucket**:
- **Cleaning Loss** (e.g., 4 KG stems, dust, stones removed during sorting) -> Normal process loss / cleaning rejection.
- **Moisture / Roasting / Grinding Loss** (e.g., 3.5 KG evaporation and micro-dust during drying & milling) -> Normal process evaporation/grinding loss.
- **Packing Spillage / Torn Pouches** (e.g., 1 KG spilled powder / damaged packets) -> Packing loss (`packaging_damage` / `spillage`).
- **Rejected Finish / Sweepings** (e.g., 1.5 KG sub-standard batch or recoverable sweepings for animal feed/oleoresin extraction) -> Rejected output or recoverable by-product.
- **How ERP actually stores this:** In [`DailyOperationController::store()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php#L125-L171), there is **no automatic mass-balance equation** checking `Input KG == Output KG + Wastage KG`. Users record `consumed_quantity = 500` in Materials, `produced_quantity = 980` (or `490 KG`) in Outputs, and manually itemize losses into `wastages[]` rows (`wastage_type`: `process_loss`, `scrap_trimming`, `spillage`, `burnt_defective`, `packaging_damage`, `handling_loss`, `other`, plus `recoverable_quantity` and `estimated_cost`).

---

## Section 4: Department & Internal Inventory Architecture

In [`Stock Management -> Stock Mode Config`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/inventory/configuration.blade.php), each Branch and Department is configurable:
- **Branch Mode (`branches.stock_mode`):**
  - `centralized`: Departments consume directly from the branch's `central_godown_id` without internal transfers.
  - `multiple_locations`: Departments can maintain independent stock locations (`departments.maintains_stock = true` + `default_godown_id`) or remain non-stock-holding (`maintains_stock = false` + `source_godown_id`).
- **Example 5-Department Setup:**
  1. `Raw Material Store` -> `maintains_stock = true`, Godown: `RM Store`
  2. `Cleaning Department` -> `maintains_stock = true` (or `false` if drawing from RM Store directly), Godown: `Cleaning Bay`
  3. `Grinding Department` -> `maintains_stock = true`, Godown: `Grinding Mill Stock`
  4. `Packing Department` -> `maintains_stock = true`, Godown: `Packing Floor Stock`
  5. `Finished Goods Warehouse` -> `maintains_stock = true`, Godown: `FG Main Warehouse`

### 4.1 Internal Stock Request
- **Screen & Route:** `Inventory & Warehousing -> Internal Stock Requests` -> `GET /inventory/requests/create` (`inventory.requests.create` -> [`InventoryController::requestCreate()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php)).
- **How quantities are entered:** Selecting `From Department` (requester), target `Source Godown`, priority (`low`/`normal`/`high`/`urgent`), needed-by date, items, and `requested_qty`. (Supports `Item Request` and `Item Return Request`).
- **Approval / Rejection:** Calls [`InventoryService::approveStockRequest()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L538) or `rejectStockRequest()` (`permission:requests,approve`).
  - **Enforced controls:** Separation of Duties blocks the request creator (`requested_by`) from approving/rejecting; company and source branch/department authority are verified via [`authorizeInventoryActor()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L2219); rejection requires a mandatory reason.
  - **Stock Check on Approval:** Wait — verified in `approveStockRequest()` ([lines 538-609](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L538-L609)): stock availability is **NOT** blocked during request approval (only validated against `approved_qty <= requested_qty`); **physical available batch stock is strictly checked and locked during Dispatch (`dispatchStockRequest()`)**.
- **Link to Production Order / Daily Operation:** **No foreign-key link exists.** `stock_requests` does not link to `production_orders` or `daily_operations`.

### 4.2 Internal Stock Dispatch and Receipt
- **Dispatch (`POST /inventory/requests/{id}/dispatch` -> `InventoryService::dispatchStockRequest`):**
  1. Source warehouse operator selects specific `active` batches (`StockBatch.status === 'active'`) and quantities up to remaining approved qty (`qty <= remaining` and `qty <= batch.quantity`).
  2. Creates `StockTransfer` (`status = 'in_transit'`) + `StockTransferItem` (`in_transit_qty = dispatchQty`).
  3. Immediately deducts `batch.quantity` from source godown via `recordOutward()` (`movement_type = 'outward'`, `reference_type = 'StockTransfer'`).
  4. Destination stock is **NOT** added yet — goods stay in `in_transit_qty`.
- **Two-Step Receipt (`GET/POST /inventory/transfers/{id}/receipt` -> `InventoryService::receiveTransferWithDiscrepancies`):**
  - Yes, dispatch and receipt are strictly separated (non-super-admin dispatchers are blocked from confirming receipt of their own dispatch via SoD).
  - Supports **partial receipts** (multiple `StockTransferReceipt` records against one transfer), **shortages** (`shortage_qty`), and **damaged goods** (`damaged_qty`).
  - **Good accepted qty (`received_good_qty`):** Added via `recordInward()` into an **`active`** `StockBatch` at destination godown preserving source batch cost and expiry date.
  - **Damaged qty (`damaged_qty`):** Quarantined via `recordInward(..., 'QUARAN-' . $batchNo)` into a **`quarantined`** `StockBatch` (cost preserved until financial write-off sets `cost_price = 0`, physical qty preserved until `confirmPhysicalDisposal()`, blocked from normal outward/production use).
  - **Shortage & Damaged Discrepancy Resolution:** Creates `StockDiscrepancy` (`open` -> `under_investigation` -> `pending_approval` -> write-off / replacement dispatch / separate delivery / cancellation with mandatory disposition).
- **Separate Balances & Audit Trail:** Both departments maintain independent `stock_batches` per `godown_id`, and `stock_movements` + `stock_transfer_receipts` + `stock_discrepancy_approvals` preserve the full history.

### 4.3 Raw Material Batch Selection and Traceability (500 KG Whole Chilli)
- **Dispatch Selection:** On Request Dispatch (`requests/dispatch.blade.php`), users **manually choose** which active batch(es) to issue (`batch_id` + `quantity`), filtered to `status = 'active'` and `quantity > 0`. If dispatch uses FIFO order in legacy `transferStock()`, or `recordOutward()` with `'DEFAULT'`, `recordOutward()` automatically selects active batches ordered by `expiry_date` ascending (nulls last), then `id` ascending (FIFO).
- **Splitting across batches:** Supported in `dispatchStockRequest()` by supplying multiple dispatch lines referencing different batches (e.g., 300 KG from `CHILLI-B01` + 200 KG from `CHILLI-B02`).
- **Batch number preservation during internal transfer:** [`receiveTransferWithDiscrepancies()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L787) preserves the exact `batch_no`, `cost_price`, and `expiry_date` from the dispatched `StockBatch` into the destination godown's `StockBatch`.
- **Can Finished Goods be traced back to original supplier & raw batch?** **No automated foreign key link exists.** See Section 14 below.

---

## Section 5: Daily Operations Template Configuration

1. **Exact Screen / Database Table:**
   - Table: `industry_process_templates` ([`2024_01_02_000002_create_daily_operations_tables.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/database/migrations/2024_01_02_000002_create_daily_operations_tables.php#L12-L25), 46 rows seeded across 12 industries).
   - **Important:** There is **no UI screen or route** to create, edit, or delete `industry_process_templates`! They are seeded only and read as a dropdown inside [`daily_operations/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L59-L70).
2. **What templates actually store:** Only `industry_type`, `department_name`, `process_name`, `process_code`, `description`, `default_uom`, `requires_qc`, `display_order`, `status`.
3. **What templates DO NOT configure:**
   - They do **not** link via FK to `departments` (only plain-text `department_name`).
   - They do **not** pre-configure raw material inputs, expected finished outputs, BOM ratios, intermediate products, multi-stage chains, expected labour hours/costs, or expected wastage/yield percentages.
   - Clicking a template in the UI only fills the single `#process_name` text input ([line 326](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L326)).
4. **Separate Dormant BOM Tables:** `boms` and `bom_items` (`2024_01_01_000011`) exist in the schema (`0` rows) to hold finished item + raw item quantities, **but have no controller, routes, services, or views**.
5. **Units of Measurement:**
   - While Purchase (`entryStore`) and Sales (`invoiceStore`) call [`UnitConversionService::convertToBaseQuantity()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/UnitConversionService.php#L15), **`DailyOperationController::store()` and `DailyOperationService` do NOT accept `unit_id` on materials or outputs!** All consumed and produced quantities in Daily Operations are assumed to be entered in the item's base unit (`KG` or `PKT`).
6. **Illustrative Chilli Powder Template Workaround (Today):** Users open `Operations & Production -> Daily Operations -> New Activity Entry`, pick a `Templates` item (or type `Cleaning`, `Grinding`, `Packing`), and manually add employee, material, output, and wastage rows per run.

---

## Section 6: Actual Production Execution (4-Stage Sequence)

Using the existing ERP screens cleanly requires recording **separate Daily Operation entries** (plus **Internal Stock Transfers** between independent department godowns):

| Stage | Dept | Screen Used | Input / Consumption | Output / Next Step | Actual vs Expected Comparison |
|---|---|---|---|---|---|
| **1. Cleaning** | Cleaning Dept | **New Activity Entry** (`/operations/create`) | `500 KG` Whole Dried Red Chilli (`item_id = Whole Chilli`, batch `CHILLI-B01`) from Cleaning Bay godown (transferred via `/inventory/requests`). | `496 KG` **Cleaned Chilli** (separate Item master record) into Cleaning Bay / Grinding godown (`batch_number = CLEAN-001`), plus `4 KG` in Wastage (`Cleaning Dust & Stems`). | **Manual:** `opening_quantity` vs `consumed_quantity` can be typed on materials, and `produced_quantity` recorded, **but** system does not store expected yield or auto-compare variance. |
| **2. Grinding** | Grinding Dept | **Internal Transfer** (`/inventory/requests` if separate godowns) -> **New Activity Entry** | `496 KG` Cleaned Chilli (`batch_no = CLEAN-001`). | `492 KG` **Loose Chilli Powder** (must exist as an Item master record) into Grinding/Packing godown (`batch_number = LOOSE-001`), plus `4 KG` Moisture & Grinding Dust wastage. | **Manual:** No automatic yield calculation or production order progress tracking. |
| **3. Packing** | Packing Dept | **New Activity Entry** (`/operations/create`) | `492 KG` Loose Chilli Powder (`LOOSE-001`) + `980 PCS` 500g Pouches + Cartons. | `980 PKT` **Chilli Powder 500g** (`FG001`) into Packing Bay / FG Warehouse + `2 KG` Spillage / `10` damaged pouches in Wastages (`packaging_damage`). | **Unit Gap:** `DailyOperationService` consumes `492 KG` and outputs `980 PKT` cleanly as separate Item SKUs, without converting KG to 500g packets automatically. |
| **4. Finished Goods Transfer** | Packing -> FG Store | **Section 6 Distribution** inside `/operations/create` **OR** Stock Transfer (`/inventory/requests`) | `980 PKT` (`FG001`) from Packing godown. | If entered in **Distributions** (`DailyOperationService::postOperationStock`), creates an **auto-completed** `StockTransfer` (`status = 'completed'`) moving `980 PKT` to `FG Main Warehouse` immediately without two-step receipt confirmation! For audited two-step transfer, omit Section 6 and use Internal Stock Request/Transfer. | Notice Distributions bypasses two-step transit receipt! |

*Important Caveat on Same-Day / Automated Posting:* By default in `create.blade.php` ([line 290](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L290)), `approval_status` defaults to `department_head_approved` ("Post Stock"), which calls `postOperationStock()` immediately on save. Approval can also be staged (`draft` -> `submitted` -> `approve`).

---

## Section 11: Finished Goods Batch Creation

1. **When created:** Created in `stock_batches` during `DailyOperationService::postOperationStock()` ([lines 367-382](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L367-L382)) when `approval_status` becomes `department_head_approved` or `admin_approved`.
2. **Which screen creates it:** `Operations & Production -> Daily Operations -> New Activity Entry` (upon immediate approval or later `Approve & Post Stock` on `daily_operations.show`).
3. **How batch number is generated:** UI JS pre-fills `'BAT-' + YYYYMMDD + '-' + random(100..999)` ([line 448](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L448)), editable by user (`FG001` etc.). Service fallback is `'BAT-Ymd-rand(100,999)'`.
4. **Recording `980` packets:** Recorded as `produced_quantity = 980.000` in `daily_operation_outputs` and added to `stock_batches.quantity` (assuming Item UOM for `Chilli Powder 500g` is `Packets`/`PCS`).
5. **Manufacturing date:** Stored on `daily_operation_outputs.production_date`, **not** copied to `stock_batches` (`stock_batches` stores `added_date`, not a dedicated `manufacturing_date`).
6. **Expiry dates:** Supported in DB/Service (`daily_operation_outputs.expiry_date` passed to `recordInward`), **but missing from `daily_operations/create.blade.php` form HTML/JS** (users cannot enter expiry date from the web UI).
7. **Complete manufacturing cost preservation on FG batch:** **GAP:** Although `DailyOperationService` computes `total_material_cost + total_labor_cost + total_overhead_cost` on the `DailyOperation` header and posts GL entries (`postOperationStock` lines 437-558), it passes **`(float)$out->unit_cost`** directly into `recordInward()` ([line 374](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L374)). Because `create.blade.php` has **no `unit_cost` input field** and `DailyOperationService` does **not** auto-calculate `$out->unit_cost = fgValue / produced_quantity`, web-created finished goods `StockBatch` rows get **`cost_price = 0.00`**!
8. **Link to production record:** Stored in `stock_movements` (`reference_type = 'DailyOperation'`, `reference_id = $op->id`, `reference_no = $op->operation_number`). `stock_batches` itself has no `daily_operation_id`.
9. **Link to intermediate & raw material batches:** Only linked indirectly because the same `daily_operation_id` owns both `daily_operation_materials` (which stores raw `batch_no`) and `daily_operation_outputs` (which stores output `batch_number`). Multiple operations reusing or co-producing items have no batch-parent table.
10. **Transfer to warehouse inventory:** Either `dest_godown_id` on Output points directly to FG Warehouse, or `distributions[]` creates a `StockTransfer` to FG Warehouse, or users create an Internal Stock Request / Transfer manually.

---

## Section 13: Manufacturing & Production Reports Audit

| # | Report Name | Sidebar / Route | Tables Used | Data Displayed & Filters | Accuracy & Implementation Status |
|---|---|---|---|---|---|
| 1 | **Location-Wise Stock** | `ERP Reports -> Location-Wise Stock` (`inventory.reports.location_stock`) | `stock_batches`, `godowns`, `items`, `departments` | Stock quantity & batch value grouped by Godown/Location; filters by Godown/Department/Item. | **Fully implemented** (reads live `stock_batches`). |
| 2 | **Internal Stock Movements / Transfers** | `Stock Management -> Stock Movement Ledger` (`inventory.movements`) & `inventory.reports.transfers` | `stock_movements`, `stock_transfers`, `stock_transfer_items` | Every inward, outward, transfer, adjustment, DailyOp movement; filter by transfer/date/item. | **Fully implemented.** |
| 3 | **Material Consumption Report** | `ERP Reports -> Material Consumption` (`inventory.reports.material_consumption`) | `daily_operation_materials`, `daily_operations`, `items`, `godowns` | Consumed qty, batch no, source godown, unit cost, total cost; filter by date/dept/item. | **Fully implemented** for recorded operations. |
| 4 | **Production Output & Daily Ops Executive Report** | `Daily Operations -> Daily Operations Report` (`reports.daily_operations.index`) | `daily_operations`, `daily_operation_employees`, `materials`, `outputs`, `wastages`, `distributions` | Op count, labor hrs/cost, material cost, produced qty, wastage cost, dept summaries, CSV export; filter by date, dept, branch, supervisor, status, process name. | **Fully implemented** for recorded operational headers. *(Does not include `total_overhead_cost` in executive summary cards in `DailyOperationReportController`!)* |
| 5 | **Production Wastage** | Inside `Daily Operations Report` (`reports.daily_operations.index`) | `daily_operation_wastages` | Summary `wastage_cost` per operation/department; granular types shown on individual Operation Show page. | **Partially implemented** (no standalone wastage-by-type / recovery / yield variance report). |
| 6 | **Labor Cost (Production)** | Inside `Daily Operations Report` (`total_labor_cost`, `hours_worked`) & `Payroll Register` | `daily_operation_employees`, `payrolls` | Shows total hours & labor cost per op; Payroll Register shows monthly salaries + settled mfg labor. | **Partially implemented** (no employee-by-operation or piece-rate vs hourly efficiency report). |
| 7 | **Manufacturing Cost Breakdown** | Operation Show page (`daily_operations.show`) only | `daily_operations`, child tables | Individual op shows material, labor, wastage cards; overheads table only visible if populated programmatically. | **Partially implemented** (no consolidated unit cost / COGM statement across periods/products). |
| 8 | **Work in Progress (WIP)** | None | *(None)* | Ledger `'Work-in-Progress Inventory'` defined in `AccountingService`, **never posted** anywhere. | **Missing.** |
| 9 | **Finished Goods Batches & Valuation** | `Stock Balances & Batches` (`inventory.overview`), `Stock Valuation` (`reports.inventory.valuation`) | `stock_batches`, `godowns`, `items` | Active & quarantined batches, quantity, unit cost, expiry; filter by godown. | **Fully implemented**, *subject to UI `unit_cost = 0` bug on web-created DailyOp outputs*. |
| 10 | **Batch-wise Profitability or Cost** | None | *(None)* | No report links sales invoice batch revenue against production/purchase batch cost. | **Missing.** |
| 11 | **Stock Reconciliation Report** | `ERP Reports -> Stock Reconciliation` (`reports.inventory.reconciliation`) | `stock_batches`, `ledgers` (`is_inventory = true`) | Compares `SUM(stock_batches.quantity * cost_price)` vs GL Asset ledgers (`Stock on Hand`, `Raw Materials Inventory`, `Finished Goods Inventory`). | **Implemented**, *but shows structural variance whenever Purchase Bills (`Purchase Account` Expense) or UI-created DailyOp outputs (`cost_price = 0`) are used.* |

---

## Section 14: End-to-End Batch Traceability Chain (`FG001` Example)

Intended chain:  
`FG001 (Chilli Powder 500g) -> Packing Op -> Loose Chilli Powder Batch -> Grinding Op -> Cleaned Chilli Batch -> Original Raw Batch -> GRN -> Purchase Bill -> Supplier`

### Actual Traceability Status in Code Today

| Link in Chain | Supported? | How Database Connects It Today | Broken / Missing Link Explanation |
|---|---|---|---|
| `FG001` -> Packing `DailyOperation` | **Yes (via `stock_movements`)** | `stock_movements` where `batch_id = FG001` & `reference_type = 'DailyOperation'` -> `daily_operations.id`. (`daily_operation_outputs` also stores `batch_number = 'FG001'`). | `stock_batches` itself has no `daily_operation_id`; if `'DEFAULT'` is reused, movements overlap. |
| Packing Op -> `Loose Chilli Powder` Batch | **Yes (within that single DailyOp)** | `daily_operation_materials` on that Packing `DailyOperation` stores `item_id`, `source_godown_id`, `batch_no = 'LOOSE-001'`. | **No direct FG-batch-to-input-batch genealogy table.** If one DailyOp produces 2 outputs from 3 inputs, there is no N:M batch link saying which output batch used which input batch. |
| `Loose Chilli Powder` Transfer (Grinding -> Packing) | **Yes** | `stock_transfer_items` (`batch_id`) & `stock_transfer_receipt_items` (`batch_id`) preserve `batch_no = 'LOOSE-001'`. | Reliable for Internal Transfers. |
| `Loose Chilli Powder` Batch -> Grinding `DailyOperation` | **Yes (via `stock_movements`)** | Same `stock_movements` / `daily_operation_outputs` lookup on `'LOOSE-001'`. | Breaks if default/duplicate batch numbers are reused across runs. |
| Cleaned Chilli -> Cleaning `DailyOperation` -> Raw Batch | **Yes (if unique `batch_no` used per stage)** | Requires Cleaning and Grinding to be separate DailyOps consuming/producing distinct Intermediate Item masters with unique batch codes. | Cannot auto-trace if Cleaning + Grinding + Packing are combined or if `batch_no = 'DEFAULT'`. |
| Raw Batch -> `PurchaseEntry` -> `Supplier` | **Indirectly via `stock_movements`** | `stock_movements` (`reference_type = 'PurchaseEntry'`) -> `purchase_entries.supplier_id`. | **`stock_batches` lacks `purchase_entry_id` / `supplier_id`.** |
| **`PurchaseEntry` -> `GRN`** | **BROKEN** | `purchase_entries.goods_receipt_note_id` exists in schema (`nullable FK`) **but is never populated by UI or `PurchaseController::entryStore()`!** | Cannot trace back from a stocked batch/Purchase Bill to the GRN (`GoodsReceiptNote`) or `PurchaseOrder` that originally received the raw chillies at the gate! |
