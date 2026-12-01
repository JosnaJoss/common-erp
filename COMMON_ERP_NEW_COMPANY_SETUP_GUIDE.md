# Common ERP – New Company Setup & Onboarding Guide
## Practical Step-by-Step Exercise: From Initial Login to First Purchase & Sales Transactions

**Fictional Business Persona:** Malabar Taste Foods Pvt Ltd  
**Industry:** Food Manufacturing & Spice Processing  
**Premise:** You have just installed Common ERP and need to set up a brand new manufacturing company from scratch until it can record its first raw material purchase and issue its first customer sales invoice.

---

## 1. Initial Access & Context Setup

### Step 0: Initial Login as Super Administrator
1. **Navigate to:** `http://localhost:8000/login`
2. **Enter Credentials:**
   - *Email:* `admin@erp.com`
   - *Password:* `password`
3. Click **Sign In**.
4. You arrive at the **Dashboard** (`/dashboard`). The top navigation bar displays a company switcher dropdown.

---

## 2. Phase 1: Corporate Entity & Branch Infrastructure

### Step 1: Register the Company Entity
1. **Where to Navigate:** Sidebar > **Enterprise Setup** > **Companies & Branches** (`/companies`).
2. **What to Click:** Click the blue **+ Register Company** button in the top right.
3. **What Information to Enter:**
   - *Company Name:* `Malabar Taste Foods Pvt Ltd`
   - *Company Code:* `MTF-01`
   - *Business Type:* Select `Manufacturing` from the dropdown.
   - *Registration No:* `U15400KL2026PTC089123`
   - *GST Number:* `32AABCM1234F1Z5`
   - *PAN Number:* `AABCM1234F`
   - *Phone:* `0495-2884100`
   - *Email:* `info@malabartaste.com`
   - *Website:* `https://www.malabartaste.com`
   - *Address:* `Plot 42, KINFRA Food Processing Park, Kakkancherry, Kozhikode, Kerala - 673001`
   - *Base Currency:* `INR`
   - *Currency Symbol:* `₹`
   - *Financial Year Start:* `2026-04-01`
   - *Financial Year End:* `2027-03-31`
   - *Status:* `active`
4. **What to Save:** Click **Save Company**.
5. **How to Verify:** You will be redirected to the Companies list with the flash message: *"Company created successfully."* You will see `Malabar Taste Foods Pvt Ltd` with code `MTF-01`.
6. **Activate the Company Context:** In the top navigation bar, click the **Company Switcher** dropdown, select `Malabar Taste Foods Pvt Ltd`. The page refreshes and all sidebar views are now scoped exclusively to this company.

---

### Step 2: Configure Branches & Facilities
1. **Where to Navigate:** Click on `Malabar Taste Foods Pvt Ltd` in the Companies table, or click **Manage Branches**.
2. **Review Default Branch:** Notice that Common ERP has automatically created the main branch:
   - *Name:* `Head Office / Main Branch` (Code: `HQ-01`).
3. **Create Second Regional Branch (Kochi Distribution):**
   - Click **+ Add Branch**.
   - *Branch Name:* `Kochi Distribution Hub`
   - *Branch Code:* `BR-KOC`
   - *Phone:* `0484-2551200`
   - *Email:* `kochi@malabartaste.com`
   - *Address:* `Building 12, Industrial Area, Kalamassery, Ernakulam - 683104`
   - *Is Main Branch:* Unchecked.
   - *Status:* `active`
   - Click **Save Branch**.
4. **How to Verify:** The branch list now shows two active branches: `HQ-01` (Main) and `BR-KOC`.
5. **What to Do Next:** Proceed to configure the financial year.

---

## 3. Phase 2: Accounting Foundation

### Step 3: Create the Active Financial Year
1. **Where to Navigate:** Sidebar > **Finance & Bookkeeping** > **Double-Entry Accounts** > **Financial Years** (`/accounts/financial-years`).
2. **What to Click:** Click the **+ New Financial Year** button.
3. **What Information to Enter:**
   - *Title:* `FY 2026-27`
   - *Start Date:* `2026-04-01`
   - *End Date:* `2027-03-31`
   - *Is Locked:* Leave unchecked.
4. **What to Save:** Click **Create Financial Year**.
5. **How to Verify:** The financial years table displays `FY 2026-27`, showing date range `01-04-2026 to 31-03-2027` with status `Open / Active`.
6. **What to Do Next:** Set up company bank and cash ledgers.

