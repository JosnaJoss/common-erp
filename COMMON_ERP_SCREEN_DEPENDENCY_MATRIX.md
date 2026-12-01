# Common ERP – Screen Dependency Matrix & Configuration Prerequisites
## Exhaustive Technical Cross-Reference of Every ERP Screen and Functional Prerequisite

**Application Version:** Common ERP 2.0  
**Scope:** Complete screen registry across Enterprise Setup, Master Registry, Stakeholders, HR & Payroll, Inventory, Procurement, Commercial Sales, Operations & Production, Double-Entry Accounts, Administration, and Reports.

---

## 1. Master Dependency Matrix

| Seq # | Exact Screen Name | Sidebar Navigation Path | Route Name | Hard System Prerequisites (DB / FK Rules) | Soft Business Prerequisites | Unlocks Next | Mandatory / Optional | Impact Domain |
|:-----:|-------------------|-------------------------|------------|-------------------------------------------|-----------------------------|--------------|:--------------------:|:-------------:|
| **1** | Companies & Branches | Enterprise Setup > Companies & Branches | `companies.index` / `companies.create` | None (Super Admin user session) | Legal registration documents, PAN, GST | Branches, Modules, All company data | **MANDATORY** | Enterprise |
| **2** | Branch Manager | Enterprise Setup > Companies & Branches > Edit | `companies.branches.store` | `company_id` | Physical facility lease/ownership | Departments, Godowns, Staff | **MANDATORY** | Enterprise |
| **3** | Module Activation | Administration > Module Activation | `settings.modules.index` | `company_id` | Business operational scope | Displays/hides sidebar modules | **OPTIONAL** | Administration |
| **4** | Financial Years | Double-Entry Accounts > Financial Years | `accounts.financial_years.index` | `company_id` | Fiscal reporting calendar | All financial vouchers & invoices | **MANDATORY** | Finance |
| **5** | Chart of Accounts | Double-Entry Accounts > Chart of Accounts | `accounts.chart_of_accounts` | `company_id`, `account_groups` | Chart of accounts structure | Ledger categorization | **MANDATORY** | Finance |
| **6** | General Ledgers | Double-Entry Accounts > Ledgers & Balances | `accounts.ledgers.index` | `company_id`, `account_group_id` | Bank account numbers, Opening balances | Bank reconciliation, Journal vouchers | **MANDATORY** | Finance |
| **7** | Godowns / Warehouses | Master Registry > Godowns / Warehouses | `master.godowns.index` | `company_id`, `branch_id` | Physical floor layout | Department default stores, Batches | **MANDATORY** | Inventory |
| **8** | Company Departments | Master Registry > Departments | `master.departments.index` | `company_id`, `branch_id`, `godowns` | Organizational division structure | Staff department allocation, Stock requests | **MANDATORY** | Organization |
| **9** | Stock Mode Config | Stock Management > Stock Mode Config | `inventory.configuration` | `branch_id`, `godowns`, `departments` | Logistics operating model | Multi-location stock transfer engine | **MANDATORY** | Inventory |
| **10** | Staff Directory | Staff & Payroll > Staff Directory | `staff.index` / `staff.create` | `company_id`, `branch_id`, `department_id` | Employment contracts, Basic/HRA salary | Department managers, User logins, Drivers | **MANDATORY** | HR / Payroll |
| **11** | Department Managers | Master Registry > Departments > Edit | `master.departments.update` | `staff_id` (Manager) | Organizational reporting hierarchy | Stock request approval authority | **RECOMMENDED** | Organization |
| **12** | Company Roles | Administration > Roles & Permissions | `settings.roles.index` | `company_id` | Segregation of duties policy | User permission assignment | **MANDATORY** | Security |
| **13** | User Management | Administration > User Management | `settings.users.index` | `company_id`, `staff_id`, `role_id` | Verified employee email addresses | Employee operational system logins | **MANDATORY** | Security |
| **14** | Units of Measure | Master Registry > Units of Measure | `master.units.index` | `company_id` | Standard packaging units | Categories, Products, Items | **MANDATORY** | Inventory |
| **15** | Categories | Master Registry > Categories | `master.categories.index` | `company_id` | Product catalog structure | Subcategories, Products, Items | **MANDATORY** | Inventory |
| **16** | Subcategories | Master Registry > Categories > Subcategory | `master.subcategories.store` | `company_id`, `category_id` | Fine product grouping | Products, Items | **MANDATORY** | Inventory |
| **17** | Products Master | Master Registry > Products | `master.products.index` | `company_id`, `category_id`, `subcategory_id` | Product brand lines | Item package variations | **MANDATORY** | Inventory |
| **18** | Items & Price Levels | Master Registry > Items & Price Levels | `master.items.index` / `master.items.create` | `company_id`, `unit_id`, `product_id` | HSN codes, GST rates, Min/Normal/Max price | Purchase bills, Invoices, Opening stock | **MANDATORY** | Master Catalog |
| **19** | Territory & Routes | Master Registry > Territory & Routes | `master.routes.index` | `company_id`, `branch_id` | Sales distribution territories | Customer route assignment, Van sales | **OPTIONAL** | Logistics |
| **20** | Vehicles & Drivers | Master Registry > Vehicles & Drivers | `master.vehicles.index` | `company_id`, `branch_id`, `staff_id` (Driver) | Vehicle registration, Road permits | Delivery dispatch, Route scheduling | **OPTIONAL** | Logistics |
| **21** | Suppliers | Stakeholders > Suppliers | `suppliers.index` / `suppliers.create` | `company_id` (Auto-creates ledger) | Vendor GSTIN, PAN, Credit terms | Purchase Orders, Purchase Inward Bills | **MANDATORY** | Procurement |
| **22** | Customers & Pricing | Stakeholders > Customers & Pricing | `customers.index` / `customers.create` | `company_id`, `route_id` (Auto-creates ledger) | Customer GSTIN, Assigned price level | Sales Orders, Sales Invoices | **MANDATORY** | Commercial Sales |
| **23** | Bulk Opening Stock | Stock Management > Bulk Opening Stock | `inventory.opening_stock.index` | `company_id`, `godown_id`, `item_id`, cost | Cut-over stock count audit | Active stock batches, Opening equity | **MANDATORY** | Inventory & GL |
| **24** | Stock Balances Overview | Stock Management > Stock Balances & Batches | `inventory.overview` | `godown_id` | Physical stock verification | Visibility of available batch balances | **REPORTING** | Inventory |
| **25** | Purchase Requests | Purchase Operations > Purchase Requests | `purchase.requests.index` | `company_id`, `item_id`, `department_id` | Reorder threshold alert | Purchase Orders | **OPTIONAL** | Procurement |
| **26** | Purchase Orders (PO) | Purchase Operations > Purchase Orders (PO) | `purchase.orders.index` | `company_id`, `supplier_id`, `godown_id`, `item_id` | Vendor quotation, Delivery lead time | GRNs, Purchase Inward Bills | **RECOMMENDED** | Procurement |
| **27** | Goods Receipts (GRN) | Purchase Operations > Goods Receipts (GRN) | `purchase.grns.index` | `company_id`, `supplier_id`, `godown_id`, `item_id` | Physical gate entry, Unlading check | 3-way matching purchase bill | **OPTIONAL** | Procurement |
| **28** | Purchase Bills / Inward | Purchase Operations > Purchase Bills / Inward | `purchase.entries.index` / `create` | `company_id`, `supplier_id`, `godown_id`, `item_id` | Supplier tax invoice, Verified batch | Batch creation, Accounts payable | **MANDATORY** | Inventory & GL |
| **29** | Purchase Returns | Purchase Operations > Purchase Returns | `purchase.returns.index` | `company_id`, `purchase_entry_id`, `batch_id` | QC rejection report | Debit note voucher, Stock deduction | **OPTIONAL** | Procurement |
| **30** | Supplier Payments | Purchase Operations > Supplier Payments | `purchase.payments.index` | `company_id`, `supplier_id`, `bank_ledger_id` | Bank funds availability | Clears vendor accounts payable | **MANDATORY** | Finance |
| **31** | Internal Stock Requests | Stock Management > Internal Stock Requests | `inventory.requests.index` | `company_id`, `from_department_id`, `item_id` | Material requirement for shift | Stock transfer dispatch | **MANDATORY** | Inventory |
| **32** | Godown Transfers | Stock Management > Godown Transfers | `inventory.transfers` | `company_id`, `stock_request_id`, `batch_id` | Approved stock request | In-transit stock tracking, Dock receipts | **MANDATORY** | Inventory |
| **33** | Transit Discrepancies | Stock Management > Transit Discrepancies | `inventory.discrepancies.index` | `stock_transfer_id`, `quarantine_batch_id` | Physical count variance at destination | Separate deliveries, Damaged write-off | **AS NEEDED** | Inventory & GL |
| **34** | Discrepancy Write-Off | Transit Discrepancies > Approve Write-Off | `inventory.discrepancies.approve_write_off` | `discrepancy_id`, `quarantine_batch_id`, cost | QC inspection certificate | Damaged stock expense journal voucher | **AS NEEDED** | Inventory & GL |
| **35** | Stock Adjustments | Stock Management > Stock Adjustments | `inventory.adjustments` | `company_id`, `godown_id`, `item_id`, `batch_id` | Physical audit variance report | Stock adjustment journal voucher | **AS NEEDED** | Inventory & GL |
| **36** | Process Templates | Production > Process Templates | `daily_operations.templates` | `company_id` | Standard operating procedure (SOP) | Daily operations activity entry | **MANDATORY** | Manufacturing |
| **37** | Daily Activity Entry | Daily Operations > New Activity Entry | `daily_operations.create` | `company_id`, `department_id`, raw batches | Shift production run completion | Deducts raw batch, Inwards finished batch | **MANDATORY** | Manufacturing |
| **38** | Sales Orders (SO) | Sales Operations > Sales Orders (SO) | `sales.orders.index` | `company_id`, `customer_id`, `godown_id`, `item_id` | Customer purchase order | Order fulfillment, Sales Invoices | **RECOMMENDED** | Commercial Sales |
| **39** | Sales Invoices | Sales Operations > Sales Invoices | `sales.invoices.index` / `create` | `company_id`, `customer_id`, `godown_id`, finished batch | Stock availability in batch | Accounts receivable, Outward stock | **MANDATORY** | Revenue & GL |
| **40** | Dispatch & Route Delivery | Sales Operations > Dispatch & Route Delivery | `sales.deliveries.index` | `company_id`, `sales_invoice_id`, `vehicle_id` | Driver assignment, Route schedule | Delivery confirmation | **OPTIONAL** | Logistics |
| **41** | Sales Returns | Sales Operations > Sales Returns | `sales.returns.index` | `company_id`, `sales_invoice_id`, `item_id` | Customer return reason | Credit note voucher, Stock restoration | **OPTIONAL** | Commercial Sales |
| **42** | Customer Collections | Sales Operations > Customer Collections | `sales.collections.index` | `company_id`, `customer_id`, `bank_ledger_id` | Remittance slip, Bank credit advice | Clears customer accounts receivable | **MANDATORY** | Finance |
| **43** | Daily Attendance | Staff & Payroll > Daily Attendance | `staff.attendance.index` | `company_id`, `staff_id` | Biometric log / Shift muster roll | Loss of pay (LOP) payroll calculations | **MANDATORY** | HR |
| **44** | Salary Advances & Loans | Staff & Payroll > Salary Advances / Loans | `staff.advances.index` / `loans.index` | `company_id`, `staff_id`, `bank_ledger_id` | Employee loan request approval | Monthly payroll advance deductions | **OPTIONAL** | HR & Finance |
| **45** | Payroll Processing | Staff & Payroll > Payroll Processing | `staff.payroll.index` | `company_id`, `financial_year_id`, `staff_id` | Approved monthly attendance muster | Payslips, Bank payroll disbursement | **MANDATORY** | HR & GL |
| **46** | Journal Vouchers | Double-Entry Accounts > Journal Entries | `accounts.vouchers.index` / `create` | `company_id`, `financial_year_id`, `ledger_id` | Adjustment supporting documentation | Non-cash general ledger adjustments | **AS NEEDED** | Finance |
| **47** | Bank Reconciliation | Double-Entry Accounts > Bank Reconciliation | `accounts.bank_reconciliation.index` | `company_id`, `bank_ledger_id` | Official bank account statement | Verified audited cash & bank balances | **MANDATORY** | Finance |
| **48** | Petty Cash Vouchers | Double-Entry Accounts > Petty Cash | `accounts.petty_cash.index` | `company_id`, `petty_cash_ledger_id` | Physical petty expense cash bills | Imprest replenishment vouchers | **OPTIONAL** | Finance |
| **49** | Capital & Equity | Double-Entry Accounts > Capital & Equity | `accounts.capital.index` | `company_id`, `capital_ledger_id` | Shareholder equity infusion receipt | Equity capital journal vouchers | **AS NEEDED** | Finance |
| **50** | Trial Balance | ERP Reports > Trial Balance | `reports.financial.trial_balance` | Active company transactions | Posted journal entries | Financial audit verification | **REPORTING** | Intelligence |
| **51** | Profit & Loss Statement | ERP Reports > Profit & Loss | `reports.financial.profit_and_loss` | Active company transactions | Period closing | Gross & net margin analytics | **REPORTING** | Intelligence |
| **52** | Balance Sheet | ERP Reports > Balance Sheet | `reports.financial.balance_sheet` | Active company transactions | Period closing | Final financial position | **REPORTING** | Intelligence |
| **53** | Stock Valuation Report | ERP Reports > Stock Valuation | `reports.inventory.valuation` | Godowns, Batches, Costing | Batch balances on hand | Inventory asset auditing | **REPORTING** | Intelligence |
| **54** | Customer Outstanding | ERP Reports > Customer Outstanding | `reports.sales.customer_outstanding` | Sales Invoices, Customer Collections | Credit term periods | Accounts receivable aging analysis | **REPORTING** | Intelligence |
| **55** | Supplier Outstanding | ERP Reports > Supplier Outstanding | `reports.purchase.supplier_outstanding` | Purchase Bills, Supplier Payments | Payment due dates | Accounts payable aging analysis | **REPORTING** | Intelligence |

---

## 2. Critical Dependency Insights

1. **Staff-to-User Dependency:** System User accounts **cannot** be created without first creating an employee in the Staff Directory (`staff_id` is mandatory in `settings.users.store`).
2. **Item-to-Transaction Dependency:** Purchase bills and sales invoices **cannot** function without items. Items require units of measure, categories, and products.
3. **Godown-to-Stock Dependency:** Batches cannot exist without a godown. Opening stock and purchase inward strictly require specifying a godown.
4. **Auto-Provisioned Stakeholder Ledgers:** Creating suppliers and customers automatically provisions their respective accounts in the Chart of Accounts, eliminating manual ledger setup.
5. **Two-Step Stock Movements:** Multi-location inventory movement requires dispatch from a source warehouse and formal receipt at the destination store to eliminate blind inventory loss.
