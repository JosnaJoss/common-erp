# Common ERP – Complete Screen Execution Order & Operational Workflow Manual

**Company Persona:** Malabar Taste Foods (Food Manufacturing & Spice Processing)  
**Document Type:** Master Screen-by-Screen Execution Sequence & Dependency Architecture  
**Target Audience:** Business Owners, Operations Directors, ERP Implementers, QA Engineers, and End Users

---

## 1. Executive Summary & Master Execution Order

A common failure in ERP implementations is attempting to enter operational transactions (such as Purchase Bills or Sales Invoices) before the underlying master registries, ledger hierarchies, and location structures are configured. In Common ERP, strict foreign-key integrity constraints, database transaction guards, and company-isolation scopes require a deterministic, sequence-driven configuration.

The diagram below illustrates the mandatory 12-phase operational sequence required for a company to transition from initial registration to live business operations:

```
+----------------------------------------------------------------------------------------------------+
|                               MASTER SCREEN EXECUTION ROADMAP                                      |
+----------------------------------------------------------------------------------------------------+
  PHASE 1: Enterprise Setup (Company & Branches)
     ↓
  PHASE 2: Fiscal & Accounting Foundation (Financial Years, Chart of Accounts, Bank & Cash Ledgers)
     ↓
  PHASE 3: Operational Facilities & Organization (Godowns/Warehouses, Departments, Stock Mode Config)
     ↓
  PHASE 4: Human Resources Infrastructure (Staff Directory, Designations, Salary Structures)
     ↓
  PHASE 5: Access Control & User Administration (Company Roles, Permissions, User Accounts)
     ↓
  PHASE 6: Product Catalog & Item Hierarchy (Categories, Subcategories, Units, Products, Items, Tiers)
     ↓
  PHASE 7: Commercial Stakeholders (Suppliers & Auto-Creditors, Customers & Auto-Debtors, Pricing)
     ↓
  PHASE 8: Opening Balances & Cut-over Setup (Ledger Opening Balances, Bulk Opening Stock Batches)
     ↓
  PHASE 9: Procurement Workflow (Purchase Requests, Purchase Orders, GRNs, Inward Bills, Payments)
     ↓
  PHASE 10: Internal Logistics & Production (Stock Requests, Transfers, Daily Operations, Batches)
     ↓
  PHASE 11: Commercial Sales & Distribution (Sales Orders, Invoices, Delivery Routes, Collections)
     ↓
  PHASE 12: Period-End Bookkeeping, Payroll & Auditing (Reconciliation, Payroll, Financial Statements)
+----------------------------------------------------------------------------------------------------+
```

---

## 2. Phase-by-Phase Screen Execution Breakdown

---

### PHASE 1: ENTERPRISE & MULTI-BRANCH SETUP

---