---

### Step 4: Configure Bank & Capital Ledgers
1. **Where to Navigate:** Sidebar > **Finance & Bookkeeping** > **Double-Entry Accounts** > **Ledgers & Balances** (`/accounts/ledgers`).
2. **Create Operating Bank Account:**
   - Click **+ New Ledger**.
   - *Account Group:* Select `Bank & Cash Accounts (Assets)`.
   - *Ledger Name:* `Federal Bank Current A/c`
   - *Ledger Code:* `BANK-FED-01`
   - *Opening Balance:* `1500000.00`
   - *Balance Type:* `debit` (Dr - Asset)
   - *Is Bank or Cash:* Check the box.
   - *Bank Account No:* `12440200089123`
   - *Bank Name:* `Federal Bank`
   - *IFSC Code:* `FDRL0001244`
   - *Branch Name:* `Kozhikode Mavoor Road Branch`
   - Click **Save Ledger**.
3. **Create Petty Cash Ledger:**
   - Click **+ New Ledger**.
   - *Account Group:* Select `Bank & Cash Accounts (Assets)`.
   - *Ledger Name:* `Factory Petty Cash`
   - *Ledger Code:* `CASH-PLANT-01`
   - *Opening Balance:* `25000.00`
   - *Balance Type:* `debit` (Dr - Asset)
   - *Is Bank or Cash:* Check the box.
   - Click **Save Ledger**.
4. **How to Verify:** The table lists `Federal Bank Current A/c` with a balance of `₹15,00,000.00 Dr` and `Factory Petty Cash` with `₹25,000.00 Dr`.
5. **What to Do Next:** Set up physical warehouse godowns.

---

## 4. Phase 3: Physical Facilities & Department Setup

### Step 5: Create Godowns / Storage Locations
1. **Where to Navigate:** Sidebar > **Master Data** > **Master Registry** > **Godowns / Warehouses** (`/master/godowns`).
2. **What to Click:** Click **+ Add Godown**.
3. **Create Godown 1 (Central Raw Material Store):**
   - *Branch:* `Head Office / Main Branch (HQ-01)`
   - *Godown Name:* `Raw Materials Central Godown`
   - *Godown Code:* `WH-RAW-01`
   - *Location Type:* `warehouse`
   - *Address:* `KINFRA Park, Shed A, Kozhikode`
   - *Status:* `active`
   - Click **Save Godown**.
4. **Create Godown 2 (Finished Goods Store):**
   - Click **+ Add Godown**.
   - *Branch:* `HQ-01`
   - *Godown Name:* `Finished Goods Dispatch Warehouse`
   - *Godown Code:* `WH-FG-01`
   - *Location Type:* `warehouse`
   - *Address:* `KINFRA Park, Shed C, Kozhikode`
   - Click **Save Godown**.
5. **Create Godown 3 (Processing Unit Internal Store):**
   - Click **+ Add Godown**.
   - *Branch:* `HQ-01`
   - *Godown Name:* `Spices Processing Floor Store`
   - *Godown Code:* `WH-PROD-01`
   - *Location Type:* `production_unit`
   - Click **Save Godown**.
6. **How to Verify:** Three godowns appear in the table with codes `WH-RAW-01`, `WH-FG-01`, and `WH-PROD-01`.
7. **What to Do Next:** Create internal company departments.

---

### Step 6: Create Company Departments & Stock Locations
1. **Where to Navigate:** Sidebar > **Master Data** > **Master Registry** > **Departments** (`/master/departments`).
2. **Create Production Department:**
   - Click **+ Add Department**.
   - *Branch:* `HQ-01`
   - *Department Name:* `Spices Processing & Production`
   - *Department Code:* `DEPT-PROD`
   - *Department Type:* `production`
   - *Maintains Stock:* Check the box.
   - *Default Godown:* Select `Spices Processing Floor Store (WH-PROD-01)`.
   - *Source Godown:* Select `Raw Materials Central Godown (WH-RAW-01)`.
   - *Manager:* Leave empty (will assign after employee setup).
   - Click **Save Department**.
3. **Create Central Logistics Department:**
   - Click **+ Add Department**.
   - *Branch:* `HQ-01`
   - *Department Name:* `Central Warehousing & Logistics`
   - *Department Code:* `DEPT-LOG`
   - *Department Type:* `warehouse`
   - *Maintains Stock:* Check the box.
   - *Default Godown:* `WH-RAW-01`.
   - *Source Godown:* `WH-RAW-01`.
   - Click **Save Department**.
