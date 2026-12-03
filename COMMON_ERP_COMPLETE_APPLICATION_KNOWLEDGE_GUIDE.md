# Common ERP – Complete Application Knowledge Guide
## Everything About How Our Software Works Today (Business, Technical, Accounting & Multi-Industry Guide)

**Prepared For:** Lead Laravel Developer & Product Owner  
**Audit Date:** 2026-12-02  
**Audit Type:** 100% Read-Only Source-Code & Database Inspection (`common_erp`)  
**Tech Stack Verified:** PHP `^8.1`, Laravel `^10.0`, MySQL/MariaDB (`101` database tables), Blade + Bootstrap 5, DomPDF (`barryvdh/laravel-dompdf`), Laravel Sanctum (`^3.2`)

> **How to Read This Guide:**  
> Every major concept is explained in plain English using this 8-step structure:  
> **1. What is it? → 2. Why businesses need it → 3. Real-life example (Kerala business) → 4. What happens in our ERP → 5. Where to find it → 6. What happens behind the scenes → 7. Current status → 8. What to remember.**  
> Throughout, we strictly separate **(a) what exists in the code**, **(b) what actually works in business operations**, and **(c) what a commercial ERP should do**.

---

## 1. What Is This ERP?

**1. What is it?**  
Common ERP is a multi-company, multi-branch Laravel web application that combines master data, HR & payroll, procurement, warehouse/department inventory, sales & route delivery, operational production logs (`Daily Operations`), double-entry accounting, and financial reports inside a single database.

**2. Why do businesses need it?**  
Instead of tracking stock in one Excel sheet, billing in another app, staff salaries in a third sheet, and accounts in Tally, a business enters a transaction once and expects stock, customer/supplier balances, and financial profit/balance sheet to update together.

**3. Real-life example:**  
Imagine **SpiceCraft Masala (Thrissur)** buying whole dried red chilli, grinding it into chilli powder, packing 500g pouches, and selling them to supermarkets on credit while paying factory workers monthly. Without an ERP, nobody knows the exact packet cost, stock left in the grinding room, or how much supermarkets still owe.

**4. What happens in our ERP?**  
Currently, `common_erp` holds **15 sample companies** (including trading, manufacturing, beverage, garments, furniture, construction, auto workshop, etc.), **73 users**, **101 database tables**, and **16 feature test suites (135 tests)**. Core transactions (Purchase Bills, Sales Invoices, Internal Transfers, Daily Operations, Payroll, Petty Cash, BRS, Capital) work individually, though several cross-module accounting and traceability bridges remain unfinished.

**5. Where can I find it?**  
Entry point: [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php) (all web screens) and [`resources/views/layouts/app.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/layouts/app.blade.php) (the left sidebar). Note: [`routes/api.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/api.php) has only Laravel's default `/api/user` endpoint, and [`app/Console/Kernel.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Console/Kernel.php) has zero scheduled cron tasks.

**6. What happens behind the scenes?**  
Every authenticated HTTP request runs through Laravel's `web` middleware plus [`SetCompanyContext`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Middleware/SetCompanyContext.php) (`active_company_id` and `active_branch_id` in session). Business logic lives partly in Controllers and partly in 5 Service classes ([`AccountingService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/AccountingService.php), [`InventoryService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php), [`DailyOperationService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php), [`CompanyContextService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/CompanyContextService.php), [`UnitConversionService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/UnitConversionService.php)).

**7. Current status:**  
Strong core foundation for single-database multi-tenancy, internal stock movement, and double-entry vouchers; **not yet commercially turnkey** without fixing 3 critical accounting/reconciliation disconnects and finishing industry configuration gaps.

**8. What should I remember?**  
This is **one shared Laravel codebase** filtering almost every query by `company_id`—a solid foundation for your "One Common ERP → Many Businesses" goal.

---

## 2. What Is Its Purpose & Independent Verification of Previous Reports

Your vision is **ONE Common ERP** configurable across Spice/Masala manufacturing, Food/Beverage, Water Supply, Boutique/Tailoring, Furniture, Wholesale, Supermarket, Hardware, Construction, Bakeries, Auto Workshops, and Services.

### Independent Audit Check Against the Six Previous Reports
Every key finding from the six earlier technical reports was re-checked directly against current PHP, Blade, route, and `common_erp` live database state:

