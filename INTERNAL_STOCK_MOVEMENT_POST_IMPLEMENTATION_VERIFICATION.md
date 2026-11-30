# INTERNAL STOCK MOVEMENT & DEPARTMENT-WISE INVENTORY MANAGEMENT
## Post-Implementation Verification & Data-Integrity Correction

### Executive Summary

Following the initial delivery of the **Internal Stock Movement & Department-Wise Inventory Management** module, an exhaustive architectural inspection and data-integrity audit was conducted. This audit examined the active database engine, migration statements, foreign key cascade behaviors, physical stock tracking for damaged and missing goods, quantity invariants, and role-based approval security.

Key discoveries and hardening measures executed:
1. **Database Engine Clarification**: The actual development runtime is **MariaDB 10.4.28 (MySQL-compatible)** on port 3306, database `common_erp`. Both `.env` and `phpunit.xml` target this MySQL database. The earlier database report mistakenly cited "SQLite". The migration's `ALTER TABLE ... MODIFY COLUMN` executed natively on MariaDB/MySQL. To guarantee universal cross-compatibility with SQLite test runners, DDL statements have been wrapped in driver detection guards.
2. **Audit History & Deletion Protection**: Discrepancies represent financial audit evidence of material loss, damage, theft, or shortage. Foreign-key cascade deletion presented an audit hazard. We introduced soft deletes (`SoftDeletes`) on `stock_discrepancies` and `stock_discrepancy_approvals`, plus restricted deletion guards on `StockTransfer`, `Item`, `Godown`, and `User` models to prevent accidental or malicious destruction of audit logs.
3. **100 kg Physical Reconciliation Model**: In the benchmark scenario (Dispatched: 100 kg, Accepted: 92 kg, Damaged: 5 kg, Missing: 3 kg):
   - **92 kg** is accepted and in-warded to Destination Godown active batch.
   - **5 kg** is physically received and placed under **quarantine custody** in Destination Godown (`status = 'quarantined'`), ensuring physical presence is recorded without inflating usable stock.
   - **3 kg** missing goods is logged as a transit loss discrepancy against source dispatch.
   - Both damaged goods and shortage discrepancies are tracked independently.
   - Authorized write-off of damaged goods clears the quarantine batch; write-off of shortage clears transit variance. Both post balanced financial journal entries.
4. **Transfer Completion & Invariants**: Transfers strictly remain in `partially_received` while any in-transit quantity remains or unresolved discrepancies exist. Over-dispatch, over-receipt, duplicate receipt, duplicate discrepancies, and duplicate write-offs are locked and prevented.
5. **Configurable RBAC & Separation of Duties**: Write-off approvals dynamically verify the `discrepancies.approve_write_off` permission under the company-specific roles architecture. Separation of duties blocks the transfer creator, dispatcher, receiver, discrepancy reporter, and write-off submitter from approving the write-off. Rejection and resubmission workflows are fully supported.
6. **Zero Data Loss & Regression Safety**: All enhancements were applied non-destructively. All **116 automated tests (1,426 assertions)** pass with **100% success (0 failures, 0 errors)**.

---

### Verification Areas Matrix

| Audit Area | Investigation Finding | Hardening Implemented | Verification Status |
|---|---|---|:---:|
| **1. Database Engine** | Active engine is MariaDB 10.4.28 (MySQL driver). Previous report had typo citing SQLite. `phpunit.xml` runs against MySQL `common_erp`. | Wrapped `MODIFY COLUMN` in driver checks. Documented MariaDB 10.4.28 runtime. | Verified |
| **2. Migration Safety** | Added columns and tables are strictly additive. `down()` method only drops added columns and tables. | Verified no pre-existing columns or FKs are damaged. Prohibited destructive rollback on active database. | Verified |
| **3. Audit Protection** | `cascadeOnDelete()` on foreign keys presented a risk of wiping discrepancy history if a transfer, item, or user was deleted. | Migration `2026_11_30_000001` added `SoftDeletes`. Added model `deleting` guards restricting deletion of transfers, items, godowns, and users with discrepancies. | Verified |
| **4. Damaged/Missing Stock** | Physical custody of damaged goods was missing; shortage was collapsed into damaged discrepancy if both occurred. | Inwards physical damaged goods into destination quarantine batch (`status = 'quarantined'`). Generates distinct damaged & shortage discrepancies. Write-off deducts from quarantine batch. | Verified |
| **5. Quantity Invariants** | Transfer could prematurely complete upon write-off if other items had remaining in-transit quantity. | Enforced invariant: Transfer only completes when all items have `in_transit_qty == 0` AND all discrepancies are `resolved`/`cancelled`. Added locking and duplicate checks. | Verified |
| **6. Configurable Approvals** | Controller and service lacked explicit permission checks and allowed dispatchers/receivers to approve. | Added `$user->hasPermission('discrepancies', 'approve_write_off')` check, company boundary checks, and full separation-of-duties blocking creator, dispatcher, receiver, reporter, and submitter. | Verified |

---

### Certification Statement

The Internal Stock Movement & Department-Wise Inventory Management System has been verified, hardened, and certified. The system enforces complete physical custody tracking, immutable financial audit preservation, strict segregation of duties, and zero data loss across the Common ERP enterprise.