4. **Create Accounts Department:**
   - Click **+ Add Department**.
   - *Department Name:* `Finance & Accounts` (Code: `DEPT-FIN`, Type: `accounts`, Maintains Stock: Unchecked).
   - Click **Save Department**.
5. **Configure Branch Stock Mode:**
   - Navigate to Sidebar > **Inventory & Warehousing** > **Stock Mode Config** (`/inventory/configuration`).
   - Select Branch: `HQ-01`.
   - Stock Mode: Select `multiple_locations`.
   - Central Godown: Select `WH-RAW-01`.
   - Click **Update Configuration**.
6. **How to Verify:** The branch badge confirms `Multiple Stock Locations` with `WH-RAW-01` designated as the primary supply hub.
7. **What to Do Next:** Onboard employees in the Staff Directory.

---

## 5. Phase 4: Employee Onboarding & System Users

### Step 7: Onboard Key Employees
1. **Where to Navigate:** Sidebar > **Staff & Human Resources** > **Staff Directory** (`/staff`).
2. **What to Click:** Click **+ Add Staff** (`/staff/create`).
3. **Employee 1 (Plant Manager):**
   - *Branch:* `HQ-01` | *Department:* `DEPT-PROD`
   - *Employee ID:* `MTF-EMP-001`
   - *First Name:* `Suresh` | *Last Name:* `Nambiar`
   - *Email:* `suresh.nambiar@malabartaste.com` | *Phone:* `9847011223`
   - *Gender:* `Male` | *Date of Birth:* `1985-06-15`
   - *Designation:* `Plant Operations Manager`
   - *Employee Type:* `salaried`
   - *Date of Joining:* `2026-04-01` | *Status:* `active`
   - *Basic Salary:* `35000.00` | *HRA:* `12000.00` | *Gross Salary:* `55000.00`
   - Click **Save Staff**.
4. **Employee 2 (Warehouse Lead):**
   - Click **+ Add Staff**.
   - *Branch:* `HQ-01` | *Department:* `DEPT-LOG`
   - *Employee ID:* `MTF-EMP-002`
   - *First Name:* `Rajesh` | *Last Name:* `Kumar`
   - *Email:* `rajesh.kumar@malabartaste.com` | *Phone:* `9847022334`
   - *Gender:* `Male` | *Designation:* `Warehouse & Logistics Lead`
   - *Employee Type:* `salaried` | *Basic Salary:* `22000.00` | *Gross Salary:* `32000.00`
   - Click **Save Staff**.
5. **Employee 3 (Finance Officer):**
   - Click **+ Add Staff**.
   - *Branch:* `HQ-01` | *Department:* `DEPT-FIN`
   - *Employee ID:* `MTF-EMP-003`
   - *First Name:* `Deepa` | *Last Name:* `Varma`
   - *Email:* `deepa.varma@malabartaste.com` | *Phone:* `9847033445`
   - *Designation:* `Chief Financial Officer`
   - *Employee Type:* `salaried` | *Basic Salary:* `45000.00` | *Gross Salary:* `65000.00`
   - Click **Save Staff**.
6. **Assign Managers to Departments:**
   - Return to **Master Data** > **Departments**.
   - Edit `DEPT-PROD`: Assign Manager `Suresh Nambiar`. Save.
   - Edit `DEPT-LOG`: Assign Manager `Rajesh Kumar`. Save.
7. **What to Do Next:** Create operational user accounts for these employees.

---

### Step 8: Create Employee User Accounts
1. **Where to Navigate:** Sidebar > **Administration** > **User Management** (`/settings/users`).
2. **What to Click:** Click the **+ Create User** button.
3. **Create User Account for Rajesh Kumar (Storekeeper):**
   - *Employee:* Select `Rajesh Kumar (MTF-EMP-002 - Warehouse & Logistics Lead)`.
   - *Email:* `rajesh.kumar@malabartaste.com`
   - *Password:* `StorePass@2026`
   - *Role:* Select `Storekeeper` (scoped to `Malabar Taste Foods`).
   - *Branch:* `HQ-01`.
   - *Is Active:* Checked.
   - Click **Create User Account**.
