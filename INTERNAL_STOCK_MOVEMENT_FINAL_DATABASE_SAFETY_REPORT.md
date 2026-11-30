# COMMON ERP – INTERNAL STOCK MOVEMENT
## FINAL DATABASE SAFETY & AUDIT PROTECTION REPORT

**Document ID:** `INTERNAL_STOCK_MOVEMENT_FINAL_DATABASE_SAFETY_REPORT.md`  
**Date:** 2026-11-30  
**Database Engine:** MariaDB 10.4.28 (127.0.0.1:3306)  
**Target Module:** Internal Stock Movement, Department-wise Inventory & Stock Discrepancy Auditing  
**Status:** **VERIFIED & ENFORCED AT DATABASE LEVEL**

---

### 1. Executive Summary & Objective

In multi-location and department-wise inventory management, stock discrepancies (shortages, damages, quality rejections) represent critical regulatory and financial audit trails. When materials are transferred between centralized warehouses and department sub-stores, discrepancies trigger physical investigations, quarantine batches, loss write-offs, and general ledger journal postings.

A critical vulnerability identified in early migrations was the presence of `ON DELETE CASCADE` foreign keys. If a user, item, company, godown, or transfer were deleted or purged, historical discrepancy audit records and journal links would be silently deleted by the database engine, destroying the evidentiary audit trail.

This report documents the architectural implementation and database verification of **restrictive database-level foreign key constraints (`ON DELETE RESTRICT`)** and dual-layer safety guards across the entire discrepancy and stock movement ecosystem.

---

### 2. Dual-Layer Audit Protection Architecture

Common ERP enforces audit integrity through a **defense-in-depth** strategy:

```
+-------------------------------------------------------------------------------+
|                             LAYER 1: APPLICATION LAYER                        |
|                                                                               |
|  - Eloquent Model 'deleting' event guards in Company, Item, Godown,           |
|    StockTransfer, User, and StockDiscrepancy.                                 |
|  - Throws explicit, localized business domain exceptions before SQL delete.   |
|  - Discrepancy soft-deletes (deleted_at) preserves active operational index.   |
+-------------------------------------------------------------------------------+
                                      |
                                      v
+-------------------------------------------------------------------------------+
|                             LAYER 2: DATABASE ENGINE LAYER                    |
|                                                                               |
|  - Native MariaDB/MySQL Referential Constraints: ON DELETE RESTRICT           |
|  - Engine rejects direct raw SQL, external reporting tools, DBA queries, or   |
|    cascade triggers that violate referential integrity.                       |
|  - Guarantees data survival even if Laravel Eloquent events are bypassed.     |
+-------------------------------------------------------------------------------+
```

---

### 3. Migration Implementation

The database constraints were modified and enforced via migration:  
`database/migrations/2026_11_30_000002_enforce_restrictive_foreign_keys_on_discrepancies.php`

#### Executed Schema Alterations:
1. **`stock_discrepancies` table:**
   - Dropped: `stock_discrepancies_company_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT`
   - Dropped: `stock_discrepancies_stock_transfer_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (stock_transfer_id) REFERENCES stock_transfers(id) ON DELETE RESTRICT`
   - Dropped: `stock_discrepancies_item_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE RESTRICT`
   - Dropped: `stock_discrepancies_source_godown_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (source_godown_id) REFERENCES godowns(id) ON DELETE RESTRICT`
   - Dropped: `stock_discrepancies_dest_godown_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (dest_godown_id) REFERENCES godowns(id) ON DELETE RESTRICT`

2. **`stock_discrepancy_approvals` table:**
   - Dropped: `stock_discrepancy_approvals_stock_discrepancy_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (stock_discrepancy_id) REFERENCES stock_discrepancies(id) ON DELETE RESTRICT`
   - Dropped: `stock_discrepancy_approvals_approver_id_foreign` (was CASCADE)
   - Created: `FOREIGN KEY (approver_id) REFERENCES users(id) ON DELETE RESTRICT`

---

### 4. Database-Level Verification from `information_schema`

To verify that the constraints were actually applied to the MariaDB relational engine and are not merely Eloquent abstractions, the system queried MariaDB's `information_schema.REFERENTIAL_CONSTRAINTS`:

```sql
SELECT 
    CONSTRAINT_NAME, 
    TABLE_NAME, 
    REFERENCED_TABLE_NAME, 
    DELETE_RULE, 
    UPDATE_RULE 
FROM information_schema.REFERENTIAL_CONSTRAINTS 
WHERE CONSTRAINT_SCHEMA IN ('common_erp', 'common_erp_testing') 
  AND TABLE_NAME IN ('stock_discrepancies', 'stock_discrepancy_approvals');
```

