# Common ERP – Master-to-Transaction Workflow & Data Lifecycle Guide
## Complete Technical and Business Mapping from Setup Registries to Financial Statements

**Target Persona:** Malabar Taste Foods Pvt Ltd (Food Manufacturing & Spice Processing)  
**Document Purpose:** Explains how master data configurations control operational behavior, transaction constraints, automated double-entry postings, and financial reporting.

---

## 1. Master Data Governance Architecture

In Common ERP, master records are not passive reference tables; they actively dictate the business rules, automated calculations, and validation barriers across transactional workflows. 

```
+----------------------------------------------------------------------------------------------------+
|                               MASTER-TO-TRANSACTION DATA PIPELINE                                  |
+----------------------------------------------------------------------------------------------------+
  [ Master Data Configuration ]                     [ Transactional Execution ]
  
  Item Price Levels (Min, Normal, Max) -----------> Sales Invoicing (Auto-enforces Price Tier)
  Customer Price Level Tier            -----------> Sales Invoice Item Rate Selection
  Godown Location Type                 -----------> Inward / Outward / Transit Isolation
  Department Stock Flag & Godowns      -----------> Production Consumption vs Stock Requests
  Branch Stock Mode                    -----------> Multi-location Transfer vs Centralized Deduction
  Supplier / Customer Creation         -----------> Auto-creates Creditor / Debtor Ledgers
  Employee Salary Structure            -----------> Automated Monthly Payroll Accrual & Payout
  Process Templates                    -----------> Daily Manufacturing Activity Lines
+----------------------------------------------------------------------------------------------------+
```

---

## 2. Core Master Data Mechanisms & Operational Impact

### 2.1 Three-Tier Price Levels & Customer Pricing Governance
In `MasterDataController.php` and `CustomerController.php`:
- Every `Item` defines three mandatory price boundaries:
  1. `min_price`: Lowest permitted wholesale rate (volume discount floor).
  2. `normal_price`: Standard wholesale and supermarket list price.
  3. `max_price`: Maximum Retail Price (MRP) for direct consumer packaging.
- Every `Customer` has an assigned `price_level` (`minimum`, `normal`, or `maximum`):
  - **Wholesale Distributors** (`minimum`): Automatically pull `item.min_price`.
  - **Supermarkets & Retailers** (`normal`): Automatically pull `item.normal_price`.
  - **Consumer Stores & Institutions** (`maximum`): Automatically pull `item.max_price`.
- **Operational Impact:** When a billing clerk selects a customer in `sales.invoices.create`, the rate field is automatically populated with the customer's contracted tier. Sales staff cannot inadvertently bill a wholesale distributor at retail rates or sell below the company's approved minimum margin floor.

### 2.2 Godown Location Types & Movement Semantics
In `Godown.php` and `InventoryService.php`:
- Godowns are classified by `location_type`:
  - `warehouse`: Bulk storage facilities (accepts supplier inward and bulk opening stock).
  - `store`: Departmental holding locations (holds working raw materials).
  - `production_unit`: Processing floors (receives internal transfers and issues daily consumption).
  - `transit`: Moving inventory (mobile sales vans or inter-facility transfer holding).
- **Operational Impact:** Restricts transaction entry. A supplier Purchase Bill cannot inward directly into a transit van; internal production activities must inward finished products into a designated finished goods warehouse.

### 2.3 Departmental Stock Flag & Branch Stock Mode
In `Department.php` and `Branch.php`:
- A department has a boolean flag: `maintains_stock`.
  - If `true`, the department **must** have a designated `default_godown_id`.
  - If `false`, the department cannot hold stock directly and must source materials on demand.
- A branch has a configured `stock_mode`:
  - `centralized`: All manufacturing consumption is drawn directly from the central raw material godown. Internal transfers are optional.
  - `multiple_locations`: Departments hold independent inventory. To consume materials in production, goods **must first** be transferred from the central warehouse to the department store via formal dispatch and receipt.
- **Operational Impact:** Enforces physical custody. Staff cannot consume materials that have not been formally received by their department storekeeper.

### 2.4 Automated Subsidiary Ledger Provisioning
In `SupplierController.php` and `CustomerController.php`:
- When a new `Supplier` is created, the system checks for `Sundry Creditors (Suppliers)` in `AccountGroup` (creating it if missing) and automatically creates a dedicated subsidiary `Ledger` linked to `supplier.ledger_id`.
- When a new `Customer` is created, the system auto-provisions a `Sundry Debtors (Customers)` subsidiary `Ledger` linked to `customer.ledger_id`.
- **Operational Impact:** Eliminates manual accounting intervention. Every commercial bill or invoice immediately updates individual vendor payables and customer receivables without requiring accountants to manually set up ledger codes.

---

## 3. End-to-End Business Lifecycles

---

### 3.1 Procurement Lifecycle: Purchase-to-Pay (P2P)