| Previous Report Finding | Verification Classification | Current Code / Live DB Evidence |
| --- | --- | --- |
| Purchase Bill (`entryStore`), not GRN (`grnStore`), creates `StockBatch` & posts accounting; `goods_receipt_note_id` is never linked on Bill creation | **Confirmed in current code** | [`PurchaseController::grnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L260-L334) vs [`entryStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L375-L651); [`entries/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/purchase/entries/create.blade.php) has no GRN selector |
| Purchase Bills debit `Purchase Account` (`Expenses`), creating variance in `Stock Reconciliation` (which expects `Assets` inventory ledgers) | **Confirmed in current code** | [`PurchaseController.php#L567`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L567) vs [`ReportController::inventoryReconciliation()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L265-L329) |
| Sales Invoices deduct `StockBatch` outward without posting COGS / inventory asset credit | **Confirmed in current code** | [`SalesController::invoiceStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php#L330-L349) posts Customer Dr / Sales Cr / GST Output Cr only |
| `ReportController::supplierOutstanding()` (and `customerOutstanding()` & Dashboard KPIs) read stale `suppliers.current_balance` / `customers.current_balance` instead of live GL balances | **Confirmed in current code** *(expanded!)* | [`ReportController.php#L420-L442`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L420-L442) and [`DashboardController.php#L48-L49`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DashboardController.php#L48-L49); neither Purchase nor Sales updates party `current_balance` columns |
| `SupplierPayment` (`paymentStore`) lacks `DB::transaction()`, overpayment cap (`<= balance_amount`), and duplicate ref check | **Confirmed in current code** | [`PurchaseController::paymentStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L1118-L1200) |
| `DailyOperationService` supports employees, materials, outputs, wastages, distributions & overheads in backend, **but** Blade UI lacks overheads inputs & output `unit_cost`, leaving web FG batches at `cost_price = 0.00` | **Confirmed in current code** | [`daily_operations/create.blade.php#L432-L475`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L432-L475) vs [`DailyOperationService.php#L200-L215`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L200-L215) |
| `DailyOperationService` has no `Work-in-Progress Inventory` GL posting; multi-stage ops credit `Raw Materials Inventory` and debit `Finished Goods Inventory` twice | **Confirmed in current code** | [`DailyOperationService.php#L467-L558`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L467-L558) |
| `boms`, `bom_items`, `production_orders`, `quality_checks`, `payment_allocations` exist in DB (`0` rows) but are disconnected from workflows | **Confirmed in current code** | Live `common_erp` row counts all `0`; zero routes/controllers use them *(plus we also found `crm_leads`, `incentives`, `staff_allowances`, `staff_targets`, `sales_delivery_items`, `system_settings` = `0` rows!)* |
| Internal Stock Movement supports multi-dept stock, requests, partial receipts, quarantine, separated financial write-off vs physical disposal & concurrency locking | **Confirmed in current code** *(and **migration note on `common_erp`**)* | Verified in [`InventoryService.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php); note `2026_12_02_000001_...` is applied on `common_erp_testing` `[12]` and **Pending** on `common_erp` |

*Two extra findings discovered during this full-app inspection (not highlighted earlier):*
1. **Sales Returns corrupt batch cost (`Confirmed`):** [`SalesController::returnStore()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php#L725-L731) passes the customer **selling rate** (`$it['rate']`) into `recordInward()` instead of original batch cost!
2. **Module Activation middleware is UI-only (`Confirmed`):** [`CheckModuleEnabled`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Middleware/CheckModuleEnabled.php) exists in [`Kernel.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Kernel.php#L68), **but zero routes use it**—only the sidebar hides disabled modules. Also [`SettingsController::auditLogs()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SettingsController.php#L324-L338) does not filter logs by `company_id`, and `permission:` middleware is only attached to `inventory.*` routes, not `purchase.*`, `sales.*`, `accounts.*`, `staff.*`, or `settings.*`!

---

## 3. Complete Sidebar and Submenu Guide

Every menu visible in [`resources/views/layouts/app.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/layouts/app.blade.php#L219-L420) is explained below with real business examples.

### Menu 1: Dashboard (`Dashboard`)
- **What is it?** The home overview screen showing company health KPIs, 6-month Sales vs Purchases charts, low stock alerts, and recent bills/invoices.
- **Why businesses need it?** A business owner wants a 10-second morning snapshot before opening individual registers.
- **Who uses it?** Owner, General Manager, Company Admin.
- **Real-life example:** SpiceCraft owner checks today's sales, month purchases, stock value, and sees `Whole Dried Red Chilli` dropped below reorder level `50 KG`. Same screen works for a hardware shop owner checking cement sales and low stock.
- **What happens behind the scenes?** [`DashboardController::index()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DashboardController.php#L23-L130) reads `sales_invoices`, `purchase_entries`, `stock_batches` (`SUM(quantity * cost_price)`), and `customers`/`suppliers.current_balance`.
- **Important warning:** Customer/Supplier Outstanding KPIs on Dashboard read `customers.current_balance` and `suppliers.current_balance`, which are **never updated** after initial creation (bug!). Also Inventory/Accounting are **read-only** here. **Common to all businesses.**

### Menu 2: Companies & Branches (`Companies & Branches`)
- **What is it?** Multi-company and branch registry + Company/Branch Switcher in top navbar.
- **Why businesses need it?** One software installation can run separate legal companies (e.g., SpiceCraft Foods Pvt Ltd + SpiceCraft Trading) or multiple branches (Thrissur Factory + Ernakulam Depot).
- **Screens & fields:** List (`companies.index`), Create/Edit (`companies.create`/`edit`: `name`, `code`, `business_type` = `manufacturing`/`wholesale`/`distribution`/`trading`/`retail`/`service`, `gst_no`, `pan_no`, `currency`, `financial_year_start`/`end`, enabled modules), plus inline Add Branch (`name`, `code`, `city`, `state`, `branch_manager`).
- **What happens after saving?** Creates `Company`, default `Head Office / Main Branch`, 9 `CompanyModule` toggles (auto-disabling inventory/production for `service`), and company-specific default Roles via `Role::seedCompanyRoles()`.
- **Does it affect Inventory/Accounting?** No direct stock or voucher rows, but sets tenant scope for every module. **Common ERP Core.**

### Menu 3: Master Registry (`Master Registry`)
Before entering any bill or production log, a business defines its catalog and physical setup here ([`MasterDataController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/MasterDataController.php)):

| Submenu | Purpose & Who Uses It | Key Fields & Sample Data (Masala vs Hardware) | After Saving / Connections / Applicability |
|---|---|---|---|
| **Items & Price Levels** | Master list of every raw material, semi-finished item, finished product, or trading SKU. Store/Admin uses it. | `name`, `code`, `item_type` (`raw_material`, `sales_item`, `both`), `category`, `product`, `unit`, **3 selling price tiers** (`min_price`, `normal_price`, `max_price`), `gst_percentage`, `hsn_code`, `reorder_quantity`, optional `opening_stock` + `opening_unit_cost` + `opening_godown_id`. *Masala:* `Chilli Powder 500g` (`sales_item`, HSN `0904`, GST 5%, ₹110/125/140). *Hardware:* `OPC 53 Cement Bag` (`both`, HSN `2523`, GST 28%). | Saves `items`; if `opening_stock > 0`, calls `recordInward()` (**Warning:** item-creation opening stock does NOT post a GL `JournalEntry`, unlike `Bulk Opening Stock`!). **Note:** No `barcode` or `cost_price` column on `items`. **Common Core.** |
| **Categories** | Broad grouping of items. | `name`, `code`, `description` (e.g., `Spices`, `Packaging Materials`; Hardware: `Cement & Steel`). | Organizes items/reports. **Common Core.** |
| **Products** | Parent product family above variants/sizes. | `name`, `code`, `category`, `subcategory` (e.g., `Chilli Powder` groups `100g`, `500g`, `1KG` Items). | Parent grouping for `items.product_id`. **Common Core.** |
| **Units of Measure** | Measurement units + conversion factors. | `name` (`Kilogram`, `Gram`, `Quintal`), `symbol` (`KG`, `G`), `unit_type` (`weight`, `quantity`, `length`, `volume`, `other`), `conversion_factor` (`1`, `0.001`, `100`). | Used by [`UnitConversionService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/UnitConversionService.php) in Purchase & Sales so buying 1 Quintal adds 100 KG to stock! *(Not wired to Daily Operations yet.)* **Common Core.** |
| **Godowns / Warehouses** | Physical storage places: central stores, factory bays, showrooms, or vans. | `name`, `code`, `branch_id`, `address`, `responsible_staff`, `location_type`. *Masala:* `Raw Material Store`, `Grinding Floor`, `FG Warehouse`. *Hardware:* `Cement Shed 1`. | Every `StockBatch` is tracked per `godown_id`. Protected from deletion if stock/history exists. **Common Core.** |
| **Departments** | Business units/work centers inside branches. | `name`, `code`, `branch_id`, `department_head`, `department_type` (`production`, `packing`, etc.), `maintains_stock`. *Masala:* `Cleaning`, `Grinding`, `Packing`. | Connected to Staff, Purchase Requests, Internal Stock Requests, Daily Operations. **Common Core.** |
| **Vehicles & Drivers** | Delivery trucks, tempos, mobile vans. | `vehicle_name`, `vehicle_type`, `registration_number`, `capacity`, `assigned_driver`, `insurance_expiry_date`, `fitness_certificate_expiry_date`. | Used in Sales Dispatch & Route Delivery; also supports `ensureMobileVanGodown()` in `InventoryService`. **Configurable / Distribution.** |
| **Territory & Routes** | Geographical sales delivery hierarchy (`Routes`, `Cities`, `Locations`). | City (`Thrissur`), Locations (`East Fort`, `Swaraj Round` + pincode), Route (`Thrissur City Route 1` linking cities & locations). | Assigned on Customer profiles and Sales Deliveries. **Configurable / Distribution.** |

### Menu 4: Stakeholders (`Suppliers` & `Customers & Pricing`)
- **Suppliers (`Suppliers` -> [`SupplierController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SupplierController.php)):**
  - **Purpose:** Register vendors who supply raw chillies, packaging, cement, or services.
  - **Fields:** `name`, `code`, `gst_number`, `pan_number`, `opening_balance`, `account_type` (`credit`/`debit`).
  - **What happens after saving?** Automatically creates a **Ledger** under `Sundry Creditors (Suppliers)` (`Liabilities`). Affects Purchase Orders, GRNs, Purchase Bills, Payments, Returns, and Supplier Ledger Statements. **Common Core.**
- **Customers & Pricing (`Customers & Pricing` -> [`CustomerController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/CustomerController.php)):**
  - **Purpose:** Register buyers (supermarkets, distributors, contractors, retail counters) with **Price Level** (`minimum`, `normal`, `maximum`) + Territory `route_id` / `location_id`.
  - **Example:** `Lulu Hypermarket` gets `minimum` (wholesale bulk rate ₹110/pkt); walk-in `Ramesh Grocery` gets `normal` (₹125/pkt).
  - **What happens after saving?** Auto-creates a **Ledger** under `Sundry Debtors (Customers)` (`Assets`). **Common Core.**

### Menu 5: Staff & Payroll (`Staff & Payroll`)
Submenus under [`StaffController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/StaffController.php), [`AttendanceController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/AttendanceController.php), [`LeaveController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/LeaveController.php), [`PayrollController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PayrollController.php), [`StaffAdvanceLoanController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/StaffAdvanceLoanController.php):

1. **Staff Directory:** Employee master (`employee_id`, `department_id`, `branch_id`, `employee_type` = `salaried` or `daily_wage`, `basic_salary`, `hra`, `other_allowances`, `pf_applicable`/`pf_rate_percent`, `esi_applicable`/`esi_rate_percent`, driver license fields, bank details, documents). *(Note: `hourly_rate` & `piece_rate` exist in DB/DailyOps JS, though `StaffController` store/update validation only sets `employee_type` in `salaried,daily_wage`!)*
2. **Daily Attendance:** Bulk daily attendance grid (`Present`, `Absent`, `Half Day`, `Weekly Off`, `Holiday`, check-in/out, working/OT hours). Drives **Loss of Pay (LOP)** days in Payroll.
3. **Payroll Processing:** Two steps: (a) `Generate` calculates monthly gross (`basic + hra + other + approved Overtime`), PF, ESI, LOP, pending Salary Advances & Loan EMIs; (b) `Pay / Bulk Pay` posts balanced Payroll Journal Entry (`Salaries & Staff Wages` Dr + `Manufacturing Labor Payable` settlement Dr / `PF & ESI Payable` Cr / Advances Cr / Loans Cr / `Bank` Cr).
4. **Salary Advances:** Disburses cash/bank advance (`Dr Salary Advances to Staff [Asset] / Cr Bank`). Automatically recovered on next Payroll disbursement.
5. **Staff Loans:** Disburses long-term employee loan with monthly EMI schedule (`staff_loan_installments`). `Dr Staff Loan Receivables [Asset] / Cr Bank`, recovered via monthly EMI.
6. **Leave Requests:** Submit/Approve `Casual`, `Sick`, `Earned`, `Maternity`, `Unpaid` leaves (`Unpaid` increases LOP days).
7. **Overtime Approvals:** Record and approve OT hours × rate; included in `PayrollController::generate()`.
8. **Shifts & Holidays:** Define shift timings (`Day Shift 09:00–18:00`) and company holidays. *(Stored in DB; Attendance & Payroll do not auto-enforce shift punches or holiday calendars.)*

### Menu 6: Daily Operations (`Operations & Production -> Daily Operations`)
Submenus under [`DailyOperationController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php) & [`DailyOperationReportController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationReportController.php):
1. **Daily Work Records (`daily_operations.index`):** Searchable list of all department work/production logs with approval & stock-posted badges, drill-down view (`show`), Submit, Approve, Reject, and Reverse controls.
2. **New Activity Entry (`daily_operations.create`):** Multi-section form capturing Header + Template selector (`Cleaning`, `Grinding`, `Packing`), Participating Employees, Materials Consumed, Production Outputs, Granular Wastages, and Distributions.
3. **Daily Operations Report (`reports.daily_operations.index`):** Executive summary of hours, labor cost, material cost, produced qty, wastage cost, department grouping, and CSV export.

### Menu 7: Stock Management (`Inventory & Warehousing -> Stock Management`)
11 submenus controlled by [`InventoryController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/InventoryController.php) & [`InventoryService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php):
1. **Stock Balances & Batches (`overview`):** Live stock per Godown, Item, Batch #, Cost Price, Expiry, Active vs Quarantined status.
2. **Internal Stock Requests (`requests.index`):** Department requests materials from Central/Source Godown; Manager approves/rejects; Warehouse dispatches batch-wise (`in_transit`).
3. **Godown Transfers (`transfers`):** Lists internal transfers, supports pending/direct transfers, Dispatch, and Two-Step Receipt verification (`transfers.receipt.create`).
4. **Transit Discrepancies (`discrepancies.index`):** Investigate shortages or damaged goods found on transfer receipt; submit & approve financial write-offs (`Inventory Shortage & Loss Dr / Stock on Hand Cr`), confirm physical disposal (`pending_physical_disposal` -> `resolved`), trigger replacement dispatch/separate delivery, or cancel with mandatory physical disposition.
5. **Stock Mode Config (`configuration`):** Switch each Branch between `Centralized Warehouse` and `Multiple Stock Locations`, and configure each Department's `maintains_stock` (`Yes Store` vs `No Direct`) + assigned godown.
6. **Stock Movement Ledger (`movements`):** Immutable audit trail of every stock change (`inward`, `outward`, `transfer_in`, `transfer_out`, `adjustment_add`, `adjustment_sub`, `return_in`, `return_out`) with `balance_after`.
7. **Stock Inward (`inward.create`):** Manual stock addition to a godown/batch (**Note:** updates stock batch & `StockMovement` only — no GL journal!).
8. **Stock Outward (`outward.create`):** Manual stock deduction (blocks quarantined batches, uses FIFO fallback if `'DEFAULT'` — updates stock only, no GL journal!).
9. **Stock Adjustments (`adjustments`):** Physical stock count reconciliation (`actual_stock` vs system batch stock); posts balanced GL journal (`Stock on Hand` vs `Inventory Shortage & Loss` / `Damaged & Expired Stock Expense` / `Inventory Surplus & Gain`).
10. **Bulk Opening Stock (`opening_stock.index`):** Enter initial stock quantities + unit costs for all items in a godown on Day 1; posts balanced GL (`Stock on Hand Dr / Opening Balance Equity Cr`).
11. **Low Stock Alerts (`alerts`):** Items where `totalStockQuantity() <= reorder_quantity` and batches expiring within 30 days.

### Menu 8: Purchase Operations (`Procurement -> Purchase Operations`)
6 submenus in [`PurchaseController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php):
1. **Purchase Requests (`requests.index`):** Internal request from a department (`500 KG Whole Chilli`) needing Purchase Manager approval before ordering. No stock/GL impact.
2. **Purchase Orders (PO) (`orders.index`):** Formal order to a Supplier with agreed rates & GST (`500 KG × ₹200`). *Example:* Masala factory orders chilli; Hardware shop orders `100 bags Cement × ₹380`. Saves `purchase_orders` (`status = 'approved'`). **No stock, no GL.**
3. **Goods Receipts (GRN) (`grns.index`):** Gate/storekeeper logs physical truck delivery against PO (`received_quantity`, `batch_number`). Increments `POItem.received_quantity`. **CRITICAL REALITY: Does NOT add stock batches or post GL!**
4. **Purchase Bills / Inward (`entries.index`):** Enters actual supplier tax invoice, discounts, freight/packaging/loading charges (`charge_allocation_method`), and optional immediate payment. **Actually adds `StockBatch` (at landed cost) + posts GL (`Purchase Account Dr + Input GST Dr + Charges Dr / Supplier Ledger Cr`)!** *(Never links to GRN!)*
5. **Purchase Returns / Debit Notes (`returns.index`):** Returns defective goods to supplier, deducts `StockBatch` via `recordOutward()`, debits `Supplier Ledger`, credits `Purchase Returns & Allowances` + reverses Input GST, and lowers Purchase Bill balance.
6. **Supplier Payments (`payments.index`):** Records Cash/Bank/Cheque/UPI disbursement to supplier (`Supplier Ledger Dr / Bank Cr`) and updates Purchase Bill paid/balance.

### Menu 9: Sales Operations (`Commercial & Sales -> Sales Operations`)
5 submenus in [`SalesController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php):
1. **Sales Orders (SO):** Customer order commitment (`confirmed`); no stock/GL impact.
2. **Sales Invoices:** Issues tax invoice (supports unit conversion, batch selection, line/header discounts, GST, Print & DomPDF PDF, immediate Cash/Bank receipt), deducts `StockBatch` via `recordOutward()`, posts `Customer Dr / Sales Account Cr / GST Output Liability Cr` (**no COGS entry!**).
3. **Sales Returns / Credit Notes:** Handles customer return (`accept_to_stock` or `damaged_scrap`). Posts `Sales Returns Dr + Output GST Dr / Customer Cr`. *(Bug: `accept_to_stock` re-inwards at selling `$it['rate']` instead of original batch cost!)*
4. **Dispatch & Route Delivery:** Assigns an Invoice/Customer to a Vehicle + Route + Driver (`assigned` -> `in_transit` -> `delivered` / `failed`). Header-only tracking (`sales_delivery_items` unused).
5. **Customer Collections:** Records subsequent cash/cheque/UPI collections (`Bank Dr / Customer Cr`) and reduces linked Invoice balance.

### Menu 10: Double-Entry Accounts (`Finance & Bookkeeping -> Double-Entry Accounts`)
7 submenus across [`AccountsController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/AccountsController.php), [`BankReconciliationController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/BankReconciliationController.php), [`PettyCashController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PettyCashController.php), [`CapitalController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/CapitalController.php):
1. **Chart of Accounts:** Hierarchical tree of `AccountGroup`s (`Assets`, `Liabilities`, `Equity`, `Revenue`, `Expenses`) and attached `Ledger`s.
2. **Ledgers & Balances:** Create bank/cash/expense/asset ledgers with opening balances and view per-ledger date-filtered Statements (`accounts.ledgers.statement`).
3. **Journal Entries / Vouchers:** View all system-posted and manual double-entry vouchers (`Journal`, `Payment`, `Receipt`, `Contra`, `Expense`, `Income`), create balanced manual entries (enforces `abs(Dr - Cr) <= 0.05` and Financial Year lock).
4. **Bank Reconciliation (BRS):** Create reconciliation statement for a bank ledger, auto-load uncleared `JournalLine`s, upload bank CSV, auto-suggest/match entries, create bank-charge/interest adjustments, and finalize BRS (`reconciled`).
5. **Petty Cash:** Create imprest cash floats (`PettyCashAccount`), expense categories, record cash vouchers (`Expense Dr / Petty Cash Cr`) with receipt file upload, print vouchers, and replenish from Bank (`Petty Cash Dr / Bank Cr`).
6. **Capital & Equity:** Register Partners/Investors (`Capital Account - {Name}` under Equity), record Capital Contributions (`Bank Dr / Capital Cr`) & Drawings (`Capital Dr / Bank Cr`), view statements. *(Bug: `CapitalController::statement()` queries `'contribution'` while `transactionStore()` stores `'Capital Contribution'`.)*
7. **Financial Years:** Define fiscal periods (`2026-27`) and Lock/Unlock books (`is_closed`) to freeze past accounting periods.

### Menu 11: ERP Reports (`Intelligence & Reports -> ERP Reports`)
16 sidebar links spanning Financial (`Trial Balance`, `Profit & Loss`, `Balance Sheet`, `Cash Flow`, `Day Book`), Inventory (`Stock Valuation`, `Stock Reconciliation`, `In-Transit Stock`, `Location-Wise Stock`, `Material Consumption`), Operations (`Daily Operations Report`), Sales (`Sales Register`, `Customer Outstanding`), Purchase (`Purchase Register`, `Supplier Outstanding`), and Staff (`Payroll Register`). Detailed reliability audit in Section 13!

### Menu 12: Administration & Settings (`User Management`, `Roles & Permissions`, `Module Activation`, `Audit Logs`)
- **User Management (`SettingsController::users`):** Company-scoped users linked 1:1 to `Staff` employees; includes inline company-specific Role creation.
- **Roles & Permissions (`SettingsController::roles`):** Company-scoped roles (`role_permissions` pivot over `396` granular `module.screen.action` permissions).
- **Module Activation (`SettingsController::modules`):** Toggle 9 company modules (`staff_hr`, `inventory`, `purchase`, `sales`, `accounts`, `production`, `vehicle_route`, `quality`, `crm`)—hides sidebar links.
- **Audit Logs (`SettingsController::auditLogs`):** Filterable log of user actions (`module`, `action`, `description`). *(Bug: missing `company_id` filter—shows logs across companies.)*

---

## 4. Every Existing Module Explained (Deep A–J Breakdown)

To keep this comprehensive without repetition, here are the core functional modules following your A–J framework (Technical mapping details also appear in Section 10 & 11):

1. **Multi-Company & Access Module (`CompanyController`, `SettingsController`, `AuthController`):**
   - *A/B:* Lets one SaaS/on-prem install manage multiple businesses (e.g., `Apex Industrial`, `Malabar Foods`, `Elegant Stitch`) with session company/branch switching and employee-bound user accounts.
   - *C–G:* Tables `companies`, `branches`, `company_modules`, `users`, `user_company_branches`, `roles`, `permissions`, `role_permissions`, `audit_logs`.
   - *I/J:* Core login, company switching, company-scoped user/role CRUD = **Fully implemented**. `Module Activation` route enforcement & company-scoped Audit Log view = **Partially implemented**. **Common ERP Core.**
2. **Master Registry Module (`MasterDataController`):**
   - *A/B:* Defines Items (3 pricing tiers, GST %, HSN), Units (with conversion ratios), Godowns, Departments, Vehicles, Routes/Cities/Locations.
   - *I/J:* Master CRUD & deletion guards = **Fully implemented** (**Common Core** except `Vehicles`/`Routes`, which are **Configurable Distribution**).
3. **Procurement & Accounts Payable Module (`PurchaseController`, `SupplierController`):**
   - *A/B:* Manages PR → PO → GRN → Purchase Bill → Returns → Supplier Payments.
   - *I/J:* Purchase Bills, Landed Cost Allocation, Purchase Returns = **Fully implemented** (internally). GRN stock/3-way billing match & Payment overpayment/transaction safety = **Partially implemented**. `QualityCheck` & `PaymentAllocation` = **Exists but not connected**. **Common ERP Core.**
4. **Inventory, Transfers & Discrepancy Control Module (`InventoryController`, `InventoryService`):**
   - *A/B:* Manages `(godown_id, item_id, batch_no)` batch stock, FIFO fallback, centralized vs multi-location department stock configs, internal requests, two-step transit transfers, partial receipts, damaged stock quarantine, write-off GL & physical disposal.
   - *I/J:* Core internal stock movement & safety controls = **Fully implemented and verified** (37 automated tests including `proc_open` concurrency pass on `common_erp_testing`; pending forward migration `[12]` on `common_erp`). **Common Core** (transfers **Configurable**).
5. **Daily Operations & Manufacturing Module (`DailyOperationController`, `DailyOperationService`, `DailyOperationReportController`):**
   - *A/B:* Logs shift/department operational runs: staff participation (`hours`/`units`), materials consumed, outputs produced, wastages, distributions, and overhead allocations; posts stock & single-stage GL capitalization on approval, and supports locked reversals.
   - *I/J:* Single-stage activity logging & stock posting = **Implemented**; BOM/Production Orders = **Exists but disconnected (`boms`, `production_orders`)**; Multi-stage WIP GL, UI Overheads, UI Output `unit_cost`, Batch Genealogy = **Missing / Partially implemented**. **Configurable / Optional Industry Module.**
6. **Sales, Route Delivery & Accounts Receivable Module (`SalesController`, `CustomerController`):**
   - *A/B:* Customer Orders → Tax Invoices (with PDF/Print & price tiers) → Credit Notes → Vehicle/Route Delivery tracking → Collections.
   - *I/J:* Sales Orders, Invoices, Collections = **Fully implemented** (except missing COGS posting, stale `customers.current_balance`, and Sales Return valuation bug). `SalesDelivery` = **Partially implemented** (header only, `sales_delivery_items` unused). **Common Core** (Routes/Deliveries **Configurable**).
7. **HR & Payroll Module (`StaffController`, `AttendanceController`, `LeaveController`, `PayrollController`, `StaffAdvanceLoanController`):**
   - *A/B:* Employee directory → Daily Attendance / Leaves / Overtime → Monthly Salary generation (PF/ESI/LOP/Advance/Loan EMI deductions) → Bank/Cash salary disbursement + `Manufacturing Labor Payable` settlement.
   - *I/J:* Salaried Payroll, Advances, Loans, Overtime, Leaves = **Implemented**. Piece-rate/hourly DailyOps earnings aggregation into Payroll & Shift punch enforcement = **Missing / Disconnected** (`incentives`, `staff_allowances`, `staff_targets` unused). **Common Core / Configurable.**
8. **Double-Entry Finance, BRS, Petty Cash & Capital Module (`AccountsController`, `BankReconciliationController`, `PettyCashController`, `CapitalController`, `ReportController`):**
   - *A/B:* Chart of Accounts, Ledgers, Vouchers, Financial Year Lock, Bank Reconciliation (CSV import + matching), Petty Cash imprest floats, Investor Capital/Drawings, and Financial Statements.
   - *I/J:* Core accounting engine, Trial Balance, P&L, Balance Sheet, Cash Flow, BRS, Petty Cash = **Fully implemented** (`CapitalController::statement()` filter bug & Cross-module Inventory/Purchase reconciliation gap noted). **Common ERP Core.**

---

## 5. Every Important Screen Explained (Master Checklist)

Below is how the primary operational screens work when a user clicks Save:

| Screen (`Sidebar -> Submenu`) | User Enters | DB Records Saved | Inventory Change? | Accounting Change? |
|---|---|---|---|---|
| **Bulk Opening Stock** (`Stock Management -> Bulk Opening Stock`) | Godown + Item Quantities + Unit Costs | `stock_batches`, `stock_movements` (`OpeningStock`), `journal_entries`, `journal_lines` | Yes (`+qty` at `unit_cost`) | Yes (`Dr Stock on Hand / Cr Opening Balance Equity`) |
| **Purchase Order** (`Purchase -> Purchase Orders -> Create`) | Supplier, PO Date, Items, Qty, Rate, GST % | `purchase_orders`, `purchase_order_items` | No | No |
| **GRN** (`Purchase -> Goods Receipts -> Create`) | PO / Supplier, Receiving Godown, Received Qty, Batch # | `goods_receipt_notes`, `grn_items`, updates `purchase_order_items.received_quantity` | **No!** | **No!** |
| **Purchase Bill** (`Purchase -> Purchase Bills -> Create`) | Supplier, Godown, Invoice #, Items, Qty, Unit, Batch #, Rate, Disc, GST %, Freight/Pack/Load, Payment Mode | `purchase_entries`, `purchase_entry_items`, `stock_batches`, `stock_movements`, `journal_entries`, optional `supplier_payments` | Yes (`+base_qty` at landed cost) | Yes (`Dr Purchase Account + Input GST + Charges / Cr Supplier`) |
| **Internal Stock Request** (`Stock Management -> Internal Stock Requests`) | Requesting Dept, Source Godown, Items, Requested Qty | `stock_requests`, `stock_request_items` | No (until Dispatch) | No |
| **Dispatch Request** (`Requests -> Dispatch`) | Specific `active` Source Batch # + Dispatch Qty | `stock_transfers` (`in_transit`), `stock_transfer_items`, `stock_batches`, `stock_movements` | Yes (`-qty` from Source; held in `in_transit_qty`) | No *(physical movement within same company)* |
| **Transfer Receipt** (`Godown Transfers -> Receipt`) | Good Received Qty, Shortage Qty, Damaged Qty, Remarks | `stock_transfer_receipts`, `stock_transfer_receipt_items`, `stock_batches` (active + `QUARAN-*`), `stock_discrepancies` | Yes (`+good` active at Dest; `+damaged` quarantined) | No (unless Discrepancy Write-off approved later) |
| **Discrepancy Write-Off & Disposal** (`Stock Management -> Transit Discrepancies`) | 1) Submit reason -> 2) Manager Approve -> 3) Warehouse Confirm Physical Disposal (qty, type, evidence) | `stock_discrepancy_approvals`, `stock_adjustments`, `journal_entries`, `stock_batches`, `stock_movements` | Quarantine `cost_price=0` on approval; `-qty` on physical disposal | Yes (`Dr Inventory Shortage & Loss / Cr Stock on Hand`) |
| **New Activity Entry** (`Daily Operations -> New Activity Entry`) | Dept, Process Name, Employees (hrs/units), Materials (godown/batch/qty), Outputs (godown/batch/qty), Wastages, Distributions | `daily_operations` + 5 child tables + `stock_batches` + `stock_movements` + optional `stock_transfers` + `journal_entries` | Yes (`-materials`, `+outputs`, optional transfer) | Yes (`Dr Finished Goods Inv + Scrap / Cr RM Inv + Labor Payable + Overhead`) |
| **Sales Invoice** (`Sales -> Sales Invoices -> Create`) | Customer, Godown, Items, Unit, Batch #, Qty, Rate, Disc, GST %, Payment Mode | `sales_invoices`, `sales_invoice_items`, `stock_batches`, `stock_movements`, `journal_entries`, optional `customer_collections` | Yes (`-base_qty` from Godown) | Yes (`Dr Customer / Cr Sales Account + Output GST`; **no COGS**) |
| **Payroll Processing** (`Staff -> Payroll Processing`) | 1) Month -> Generate; 2) Select employees -> Pay / Bulk Pay (`bank_ledger_id`) | `payrolls`, updates `salary_advances` / `staff_loans` / `installments`, `journal_entries` | No | Yes (`Dr Mfg Labor Payable + Salaries Expense / Cr PF-ESI + Advances + Loans + Bank`) |

---

## 6. Real-Life Business Workflows (How 6 Different Businesses Use Our ERP)

### Example 1 – Wholesale Business (14 Steps Verified)
1. **Suppliers & Products:** `Suppliers` + `Master Registry -> Items` (**Works today** — creates AP ledger & 3 price tiers).
2. **Quotations / Purchase Requests:** `Purchase Requests` exists for internal requests (**Works**); Supplier RFQ / quote comparison screen (**Missing**).
3. **Purchase Orders -> Goods Receipt -> Purchase Bills:** PO & GRN screens exist (**GRN doesn't link to Bill automatically**); entering **Purchase Bill** updates warehouse stock (`stock_batches`), supplier ledger, and GST input (**Works**).
4. **Warehouses:** Multi-godown stock (`Master -> Godowns`) (**Works**).
5. **Customer Orders -> Sales Invoices -> PDF:** `Sales Orders` -> `Sales Invoices` creates invoice, deducts stock, generates PDF (**Works**, though Invoice doesn't auto-check remaining SO qty on partial deliveries, and doesn't post COGS).
6. **Collections & Supplier Payments:** `Customer Collections` & `Supplier Payments` post Bank/Party JVs (**Works**, with overpayment check missing on standalone vouchers & stale `customer/supplier.current_balance`).
7. **Expenses & Financials:** `Petty Cash` + `Journal Vouchers` -> `Trial Balance`, `P&L`, `Balance Sheet`, `Cash Flow` (**Works**, except Periodic Purchases vs Perpetual Inventory reconciliation conflict).

### Example 2 – Supermarket (Retail & POS Check)
- **Supported today:** Buying goods via Purchase Bills (with unit conversions like Case -> Pieces), GST rates per item, 3 price tiers (`max_price` as MRP/retail), Sales Invoices with immediate Cash/UPI receipt, Sales Returns, Cash/Bank ledgers, Stock Alerts.
- **Missing today (Verified Gaps):**
  - **No `barcode` column** on `items` and no barcode label printing or scanner lookup (`items` only searches `name`, `code`, `hsn_code`).
  - **No fast POS cashier screen** (Sales Invoice creation is a multi-field B2B form requiring Customer dropdown selection rather than instant walk-in cashier checkout, weighing-scale integration, or thermal 80mm receipt format).
  - **No expiry-date entry on Purchase Bill UI?** Wait: `PurchaseController::entryStore` accepts `items.*.expiry_date`, though batch expiry alerts (`inventory.alerts`) work once `expiry_date` is populated.

### Example 3 – Masala Manufacturing (500 KG Dried Red Chilli → 980 × 500g Packets)
Let's trace the full chain across all 15 steps:
1. **Purchase & GRN:** PO created (`500 KG × ₹200 = ₹1,00,000 + 5% GST ₹5,000`). GRN logs gate arrival (`grns.store` — **no stock added**). Purchase Bill (`PUR-2026-0001`) adds **`CHILLI-B01` (`500.000 KG`, `cost_price = ₹200`)** into `Raw Material Store` (**GL:** `Dr Purchase Account ₹1,00,000`, `Dr GST Input ₹5,000`, `Cr Supplier ₹1,05,000`).
2. **Department Requests & Transfers (Multi-Location Mode):**
   - Cleaning/Grinding Dept raises Internal Stock Request (`500 KG`). Manager approves (`SoD` checked). RM Store dispatches `CHILLI-B01` (`in_transit = 500 KG`). Receiving floor confirms `500 KG` good receipt (`/inventory/transfers/{id}/receipt`), creating `CHILLI-B01` inside `Cleaning/Grinding Store` at preserved `₹200/KG`.
3. **Production Stages & Same- vs. Separate-Department Packing:**
   - **Scenario A (Same Department — Grinding Dept also packs):**
     - *Single combined DailyOp:* Consumes `500 KG Whole Chilli` + `980 Pouches` -> Produces `980 PKT Chilli Powder 500g` (`FG001`) + itemizes Cleaning/Grinding/Spillage losses in `wastages[]`. Simple, accurate GL capitalization (`1` JV), **but** no intermediate `Loose Chilli Powder` balance is tracked.
     - *Two DailyOps in same department (Grinding then Packing):* Requires creating an Item SKU `Loose Chilli Powder`, works operationally, **but** Stage 2 posts to `Raw Materials Inventory Cr` & `Finished Goods Inventory Dr` a second time (double-counting FG in GL!).
   - **Scenario B (Separate Departments — Grinding → Transfer → Packing → FG Warehouse):**
     - Requires Grinding Dept (`maintains_stock=true`) -> `DailyOperation 1` outputs `492 KG Loose Chilli Powder` (`LOOSE-001`) -> `StockRequest` & `StockTransfer` moves `LOOSE-001` to Packing Dept (with transit shortage/damage protection!) -> `DailyOperation 2` consumes `492 KG` + `980 Pouches` and outputs `980 PKT` (`FG001`) -> Transfer or Distribution moves `FG001` to `FG Warehouse`.
     - **Critical Gaps Found in Code:** (1) From web UI [`daily_operations/create.blade.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php), there is **no `unit_cost` field on outputs**, so both `LOOSE-001` and `FG001` get `StockBatch.cost_price = 0.00`! (2) UI has **no Overheads inputs** (electricity/machinery overhead exists in backend service only). (3) Multi-stage GL double-counts `Finished Goods Inventory` because `Work-in-Progress Inventory` is never posted. (4) Traceability from `FG001` back to `CHILLI-B01` -> `PUR-2026-0001` -> Supplier works manually via `stock_movements` + `daily_operations` if unique batch codes are entered, **but breaks at `PurchaseEntry <-> GRN`**!

### Example 4 – Water Distribution Business
- **Already Supported (`Common Core + Configurable`):**
  - Producing/buying filled 20L water jars (`DailyOperation` or `PurchaseEntry`), `Vehicles & Drivers`, `Territory & Routes` (`City` -> `Location` -> `Route`), assigning deliveries (`SalesController::deliveries` + `deliveryStore`), `InventoryService::ensureMobileVanGodown()` (code creates mobile van godowns per vehicle!), Customer Sales Invoices & Collections.
- **Missing (`Needs Optional Water/Container Distribution Module`):**
  - **Empty Bottle / Crate Returnable Tracking:** No concept of customer returnable container custody balance (e.g., delivered `50` full jars, collected `45` empty jars, customer holds `5` returnable company-owned bottles/crates).
  - **Van Loading & Trip Settlement Sheet:** No automated daily van load-out -> deliveries -> cash collected by driver -> returned empty/damaged bottles reconciliation screen.

### Example 5 – Boutique / Tailoring Business
- **Already Supported (`Common Core`):**
  - Customer master, Fabric/Thread/Button purchasing & stock batches, `DailyOperation` works for tracking cutting/stitching/embroidery labor (`piece_rate` per garment!) & fabric consumption (`garments` templates exist in `industry_process_templates`!).
- **Missing (`Needs Optional Tailoring Module`):**
  - Customer measurement cards (`chest`, `waist`, `sleeve`, `collar`, style notes), fitting/trial dates, alteration job-cards, and custom stitching order-to-tailor workflow linking customer order directly to piece-rate tailor payroll.

### Example 6 – Furniture Manufacturing Business
- **Already Supported (`Common Core + Daily Ops`):**
  - Buying timber (`CFT`/planks), plywood, hardware, glue; `Departments` (`Cutting`, `Carpentry`, `Polishing`, `Upholstery`); transferring materials between bays; recording multi-employee hourly/piece-rate carpentry labor and wastage (`scrap_trimming` wood offcuts) in `Daily Operations`.
- **Missing (`Needs Reusable Manufacturing Enhancements`):**
  - Active `BOM` & `ProductionOrder` planning tied to custom Sales Orders (made-to-order sofa sets), custom dimension/finish specs per order, and auto-allocation of carpentry/polishing costs onto finished furniture `StockBatch.cost_price`.

---

## 7. Accounting Explained (Beginner-Friendly Guide to Double-Entry in Common ERP)

Accounting follows one golden rule: **Every rupee comes from somewhere and goes somewhere.** That is why every transaction has equal **Debit (Dr)** and **Credit (Cr)** totals.

### 20 Core Accounting Concepts in Plain English

| # | Concept | Simple Meaning & Real-Life Example | Where It Exists in Common ERP |
|---|---|---|---|
| 1 | **Account Groups** | Folders that organize accounts into 5 families (`Assets`, `Liabilities`, `Equity`, `Revenue`, `Expenses`). | `account_groups` table, visible on `Chart of Accounts` (`/accounts/chart-of-accounts`). |
| 2 | **Chart of Accounts** | The master index/map of all folders and accounts in your company. | [`AccountsController::chartOfAccounts`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/AccountsController.php#L19-L28). |
| 3 | **Assets** | Valuable things the business **owns** or money others owe it (Cash, Bank, Warehouse Stock, Customers owing you, Staff Advances). *Increases on Debit.* | `AccountGroup.nature = 'Assets'` (`Stock on Hand`, `Cash in Hand`, `Sundry Debtors`). |
| 4 | **Liabilities** | Money the business **owes** to outsiders (Unpaid supplier bills, GST collected to pay govt, PF/ESI payable, factory wages accrued). *Increases on Credit.* | `AccountGroup.nature = 'Liabilities'` (`Sundry Creditors`, `GST Output Tax Liability`, `Manufacturing Labor Payable`). |
| 5 | **Capital (Equity)** | Money put in by owners/partners plus retained profits, minus owner drawings. *Increases on Credit.* | `AccountGroup.nature = 'Equity'` (`Opening Balance Equity`, `Capital Account - {Partner}`). |
| 6 | **Income (Revenue)** | Money earned from selling goods or services (e.g., selling Chilli Powder to supermarkets). *Increases on Credit.* | `AccountGroup.nature = 'Revenue'` (`Sales Account`, `Inventory Surplus & Gain`). |
| 7 | **Expenses** | Costs spent to run the business or buy/make goods (Purchases, Rent, Tea/Snacks, Staff Salaries, Scrap/Shortage losses). *Increases on Debit.* | `AccountGroup.nature = 'Expenses'` (`Purchase Account`, `Salaries & Staff Wages`, `Production Scrap & Wastage`). |
| 8 | **Debit & Credit** | Left side (`Dr`) and Right side (`Cr`) of an entry. **Assets & Expenses** go UP with **Debit**; **Liabilities, Capital & Income** go UP with **Credit**. | Enforced in `AccountingService::createJournalEntry()` (`abs(Dr - Cr) <= 0.05`). |
| 9 | **Journal Entries (Vouchers)** | The official dated receipt/record of one accounting event (`PUR-2026-00001`, `SAL-...`, `JV-...`) containing >= 2 lines whose Dr equals Cr. | `journal_entries` + `journal_lines` (`/accounts/vouchers`). |
| 10 | **Ledgers** | Individual account passbooks (e.g., `Federal Bank`, `Spice Agro Traders`, `Sales Account`) showing every transaction affecting that one account. | `ledgers` table, [`Ledger::recalculateBalance()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Models/Ledger.php#L53-L73) (`/accounts/ledgers/{id}/statement`). |
| 11 | **Trial Balance** | A check-sheet listing every non-zero ledger's balance in Debit or Credit columns. Total Debits must equal Total Credits. | [`ReportController::trialBalance()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L24-L55). |
| 12 | **Profit & Loss (P&L)** | Shows if the business made money: `Total Revenue - Total Expenses = Net Profit`. | [`ReportController::profitAndLoss()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L57-L96). |
| 13 | **Balance Sheet** | A photo on today's date: `What we own (Assets) = What we owe (Liabilities) + Owners' stake (Equity + Current Profit)`. | [`ReportController::balanceSheet()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L98-L153). |
| 14 | **Cash Flow Statement** | Tracks real cash coming in vs going out across Operating, Investing, and Financing activities (so you know why profit ₹1 lakh != cash ₹1 lakh when customers haven't paid!). | [`ReportController::cashFlow()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L155-L263). |
| 15 | **Accounts Receivable (AR)** | Total money customers owe you for credit sales (`Sundry Debtors`). | Individual Customer Ledgers auto-created by [`CustomerController::store()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/CustomerController.php#L81-L102). |
| 16 | **Accounts Payable (AP)** | Total money you owe suppliers for unpaid Purchase Bills (`Sundry Creditors`). | Individual Supplier Ledgers auto-created by [`SupplierController::store()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SupplierController.php#L60-L82). |
| 17 | **GST (Input vs Output)** | **Input GST** = Tax paid to suppliers on purchases (Asset you can claim/offset). **Output GST** = Tax collected from customers on sales (Liability owed to Govt). | Consolidated ledgers: `'GST Input Tax Credit (Receivable)'` and `'GST Output Tax Liability (Payable)'`. *(No CGST/SGST/IGST split.)* |
| 18 | **Bank Reconciliation (BRS)** | Matching your ERP bank passbook against the real CSV bank statement to catch unpresented cheques, bank charges, or missed entries. | [`BankReconciliationController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/BankReconciliationController.php). |
| 19 | **Petty Cash** | A small physical cash box kept at the shop/factory for tea, courier, auto fare (`imprest float`). | [`PettyCashController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PettyCashController.php). |
| 20 | **Capital Transactions** | Owners investing money into the business (`Contribution`) or taking money out for personal use (`Drawings`). | [`CapitalController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/CapitalController.php). |

### 7.1 Transaction-to-Accounting Mapping (Actual Behaviour Verified in Code)

| Transaction | Debit Account(s) | Credit Account(s) | Why? | Actual System Behaviour |
|---|---|---|---|---|
| **Opening Stock** (`inventory.opening_stock.store`) | `Stock on Hand` *(Asset)* | `Opening Balance Equity` *(Equity)* | Records initial inventory asset funded by owner equity. | Works & reconciles! *(Exception: `opening_stock` inside `Master -> Items -> Create` does NOT post GL!)* |
| **Purchase Bill** (`purchase.entries.store`) | `Purchase Account` *(Expense)* + `GST Input Tax Credit` *(Asset)* + Freight/Pack/Load Ledgers *(Expense)* | `{Supplier Ledger}` *(Liability)* | Increases purchase expense, claimable GST tax credit, and vendor payable. | **Important:** Debits **Expense (`Purchase Account`)**, NOT `Stock on Hand` (`Asset`), while simultaneously creating valued `StockBatch` rows! |
| **Purchase Return** (`purchase.returns.store`) | `{Supplier Ledger}` *(Liability)* | `Purchase Returns & Allowances` *(Expense Cr)* + `GST Input Tax Credit` *(Asset)* | Reduces amount owed to vendor and reverses GST input credit. | Also reduces `PurchaseEntry.balance_amount` if linked. |
| **Supplier Payment** (`purchase.payments.store`) | `{Supplier Ledger}` *(Liability)* | `{Bank / Cash Ledger}` *(Asset)* | Clears liability and reduces cash/bank. | Works, **but** no `DB::transaction()` and no overpayment cap. |
| **Sales Invoice** (`sales.invoices.store`) | `{Customer Ledger}` *(Asset)* | `Sales Account` *(Revenue)* + `GST Output Tax Liability` *(Liability)* | Records receivable, sales income, and tax owed to Govt. | Deducts `StockBatch` outward, **but posts ZERO COGS / Inventory Asset credit!** |
| **Customer Receipt** (`sales.collections.store`) | `{Bank / Cash Ledger}` *(Asset)* | `{Customer Ledger}` *(Asset)* | Cash/bank goes up; customer receivable goes down. | Updates invoice `paid_amount` / `balance_amount` (but not `customers.current_balance`). |
| **Sales Return** (`sales.returns.store`) | `Sales Returns & Inward Allowances` *(Rev Dr)* + `GST Output Tax Liability` | `{Customer Ledger}` *(Asset)* | Cancels revenue/tax owed and lowers customer balance. | If `accept_to_stock`, calls `recordInward()` using **selling `$it['rate']`**, corrupting batch cost! |
| **Stock Adjustment** (`inventory.adjustments.store`) | Shortage/Damage: `Inventory Shortage & Loss` or `Damaged Stock Expense`. Surplus: `Stock on Hand`. | Shortage/Damage: `Stock on Hand`. Surplus: `Inventory Surplus & Gain`. | Aligns GL inventory asset with physical shelf count. | Strictly requires verified batch `cost_price > 0`. |
| **Internal Stock Transfer** (`inventory.transfers.*`) | *(None)* | *(None)* | Moving goods between two godowns of the same company does not change company wealth. | Physical & in-transit quantities move; GL unchanged. Only **Discrepancy Write-Off** posts `Inventory Shortage & Loss Dr / Stock on Hand Cr`. |
| **Material Consumption + Mfg Completion + Wastage** (`daily_operations.approve`) | `Finished Goods Inventory` *(Asset)* + `Production Scrap & Wastage` *(Expense)* | `Raw Materials Inventory` *(Asset)* + `Manufacturing Labor Payable` *(Liability)* + `Manufacturing Overhead Absorbed` *(Expense Cr)* | Transfers RM + labor + overhead value into FG asset, expensing abnormal scrap. | **One combined JV on approval.** No separate `Work-in-Progress` entry; Stage 2 multi-stage ops double-credit `RM` and double-debit `FG`! |
| **Payroll Payment** (`staff.payroll.pay`) | `Manufacturing Labor Payable` *(Liability, up to accrued factory wages)* + `Salaries & Staff Wages` *(Expense)* | `PF & ESI Payable` *(Liab)* + `Salary Advances` *(Asset)* + `Staff Loan Receivables` *(Asset)* + `{Bank Ledger}` *(Asset)* | Settles accrued factory labor liability without double-expensing + pays net salary. | Prevents double-expense for salaried factory workers! Ignores ungenerated piece-rate earnings. |
| **Petty Cash Expense** (`accounts.petty_cash.vouchers.store`) | `{Expense Category Ledger}` *(Expense)* | `Petty Cash - {Account}` *(Asset)* | Records small office/factory cash expense. | Strictly checks `amount <= current_balance` & FY lock. |
| **Bank BRS Adjustment & Capital** | BRS: Bank Charges Dr / Bank Cr (or Bank Dr / Interest Cr). Capital: Bank Dr / Investor Capital Cr. | Contra/Inverse | Reconciles real bank fees/partner equity. | Balanced double-entry vouchers inside `DB::transaction()`. |

### 7.2 Inventory & Accounting Reconciliation (Exact Causes of Mismatch)

Look closely at [`ReportController::inventoryReconciliation()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L265-L329):
- **Left Side (Physical Valuation):** `SUM(stock_batches.quantity * stock_batches.cost_price)` across all godowns.
- **Right Side (General Ledger Valuation):** Sum of `Assets` ledgers where `is_inventory = true` (`Stock on Hand`, `Raw Materials Inventory`, `Finished Goods Inventory`, `Work-in-Progress Inventory`).

**Numerical Example Showing All 3 Active Reconciliation Breaks:**
Suppose SpiceCraft begins clean (`₹0` stock, `₹0` GL):
1. **Buy 500 KG Whole Chilli @ ₹200 = ₹1,00,000 via Purchase Bill:**
   - Physical `StockBatch` = `+₹1,00,000`
   - GL `Stock/Inventory Assets` = **`₹0`** *(because `PurchaseController` debited `Purchase Account` Expense!)*
   - **Variance now = +₹1,00,000** (`Physical > GL`).
2. **Manufacture 980 packets via Daily Operations UI (`create.blade.php`):**
   - Consumes `500 KG` (`-₹1,00,000` from RM batch) + adds ₹3,470 Labor -> GL debits `Finished Goods Inventory` `+₹1,03,470`, credits `Raw Materials Inventory` `-₹1,00,000` (Net GL Inventory Asset = `+₹3,470`).
   - Meanwhile UI omitted output `unit_cost`, so FG `StockBatch` is created with `980 PKT × ₹0.00 = ₹0`!
   - **Physical Valuation drops to `₹0`, while GL Inventory Asset sits at `+₹3,470`** (with `Raw Materials Inventory` showing **negative -₹1,00,000**)!
3. **Sell 500 packets via Sales Invoice (`unit_cost = ₹105.58` if populated):**
   - Physical `StockBatch` drops by `500 × unit_cost`, **but** Sales Invoice posts **no COGS / Inventory Asset credit**, leaving GL Inventory Asset untouched!

All three issues reported in the earlier audit reports remain **Confirmed in current code**.

---

## 8. Inventory Explained

- **Stock Batch (`stock_batches`):** Tracks physical quantity, unit cost (`cost_price`), expiry date, and `status` (`active`, `expired`, `quarantined`) uniquely per `(godown_id, item_id, batch_no)`.
- **Stock Movement (`stock_movements`):** An append-only ledger card recording every change (`inward`, `outward`, `transfer_in`, `transfer_out`, `adjustment_add`, `adjustment_sub`, `return_in`, `return_out`), `reference_type`/`id`, `unit_cost`, and `balance_after`.
- **Batch Deduction & Costing (`InventoryService`):**
  - Specifying a `batch_no` deducts from that exact batch (**Specific Identification**).
  - Using `'DEFAULT'` triggers **FIFO fallback** ordered by `expiry_date` ascending (nulls last), then `id` ascending.
  - Concurrent inward creation uses `INSERT IGNORE` + `lockForUpdate()` to eliminate deadlocks; `recordOutward()` locks rows to forbid negative stock and blocks `quarantined` batches.
- **Department Stock Modes (`Branch` & `Department`):**
  - `Centralized`: Branch uses one `central_godown_id`; production departments consume directly from it.
  - `Multiple Locations`: Departments with `maintains_stock = true` hold their own `default_godown_id`; transfers go through `StockRequest -> Approval -> Dispatch (in_transit_qty) -> Physical Receipt -> Discrepancy / Quarantine / Write-Off / Physical Disposal`.

---

## 9. Manufacturing Explained

- **How it works today:** Manufacturing runs are recorded via `Operations & Production -> Daily Operations -> New Activity Entry` ([`DailyOperationController`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DailyOperationController.php) + [`DailyOperationService`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php)).
- **Employees & Wage Formulas (`calculateEmployeeWage`):** `piece_rate` (`units × rate`), `hourly` (`hours × rate`), `daily_wage` (`salary_amount` prorated under 8h), and `salaried` (`salary / 26 / 8 × hours`). Payroll disburses monthly salaries and settles accrued `Manufacturing Labor Payable` first so salaried factory workers are **not double-expensed**, though piece-rate/hourly DailyOp earnings are not pulled into `PayrollController::generate()`.
- **Wastages (`daily_operation_wastages`):** 7 wastage categories (`process_loss`, `scrap_trimming`, `spillage`, `burnt_defective`, `packaging_damage`, `handling_loss`, `other`). Only `estimated_cost` affects GL capitalization (`Production Scrap & Wastage Dr`); `recoverable_quantity` and `rejected_quantity` are informational unless added as outputs or adjustments.
- **Overheads (`manufacturing_overhead_allocations`):** Supported in backend service & DB table (`0` live rows), **missing from `create.blade.php` form**.
- **Dormant Manufacturing Schema:** `boms`, `bom_items`, and `production_orders` (`0` rows each) exist in schema (`2024_01_01_000011`) but have zero controllers, services, or routes.

---

## 10. Database Explained (All 101 Tables in `common_erp`)

Live `common_erp` table count = **101 tables** grouped below by module, noting live usage (`rows > 0` or actively wired) vs. partial/disconnected:

| Module | Actively Used Tables *(Live Rows)* | Partially Used / Disconnected Tables *(with Reason)* |
|---|---|---|
| **Core & Access** | `companies` (`15`), `branches` (`41`), `company_modules` (`135`), `users` (`73`), `user_company_branches` (`63`), `roles` (`175`), `permissions` (`396`), `role_permissions` (`23056`), `audit_logs` (`134`), `migrations` (`23`) | `system_settings` (`0` — model only, unused in services), `password_reset_tokens` (`0`), `personal_access_tokens` (`0`) |
| **Master Registry** | `departments` (`67`), `godowns` (`39`), `units` (`66`), `categories` (`41`), `subcategories` (`68`), `products` (`39`), `items` (`77`), `vehicles` (`3`), `routes` (`1`), `cities` (`3`), `locations` (`3`), `route_cities` (`2`), `route_locations` (`3`) | — *(All active! Note `items` has no `barcode` or `cost_price`)* |
| **Stakeholders** | `suppliers` (`38`), `customers` (`50`) | `crm_leads` (`0` — **exists in DB & `CompanyModule`, zero controller/routes/views!**); `suppliers.current_balance` & `customers.current_balance` never updated post-create |
| **Staff & HR** | `staff` (`81`), `shifts` (`14`), `holidays` (`15`), `attendances` (`12`), `leave_applications` (`1`), `overtimes` (`1`), `payrolls` (`8`) | `salary_advances` (`0` — wired & tested), `staff_loans` (`0` — wired & tested), `staff_loan_installments` (`0` — wired & tested), `staff_documents` (`0` — upload method exists); **`incentives` (`0`), `staff_allowances` (`0`), `staff_targets` (`0`) — Models exist, ZERO controllers/routes/views!** |
| **Purchase** | `purchase_orders` (`1`), `purchase_order_items` (`1`), `goods_receipt_notes` (`1`), `grn_items` (`1`), `purchase_entries` (`1`), `purchase_entry_items` (`1`), `supplier_payments` (`1`) | `purchase_requests` (`0` — wired), `purchase_request_items` (`0` — wired), `purchase_returns` (`0` — wired), `purchase_return_items` (`0` — wired); **`quality_checks` (`0` — exists in DB & imported in `PurchaseController`, zero routes/UI)**; `purchase_entries.goods_receipt_note_id` never populated |
| **Sales & Delivery** | `sales_orders` (`1`), `sales_order_items` (`1`), `sales_invoices` (`1`), `sales_invoice_items` (`1`), `customer_collections` (`1`) | `sales_returns` (`0` — wired), `sales_return_items` (`0` — wired), `sales_deliveries` (`0` — wired); **`sales_delivery_items` (`0` — never inserted by `deliveryStore()`)** |
| **Inventory & Transit** | `stock_batches` (`54`), `stock_movements` (`197`), `stock_transfers` (`48`), `stock_transfer_items` (`48`) | `stock_requests` (`0`), `stock_request_items` (`0`), `stock_adjustments` (`0`), `stock_adjustment_items` (`0`), `stock_transfer_receipts` (`0`), `stock_transfer_receipt_items` (`0`), `stock_discrepancies` (`0`), `stock_discrepancy_approvals` (`0`) *(All fully wired & tested in `InventoryService`! Note batch `[12]` migration `2026_12_02_000001` pending on `common_erp`)* |
| **Daily Ops & Mfg** | `industry_process_templates` (`46`), `daily_operations` (`24`), `daily_operation_employees` (`24`), `daily_operation_materials` (`24`), `daily_operation_outputs` (`24`), `daily_operation_wastages` (`24`), `daily_operation_distributions` (`24`) | **`boms` (`0`), `bom_items` (`0`), `production_orders` (`0`) — ZERO controllers/services/routes/views!** **`manufacturing_overhead_allocations` (`0`) — backend wired, zero Blade UI inputs!** |
| **Finance & Accounts** | `financial_years` (`13`), `account_groups` (`144`), `ledgers` (`284`), `journal_entries` (`28`), `journal_lines` (`101`), `investors` (`1`), `capital_investments` (`1`), `petty_cash_categories` (`7`) | `bank_reconciliations` (`0` — wired), `bank_reconciliation_items` (`0` — wired), `petty_cash_accounts` (`0` — wired), `petty_cash_vouchers` (`0` — wired), `petty_cash_replenishments` (`0` — wired); **`payment_allocations` (`0`) — model/table exist, ZERO controllers/routes/views!** |

---

## 11. Laravel Architecture Explained (Purchase Bill Execution Trace)

Our app follows standard **Routes -> Middleware -> Controller -> Service -> Eloquent Models -> MySQL (`DB::transaction`) -> Blade View**:

```
User clicks "Save Purchase Bill" (purchase/entries/create.blade.php)
  └─> POST /purchase/entries  [routes/web.php]
        └─> Middleware: web (Session, VerifyCsrfToken, SetCompanyContext) + auth
              └─> PurchaseController::entryStore(Request $request)
                    ├─ 1. Validate inputs + Rule::exists(...)->where('company_id', $companyId)
                    ├─ 2. Check FinancialYear::where('is_closed', true) -> block if locked
                    └─ 3. DB::transaction(function () { ... })
                           ├─ Allocate freight/packaging/loading/other -> landedUnitCost
                           ├─ UnitConversionService::convertToBaseQuantity() -> base_qty
                           ├─ Create PurchaseEntry + PurchaseEntryItem rows
                           ├─ InventoryService::recordInward()
                           │     ├─ INSERT IGNORE stock_batches + lockForUpdate()
                           │     ├─ Update quantity & cost_price
                           │     └─ Create immutable StockMovement audit row
                           ├─ AccountingService::createJournalEntry()
                           │     ├─ Verify abs(Dr - Cr) <= 0.05
                           │     ├─ Create JournalEntry + JournalLine rows
                           │     └─ Ledger::recalculateBalance() for every affected ledger
                           └─ Optional immediate SupplierPayment + Payment JournalEntry
                    └─> Redirect to purchase.entries.show with flash success message
```

---

## 12. Security Explained (Verification Against Real Code)

1. **Authentication:** Session-based Laravel `Auth::attempt` ([`AuthController::login()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/AuthController.php#L21-L51)), checks `$user->is_active`, regenerates session, sets `active_company_id` & `active_branch_id`.
2. **Authorization & RBAC (`Role` + `396 Permissions`):**
   - `inventory.*` routes enforce `permission:<screen>,<action>` middleware AND service-level [`InventoryService::authorizeInventoryActor()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/InventoryService.php#L2219-L2270).
   - **CRITICAL SECURITY GAP:** Routes for `purchase.*`, `sales.*`, `accounts.*`, `staff.*`, `daily_operations.*`, `master.*`, `companies.*`, `reports.*`, and `settings.*` have **NO `permission:` middleware** in [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php)! Any logged-in user in Company A (even a warehouse clerk) can hit `/accounts/vouchers/create` or `/settings/roles` directly unless middleware is added!
3. **Company & Branch Tenant Isolation:** Controllers validate `$model->company_id == $companyId` (abort `403`), validated in 15 tests in `TenantBoundarySecurityTest`. *Gap:* [`SettingsController::auditLogs()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SettingsController.php#L324-L338) queries `AuditLog` globally without `company_id` scope, and [`SetCompanyContext`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Middleware/SetCompanyContext.php#L25-L28) accepts `switch_branch_id` query param without checking branch ownership!
4. **Department Permissions & Separation of Duties (SoD):** Strictly enforced in `InventoryService`: warehouse clerks cannot approve their own stock request, transfer dispatchers cannot confirm receipt, and discrepancy reporters, submitters, dispatchers, and receivers cannot approve/reject their own discrepancy write-offs (`discrepancies.approve` required).
5. **CSRF, SQL Injection, Mass Assignment, Uploads:** `VerifyCsrfToken` active globally; Eloquent/Query Builder parameter binding used (`selectRaw`/`DB::raw` has no user input concatenation); `$fillable` set on models; file uploads validated via `mimes`/`image`/`max:`.
6. **Concurrency, Duplicates & Year Locks:** `InventoryService` uses `DB::transaction`, `lockForUpdate()`, and `INSERT IGNORE` (verified via real `proc_open` multi-process concurrency tests). `PurchaseController::paymentStore` lacks `DB::transaction()` & duplicate check. Closed `FinancialYear` blocks Purchase/Sales/Accounts/Payroll/BRS/PettyCash/Capital/Op-Reversal, **but `DailyOperationController::store` does not block creating/posting a forward Daily Operation in a closed year**.

---

## 13. Reports Explained (All 16 Existing Reports)

### Sample Stock Interpretation (500 KG Whole Chilli)
- **`Stock Balances & Batches` (`inventory.overview`):** Shows raw physical batch quantities (`500.000 KG`, batch `CHILLI-B01`) per godown.
- **`Stock Valuation` (`reports.inventory.valuation`):** Multiplies each batch's `quantity * cost_price` (`500 KG × ₹200 = ₹1,00,000`).
- **`Stock Reconciliation` (`reports.inventory.reconciliation`):** Compares **`Stock Valuation` (₹1,00,000)** against **General Ledger Inventory Asset Accounts**. If variance != ₹0, accounting and warehouse records are out of sync!

| Report (`Menu`) | Business Question Answered & Users | Source Tables | Reliable Today? |
|---|---|---|---|
| **Trial Balance** (`Financial`) | Do all ledger Debits equal Credits? *(Accountants)* | `ledgers`, `journal_lines` | **Reliable** *(recalculates live)*. |
| **Profit & Loss** (`Financial`) | Are we profitable? *(Owner/Accountant)* | `ledgers` (`Revenue`/`Expenses`) | **Shows Cash/Accrual Revenue vs Purchases**, *not true Gross Margin* because Sales doesn't post COGS and Purchases go straight to Expense rather than Opening + Purchases - Closing Stock! **Note:** `start_date`/`end_date` inputs exist in controller, **but `profitAndLoss()` reads lifetime `current_balance` instead of `getMovementBetween($startDate, $endDate)`!** |
| **Balance Sheet** (`Financial`) | Assets vs Liabilities + Equity? *(Owner/Bank)* | `ledgers` (`Assets`, `Liabilities`, `Equity`) + P&L | **Mathematically balanced**, *except Inventory Asset ledger doesn't reflect Purchase Bills or UI DailyOps `unit_cost = 0`*. |
| **Cash Flow** (`Financial`) | Where did cash move? *(Owner/CFO)* | `journal_lines` via `getMovementBetween()` | **Reliable** *(uses period deltas properly)*. |
| **Day Book** (`Financial`) | Every accounting voucher on a date? *(Accountant)* | `journal_entries`, `journal_lines` | **Reliable.** |
| **Stock Valuation & Location Stock** | Total physical stock & value per warehouse? *(Store/Owner)* | `stock_batches`, `godowns`, `items` | **Reliable for Purchases/Transfers**, *shows ₹0 value for web-UI DailyOp outputs!* |
| **Stock Reconciliation** | Does physical stock value match GL Asset ledgers? *(Auditor)* | `stock_batches`, `ledgers` (`is_inventory=true`) | **Accurately detects the Purchase/Mfg/Sales disconnects** described in Section 7.2! |
| **In-Transit Stock / Pending Receipts / Discrepancies / Transfers / Requests** | Track internal movements & transit losses *(Warehouse/Audit)* | `stock_transfers`, `stock_transfer_items`, `stock_discrepancies`, `stock_requests` | **Reliable.** |
| **Material Consumption** | Raw materials consumed per dept/date? *(Production Mgr)* | `daily_operation_materials`, `daily_operations` | **Reliable** for posted ops. |
| **Daily Operations Report** | Productivity, labor hours/cost, output & wastage CSV? *(Ops Mgr)* | `daily_operations` + children | **Reliable** *(excludes `total_overhead_cost` from cards)*. |
| **Sales & Purchase Registers** | Invoices/Bills issued in date range? *(Tax/Billing)* | `sales_invoices`, `purchase_entries` | **Reliable.** |
| **Customer & Supplier Outstanding** | Who owes us / whom we owe? *(Collections/AP)* | `customers`, `suppliers` | **UNRELIABLE TODAY!** Queries stale `customers.current_balance` & `suppliers.current_balance` instead of `ledgers.current_balance`! |
| **Payroll Register** | Monthly salary totals & deductions? *(HR/Accounts)* | `payrolls`, `staff` | **Reliable** for salaried staff. |

**Key Missing Reports:** Stock Aging, Batch-Wise Gross Profitability, Production Yield/Wastage Variance, Work-in-Progress (WIP) Report, Cost of Goods Manufactured (COGM), GST GSTR-1 / GSTR-3B Summary, Bill-Wise AP/AR Aging (`30/60/90 days`).

---

## 14. Multi-Industry Reusability ("One Common ERP → Many Business Types")

You do **not** need separate ERP applications for each industry. The single-database `company_id` + `CompanyModule` + `Branch.stock_mode` + `Department.maintains_stock` architecture already supports one shared codebase divided into four clean layers:

| Feature | Existing Implementation | Recommended Category | Reusable Across Businesses? | Explanation |
|---|---|---|---|---|
| Companies, Branches, Users & Company Roles | Working (`CompanyController`, `SettingsController`) | **Common ERP Core** | Yes (100%) | Needed by every customer regardless of trade. |
| Suppliers, Customers, Chart of Accounts, Ledgers, Vouchers, Financial Reports, BRS, Petty Cash, Capital | Working (`Accounts*`, `PettyCash*`, `Capital*`, `Report*`) | **Common ERP Core** | Yes (100%) | Standard accounting applies identically to spice factories, shops, and workshops. |
| Procurement (PO -> GRN -> Bill -> Return -> Payment) & Sales Orders / Invoices / Collections | Working (with GRN-Bill & COGS gaps noted) | **Common ERP Core** | Yes (100%) | Buying and selling exist in every business (services use Items with no stock or `service` module toggle). |
| Staff Directory, Attendance, Leaves, Overtime, Advances, Loans & Payroll | Working for salaried staff | **Common ERP Core** | Yes (100%) | Needed by all businesses with employees. |
| Centralized vs Multi-Location Dept Stock, Requests, Transit Transfers & Discrepancies | Fully working (`InventoryService`) | **Configurable Feature** | Yes (via `stock_mode`) | Retail/Services turn off internal dept transfers (`centralized`); factories turn on `multiple_locations`. |
| Vehicles, Routes, Cities, Locations & Dispatch Delivery | Partially working (`SalesController::deliveries`) | **Configurable Feature** | For delivery/wholesale businesses | Turn on for wholesale, masala distribution, water supply, hardware delivery; hide for walk-in shops. |
| Price Tiers (`min_price`, `normal_price`, `max_price`) & Unit Conversions | Working | **Configurable Feature** | Yes | Wholesale uses all 3 tiers (`dealer`/`retail`/`MRP`); Retail uses single tier. |
| Daily Operations + BOM + Production Orders + Batch Costing | Operational activity works; BOM/PO dormant | **Optional Industry Module (Manufacturing)** | Across Masala, Food, Beverage, Bakery, Furniture | Disabled for `retail` & `service`; enabled for factories. |
| Fast Barcode POS Billing & Weighing Scale | Missing (`no barcode / POS UI`) | **Optional Industry Module (Retail POS)** | Supermarket, Bakery Counter, Retail | Small optional UI/controller on top of SalesInvoices + StockBatches. |
| Empty Container / Crate Returnable Custody & Van Trip Sheet | Missing (`only Vehicle/Van godown exists`) | **Optional Industry Module (Route Distribution)** | Water Supply, Dairy, Beverage Crates | Built atop existing `Vehicles` + `Routes` + `SalesDeliveries`. |
| Measurements, Fitting Dates & Tailor Job Cards | Missing | **Customer-Specific / Niche Module (Boutique)** | Boutique / Tailoring only | Keeps main ERP uncluttered (`Crm` / `Garment` custom add-on). |
| BOQ, Progress Billing & Site Job Costing | Missing | **Optional Industry / Customer Add-on** | Construction | Should not complicate core retail/manufacturing screens. |
| Vehicle Job Cards, Spare Parts Issue & Service History | Missing | **Optional Industry / Customer Add-on** | Automobile Workshop | Uses `Items` + `Inventory` + `SalesInvoice` + custom job-card header. |

### Readiness Across All 13 Target Business Types (Truthful Assessment)
1. **Wholesale / General Trading:** **Closest to ready today** (already supports Bulk Purchase, Multi-Godown, 3-Tier Customer Pricing, Route Delivery, Credit Sales, PDF Invoices, Collections) — once Purchase->Inventory->COGS reconciliation & Outstanding reports are fixed.
2. **Hardware & Building Materials:** Works cleanly using existing **Unit Conversions** (Bags/Tonnes/KG), Multi-Godown, Delivery Vehicles, Credit Accounts — needs same accounting/outstanding fixes + GST split.
3. **Masala, Food & Beverage Manufacturing:** Physical Dept Transfers & Daily Ops work; needs **Output `unit_cost` auto-calc, Overheads UI, WIP accounting, BOM/Yield checks, and Expiry UI** on Daily Operations before accurate factory costing is achieved.
4. **Bakery & Furniture Manufacturing:** Reuse same Manufacturing + Sales modules; Bakery adds fast POS + daily expiry tracking; Furniture adds `ProductionOrder` linked to Customer Sales Orders.
5. **Supermarket & Retail:** Missing `barcode` field, scanner POS checkout, and 80mm thermal bill printing (`SalesController` today is invoice-style, not cashier-fast).
6. **Water Distribution:** Already has `Vehicles`, `Routes`, `Locations`, `SalesDelivery`, and mobile-van godown helper; needs **Empty Bottle/Crate Return Ledger** + **Driver Cash/Stock Van Sheet**.
7. **Boutique / Tailoring, Construction, Auto Workshop:** Reuse Core Accounts, HR/Payroll, Purchases, Inventory, Invoices; each needs one small domain add-on (Tailor Measurements / Site BOQ / Vehicle Job Card).
8. **Service Business:** Can disable Stock/Production in `CompanyModule`, use `SalesInvoice` + `Accounts` + `HR/Payroll` — **only needs `CheckModuleEnabled` wired to routes** and non-stock service-item bypass on `SalesInvoice` (`SalesController::invoiceStore` currently calls `recordOutward()` unconditionally!).

---

## 15. Current Implementation Status (Master Assessment Matrix)

> **Why No Arbitrary "X% Complete" Number:** A system with 90% of its UI screens built can still be 0% ready to file taxes or reconcile inventory if accounting & costing are disconnected. Below we assess progress honestly across five distinct dimensions.

| Capability / Module | Classification | Evidence |
|---|---|---|
| **Multi-company auth, user-staff linking & company roles** | **Fully implemented and verified** | `AuthController`, `CompanyController`, `SettingsController`, `UserManagementAndCompanyRolesEnhancementTest` (12/12 passing). |
| **Master Registry (Items, Categories, Products, Units, Godowns, Depts, Routes)** | **Fully implemented and verified** | `MasterDataController`, `MasterDataCrudCompletionTest` (8/8 passing). |
| **Internal Stock Requests, Two-Step Transfers, Quarantine, Write-Offs & Physical Disposal** | **Fully implemented and verified** *(on `common_erp_testing`; migration `[12]` pending on `common_erp`)* | `InventoryService`, `FinalStockMovement...Test` (10/10 passing incl. real `proc_open` concurrency), `InternalStockMovement*` (27/27 passing). |
| **Purchase Bills, Returns, Freight Landed Cost & Unit Conversions** | **Implemented but not fully verified across GRN/Reconciliation** | `PurchaseController::entryStore/update/returnStore`. Works standalone, disconnected from GRN & GL Inventory Asset. |
| **Double-Entry Core, Trial Balance, Balance Sheet, Cash Flow, BRS, Petty Cash** | **Implemented** | `AccountingService`, `BankReconciliationController`, `PettyCashController`, `NewErpModulesCompleteTest` (6/6 passing). |
| **Daily Operations Single-Stage Execution & Payroll Labor Settlement** | **Partially implemented** | Backend works & tested (`PhaseFiveEnhancementTest` 8/8 passing); Blade UI lacks overheads & output `unit_cost`, no WIP GL, piece-rate omitted in Payroll generate. |
| **GRN-to-Bill Match, Supplier Payments, Sales Returns, Financial Reports (`P&L` date filter / Outstanding)** | **Partially implemented** | GRN has no stock/billing link; `paymentStore` lacks transaction & cap; `SalesController::returnStore` uses selling rate as stock cost; `customer/supplierOutstanding` read stale columns. |
| **BOMs, Production Orders, Quality Checks, Payment Allocations, CRM Leads, Incentives, Allowances, Targets** | **Exists but disconnected** | DB tables & Models exist (`0` live rows in `common_erp`); zero routes/controllers/UI. |
| **Barcode/POS, CGST/SGST/IGST Split, Sales COGS, Batch Genealogy, Empty Jar Tracking, Tailor/Auto/BOQ** | **Missing** | Confirmed absent across migrations, models, controllers, and Blade files. |

---

## 16. Missing Functionality Summary

1. **Accounting & Tax Bridges:** Perpetually aligned Inventory Asset purchases, Sales COGS entries, CGST/SGST/IGST tax split, Date-ranged P&L (`getMovementBetween`), live Party Outstanding (`ledgers.current_balance`), GST Returns (GSTR-1/3B).
2. **Procurement Controls:** GRN-to-Purchase Bill 3-way matching, `QualityCheck` UI, duplicate vendor invoice prevention, payment transaction & overpayment locks, Purchase/Payment cancellation.
3. **Manufacturing Completeness:** Active `BOM` & `ProductionOrder` workflows, Overheads & Expiry UI in `daily_operations/create`, automatic FG `unit_cost` allocation, `Work-in-Progress Inventory` GL staging, Mass-balance/Yield variance validation, Batch Genealogy (`FG Batch -> RM Batch`).
4. **Security Gaps:** Route-level `permission:` enforcement outside Inventory, `CheckModuleEnabled` route middleware, company-scoped `AuditLog` listing, `FinancialYear` check on Daily Operations creation.
5. **Industry Modules:** Barcode/POS (Supermarket/Retail), Returnable Container/Van Sheet (Water Distribution), Measurement Job Cards (Boutique), Service-Item Flag (Service Companies).

---

## 17. Critical Problems (Ranked by Severity)

### CRITICAL *(Can Cause Wrong Stock, Financial Statements, Payments, or Data Breaches)*
1. **Purchase Account vs. Inventory Asset vs. Missing Sales COGS Reconciliation Drift:**
   - *Code:* [`PurchaseController.php#L567`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/PurchaseController.php#L567), [`SalesController.php#L330-L346`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php#L330-L346).
   - *Real Business Impact:* Buying stock increases Expenses instead of Assets; selling stock reduces physical warehouse value without recording Cost of Goods Sold; manufacturing debits FG Asset while web FG batches get `cost_price = 0`. Balance Sheet Inventory, P&L Gross Profit, and `Stock Reconciliation` cannot be trusted together.
2. **Web-UI Daily Operation Finished Goods Receive `cost_price = 0.00`:**
   - *Code:* [`daily_operations/create.blade.php#L432-L475`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/resources/views/daily_operations/create.blade.php#L432-L475) & [`DailyOperationService.php#L210,374`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Services/DailyOperationService.php#L210).
   - *Real Business Impact:* All finished chilli powder created via the browser appears in `Stock Valuation` as worth **₹0.00** while GL `Finished Goods Inventory` increases by ₹1,00,000+!
3. **Customer & Supplier Outstanding Reports + Dashboard KPIs Read Stale Columns:**
   - *Code:* [`ReportController.php#L420-L442`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/ReportController.php#L420-L442), [`DashboardController.php#L48-L49`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/DashboardController.php#L48-L49).
   - *Real Business Impact:* Credit bills and receipts never update `customers.current_balance` or `suppliers.current_balance`. Business owners looking at Outstanding Reports miss real receivables/payables!
4. **Missing Route Permission Middleware Outside Inventory & Cross-Company Audit Log Leak:**
   - *Code:* [`routes/web.php`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/routes/web.php), [`SettingsController::auditLogs()`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SettingsController.php#L324-L338).
   - *Real Business Impact:* Any authenticated user in a company can access Accounting Vouchers, Payroll, Roles, and global Audit Logs across companies by URL.
5. **`SalesController::returnStore()` Re-Inwards Returned Goods at Selling Price:**
   - *Code:* [`SalesController.php#L728`](file:///c:/Users/user/.gemini/antigravity/scratch/common-erp/app/Http/Controllers/SalesController.php#L728).
   - *Real Business Impact:* Overwrites `StockBatch.cost_price` with the customer's retail selling price, inflating inventory asset valuation.

### HIGH *(Breaks Important Business Workflows)*
6. **GRN Completely Disconnected from Purchase Bill (`goods_receipt_note_id` unused):** Allows double-billing or billing unreceived quantities with zero 3-way match.
7. **`PurchaseController::paymentStore()` Missing `DB::transaction()`, Overpayment Validation, and Duplicate Reference Guard:** Risk of paying ₹1,00,000 on a ₹50,000 bill or leaving orphaned payments if accounting fails.
8. **Multi-Stage Manufacturing Double-Counts GL `Finished Goods Inventory` (`No WIP Posting`):** Stage 2 (Packing) credits `Raw Materials Inventory` and debits `Finished Goods Inventory` again for intermediate stock already posted in Stage 1.
9. **Profit & Loss Date Filter Ignored + Silent GL Skip When Party Ledger Missing:** `profitAndLoss()` sums lifetime `current_balance`; `entryStore()`/`invoiceStore()` skip GL silently if `$supplier->ledger` / `$customer->ledger` is null.
10. **Service Businesses Cannot Invoice Non-Stock Services:** `SalesController::invoiceStore()` calls `recordOutward()` unconditionally (`CheckModuleEnabled` not enforced on routes either).

### MEDIUM *(Incorrect Reporting / Partial Features)*
11. `DailyOperation` Blade form missing Overheads & Expiry inputs; Payroll `generate()` ignores piece-rate/hourly DailyOp wages; `CapitalController::statement()` queries `'contribution'` instead of `'Capital Contribution'`.
12. Dormant DB tables (`boms`, `production_orders`, `quality_checks`, `payment_allocations`, `crm_leads`, `incentives`) and missing CGST/SGST/IGST split.
13. `DailyOperationController::store` does not enforce `FinancialYear::is_closed`; `SetCompanyContext` `switch_branch_id` lacks branch ownership validation.

### LOW *(Usability & Enhancements)*
14. Opening stock entered during `Master -> Items -> Create` posts no GL journal (unlike `Bulk Opening Stock`); `DailyOperation` Distributions bypasses two-step transit receipt; missing Stock Aging & Batch Profitability reports.

---

## 18. Recommended Target Architecture (Preserving What Works)

Keep the existing Laravel MVC + Service architecture (`company_id` multi-tenancy + `InventoryService` + `AccountingService`). Do **not** rewrite what already works! Evolve it cleanly as:
1. **Unify the Financial Spine (Perpetual Inventory Model):** Every Purchase Bill debits `Stock on Hand` / `Raw Materials Inventory` (`Assets`); every Sales Invoice posts COGS (`Cost of Goods Sold Dr / Inventory Cr`); returns restore original batch cost.
2. **Upgrade Manufacturing Costing & WIP Inside `DailyOperationService`:** Auto-calculate `unit_cost = (Mat + Labor + Overhead - AbnormalScrap) / GoodQty` onto outputs, add `operation_stage` (`wip_intermediate` vs `finished_goods`) so intermediate runs post to `Work-in-Progress Inventory`, and connect `boms` / `production_orders` cleanly above `DailyOperation`.
3. **Make Industry Extensions Additive & Gated:** Wire `CheckModuleEnabled` on routes (`sales`, `purchase`, `inventory`, `production`, `vehicle_route`, `quality`, `crm`) and build Barcode POS, Empty Container Custody, and Domain Job Cards as **module-gated add-ons** without cluttering the Common Core.

---

## 19. Practical Solo-Developer Roadmap

| Phase | Priority Tasks | Depends On | Target Completion Criteria |
|---|---|---|---|
| **1. Critical Corrections** *(Fix Trust First)* | 1. Fix `Inventory Reconciliation` alignment (`Purchase` -> Inventory Asset + `Sales` COGS + `SalesReturn` cost preservation).<br>2. Auto-calculate FG `unit_cost` in `DailyOperationService` & add Overheads/Expiry fields in `create.blade.php`.<br>3. Fix `Customer`/`Supplier` Outstanding queries & `Profit & Loss` date filtering.<br>4. Wrap `paymentStore()` in `DB::transaction` + overpayment cap + `CapitalController::statement` fix.<br>5. Add `permission:` & `module.enabled` middleware to all route groups + company-scope `auditLogs()`.<br>6. Run pending migration `[12]` on `common_erp`. | None (Immediate) | Stock Reconciliation variance = `₹0.00` after Purchase -> Mfg -> Sale; Outstanding matches Ledgers; non-admin permissions verified across all modules. |
| **2. Complete Existing Common Modules** | 1. Link `GRN -> PurchaseEntry` (`goods_receipt_note_id`, `billed_qty`, 3-way check, `QualityCheck` screen).<br>2. Allow `service` / non-stock items on Sales Invoices without `recordOutward`.<br>3. Pull piece-rate & hourly `DailyOperationEmployee` wages into `PayrollController::generate()`. | Phase 1 | Full PO -> GRN -> QC -> Bill -> Payment cycle prevents double billing; service companies can invoice cleanly. |
| **3. Configuration Improvements** | 1. Per-company Invoice/Tax rules (`CGST+SGST` vs `IGST` based on state).<br>2. Company-configurable Inventory Accounting mode & Batch-prefix rules (`SUP-YYYYMMDD-SEQ`). | Phase 1 | Zero hardcoded GL assumptions; GST reports exportable. |
| **4. Reusable Manufacturing** | 1. Wire `boms`, `bom_items`, `production_orders` CRUD into `DailyOperation` execution.<br>2. Enable `Work-in-Progress Inventory` GL staging for multi-department manufacturing + Batch Genealogy table.<br>3. Add Yield Variance & COGM reports. | Phases 1–2 | Any factory (Masala, Bakery, Furniture, Food) configures multi-stage recipes & traces `FG -> RM -> GRN -> Supplier` in 1 click. |
| **5. Industry-Specific Modules** *(One at a Time)* | 1. **Retail POS & Barcodes** (`barcode` column + fast cashier screen).<br>2. **Route & Container Distribution** (empty water jar custody + van daily settlement sheet).<br>3. Optional Job Cards (Boutique/Workshop/Construction) only as client demand arrives. | Phases 1–3 | Optional toggles hide/show vertical screens cleanly per company. |
| **6. Commercial Readiness** | Backup/restore playbooks, automated onboarding wizard (COAs, FY, Opening Stock), tenant-isolated smoke tests, and clean seeded starter template (without demo company clutter). | Phases 1–4 | New company onboarded & filing live bills + stock in under 30 minutes. |

### Best Initial Target Businesses for Kerala *(Architectural Judgement, Not Market Survey)*
Based strictly on what our codebase already handles best with minimal extra code *(no invented market statistics)*:
1. **Wholesale & General Distributors (Spices, Groceries, FMCG)** — **#1 Ready First** (existing Multi-Godown, 3 Price Tiers, Unit Conversions, Vehicles & Routes, Credit Management fit immediately after Phase 1 fixes).
2. **Hardware, Sanitaryware & Building Materials Traders** — Reuse the exact Wholesale core with Bag/Ton/SqFt unit conversions and GST billing.
3. **Small/Medium Masala, Food & Packaging Manufacturers** — Ideal next wave once Phase 1–2 + Phase 4 BOM/Output costing fixes are completed.
4. **Water & Beverage Route Distributors** — Ready right after adding the small Returnable Container / Van Settlement sheet on top of existing Vehicle & Route infrastructure.

---

## 20 & Part 13. Final Questions Answered & Executive Summary

1. **What exactly am I building?**  
   A **multi-company, single-codebase Common ERP** on Laravel 10 + MySQL where companies switch optional modules and warehouse configurations instead of installing separate software per business type.
2. **What is the current state of my application?**  
   A working modular prototype with **101 database tables**, **19 controllers**, **5 services**, comprehensive test coverage (`135 tests`), and a hardened Internal Stock Movement module—combined with half-wired accounting/manufacturing bridges that need alignment before live commercial use.
3. **What are the strongest parts of the application?**  
   - **Internal Stock Movement & Discrepancy Engine** (`InventoryService`: centralized/multi-dept config, batch locking, two-step transit receipt, quarantine custody, financial write-off vs physical disposal separation, SoD, restrictive FKs).
   - **Multi-Company Role & Employee-Bound User Management** (`SettingsController`, `CompanyController`).
   - **Double-Entry Bookkeeping Helpers, BRS, Petty Cash & Payroll Advance/Loan Settlement** (`AccountingService`, `BankReconciliationController`, `PettyCashController`, `PayrollController`).
4. **What are the weakest parts?**  
   - **Cross-Module Accounting Discontinuity:** Purchase (`Purchase Account` Expense) vs Opening Stock (`Stock on Hand` Asset) vs Manufacturing (`RM`/`FG` Assets with `₹0` UI output batch cost) vs Sales (no COGS).
   - **Stale Outstanding Reports (`customers`/`suppliers.current_balance`)** and **P&L ignoring date range**.
   - **Security Inconsistency:** Only `inventory.*` routes have `permission:` middleware; other routes lack route RBAC and `CheckModuleEnabled`.
   - **Disconnected Schema Islands:** `boms`, `production_orders`, `quality_checks`, `payment_allocations`, `crm_leads` exist in DB without UI/controller workflows.
5. **Which common ERP modules have already been developed?**  
   Multi-Company/Branch Setup, Master Registry, Suppliers & Customers, Purchase Orders/Bills/Returns/Payments, Sales Orders/Invoices/Returns/Collections, Stock Balances/Transfers/Adjustments/Discrepancies, Staff/Attendance/Leaves/Overtime/Advances/Loans/Payroll, Chart of Accounts/Vouchers/BRS/Petty Cash/Capital, Financial Years, Basic Financial & Stock Reports, User & Role Management.
6. **Which modules are incomplete?**  
   GRN (`no stock/bill linking`), Quality Checks (`table only`), Sales Route Deliveries (`header only`), Manufacturing/Daily Operations (`no UI overheads/output unit_cost, no WIP, dormant BOM/ProductionOrder`), Payment Allocations (`table only`), CRM (`table only`), Outstanding/P&L Reporting accuracy, and non-inventory RBAC route protection.
7. **Which industry modules already exist?**  
   **Industry Process Templates** (`46` pre-seeded labels across 12 industries), **Multi-Department Daily Operations**, and **Vehicles / Routes / Mobile-Van Stock Transfer** infrastructure. No dedicated Barcode POS, Empty Bottle Return, Tailor Measurement, BOQ, or Auto Job Card module exists yet.
8. **How much of my original Common ERP vision have I achieved?**
   - **Core Functionality Breadth:** Broad and strong (most core tables, screens, and single-module vouchers already exist).
   - **End-to-End Workflow Completeness:** Moderate (works well within Inventory Transfers, BRS, and Petty Cash; breaks across `GRN -> Bill`, `Production Cost -> Batch -> Sale`, and `Service Invoicing`).
   - **Accounting & Valuation Correctness:** Unfinished across module boundaries (individual vouchers balance, **but** Inventory Asset, COGS, P&L date filter, and Party Outstanding reports do not reconcile end-to-end yet).
   - **Industry Reusability:** Promising architectural bones (`company_id`, `CompanyModule`, `Department.maintains_stock`, `UnitConversionService`), **but** needs `CheckModuleEnabled` route guards and service-item support so non-trading/non-manufacturing firms aren't forced through stock paths.
   - **Commercial Readiness:** **Pre-commercial / Beta stage.** Safe for structured internal/staging testing after running pending migration `[12]`, **not ready to sell** to live paying clients until Phase 1 critical accounting & RBAC fixes are completed.
9. **Which parts can be reused for different businesses?**  
   ~80% of the structural core: Auth/Company/Roles, Master Registry, Suppliers/Customers, Purchase/Sales Invoices, StockBatches/Transfers, Accounting/BRS/PettyCash/Capital, and HR/Payroll.
10. **What prevents me from selling this ERP commercially today?**  
    (1) Inventory Reconciliation & P&L/Outstanding inaccuracies (clients lose trust immediately when reports disagree with bank/cash/stock), (2) missing route-level permissions on Finance/Sales/Purchase/Settings, (3) missing GRN->Bill & CGST/SGST/IGST tax breakdown required by Indian GST businesses, and (4) missing Retail POS / Barcode for shops.
11. **What should I NOT develop yet?**  
    Do **not** build Niche Industry Modules yet (Construction BOQ, Auto Workshop Job Cards, Boutique Measurements, CRM pipeline, Mobile Apps) before fixing the Core Financial, Inventory, and Security foundation!
12. **What is the single most important thing I should do next?**  
    Fix **Cross-Module Accounting & Report Integrity** (Phase 1): align Purchase -> Inventory Asset -> DailyOp Output `unit_cost` -> Sales COGS, fix Customer/Supplier Outstanding & P&L date range, and add `permission:` middleware to all route groups.
13. **What is the realistic path from the current application to the final Common ERP?**  
    Follow the 6-phase roadmap in Section 19 sequentially: harden financial/security trust first -> complete GRN/Service/Payroll loops -> add GST & configurable company rules -> connect reusable BOM/ProductionOrders/WIP -> launch first with Kerala Wholesale/Hardware traders while adding Retail POS & Water Distribution as clean optional toggles.

---

### ONE CLEAR EXECUTIVE SUMMARY
You have built an impressive, real-world **Laravel 10 multi-company ERP foundation** containing 101 tables, double-entry finance, HR/payroll, and a battle-tested internal stock movement system; however, while **individual screens and vouchers work**, **cross-module financial alignment** (Purchases posting to Expense while Inventory/Manufacturing/Sales track Asset/COGS inconsistently, web-UI production outputs saving at `₹0` cost, stale party Outstanding queries, and missing RBAC middleware on non-inventory routes) currently blocks commercial deployment—making **Phase 1 financial & security unification** far more valuable than building any new industry screens.

### ONE RECOMMENDED NEXT ACTION
Review Sections **7.2 (Reconciliation)**, **17 (Critical Problems)**, and **19 (Phase 1 Roadmap)** with your architecture advisor, and approve a focused **Phase 1 Critical Financial & Security Alignment Plan** (fixing Purchase/Sales/DailyOp Inventory GL & Output Costing, Outstanding/P&L queries, Payment transaction guards, and non-inventory Route Permissions) **before** starting any new industry module.