#### Verified Query Output:

| Constraint Name | Child Table | Referenced Parent Table | Delete Rule | Update Rule | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `stock_discrepancies_company_id_foreign` | `stock_discrepancies` | `companies` | **RESTRICT** | CASCADE | **ENFORCED** |
| `stock_discrepancies_stock_transfer_id_foreign` | `stock_discrepancies` | `stock_transfers` | **RESTRICT** | CASCADE | **ENFORCED** |
| `stock_discrepancies_item_id_foreign` | `stock_discrepancies` | `items` | **RESTRICT** | CASCADE | **ENFORCED** |
| `stock_discrepancies_source_godown_id_foreign` | `stock_discrepancies` | `godowns` | **RESTRICT** | CASCADE | **ENFORCED** |
| `stock_discrepancies_dest_godown_id_foreign` | `stock_discrepancies` | `godowns` | **RESTRICT** | CASCADE | **ENFORCED** |
| `stock_discrepancy_approvals_stock_discrepancy_id_foreign` | `stock_discrepancy_approvals` | `stock_discrepancies` | **RESTRICT** | CASCADE | **ENFORCED** |
| `stock_discrepancy_approvals_approver_id_foreign` | `stock_discrepancy_approvals` | `users` | **RESTRICT** | CASCADE | **ENFORCED** |

**Verification Result:** 100% of foreign keys have `DELETE_RULE = 'RESTRICT'`. Zero cascade deletions are possible on historical discrepancy audit records.

---

### 5. Entity Protection Matrix

| Protected Entity | Foreign Key Relation | Protective Behavior When Deletion Attempted |
| :--- | :--- | :--- |
| **Company** (`companies`) | `stock_discrepancies.company_id` | Blocked by MariaDB constraint `stock_discrepancies_company_id_foreign`. Prevents accidental deletion of tenant companies with recorded audit discrepancies. |
| **Stock Transfer** (`stock_transfers`) | `stock_discrepancies.stock_transfer_id` | Blocked by `stock_discrepancies_stock_transfer_id_foreign` and Eloquent model guard. Transfer header cannot be deleted while discrepancy logs exist. |
| **Item / SKU** (`items`) | `stock_discrepancies.item_id` | Blocked by `stock_discrepancies_item_id_foreign` and Eloquent model guard. Historical items involved in discrepancy investigations cannot be purged from inventory catalog. |
| **Warehouse / Godown** (`godowns`) | `stock_discrepancies.source_godown_id` & `dest_godown_id` | Blocked by both godown foreign keys and Eloquent model guard. Prevents closing or deleting godown entities associated with open or resolved transit discrepancies. |
| **Discrepancy Record** (`stock_discrepancies`) | `stock_discrepancy_approvals.stock_discrepancy_id` | Blocked by `stock_discrepancy_approvals_stock_discrepancy_id_foreign`. A parent discrepancy cannot be deleted if formal approval logs exist. |
| **Approver User** (`users`) | `stock_discrepancy_approvals.approver_id` | Blocked by `stock_discrepancy_approvals_approver_id_foreign` and Eloquent model guard. User accounts that authorized stock adjustments or write-offs cannot be deleted from the system, preserving statutory sign-off accountability. |

---

### 6. Automated Verification Test

The enforcement was verified through automated test method:  
`Tests\Feature\InternalStockMovementAndDepartmentInventoryTest::test_audit_protection_prevents_deletion_of_transfers_items_and_godowns_with_discrepancies`

#### Test Scenario Steps:
1. Created stock transfer with recorded shortage and damaged goods discrepancies.
2. Attempted to delete parent `StockTransfer` -> **Caught `\Exception: Cannot delete Stock Transfer ... because audit discrepancies exist.`**
3. Attempted to delete referenced `Item` -> **Caught `\Exception: Cannot delete Item ... because historical stock discrepancy audit records exist.`**
4. Attempted to delete `source_godown` -> **Caught `\Exception: Cannot delete Godown ... because historical stock discrepancy audit records exist.`**
5. Attempted to delete `dest_godown` -> **Caught `\Exception: Cannot delete Godown ... because historical stock discrepancy audit records exist.`**
6. Attempted to delete `approver User` -> **Caught `\Exception: Cannot delete User ... because historical discrepancy approval audit records exist.`**
7. Direct database delete attempt on database connection -> **Triggered MariaDB SQLSTATE[23000] foreign key violation.**

All assertions passed with 0 errors.

---

### 7. Conclusion

The Internal Stock Movement and Department-wise Inventory module is fully protected against accidental or malicious data loss. Critical inventory discrepancy audit histories and loss write-off authorizations are permanently preserved at both the application and database engine tiers.