```
[ Purchase Request (PR) ] 
       │ (Internal stock replenishment requirement)
       ▼
[ Purchase Order (PO) ] 
       │ (Commercial commitment issued to Supplier; zero GL posting)
       ▼
[ Goods Receipt Note (GRN) ] 
       │ (Dock arrival & physical count verification)
       ▼
[ Purchase Bill / Inward Entry ] 
       │
       ├──► Physical Inward: Creates/increments StockBatch in WH-RAW-01
       ├──► Inventory Movement: Logs StockMovement (type: purchase)
       └──► Accounting Journal: 
              Debit: Purchase / Raw Material Expense
              Debit: Input CGST / SGST Tax Asset
              Credit: Supplier Subsidiary Ledger (Accounts Payable)
       ▼
[ Supplier Payment Voucher ] 
       └──► Accounting Journal:
              Debit: Supplier Subsidiary Ledger (Reduces AP)
              Credit: Federal Bank Current A/c (Reduces Bank Asset)
```

#### Step-by-Step Data Flow:
1. **Requisition & Ordering:** Reorder quantities configured in `items` trigger purchase requisitions when stock drops below threshold. A Purchase Order is generated (`PO-2026-0001`) referencing supplier `SUP-WAY-01`.
2. **Dock Inward:** When the shipment arrives, a Purchase Bill is saved (`BILL-2026-0001`).
3. **Inventory Creation:** The system creates a `StockBatch` record with `batch_no = 'BAT-CHILLI-MAY-01'`, `quantity = 1000.000 KG`, and `cost_price = 135.00`.
4. **General Ledger Posting:** Automatically generates a balanced `JournalEntry`:
   - `Debit`: Purchase Expense = `₹1,35,000.00`
   - `Debit`: Input Tax Asset = `₹6,750.00`
   - `Credit`: Wayanad Organic Farmers Cooperative Ledger = `₹1,41,750.00`
5. **Settlement:** When paid, a `SupplierPayment` voucher debits the vendor's ledger and credits `Federal Bank Current A/c`, reducing bank balance and clearing accounts payable.

---

### 3.2 Manufacturing & Daily Operations Lifecycle

```
[ Raw Materials in Central Godown (WH-RAW-01) ]
       │
       ▼ (Internal Stock Request & Transfer)
[ Department Processing Store (WH-PROD-01) ]
       │
       ▼ (Daily Operations Activity Entry)
+-------------------------------------------------------------+
| 1. Select Process: Spices Grinding & Pulverizing            |
| 2. Consume Raw Stock: -500 KG Whole Dried Red Chilli        |
| 3. Produce Finished Goods: +980 PCH Chilli Powder 500g      |
| 4. Record Loss: 10 KG Dust & Stem Wastage                   |
| 5. Allocate Direct Labor: Suresh Nambiar, Manoj Das         |
+-------------------------------------------------------------+
       │
       ├──► Stock Deduction: WH-PROD-01 Chilli batch reduced by 500 KG
       ├──► Stock Inward: WH-FG-01 receives 980 PCH under new batch BAT-FG-CHI-0501
       └──► Cost Capitalization Journal:
              Debit: Finished Goods Stock Asset (WH-FG-01)
              Credit: Raw Material Inventory Asset (WH-PROD-01)
              Credit: Direct Manufacturing Labor Clearing
```

#### Step-by-Step Data Flow:
1. **Material Transfer:** Production supervisor submits request `REQ-01` for 500 KG raw chilli. Warehouse dispatches batch `BAT-CHILLI-MAY-01`. Destination department confirms receipt into `WH-PROD-01`.
2. **Production Run:** Supervisor opens **Daily Operations** > **New Activity Entry**. Selects template `Spices Grinding & Pulverizing`.
3. **Atomic Processing:** Upon clicking **Complete Activity**, `DailyOperationService` atomically:
   - Decrements raw batch balance by 500.000 KG.
   - Logs `StockMovement` of type `consumption`.
   - Creates new finished goods batch `BAT-FG-CHI-0501` in `WH-FG-01` with 980 PCH.
   - Posts balanced manufacturing cost journal voucher.

---

### 3.3 Commercial Sales Lifecycle: Order-to-Cash (O2C)

```
[ Customer Sales Order (SO) ] 
       │ (Advance booking; reserves stock)
       ▼
[ Sales Invoice Creation ] 
       │
       ├──► Price Tier Check: Customer assigned 'normal' -> Item pulled @ ₹110.00
       ├──► Stock Balance Lock: Verifies >= 200 PCH in BAT-FG-CHI-0501
       ├──► Physical Outward: WH-FG-01 batch decremented by 200 PCH
       ├──► Inventory Movement: Logs StockMovement (type: sales)
       └──► Accounting Journal:
              Debit: Customer Subsidiary Ledger (Accounts Receivable)
              Credit: Sales / Operating Revenue Ledger
              Credit: Output CGST / SGST Tax Liability
       ▼
[ Dispatch & Route Delivery ] 
       │ (Assigns shipment to Van KL-11-BH-4512 & Driver Manoj Das)
       ▼
[ Customer Collection Receipt ] 
       └──► Accounting Journal:
              Debit: Federal Bank Current A/c (Increases Bank Asset)
              Credit: Customer Subsidiary Ledger (Reduces AR)
```