4. **Create User Account for Deepa Varma (Accountant):**
   - Click **+ Create User**.
   - *Employee:* Select `Deepa Varma (MTF-EMP-003)`.
   - *Email:* `deepa.varma@malabartaste.com`
   - *Password:* `FinancePass@2026`
   - *Role:* Select `Accountant`.
   - Click **Create User Account**.
5. **How to Verify:** The user list shows both users with their associated employee ID badge, active status, and company role.
6. **What to Do Next:** Configure the product catalog.

---

## 6. Phase 5: Product Catalog & Item Hierarchy

### Step 9: Units of Measure
1. **Where to Navigate:** Sidebar > **Master Data** > **Master Registry** > **Units of Measure** (`/master/units`).
2. **Create Kilogram (Base Weight Unit):**
   - Click **Add Unit**.
   - *Name:* `Kilogram` | *Symbol:* `KG` | *Type:* `weight` | *Factor:* `1.000`
   - Click **Save Unit**.
3. **Create Pouch (Package Unit):**
   - Click **Add Unit**.
   - *Name:* `Consumer Pouch` | *Symbol:* `PCH` | *Type:* `quantity` | *Factor:* `1.000`
   - Click **Save Unit**.
4. **How to Verify:** Units table shows `KG` and `PCH`.

---

### Step 10: Categories, Subcategories & Products
1. **Where to Navigate:** Sidebar > **Master Data** > **Master Registry** > **Categories** (`/master/categories`).
2. **Category 1 (Raw Materials):**
   - Click **Add Category**: Name: `Raw Whole Spices` (Code: `CAT-RAW-SPICE`). Save.
   - Click **Add Subcategory**: Name: `Whole Dry Chillies` (Code: `SUB-RAW-CHI`). Save.
3. **Category 2 (Finished Goods):**
   - Click **Add Category**: Name: `Packaged Spice Powders` (Code: `CAT-FG-POWDER`). Save.
   - Click **Add Subcategory**: Name: `Chilli Powders` (Code: `SUB-FG-CHI`). Save.
4. **Create Product (Product Line):**
   - Navigate to **Master Data** > **Products** (`/master/products`).
   - Click **Add Product**.
   - *Category:* `CAT-FG-POWDER` | *Subcategory:* `SUB-FG-CHI`
   - *Product Name:* `Malabar Supreme Red Chilli Powder`
   - *Product Code:* `PROD-CHILLI-01`
   - *Description:* `Pure sun-dried Guntur grade powdered red chilli with high pungency.`
   - Click **Save Product**.

---

### Step 11: Create Items (SKUs) & Price Levels
1. **Where to Navigate:** Sidebar > **Master Data** > **Master Registry** > **Items & Price Levels** (`/master/items`).
2. **Create Raw Material Item (Whole Dry Chilli):**
   - Click **Add Item** (`/master/items/create`).
   - *Category:* `Raw Whole Spices` | *Subcategory:* `Whole Dry Chillies`
   - *Unit:* `Kilogram (KG)`
   - *Item Name:* `Whole Dried Red Chilli Guntur Grade`
   - *Item Code:* `RM-CHILLI-01`
   - *Item Type:* `raw_material`
   - *Reorder Quantity:* `500.000`
   - *HSN Code:* `09042110`
   - *GST Percentage:* `5.00`
   - *Pricing Levels:*
     - Minimum Price: `120.00`
     - Normal Price: `140.00`
     - Maximum Price: `160.00`
   - *Status:* `active`
   - Click **Save Item**.
3. **Create Finished Good Item (500g Pouch):**
   - Click **Add Item**.
   - *Product:* `Malabar Supreme Red Chilli Powder`
   - *Category:* `Packaged Spice Powders` | *Subcategory:* `Chilli Powders`
   - *Unit:* `Consumer Pouch (PCH)`
   - *Item Name:* `Malabar Red Chilli Powder 500g Pouch`
   - *Item Code:* `FG-CHILLI-500G`
   - *Item Type:* `sales_item`
   - *Reorder Quantity:* `200.000`
   - *HSN Code:* `09042211`
   - *GST Percentage:* `5.00`
   - *Pricing Levels:*
     - Minimum Price (Wholesale Bulk): `95.00`
     - Normal Price (Supermarket / Standard): `110.00`
     - Maximum Price (MRP): `125.00`
   - *Image Upload:* Upload product package photo (optional).
   - Click **Save Item**.