#### 1.1 Company Registration & Configuration
- **Sidebar Menu:** Enterprise Setup
- **Submenu / Screen Name:** Companies & Branches (`route('companies.index')` / `route('companies.create')`)
- **Purpose:** Registers the primary legal business entity, legal identity numbers, fiscal boundaries, base currency, and default enabled operational modules.
- **Why Needed:** Every transaction, user, ledger, item, customer, and warehouse in Common ERP requires a valid, non-null `company_id`. Without a company, no other feature can function.
- **Status:** **MANDATORY (System Prerequisite #1)**
- **When to Use:** Initial system setup on Day 1 by the System Super Administrator.
- **Step-by-Step Procedure:**
  1. Navigate to **Enterprise Setup** > **Companies & Branches**.
  2. Click the **Register Company** button.
  3. Fill in the company legal name, code, and select business type (`Manufacturing`).
  4. Provide registration numbers (GST, PAN, Incorporation Number).
  5. Select base currency (`INR`) and symbol (`₹`).
  6. Set the official financial year start and end dates.
  7. Click **Save Company**.
- **Realistic Example Data (Malabar Taste Foods):**
  - *Company Name:* `Malabar Taste Foods Pvt Ltd`
  - *Code:* `MTF-01`
  - *Business Type:* `manufacturing`
  - *GST Number:* `32AABCM1234F1Z5`
  - *PAN Number:* `AABCM1234F`
  - *Currency:* `INR` (`₹`)
  - *Financial Year Start:* `2026-04-01`
  - *Financial Year End:* `2027-03-31`
  - *Address:* `Plot 42, KINFRA Food Processing Park, Kakkancherry, Kozhikode, Kerala - 673001`
- **Dependencies & Next Steps:**
  - *Prerequisites:* None.
  - *System Auto-Action:* Automatically creates the default branch (`Head Office / Main Branch`, Code: `HQ-01`), activates default modules (`staff_hr`, `inventory`, `purchase`, `sales`, `accounts`, `production`, `vehicle_route`), and seeds default company roles.
  - *Next Screen:* Company Branches Configuration.
- **Accounting & Business Impact:** Defines the legal reporting entity for statutory tax filings and consolidated Balance Sheets.

---

#### 1.2 Branch & Facility Registration
- **Sidebar Menu:** Enterprise Setup
- **Submenu / Screen Name:** Companies & Branches > Branch Manager (`route('companies.branches.store')`)
- **Purpose:** Configures regional operating units, distribution hubs, processing plants, and physical sales offices under the parent company.
- **Why Needed:** Multi-location inventory, department allocations, daily attendance, vehicle fleet, and regional sales require explicit branch attribution.
- **Status:** **MANDATORY** (At least one branch; default HQ created automatically).
- **When to Use:** Immediately after company registration.
- **Step-by-Step Procedure:**
  1. In the Company detail view, click **Add Branch**.
  2. Enter branch name, unique branch code, and address.
  3. Set branch stock operating mode (`centralized` or `multiple_locations`).
  4. Save branch.
- **Realistic Example Data:**
  - *Branch 1 (Auto-Created HQ):* `Kozhikode Central Plant & HQ` (`HQ-01`), Main Branch: `Yes`.
  - *Branch 2 (New Regional Hub):* `Kochi Distribution Center` (`BR-KOC`), Main Branch: `No`, Address: `Building 12, Industrial Area, Kalamassery, Ernakulam - 683104`.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Company Registration (1.1).
  - *Next Screen:* Module Activation (1.3).
- **Accounting & Business Impact:** Enables branch-wise trial balance segmentation and inter-branch inventory tracking.

---

#### 1.3 Module Activation
- **Sidebar Menu:** Administration
- **Submenu / Screen Name:** Module Activation (`route('settings.modules.index')`)
- **Purpose:** Selectively enables or disables core functional modules based on business license and industry needs.
- **Why Needed:** Eliminates clutter by hiding unused workflows (e.g. vehicle delivery routing or daily operations if not required).
- **Status:** **OPTIONAL / VERIFICATION**
- **When to Use:** Right after branch setup, before configuring master data.
- **Step-by-Step Procedure:**
  1. Navigate to **Administration** > **Module Activation**.
  2. Verify that `staff_hr`, `inventory`, `purchase`, `sales`, `accounts`, `production`, and `vehicle_route` are toggled `ON`.
  3. Click **Update Modules**.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Company Registration (1.1).
  - *Next Screen:* Financial Years (2.1).

---

### PHASE 2: FISCAL & ACCOUNTING FOUNDATION

---

#### 2.1 Financial Years Setup
- **Sidebar Menu:** Finance & Bookkeeping
- **Submenu / Screen Name:** Financial Years (`route('accounts.financial_years.index')`)
- **Purpose:** Defines accounting periods, year-start/end boundaries, and controls period locking to prevent backdated tampering.
- **Why Needed:** Every journal entry, voucher, purchase bill, and sales invoice must belong to an active, unlocked financial year.
- **Status:** **MANDATORY**
- **When to Use:** Before creating accounting vouchers, opening balances, or ledger transactions.
- **Step-by-Step Procedure:**
  1. Navigate to **Finance & Bookkeeping** > **Financial Years**.
  2. Click **New Financial Year**.
  3. Enter title, start date, and end date.
  4. Ensure `is_locked` is unchecked.
  5. Click **Create Financial Year**.
- **Realistic Example Data:**
  - *Title:* `FY 2026-27`
  - *Start Date:* `2026-04-01`
  - *End Date:* `2027-03-31`
  - *Status:* `Active / Unlocked`
- **Dependencies & Next Steps:**
  - *Prerequisites:* Company Registration (1.1).
  - *Next Screen:* Chart of Accounts & General Ledgers (2.2).
- **Accounting & Business Impact:** Enforces financial closure rules. Closed/locked years reject new transaction postings.

---

#### 2.2 Chart of Accounts & General Ledgers
- **Sidebar Menu:** Finance & Bookkeeping
- **Submenu / Screen Name:** Ledgers & Balances (`route('accounts.ledgers.index')`) & Chart of Accounts (`route('accounts.chart_of_accounts')`)
- **Purpose:** Configures company bank accounts, cash registers, equity funds, tax ledgers, and operating expense categories.
- **Why Needed:** All commercial transactions (bills, invoices, payroll, write-offs) map to specific General Ledger accounts.
- **Status:** **MANDATORY**
- **When to Use:** Before registering suppliers, customers, opening balances, or bank entries.
- **Step-by-Step Procedure:**
  1. Navigate to **Finance & Bookkeeping** > **Ledgers & Balances**.
  2. Click **New Ledger**.
  3. Select Account Group (`Bank & Cash Accounts`, `Duties & Taxes`, `Direct Expenses`, etc.).
  4. Enter ledger name, unique ledger code, and specify if it is a bank or cash account.
  5. Enter opening balance and select balance type (`Debit` for asset/expense, `Credit` for liability/equity).
  6. Click **Save Ledger**.
- **Realistic Example Data (Malabar Taste Foods):**
  - *Ledger 1 (Operating Bank):* `Federal Bank Current A/c` (Code: `BANK-FED-01`, Group: `Bank & Cash Accounts`, Type: `Bank`, Opening: `₹15,00,000.00 Dr`)
  - *Ledger 2 (Petty Cash):* `Plant Petty Cash` (Code: `CASH-PLANT-01`, Group: `Bank & Cash Accounts`, Type: `Cash`, Opening: `₹25,000.00 Dr`)
  - *Ledger 3 (Capital):* `Shareholders Paid-up Capital` (Code: `EQ-CAP-01`, Group: `Capital & Reserves`, Type: `Equity`, Opening: `₹25,00,000.00 Cr`)
  - *Ledger 4 (Taxes):* `Input CGST 6%` (Code: `TAX-IN-CGST-6`, Group: `Duties & Taxes`, Opening: `₹0.00`)
  - *Ledger 5 (Taxes):* `Input SGST 6%` (Code: `TAX-IN-SGST-6`, Group: `Duties & Taxes`, Opening: `₹0.00`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Financial Year (2.1), Account Groups.
  - *Next Screen:* Warehouses & Godowns (3.1).
- **Accounting & Business Impact:** Directly dictates trial balance debits and credits.

---

### PHASE 3: OPERATIONAL FACILITIES & DEPARTMENTS

---

#### 3.1 Godowns / Warehouses
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Godowns / Warehouses (`route('master.godowns.index')`)
- **Purpose:** Registers physical physical storage facilities, raw material godowns, quarantine storage, cold rooms, and dispatch bays.
- **Why Needed:** Items cannot exist in the abstract; every stock balance, receipt, purchase inward, and production batch requires a specific `godown_id`.
- **Status:** **MANDATORY**
- **When to Use:** Before creating departments, opening stock, or purchase bills.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Godowns / Warehouses**.
  2. Click **Add Godown**.
  3. Select Branch (`HQ-01` or `BR-KOC`).
  4. Enter Godown Code, Name, and Location Type (`warehouse`, `store`, `production_unit`, `transit`).
  5. Provide physical address and contact phone.
  6. Click **Save Godown**.
- **Realistic Example Data:**
  - *Godown 1:* `Raw Materials Central Godown` (Code: `WH-RAW-01`, Branch: `HQ-01`, Type: `warehouse`)
  - *Godown 2:* `Finished Goods Dispatch Warehouse` (Code: `WH-FG-01`, Branch: `HQ-01`, Type: `warehouse`)
  - *Godown 3:* `Spices Processing Store` (Code: `WH-PROD-01`, Branch: `HQ-01`, Type: `production_unit`)
  - *Godown 4:* `Kochi Distribution Transit Store` (Code: `WH-KOC-01`, Branch: `BR-KOC`, Type: `transit`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Branch (1.2).
  - *Next Screen:* Departments (3.2).
- **Accounting & Business Impact:** Enables location-specific inventory valuation and prevents cross-branch stock leakage.

---

#### 3.2 Company Departments
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Departments (`route('master.departments.index')`)
- **Purpose:** Defines organizational divisions, operational units, and stock-holding internal departments.
- **Why Needed:** Employees belong to departments; internal stock requests move goods between departments; daily production logs consumption against departmental store locations.
- **Status:** **MANDATORY**
- **When to Use:** Immediately after creating Godowns, before registering Staff.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Departments**.
  2. Click **Add Department**.
  3. Select Branch. Enter Name and Department Code.
  4. Select Department Type (`production`, `packing`, `quality`, `warehouse`, `sales`, `accounts`, `general`).
  5. Check **Maintains Stock** if this department holds internal materials.
  6. Select Default Godown and Source Warehouse Godown.
  7. Leave Manager empty for now (assigned after Staff registration).
  8. Click **Save Department**.
- **Realistic Example Data:**
  - *Dept 1:* `Spices Grinding & Processing` (Code: `DEPT-PROD`, Type: `production`, Maintains Stock: `Yes`, Default: `WH-PROD-01`, Source: `WH-RAW-01`)
  - *Dept 2:* `Pouch Packing & Boxing` (Code: `DEPT-PACK`, Type: `packing`, Maintains Stock: `No`, Source: `WH-RAW-01`)
  - *Dept 3:* `Central Warehousing & Logistics` (Code: `DEPT-LOG`, Type: `warehouse`, Maintains Stock: `Yes`, Default: `WH-RAW-01`, Source: `WH-RAW-01`)
  - *Dept 4:* `Finance & Administration` (Code: `DEPT-FIN`, Type: `accounts`, Maintains Stock: `No`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Branches (1.2), Godowns (3.1).
  - *Next Screen:* Branch Stock Mode Configuration (3.3).

---

#### 3.3 Branch Stock Mode Configuration
- **Sidebar Menu:** Inventory & Warehousing
- **Submenu / Screen Name:** Stock Mode Config (`route('inventory.configuration')`)
- **Purpose:** Configures whether a branch operates in `centralized` stock mode (all departments consume directly from central warehouse) or `multiple_locations` mode (departments hold independent stock and use transfer requests).
- **Why Needed:** Controls validation rules in production consumption and daily operations.
- **Status:** **MANDATORY**
- **When to Use:** After departments and godowns are configured.
- **Step-by-Step Procedure:**
  1. Navigate to **Inventory & Warehousing** > **Stock Mode Config**.
  2. Select Branch (`HQ-01`).
  3. Select Stock Mode: `multiple_locations`.
  4. Designate Central Godown (`WH-RAW-01`).
  5. Click **Update Configuration**.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Godowns (3.1), Departments (3.2).
  - *Next Screen:* Staff Directory (4.1).

---

### PHASE 4: HUMAN RESOURCES & EMPLOYEE DIRECTORY

---

#### 4.1 Staff Directory
- **Sidebar Menu:** Staff & Human Resources
- **Submenu / Screen Name:** Staff Directory (`route('staff.index')` / `route('staff.create')`)
- **Purpose:** Registers all company employees, designations, employment terms, compensation structures, statutory details (PAN, Aadhaar), and supervisor relationships.
- **Why Needed:** System user logins **must** link to an employee (`staff_id` is required in user creation); drivers must link to vehicles; daily operations assign staff to shifts.
- **Status:** **MANDATORY**
- **When to Use:** Before creating user logins, vehicle drivers, or running payroll.
- **Step-by-Step Procedure:**
  1. Navigate to **Staff & Human Resources** > **Staff Directory**.
  2. Click **Add Staff**.
  3. Select Branch and Department.
  4. Enter Employee ID, First Name, Last Name, Email, and Phone.
  5. Select Gender and Date of Birth.
  6. Enter Designation (`Plant Manager`, `Warehouse Supervisor`, `Accounts Officer`, etc.).
  7. Select Employee Type (`salaried` or `daily_wage`).
  8. Configure Compensation: Enter Basic Salary, HRA, Allowances, Gross Monthly Salary.
  9. Enter Date of Joining.
  10. Click **Save Staff**.
- **Realistic Example Data (Malabar Taste Foods):**
  - *Staff 1 (Plant Manager):* Suresh Nambiar (Emp ID: `MTF-EMP-001`, Dept: `DEPT-PROD`, Designation: `Plant Operations Manager`, Type: `salaried`, Gross: `₹55,000.00`, Basic: `₹35,000.00`, HRA: `₹12,000.00`)
  - *Staff 2 (Warehouse Officer):* Rajesh Kumar (Emp ID: `MTF-EMP-002`, Dept: `DEPT-LOG`, Designation: `Warehouse & Logistics Lead`, Type: `salaried`, Gross: `₹32,000.00`)
  - *Staff 3 (Finance Manager):* Deepa Varma (Emp ID: `MTF-EMP-003`, Dept: `DEPT-FIN`, Designation: `Chief Financial Officer`, Type: `salaried`, Gross: `₹65,000.00`)
  - *Staff 4 (Van Driver / Logistics):* Manoj Das (Emp ID: `MTF-EMP-004`, Dept: `DEPT-LOG`, Designation: `Senior Delivery Driver`, Type: `daily_wage`, Rate: `₹850.00 / day`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Branch (1.2), Departments (3.2).
  - *Next Screen:* Update Department Managers, then User Management (5.1).
- **Accounting & Business Impact:** Forms the basis of monthly payroll accruals and manufacturing labor cost capitalization.

---

### PHASE 5: ACCESS CONTROL & USER ADMINISTRATION

---

#### 5.1 Company Roles & Permissions
- **Sidebar Menu:** Administration
- **Submenu / Screen Name:** Roles & Permissions (`route('settings.roles.index')`)
- **Purpose:** Configures granular permissions for company staff (who can approve stock transfers, enter purchase bills, disburse payroll, or approve write-offs).
- **Why Needed:** Enforces segregation of duties (e.g. warehouse dispatchers cannot receive goods; inventory reporters cannot approve their own financial write-offs).
- **Status:** **MANDATORY / VERIFICATION**
- **When to Use:** Before creating user accounts.
- **Step-by-Step Procedure:**
  1. Navigate to **Administration** > **Roles & Permissions**.
  2. Inspect auto-seeded company roles (`Company Administrator`, `Operations Manager`, `Storekeeper`, `Accountant`).
  3. To customize, click **Edit Permissions** on a role.
  4. Check required functional capabilities and click **Save Role**.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Company Registration (1.1).
  - *Next Screen:* User Management (5.2).

---

#### 5.2 User Management (Employee-Linked User Accounts)
- **Sidebar Menu:** Administration
- **Submenu / Screen Name:** User Management (`route('settings.users.index')`)
- **Purpose:** Creates secure authentication credentials (email & password) linked directly to verified employees.
- **Why Needed:** Staff cannot log into the ERP without an active user account. User creation in Common ERP strictly requires selecting an existing employee (`staff_id`).
- **Status:** **MANDATORY**
- **When to Use:** After Staff registration (Phase 4).
- **Step-by-Step Procedure:**
  1. Navigate to **Administration** > **User Management**.
  2. Click **Create User**.
  3. Select Employee from the dropdown (only displays employees of the active company without accounts).
  4. Enter Login Email, Temporary Password (minimum 6 characters), and Phone.
  5. Select Role (`Company Administrator`, `Accountant`, `Storekeeper`).
  6. Select Assigned Branch. Ensure **Is Active** is checked.
  7. Click **Create User Account**.
- **Realistic Example Data:**
  - *User 1 (Admin/Finance):* Deepa Varma (`deepa.varma@malabartaste.com`), Role: `Company Administrator`, Staff: `MTF-EMP-003`.
  - *User 2 (Warehouse):* Rajesh Kumar (`rajesh.warehouse@malabartaste.com`), Role: `Storekeeper`, Staff: `MTF-EMP-002`.
  - *User 3 (Plant Manager):* Suresh Nambiar (`suresh.plant@malabartaste.com`), Role: `Operations Manager`, Staff: `MTF-EMP-001`.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Staff Directory (4.1), Company Roles (5.1).
  - *Next Screen:* Units of Measure (6.1).

---

### PHASE 6: PRODUCT CATALOG, ITEM REGISTRY & PRICING TIERS

---

#### 6.1 Units of Measure (UOM)
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Units of Measure (`route('master.units.index')`)
- **Purpose:** Configures standard physical units of measurement (Kilogram, Gram, Liter, Box, Pouch, Carton) and conversion factors.
- **Why Needed:** Every raw material, bulk spice, and finished packaging item requires a unit of measure for stock ledger quantification.
- **Status:** **MANDATORY**
- **When to Use:** Before creating categories, products, or items.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Units of Measure**.
  2. Click **Add Unit**.
  3. Enter Name, Symbol, Unit Type (`weight`, `volume`, `quantity`), and Conversion Factor.
  4. Click **Save Unit**.
- **Realistic Example Data:**
  - *Unit 1:* `Kilogram` (Symbol: `KG`, Type: `weight`, Factor: `1.000`)
  - *Unit 2:* `Gram` (Symbol: `GM`, Type: `weight`, Factor: `0.001`)
  - *Unit 3:* `Pouch` (Symbol: `PCH`, Type: `quantity`, Factor: `1.000`)
  - *Unit 4:* `Master Carton` (Symbol: `CTN`, Type: `quantity`, Factor: `24.000`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Company Registration (1.1).
  - *Next Screen:* Categories & Subcategories (6.2).

---

#### 6.2 Categories & Subcategories
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Categories (`route('master.categories.index')`)
- **Purpose:** Groups inventory items logically for analytics, stock valuation, and tax classification.
- **Why Needed:** Products and Items inherit tax and reporting classifications from their parent category.
- **Status:** **MANDATORY**
- **When to Use:** Immediately after Units of Measure.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Categories**.
  2. Click **Add Category**. Enter Name (`Whole Raw Spices`), Code (`CAT-RAW-SPICE`), Description. Save.
  3. Under the category, click **Add Subcategory**. Enter Name (`Chilli & Peppers`), Code (`SUB-CHILLI`). Save.
  4. Create Finished Goods Category (`Packaged Spice Powders`, Code: `CAT-FG-SPICE`), Subcategory (`Consumer Pouches`, Code: `SUB-POUCH`).
- **Dependencies & Next Steps:**
  - *Prerequisites:* Units of Measure (6.1).
  - *Next Screen:* Products (6.3).

---

#### 6.3 Products Master
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Products (`route('master.products.index')`)
- **Purpose:** Defines the generic product line or brand umbrella before itemizing specific SKU weights and package sizes.
- **Why Needed:** Links multiple package variants (e.g. 100g, 250g, 500g) under one master commercial product entity.
- **Status:** **MANDATORY**
- **When to Use:** After categories, before creating items.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Products**.
  2. Click **Add Product**.
  3. Select Category (`CAT-FG-SPICE`) and Subcategory (`SUB-POUCH`).
  4. Enter Product Name, Code, and Brand Description.
  5. Click **Save Product**.
- **Realistic Example Data:**
  - *Product 1:* `Malabar Supreme Red Chilli Powder` (Code: `PROD-CHILLI-01`)
  - *Product 2:* `Malabar Golden Turmeric Powder` (Code: `PROD-TURM-01`)
  - *Product 3:* `Raw Whole Spices - Bulk` (Code: `PROD-RAW-BULK`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Categories & Subcategories (6.2).
  - *Next Screen:* Items & Price Levels (6.4).

---

#### 6.4 Items & Price Levels (SKU Registry)
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Items & Price Levels (`route('master.items.index')` / `route('master.items.create')`)
- **Purpose:** Registers individual billable and inventoriable Stock Keeping Units (SKUs), defines three-tier price levels (Minimum, Normal, Maximum), tax HSN codes, reorder thresholds, and image uploads.
- **Why Needed:** The absolute core of purchase, sales, and manufacturing. No purchase bill, sales invoice, production entry, or stock batch can exist without an Item ID.
- **Status:** **MANDATORY**
- **When to Use:** After products, categories, and units are created.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Items & Price Levels**.
  2. Click **Add Item**.
  3. Select Category, Subcategory, Product, and Unit of Measure (`KG` or `PCH`).
  4. Enter Item Name and unique Item Code.
  5. Select Item Type (`raw_material`, `sales_item`, or `both`).
  6. Enter Reorder Quantity and HSN Code.
  7. Configure Pricing Tiers:
     - **Minimum Price:** Lowest allowed wholesale price floor.
     - **Normal Price:** Standard wholesale/retail list price.
     - **Maximum Price:** Maximum Retail Price (MRP).
  8. Enter GST Percentage (`5%` or `12%`).
  9. Upload product image (JPG/PNG).
  10. Click **Save Item**.
- **Realistic Example Data (Malabar Taste Foods):**
  - *Item 1 (Raw Material):* `Whole Dried Red Chilli Guntur Grade` (Code: `RM-CHILLI-01`, Unit: `KG`, Type: `raw_material`, Min: `₹120.00`, Normal: `₹140.00`, Max: `₹160.00`, GST: `5%`, HSN: `09042110`, Reorder: `500 KG`)
  - *Item 2 (Finished Good):* `Malabar Red Chilli Powder 500g Pouch` (Code: `FG-CHILLI-500G`, Unit: `PCH`, Type: `sales_item`, Min: `₹95.00`, Normal: `₹110.00`, Max: `₹125.00`, GST: `5%`, HSN: `09042211`, Reorder: `200 PCH`)
  - *Item 3 (Packaging):* `Poly Packaging Pouch 500g Pre-printed` (Code: `PKG-POUCH-500`, Unit: `PCH`, Type: `raw_material`, Min: `₹2.50`, Normal: `₹3.00`, Max: `₹3.50`, GST: `12%`, HSN: `39232100`, Reorder: `1000 PCH`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Units (6.1), Categories (6.2), Products (6.3).
  - *Next Screen:* Vehicles & Routes (6.5), then Suppliers (7.1).
- **Accounting & Business Impact:** Normal price serves as the authoritative inventory valuation fallback; price levels govern customer invoice margins; GST % dictates automated tax ledger calculations.

---

#### 6.5 Fleet, Vehicles & Distribution Routes
- **Sidebar Menu:** Master Data
- **Submenu / Screen Name:** Vehicles & Drivers (`route('master.vehicles.index')`) & Territory & Routes (`route('master.routes.index')`)
- **Purpose:** Registers distribution vans, transport fleet, delivery drivers, sales territories, cities, and store delivery routes.
- **Why Needed:** Required for route delivery scheduling, van sales daily operations, and customer dispatch chalans.
- **Status:** **OPTIONAL** (Mandatory if distribution/van sales module is used).
- **When to Use:** Before registering customer delivery locations.
- **Step-by-Step Procedure:**
  1. Navigate to **Master Data** > **Master Registry** > **Territory & Routes**.
  2. Create City (`Kozhikode City`, `Kochi Metro`).
  3. Create Route (`Route 1: Kozhikode Beach - Mavoor Road`, `Route 2: Kochi Edapally - Kakkanad`).
  4. Navigate to **Vehicles & Drivers**. Click **Add Vehicle**.
  5. Enter Registration Number (`KL-11-BH-4512`), Vehicle Type (`Mobile Delivery Van`), Capacity (`1.5 Ton`), and assign Driver (`Manoj Das`, Staff ID: `MTF-EMP-004`). Save.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Staff Directory (4.1).
  - *Next Screen:* Suppliers (7.1).

---

### PHASE 7: COMMERCIAL STAKEHOLDERS (SUPPLIERS & CUSTOMERS)

---

#### 7.1 Supplier Management
- **Sidebar Menu:** Stakeholders
- **Submenu / Screen Name:** Suppliers (`route('suppliers.index')` / `route('suppliers.create')`)
- **Purpose:** Registers raw material vendors, farmers' collectives, packaging suppliers, and service providers.
- **Why Needed:** Purchase Orders, Goods Receipt Notes, and Purchase Bills strictly require a valid `supplier_id`.
- **Status:** **MANDATORY**
- **When to Use:** Before entering purchase orders or purchase inward bills.
- **Step-by-Step Procedure:**
  1. Navigate to **Stakeholders** > **Suppliers**.
  2. Click **Add Supplier**.
  3. Enter Supplier Name, Unique Code, Contact Person, Phone, Email, and Address.
  4. Enter GSTIN and PAN.
  5. Enter Opening Balance and select Balance Type (`Credit` for payable balance).
  6. Click **Save Supplier**.
- **Realistic Example Data:**
  - *Supplier 1:* `Wayanad Organic Farmers Cooperative` (Code: `SUP-WAY-01`, Contact: `K. Narayanan`, Phone: `9847123456`, GST: `32AAACW1122D1Z8`, Opening Balance: `₹45,000.00 Cr`, City: `Kalpetta, Wayanad`)
  - *Supplier 2:* `Cochin Poly Packs Pvt Ltd` (Code: `SUP-CPP-01`, Contact: `Mathew Philip`, Phone: `9847987654`, GST: `32AAACP5566K1Z2`, Opening Balance: `₹12,500.00 Cr`, City: `Kochi`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Company & Branches (Phase 1).
  - *System Auto-Action:* Automatically creates a dedicated subsidiary Ledger under `Sundry Creditors (Suppliers)` linked to this supplier.
  - *Next Screen:* Customers & Pricing (7.2).
- **Accounting & Business Impact:** Dictates Accounts Payable (AP) ledger balances, aging schedules, and supplier payment vouchers.

---

#### 7.2 Customer Registry & Customer-Specific Pricing
- **Sidebar Menu:** Stakeholders
- **Submenu / Screen Name:** Customers & Pricing (`route('customers.index')` / `route('customers.create')`)
- **Purpose:** Registers wholesale distributors, supermarket chains, retail grocers, and export clients; configures credit limits and assigned price tiers.
- **Why Needed:** Sales Orders and Invoices require a valid `customer_id`.
- **Status:** **MANDATORY**
- **When to Use:** Before entering sales orders, invoices, or customer collections.
- **Step-by-Step Procedure:**
  1. Navigate to **Stakeholders** > **Customers & Pricing**.
  2. Click **Add Customer**.
  3. Enter Customer Name, Shop/Trade Name, Code, Phone, Email, and Billing Address.
  4. Select Assigned Route and Location.
  5. Enter GST Number and PAN Number.
  6. Select **Price Level**:
     - `minimum` for large volume bulk wholesalers.
     - `normal` for standard retail supermarkets.
     - `maximum` for direct retail consumer stores.
  7. Enter Opening Balance and Balance Type (`Debit` for outstanding receivable).
  8. Click **Save Customer**.
- **Realistic Example Data:**
  - *Customer 1 (Wholesaler):* `Malabar Spices Wholesale Mart` (Code: `CUST-MKT-01`, Trade Name: `Malabar Wholesalers`, Route: `Route 1`, Price Level: `minimum`, Opening: `₹65,000.00 Dr`, GST: `32AABCM9988P1Z1`)
  - *Customer 2 (Supermarket):* `Calicut Hypermarket Consortium` (Code: `CUST-CHC-01`, Trade Name: `Calicut Hyper`, Route: `Route 1`, Price Level: `normal`, Opening: `₹35,000.00 Dr`, GST: `32AABCC4433E1Z4`)
- **Dependencies & Next Steps:**
  - *Prerequisites:* Routes & Locations (6.5).
  - *System Auto-Action:* Automatically creates a dedicated subsidiary Ledger under `Sundry Debtors (Customers)`.
  - *Next Screen:* Opening Balances & Bulk Stock (Phase 8).
- **Accounting & Business Impact:** Dictates Accounts Receivable (AR) ledger balances, customer aging, credit risk, and automatic sales invoice item price resolution.

---

### PHASE 8: OPENING BALANCES & CUT-OVER SETUP

---

#### 8.1 Ledger Opening Balance Verification
- **Sidebar Menu:** Finance & Bookkeeping
- **Submenu / Screen Name:** Ledgers & Balances (`route('accounts.ledgers.index')`)
- **Purpose:** Verifies that cut-over opening balances for capital, cash, bank accounts, suppliers, and customers reconcile.
- **Why Needed:** Ensures the opening Trial Balance balances (Debits = Credits) before operational transactions begin.
- **Status:** **MANDATORY**
- **When to Use:** Immediately before entering opening physical inventory.
- **Step-by-Step Procedure:**
  1. Navigate to **Finance & Bookkeeping** > **Ledgers & Balances**.
  2. Review the list of all active ledgers and their opening debit/credit amounts.
  3. Navigate to **ERP Reports** > **Trial Balance** to verify that Total Debits equal Total Credits.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Ledgers (2.2), Suppliers (7.1), Customers (7.2).
  - *Next Screen:* Bulk Opening Stock (8.2).

---

#### 8.2 Bulk Opening Stock & Batch Allocation
- **Sidebar Menu:** Inventory & Warehousing
- **Submenu / Screen Name:** Bulk Opening Stock (`route('inventory.opening_stock.index')`)
- **Purpose:** Inwards physical opening inventory into specific warehouses with batch numbers, unit costs, and expiry dates.
- **Why Needed:** Sales and manufacturing cannot occur without available physical stock in warehouse batches.
- **Status:** **MANDATORY**
- **When to Use:** At system cut-over, before the first sales invoice or production run.
- **Step-by-Step Procedure:**
  1. Navigate to **Inventory & Warehousing** > **Stock Management** > **Bulk Opening Stock**.
  2. Select Target Godown (`Raw Materials Central Godown - WH-RAW-01`).
  3. In the item grid, enter:
     - Quantity on hand.
     - Actual unit cost price.
     - Batch Number and Expiry Date.
  4. Click **Record Opening Stock**.
- **Realistic Example Data:**
  - *Entry 1 in WH-RAW-01:* `Whole Dried Red Chilli Guntur Grade` | Qty: `2,000.000 KG` | Cost: `₹140.00 / KG` | Batch: `BAT-CHILLI-OPEN-01` | Expiry: `2027-03-31` | Valuation: `₹2,80,000.00`
  - *Entry 2 in WH-RAW-01:* `Poly Packaging Pouch 500g` | Qty: `5,000.000 PCH` | Cost: `₹3.00 / PCH` | Batch: `BAT-PKG-OPEN-01` | Expiry: `2028-12-31` | Valuation: `₹15,000.00`
- **Dependencies & Next Steps:**
  - *Prerequisites:* Godowns (3.1), Items (6.4).
  - *System Auto-Action:* 
    1. Creates `StockBatch` records with active status.
    2. Logs `StockMovement` records of type `opening`.
    3. **Posts an automated balanced Journal Entry:**
       - **Debit:** `Stock on Hand Asset` (`₹2,95,000.00`)
       - **Credit:** `Opening Balance Equity` (`₹2,95,000.00`)
  - *Next Screen:* Stock Balances Overview to verify inventory, then Purchase Operations (Phase 9).
- **Accounting & Business Impact:** Establishes initial inventory asset value on the Balance Sheet.

---

### PHASE 9: PROCUREMENT OPERATIONS (PURCHASE-TO-PAY)

---

#### 9.1 Purchase Requests (PR)
- **Sidebar Menu:** Procurement
- **Submenu / Screen Name:** Purchase Requests (`route('purchase.requests.index')`)
- **Purpose:** Internal department requisition to purchase raw materials or packaging items when reorder levels are reached.
- **Status:** **OPTIONAL** (Can create direct PO).
- **When to Use:** When department supervisors identify replenishment needs.

---

#### 9.2 Purchase Orders (PO)
- **Sidebar Menu:** Procurement
- **Submenu / Screen Name:** Purchase Orders (PO) (`route('purchase.orders.index')`)
- **Purpose:** Issues legally binding commercial purchase contracts to approved suppliers with delivery dates and terms.
- **Why Needed:** Authorizes vendor shipments and sets contracted unit prices.
- **Status:** **RECOMMENDED / STANDARD**
- **When to Use:** Prior to receiving raw materials.
- **Step-by-Step Procedure:**
  1. Navigate to **Procurement** > **Purchase Operations** > **Purchase Orders (PO)**.
  2. Click **New Purchase Order**.
  3. Select Supplier (`Wayanad Organic Farmers Cooperative`), Branch, and Delivery Godown (`WH-RAW-01`).
  4. Select Order Date and Expected Delivery Date.
  5. Add items, quantities, agreed purchase rates, and GST rates.
  6. Click **Save Purchase Order**.
- **Realistic Example Data:**
  - *PO No:* `PO-2026-0001` | Supplier: `Wayanad Organic Farmers Collective`
  - *Item:* `Whole Dried Red Chilli Guntur Grade` | Qty: `1,000.000 KG` | Rate: `₹135.00 / KG` | Subtotal: `₹1,35,000.00` | GST 5%: `₹6,750.00` | Total: `₹1,41,750.00`
- **Dependencies & Next Steps:**
  - *Prerequisites:* Supplier (7.1), Items (6.4), Delivery Godown (3.1).
  - *Next Screen:* Goods Receipts (GRN) or Purchase Bills.
- **Accounting & Business Impact:** No financial ledger posting (commitment only).

---

#### 9.3 Goods Receipts (GRN)
- **Sidebar Menu:** Procurement
- **Submenu / Screen Name:** Goods Receipts (GRN) (`route('purchase.grns.index')`)
- **Purpose:** Documents dock arrival, vehicle unlading, and physical count verification against the PO.
- **Status:** **OPTIONAL** (Required if company enforces 3-way matching before financial bill entry).

---

#### 9.4 Purchase Bills / Inward Entry
- **Sidebar Menu:** Procurement
- **Submenu / Screen Name:** Purchase Bills / Inward (`route('purchase.entries.index')` / `route('purchase.entries.create')`)
- **Purpose:** Records the final tax invoice received from the supplier, creates traceable stock batches in the warehouse, and books Accounts Payable.
- **Why Needed:** Increases physical inventory stock batches and creates legally compliant GST input tax credits and supplier payables.
- **Status:** **MANDATORY**
- **When to Use:** When vendor delivery and invoice arrive at the warehouse.
- **Step-by-Step Procedure:**
  1. Navigate to **Procurement** > **Purchase Operations** > **Purchase Bills / Inward**.
  2. Click **New Purchase Bill**.
  3. Select Supplier (`Wayanad Organic Farmers Cooperative`), Receiving Godown (`WH-RAW-01`), and Bill Date.
  4. Enter Supplier Invoice No (`INV-WAY-9821`).
  5. Add line items: Select item, enter quantity, rate, batch number (`BAT-CHILLI-MAY-01`), and expiry date.
  6. Review tax calculations (CGST/SGST/IGST).
  7. Select Payment Mode (`credit` or `bank/cash`).
  8. Click **Save Purchase Bill**.
- **Realistic Example Data:**
  - *Bill No:* `BILL-2026-0001` | Supplier: `Wayanad Organic Farmers Collective`
  - *Line:* `1,000 KG Dried Red Chilli @ ₹135.00 = ₹1,35,000.00` + `5% GST (₹6,750.00)` = `Total ₹1,41,750.00`
- **Dependencies & Next Steps:**
  - *Prerequisites:* Supplier (7.1), Godown (3.1), Items (6.4), Financial Year (2.1).
  - *System Auto-Action:*
    1. Inwards `1,000 KG` into `StockBatch` in `WH-RAW-01`.
    2. Logs inward `StockMovement`.
    3. **Posts an automated balanced Journal Entry:**
       - **Debit:** `Purchase / Raw Material Expense` (`₹1,35,000.00`)
       - **Debit:** `Input CGST / SGST Tax Ledger` (`₹6,750.00`)
       - **Credit:** `Supplier Subsidiary Ledger (Sundry Creditors)` (`₹1,41,750.00`)
  - *Next Screen:* Supplier Payments (9.5) when paying the vendor, or Production / Sales.
- **Accounting & Business Impact:** Increases current assets (stock) and current liabilities (supplier payable).

---

#### 9.5 Supplier Payments
- **Sidebar Menu:** Procurement
- **Submenu / Screen Name:** Supplier Payments (`route('purchase.payments.index')`)
- **Purpose:** Records disbursement of funds to vendors against outstanding purchase bills.
- **Status:** **MANDATORY** (When settling vendor accounts).
- **When to Use:** When bank transfer, cheque, or cash payment is issued to a vendor.
- **Step-by-Step Procedure:**
  1. Navigate to **Procurement** > **Purchase Operations** > **Supplier Payments**.
  2. Click **Record Payment**.
  3. Select Supplier (`Wayanad Organic Farmers Cooperative`).
  4. Select Paying Bank Ledger (`Federal Bank Current A/c`).
  5. Enter Amount Paid (`₹1,41,750.00`), Reference / UTR Number (`UTR-FED-8849201`), and Payment Date.
  6. Click **Confirm Payment**.
- **Accounting & Business Impact:**
  - **Debit:** Supplier Ledger (reduces accounts payable by `₹1,41,750.00`).
  - **Credit:** Bank Ledger (reduces bank balance by `₹1,41,750.00`).

---

### PHASE 10: INTERNAL LOGISTICS, PRODUCTION & DAILY OPERATIONS

---

#### 10.1 Internal Stock Requests
- **Sidebar Menu:** Inventory & Warehousing
- **Submenu / Screen Name:** Internal Stock Requests (`route('inventory.requests.index')`)
- **Purpose:** Production departments request raw materials from central storage.
- **Status:** **MANDATORY** (In `multiple_locations` mode).
- **When to Use:** When manufacturing floor requires materials for processing.
- **Step-by-Step Procedure:**
  1. Navigate to **Inventory & Warehousing** > **Stock Management** > **Internal Stock Requests**.
  2. Click **New Request**.
  3. Select Requesting Department (`Spices Grinding & Processing - DEPT-PROD`), Source Warehouse (`WH-RAW-01`), and Priority.
  4. Add items and requested quantities (`500 KG Whole Dried Red Chilli`).
  5. Click **Submit Request**.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Departments (3.2), Godowns (3.1), Items (6.4).
  - *Next Screen:* Godown Transfers (10.2).

---

#### 10.2 Godown Transfers (Dispatch & Receipt)
- **Sidebar Menu:** Inventory & Warehousing
- **Submenu / Screen Name:** Godown Transfers (`route('inventory.transfers')`)
- **Purpose:** Executes two-step physical stock movements: warehouse dispatch and department receipt.
- **Why Needed:** Guarantees stock in transit is tracked; prevents inventory from disappearing between buildings.
- **Status:** **MANDATORY**
- **When to Use:** When physical goods leave central warehouse for production floor.
- **Step-by-Step Procedure:**
  1. Under Approved Requests, click **Dispatch**.
  2. Select source batch (`BAT-CHILLI-MAY-01`), enter dispatch quantity (`500 KG`), and click **Confirm Dispatch**. (Status: `in_transit`).
  3. At the destination dock, the receiving supervisor clicks **Receive Goods**.
  4. Enters received sound quantity, damaged quantity (if any), and shortage.
  5. Clicks **Confirm Receipt**.
- **Accounting & Business Impact:** Transfers stock from source godown batch to destination godown batch. If discrepancies occur, logs records for investigation.

---

#### 10.3 Daily Operations (Manufacturing & Packaging Activity)
- **Sidebar Menu:** Operations & Production
- **Submenu / Screen Name:** New Activity Entry (`route('daily_operations.create')`) & Daily Work Records (`route('daily_operations.index')`)
- **Purpose:** Records daily production runs, material consumption, output batches, wastage, and labor allocation.
- **Why Needed:** Converts raw materials into finished consumer goods and updates batch inventory atomically.
- **Status:** **MANDATORY** (For Manufacturing companies).
- **When to Use:** At the end of every production shift.
- **Step-by-Step Procedure:**
  1. Navigate to **Operations & Production** > **Daily Operations** > **New Activity Entry**.
  2. Select Date, Branch, and Department (`DEPT-PROD`).
  3. Select Process Template (`Spices Grinding & Pulverizing`).
  4. Under **Material Consumption**: Select raw material item (`Whole Dried Red Chilli`), source batch, and consumed quantity (`500.000 KG`).
  5. Under **Finished Output**: Select finished item (`Malabar Red Chilli Powder 500g Pouch`), destination godown (`WH-FG-01`), produced quantity (`980 PCH`), new batch number (`BAT-FG-CHI-0501`), and expiry date.
  6. Under **Wastage / Loss**: Record processing loss (`10.000 KG` dust/stem wastage).
  7. Under **Labor**: Assign working staff (`Suresh Nambiar`, `Manoj Das`).
  8. Save as `in_progress`, then click **Complete Activity**.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Stock availability in department godown, Process Templates, Staff.
  - *System Auto-Action:*
    1. Deducts `500 KG` raw chilli from `WH-PROD-01` batch.
    2. Adds `980 PCH` of finished chilli powder into `WH-FG-01` active batch.
    3. Posts manufacturing cost capitalization journal entry.
  - *Next Screen:* Sales Operations (Phase 11).
- **Accounting & Business Impact:** Capitalizes raw materials and direct labor into finished goods inventory value.

---

### PHASE 11: COMMERCIAL SALES & DISTRIBUTION (ORDER-TO-CASH)

---

#### 11.1 Sales Orders (SO)
- **Sidebar Menu:** Commercial & Sales
- **Submenu / Screen Name:** Sales Orders (SO) (`route('sales.orders.index')`)
- **Purpose:** Records customer purchase orders and reserves stock for shipment.
- **Status:** **RECOMMENDED** (Can generate direct Sales Invoice).
- **When to Use:** When customer places an advance order.

---

#### 11.2 Sales Invoices
- **Sidebar Menu:** Commercial & Sales
- **Submenu / Screen Name:** Sales Invoices (`route('sales.invoices.index')` / `route('sales.invoices.create')`)
- **Purpose:** Generates official tax invoices, deducts finished goods from warehouse batches, applies customer-specific price tiers, and books Accounts Receivable.
- **Why Needed:** Core revenue-generating transaction.
- **Status:** **MANDATORY**
- **When to Use:** When goods are invoiced and dispatched to customers.
- **Step-by-Step Procedure:**
  1. Navigate to **Commercial & Sales** > **Sales Operations** > **Sales Invoices**.
  2. Click **New Sales Invoice**.
  3. Select Customer (`Calicut Hypermarket Consortium`), Dispatch Godown (`WH-FG-01`), and Invoice Date.
  4. System automatically applies customer's price tier (`normal`).
  5. Add Item (`Malabar Red Chilli Powder 500g Pouch`), select Batch (`BAT-FG-CHI-0501`), enter Quantity (`200 PCH`).
  6. System auto-populates rate (`₹110.00 / PCH`), calculates 5% GST (`₹1,100.00`), total `₹23,100.00`.
  7. Select Payment Terms (`credit`, 15 days).
  8. Click **Save & Print Invoice**.
- **Dependencies & Next Steps:**
  - *Prerequisites:* Customer (7.2), Finished Goods Stock Batch (10.3), Financial Year (2.1).
  - *System Auto-Action:*
    1. Deducts `200 PCH` from `BAT-FG-CHI-0501` in `WH-FG-01`.
    2. Logs outward `StockMovement`.
    3. **Posts an automated balanced Journal Entry:**
       - **Debit:** `Customer Subsidiary Ledger (Sundry Debtors)` (`₹23,100.00`)
       - **Credit:** `Sales / Operating Revenue Ledger` (`₹22,000.00`)
       - **Credit:** `Output CGST / SGST Tax Ledger` (`₹1,100.00`)
  - *Next Screen:* Dispatch & Route Delivery (11.3) or Customer Collections (11.4).
- **Accounting & Business Impact:** Increases Operating Revenue and Accounts Receivable.

---

#### 11.3 Dispatch & Route Delivery
- **Sidebar Menu:** Commercial & Sales
- **Submenu / Screen Name:** Dispatch & Route Delivery (`route('sales.deliveries.index')`)
- **Purpose:** Assigns invoices to delivery vehicles, drivers, and delivery routes.
- **Status:** **OPTIONAL** (Used for fleet operations).

---

#### 11.4 Customer Collections (Receipts)
- **Sidebar Menu:** Commercial & Sales
- **Submenu / Screen Name:** Customer Collections (`route('sales.collections.index')`)
- **Purpose:** Records payments received from customers against outstanding sales invoices.
- **Status:** **MANDATORY** (When collecting cash or bank remittances).
- **When to Use:** When customer pays by cheque, NEFT, RTGS, UPI, or cash.
- **Step-by-Step Procedure:**
  1. Navigate to **Commercial & Sales** > **Sales Operations** > **Customer Collections**.
  2. Click **Record Collection**.
  3. Select Customer (`Calicut Hypermarket Consortium`).
  4. Select Depositing Bank Ledger (`Federal Bank Current A/c`).
  5. Enter Amount Collected (`₹23,100.00`), Reference Number (`NEFT-CAL-9921`), and Date.
  6. Click **Confirm Collection**.
- **Accounting & Business Impact:**
  - **Debit:** Bank Ledger (`+₹23,100.00`).
  - **Credit:** Customer Ledger (reduces accounts receivable by `₹23,100.00`).

---

### PHASE 12: PERIOD-END RECONCILIATION, PAYROLL & REPORTING

---

#### 12.1 Daily Attendance & Payroll Processing
- **Sidebar Menu:** Staff & Human Resources
- **Submenu / Screen Name:** Daily Attendance (`route('staff.attendance.index')`) & Payroll Processing (`route('staff.payroll.index')`)
- **Purpose:** Records staff attendance and processes monthly payroll disbursements with statutory deductions.
- **Status:** **MANDATORY** (Monthly).
- **When to Use:** End of month (28th to 31st).
- **Step-by-Step Procedure:**
  1. Verify monthly attendance in **Daily Attendance**.
  2. Navigate to **Payroll Processing**. Select Month (`May 2026`).
  3. Click **Generate Payroll Draft**. System calculates basic, allowances, LOP, PF, and advance deductions.
  4. Review net pay figures.
  5. Click **Disburse Payroll**. Select Paying Bank Ledger (`Federal Bank Current A/c`).
- **Accounting & Business Impact:**
  - **Debit:** Salaries & Wages Expense Account.
  - **Credit:** Federal Bank Current Account.
  - **Credit:** PF / ESI / Professional Tax Payable Accounts.

---

#### 12.2 Bank Reconciliation
- **Sidebar Menu:** Finance & Bookkeeping
- **Submenu / Screen Name:** Bank Reconciliation (`route('accounts.bank_reconciliation.index')`)
- **Purpose:** Reconciles ERP bank ledger with the official bank statement.
- **Status:** **MANDATORY** (Weekly / Monthly).
- **When to Use:** After receiving bank statement.
- **Step-by-Step Procedure:**
  1. Navigate to **Finance & Bookkeeping** > **Bank Reconciliation**.
  2. Select Bank Ledger (`Federal Bank Current A/c`).
  3. Enter Statement End Date and Statement Closing Balance.
  4. Match ERP debit/credit entries against statement entries.
  5. Click **Save Reconciliation**.
- **Accounting & Business Impact:** Identifies unpresented cheques, bank charges, and guarantees financial statement reliability.

---

#### 12.3 Financial & Operational Reports
- **Sidebar Menu:** Intelligence & Reports
- **Submenu / Screen Name:** ERP Reports (`route('reports.*')`)
- **Purpose:** Evaluates operational efficiency, tax compliance, and business profitability.
- **Key Reports to Review:**
  1. **Trial Balance:** Verifies total debits equal total credits.
  2. **Profit & Loss:** Measures gross margin, manufacturing costs, and net operating profit.
  3. **Balance Sheet:** Confirms asset, liability, and equity positioning.
  4. **Stock Valuation:** Evaluates closing stock balances by warehouse and batch.
  5. **Customer Outstanding:** Analyzes AR aging schedules.
  6. **Supplier Outstanding:** Analyzes AP payment obligations.

---

## 3. Summary of Screen Execution Dependencies

| Step # | Screen Name | Route | Hard System Prerequisites | Unlocks Next |
|:------:|-------------|-------|---------------------------|--------------|
| **1** | Companies & Branches | `companies.index` | None (Super Admin) | Branch creation, Module activation |
| **2** | Financial Years | `accounts.financial_years.index` | Company Registration | All financial vouchers & opening balances |
| **3** | Chart of Accounts & Ledgers | `accounts.ledgers.index` | Financial Year, Account Groups | Bank, Cash, Opening balances |
| **4** | Godowns / Warehouses | `master.godowns.index` | Company & Branch | Departments, Stock batches |
| **5** | Company Departments | `master.departments.index` | Branch, Godowns | Staff department assignment, Stock mode |
| **6** | Stock Mode Config | `inventory.configuration` | Branch, Godowns, Departments | Multi-location stock transfers |
| **7** | Staff Directory | `staff.index` | Branch, Departments | Department managers, User accounts |
| **8** | Roles & Permissions | `settings.roles.index` | Company Registration | Company-specific role assignment |
| **9** | User Management | `settings.users.index` | Staff records, Roles | Employee login credentials |
| **10** | Units of Measure | `master.units.index` | Company Registration | Categories, Items |
| **11** | Categories & Subcategories | `master.categories.index` | Company Registration | Products, Items |
| **12** | Products Master | `master.products.index` | Categories, Subcategories | Item variations |
| **13** | Items & Price Levels | `master.items.index` | Products, Categories, Units | Purchase bills, Invoices, Opening stock |
| **14** | Suppliers | `suppliers.index` | Company (Auto-creates ledger) | Purchase Orders, Purchase Bills |
| **15** | Customers & Pricing | `customers.index` | Company, Routes (Auto-creates ledger) | Sales Orders, Sales Invoices |
| **16** | Bulk Opening Stock | `inventory.opening_stock.index` | Godowns, Items, Cost prices | Live inventory batches & opening equity |
| **17** | Purchase Orders & Bills | `purchase.entries.index` | Suppliers, Godowns, Items | Stock inward, Supplier payables |
| **18** | Internal Stock Transfers | `inventory.transfers` | Departments, Godowns, Stock | Production floor material supply |
| **19** | Daily Operations (Production)| `daily_operations.create`| Batches in stock, Dept, Staff | Finished goods batch creation |
| **20** | Sales Invoices | `sales.invoices.index` | Customers, Finished goods stock | Revenue, Deliveries, Customer receivables|
| **21** | Customer Collections | `sales.collections.index` | Sales Invoices, Bank ledger | Cash flow, Receivable clearance |
| **22** | Monthly Payroll | `staff.payroll.index` | Staff records, Attendance, Bank | Salary expense & bank disbursement |
| **23** | Financial Statements | `reports.financial.*` | All transactional phases | Final P&L, Balance Sheet, Audits |