#### Step-by-Step Data Flow:
1. **Invoicing:** Sales clerk creates invoice `INV-2026-0001` for `Calicut Hypermarket Consortium`.
2. **Price Governance:** System identifies customer has `price_level = 'normal'`, pulling rate `₹110.00` for `Malabar Red Chilli Powder 500g Pouch`.
3. **Inventory Outward:** `StockBatch` `BAT-FG-CHI-0501` in `WH-FG-01` decrements by 200 PCH (balance updates from 980 to 780 PCH).
4. **General Ledger Posting:**
   - `Debit`: Calicut Hypermarket Consortium Ledger = `₹23,100.00`
   - `Credit`: Sales Revenue = `₹22,000.00`
   - `Credit`: Output Tax Liability = `₹1,100.00`
5. **Collection:** When payment arrives, a `CustomerCollection` voucher debits `Federal Bank Current A/c` and credits customer's ledger, clearing receivables.

---

### 3.4 Internal Stock Movement & Transit Discrepancy Lifecycle

```
[ Stock Request: 50 KG ]
       │
       ▼
[ Warehouse Batch Dispatch: 50 KG ] (In-Transit = 50 KG)
       │
       ▼ (Physical Dock Receipt)
+-------------------------------------------------------------+
| Received Sound:   45 KG (Inwards to Active Batch in WH-PROD)|
| Damaged Goods:     5 KG (Inwards to Quarantined Batch)      |
| Missing / Short:   0 KG (In-Transit cleared)                |
+-------------------------------------------------------------+
       │
       ├──► Damaged Discrepancy logged (Status: reported)
       ▼
[ Submit Discrepancy Write-Off ] (Status: pending_approval)
       │ (Validates cost price: ₹150.00/KG; Rejects if cost is missing)
       ▼
[ Authorized Manager Approval ]
       │ (Locks quarantine batch; asserts qty <= batch.quantity)
       │
       ├──► Physical Disposition: 'physically_disposed_and_scrapped'
       ├──► Quarantine Batch: Reduced to 0.000 KG
       └──► Balanced Journal Entry:
              Debit: Damaged & Expired Stock Expense ($750.00)
              Credit: Stock on Hand Inventory Asset ($750.00)
```

---

### 3.5 Human Resources & Monthly Payroll Lifecycle

```
[ Staff Directory: Basic ₹35K, HRA ₹12K, Allowances ₹8K = Gross ₹55K ]
       │
       ▼ (Daily Attendance marked: 26 Days Present, 1 Day LOP)
[ Monthly Payroll Generation: May 2026 ]
       │
       ├──► LOP Deduction: (1 / 27) * Gross = ₹2,037.04
       ├──► Statutory PF (12% of Basic): ₹4,200.00
       ├──► Salary Advance Recovery: ₹5,000.00
       ├──► Net Payable: Calculated automatically
       ▼
[ Disburse Payroll Voucher ]
       └──► Accounting Journal:
              Debit: Salaries & Wages Expense Account
              Credit: Employee Salary Advance Asset
              Credit: PF & Statutory Deduction Payable
              Credit: Federal Bank Current A/c (Net Bank Transfer)
```

---

## 4. Financial Statements Integration Map

Every transactional lifecycle terminates in the general ledger and automatically updates company financial statements:

| Transaction Type | Debit Impact | Credit Impact | Statements Affected |
|------------------|--------------|---------------|---------------------|
| **Opening Stock** | Stock on Hand Asset | Opening Balance Equity | Balance Sheet (Inventory & Equity) |
| **Purchase Inward** | Purchase Expense & Input Tax | Supplier Accounts Payable | Profit & Loss & Balance Sheet |
| **Supplier Payment** | Supplier Accounts Payable | Federal Bank Current A/c | Balance Sheet & Cash Flow |
| **Sales Invoice** | Customer Accounts Receivable | Sales Revenue & Output Tax | Profit & Loss & Balance Sheet |
| **Customer Receipt**| Federal Bank Current A/c | Customer Accounts Receivable | Balance Sheet & Cash Flow |
| **Damaged Write-Off**| Damaged Stock Expense | Stock on Hand Asset | Profit & Loss & Balance Sheet |
| **Payroll Payout** | Salaries & Wages Expense | Federal Bank & PF Payable | Profit & Loss & Balance Sheet |
| **Petty Cash Expense**| Office Printing & Tea Expense| Factory Petty Cash | Profit & Loss & Balance Sheet |