4. **How to Verify:** Items table shows both SKUs with active badges, price level tags, and zero stock on hand.
5. **What to Do Next:** Register suppliers and customers.

---

## 7. Phase 6: Commercial Stakeholders

### Step 12: Register Primary Raw Material Supplier
1. **Where to Navigate:** Sidebar > **Stakeholders** > **Suppliers** (`/suppliers`).
2. **What to Click:** Click **+ Add Supplier** (`/suppliers/create`).
3. **What Information to Enter:**
   - *Supplier Name:* `Wayanad Organic Farmers Cooperative`
   - *Supplier Code:* `SUP-WAY-01`
   - *Contact Person:* `K. Narayanan`
   - *Phone:* `9847123456`
   - *Email:* `sales@wayanadfarmers.org`
   - *City:* `Kalpetta`
   - *Address:* `Main Road, Kalpetta, Wayanad, Kerala - 673121`
   - *GST Number:* `32AAACW1122D1Z8`
   - *PAN Number:* `AAACW1122D`
   - *Opening Balance:* `0.00`
   - *Account Type:* `credit`
   - *Status:* `active`
4. **What to Save:** Click **Save Supplier**.
5. **How to Verify:** Supplier is listed. Common ERP has automatically created a dedicated subsidiary ledger under `Sundry Creditors (Suppliers)` for this vendor.
6. **What to Do Next:** Register primary wholesale customer.

---

### Step 13: Register Primary Wholesale Customer
1. **Where to Navigate:** Sidebar > **Stakeholders** > **Customers & Pricing** (`/customers`).
2. **What to Click:** Click **+ Add Customer** (`/customers/create`).
3. **What Information to Enter:**
   - *Customer Name:* `Calicut Hypermarket Consortium`
   - *Customer Code:* `CUST-CHC-01`
   - *Shop / Trade Name:* `Calicut Hyper Superstore`
   - *Phone:* `9847554433`
   - *Email:* `purchase@calicuthyper.com`
   - *City:* `Kozhikode`
   - *Address:* `Link Road Junction, Kozhikode - 673002`
   - *GST Number:* `32AABCC4433E1Z4`
   - *Price Level:* Select `normal` (will automatically get `₹110.00 / PCH` for the 500g pouch).
   - *Opening Balance:* `0.00`
   - *Account Type:* `debit`
   - *Status:* `active`
4. **What to Save:** Click **Save Customer**.
5. **How to Verify:** Customer is listed with `Normal Price Tier` badge. System automatically created a `Sundry Debtors` ledger.
6. **What to Do Next:** Enter initial inventory opening stock.

---

## 8. Phase 7: Opening Stock Cut-Over

### Step 14: Enter Physical Opening Stock in Central Warehouse
1. **Where to Navigate:** Sidebar > **Inventory & Warehousing** > **Stock Management** > **Bulk Opening Stock** (`/inventory/opening-stock`).
2. **Select Warehouse:** Choose `Raw Materials Central Godown (WH-RAW-01)`.
3. **What Information to Enter:**
   - In row for `Whole Dried Red Chilli Guntur Grade`:
     - *Quantity:* `2000.000`
     - *Unit Cost:* `140.00`
     - *Batch Number:* `BAT-CHILLI-OPEN-01`
     - *Expiry Date:* `2027-03-31`
4. **What to Save:** Click **Record Opening Stock**.
5. **How to Verify:**
   - A success banner confirms: *"Opening stock successfully recorded for 1 items with financial ledger balance."*
   - Navigate to **Inventory Overview** (`/inventory/overview`): Select `WH-RAW-01`. You see `2,000.000 KG` on hand with batch `BAT-CHILLI-OPEN-01`.
   - Navigate to **Reports** > **Financial Reports** > **Trial Balance**:
     - *Debit:* `Stock on Hand Asset` = `₹2,80,000.00`
     - *Credit:* `Opening Balance Equity` = `₹2,80,000.00`
     - **Trial Balance Difference:** `₹0.00` (Net Zero Balance).

---

## 9. Phase 8: Operational Milestones Achieved

---

### Step 15: Execute First Live Purchase Bill (Procurement)
1. **Where to Navigate:** Sidebar > **Procurement** > **Purchase Operations** > **Purchase Bills / Inward** (`/purchase/entries`).
2. **What to Click:** Click **+ New Purchase Bill** (`/purchase/entries/create`).
3. **What Information to Enter:**
   - *Supplier:* `Wayanad Organic Farmers Cooperative`
   - *Receiving Godown:* `Raw Materials Central Godown (WH-RAW-01)`
   - *Supplier Bill / Invoice No:* `INV-WAY-2026-001`
   - *Bill Date:* Today's Date.
   - *Payment Mode:* `credit` (30 days credit).
4. **Add Items Grid:**
   - Select Item: `Whole Dried Red Chilli Guntur Grade`
   - Quantity: `1000.000`
   - Unit Purchase Rate: `135.00`
   - Batch Number: `BAT-CHILLI-MAY-01`
   - Expiry Date: `2027-05-31`
5. **Review Calculations:**
   - Subtotal: `₹1,35,000.00`
   - CGST 2.5%: `₹3,375.00`
   - SGST 2.5%: `₹3,375.00`
   - Total Payable: `₹1,41,750.00`
6. **Save Bill:** Click **Save Purchase Bill**.
7. **Verification Proof:**
   - Warehouse `WH-RAW-01` stock increases from `2,000 KG` to `3,000 KG`.
   - Vendor ledger `Wayanad Organic Farmers Cooperative` balance becomes `₹1,41,750.00 Cr`.
   - Balanced Journal Voucher automatically posted.

---

### Step 16: Execute Production Run via Daily Operations
1. **Where to Navigate:** Sidebar > **Operations & Production** > **Daily Operations** > **New Activity Entry** (`/operations/create`).
2. **Enter Details:**
   - *Date:* Today's Date | *Branch:* `HQ-01` | *Department:* `DEPT-PROD`
   - *Process:* `Spices Grinding & Pulverizing`
   - *Material Consumption:* `500.000 KG` from `WH-RAW-01`, Batch `BAT-CHILLI-MAY-01`.
   - *Finished Output:* `980.000 PCH` of `Malabar Red Chilli Powder 500g Pouch` into `WH-FG-01`, Batch `BAT-FG-CHI-0501`, Expiry `2027-05-31`.
   - *Wastage:* `10.000 KG`.
3. Click **Complete Activity**.
4. **Verification Proof:** `WH-FG-01` now holds `980.000 PCH` of finished chilli powder ready for sale!

---

### Step 17: Execute First Live Customer Sales Invoice
1. **Where to Navigate:** Sidebar > **Commercial & Sales** > **Sales Operations** > **Sales Invoices** (`/sales/invoices`).
2. **What to Click:** Click **+ New Sales Invoice** (`/sales/invoices/create`).
3. **What Information to Enter:**
   - *Customer:* `Calicut Hypermarket Consortium`
   - *Dispatch Godown:* `Finished Goods Dispatch Warehouse (WH-FG-01)`
   - *Invoice Date:* Today's Date.
   - *Payment Terms:* `credit` (15 Days).
4. **Add Items Grid:**
   - Select Item: `Malabar Red Chilli Powder 500g Pouch`
   - Select Batch: `BAT-FG-CHI-0501` (shows 980 available).
   - Quantity: `200.000`
   - Unit Rate: Auto-populates to `₹110.00` (based on customer's `normal` price level).
   - Line Amount: `₹22,000.00`
   - GST 5%: `₹1,100.00`
   - Invoice Total: `₹23,100.00`
5. **Save Invoice:** Click **Save & Print Invoice**.
6. **Verification Proof:**
   - Stock in `WH-FG-01` decrements to `780.000 PCH`.
   - Customer outstanding increases by `₹23,100.00 Dr`.
   - Operating Revenue increases by `₹22,000.00`.
   - Trial Balance remains in 100% balance.

---

## 10. Summary Checklist for Setup Sign-Off

- [x] Company registered with active branch (`HQ-01`)
- [x] Financial Year `FY 2026-27` created and unlocked
- [x] Operating bank account and petty cash ledgers created
- [x] Raw material and finished goods godowns created
- [x] Departments configured with stock-holding links
- [x] Branch stock mode set to `multiple_locations`
- [x] Employees registered and user logins created with company roles
- [x] UOM, Categories, Subcategories, Products, and Items created
- [x] Suppliers and Customers registered with automated ledgers
- [x] Physical opening stock batch recorded and reconciled in Trial Balance
- [x] First Purchase Bill successfully entered and verified in stock ledger
- [x] Production run completed and finished goods generated
- [x] First Sales Invoice issued and customer receivable booked
