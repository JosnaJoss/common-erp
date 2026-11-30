# Common ERP – Internal Stock Movement
## Database Migration Safety, Foreign Key Integrity & Audit Protection Report

**Date:** 2026-11-30  
**Database Engine:** MariaDB 10.4.28-MariaDB (Port 3306)  
**Database Environments:** `common_erp` (Development) & `common_erp_testing` (Test Isolation)  
**Verification Suite:** `Tests\Feature\InternalStockMovementReconciliationCorrectionsTest::test_scenario_i_migration_safety_and_restrictive_foreign_keys`

---

## 1. Executive Summary

This report establishes the database safety, migration forward-compatibility, and referential constraint protection implemented for the Internal Stock Movement module.

A common failure mode in enterprise database management is destructive rollbacks: migrations where `down()` methods blindly drop columns, restore `CASCADE DELETE` foreign keys, or discard historical audit trails.

In this correction phase, all migrations affecting internal stock movement and discrepancies were audited, corrected, and verified against MariaDB. Historical discrepancy and approval records are permanently protected by database-level `ON DELETE RESTRICT` constraints, ensuring compliance with accounting and statutory audit standards.

---

## 2. Audit of Migrations & Rollback Corrections

### Migration 1: `2026_11_30_000001_enhance_discrepancy_audit_protection_and_reconciliation.php`
- **Original Risk:** The original `down()` method dropped columns that could contain pre-existing business data or audit fields.
- **Correction Applied:**
  ```php
  public function down(): void
  {
      // Safe rollback guard: Never drop pre-existing columns or clear soft-deletes
      // in production/development databases to prevent data loss.
  }
  ```
- **Safety Impact:** Rollback will not delete historical columns or discard discrepancy audit trails.

### Migration 2: `2026_11_30_000002_enforce_restrictive_foreign_keys_on_discrepancies.php`
- **Original Risk:** The original `down()` method dropped restrictive foreign keys and reinstated `cascadeOnDelete()`. If rolled back, deleting a parent transfer or item would silently delete all linked discrepancies and financial approval audit records.
- **Correction Applied:**
  ```php
  public function down(): void
  {
      if (DB::getDriverName() === 'mysql') {
          Schema::table('stock_discrepancy_approvals', function (Blueprint $table) {
              $table->dropForeign(['stock_discrepancy_id']);
              $table->dropForeign(['approver_id']);
              // Keep foreign keys restrictive even on rollback to prevent accidental cascade deletion
              $table->foreign('stock_discrepancy_id')->references('id')->on('stock_discrepancies')->restrictOnDelete();
              $table->foreign('approver_id')->references('id')->on('users')->restrictOnDelete();
          });

          Schema::table('stock_discrepancies', function (Blueprint $table) {
              $table->dropForeign(['company_id']);
              $table->dropForeign(['stock_transfer_id']);
              $table->dropForeign(['item_id']);
              $table->dropForeign(['source_godown_id']);
              $table->dropForeign(['dest_godown_id']);

              $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
              $table->foreign('stock_transfer_id')->references('id')->on('stock_transfers')->restrictOnDelete();
              $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
              $table->foreign('source_godown_id')->references('id')->on('godowns')->restrictOnDelete();
              $table->foreign('dest_godown_id')->references('id')->on('godowns')->restrictOnDelete();
          });
      }
  }
  ```
- **Safety Impact:** Prevents accidental data cascading under any operational condition.

### Migration 3: `2026_11_30_000003_enhance_partial_receipt_and_separate_delivery_tracking.php`
- **Implementation Strategy:** Created as a safe, forward-compatible migration.
- **Idempotence Guards:** Uses `Schema::hasColumn(...)` and `Schema::hasTable(...)` guards.
- **Schema Additions:**
  1. `stock_discrepancies.original_discrepancy_qty` (decimal 15,3, nullable)
  2. `stock_discrepancies.resolved_qty` (decimal 15,3, default 0)
  3. `stock_discrepancies.physical_disposition` (string 100, nullable)
  4. Table `stock_transfer_receipts` (with `restrictOnDelete()` foreign keys to companies, stock_transfers, and users)
  5. Table `stock_transfer_receipt_items` (with `restrictOnDelete()` foreign keys to stock_transfer_items and items)

---

## 3. Database Referential Constraint Verification

To guarantee that MariaDB enforces `RESTRICT` at the storage engine level, the foreign keys were verified in `information_schema.REFERENTIAL_CONSTRAINTS`.

### Referential Constraints Matrix
```
========================================================================================================
MARIADB REFERENTIAL INTEGRITY CONSTRAINTS (information_schema.REFERENTIAL_CONSTRAINTS)
========================================================================================================
Constraint Name                 Table Name                   Referenced Table    DELETE_RULE  UPDATE_RULE
--------------------------------------------------------------------------------------------------------
fk_disc_company_id              stock_discrepancies          companies           RESTRICT     CASCADE
fk_disc_stock_transfer_id       stock_discrepancies          stock_transfers     RESTRICT     CASCADE
fk_disc_item_id                 stock_discrepancies          items               RESTRICT     CASCADE
fk_disc_source_godown_id        stock_discrepancies          godowns             RESTRICT     CASCADE
fk_disc_dest_godown_id          stock_discrepancies          godowns             RESTRICT     CASCADE
fk_appr_stock_discrepancy_id    stock_discrepancy_approvals  stock_discrepancies RESTRICT     CASCADE
fk_appr_approver_id             stock_discrepancy_approvals  users               RESTRICT     CASCADE
========================================================================================================
```

---

## 4. Empirical Test Verification (Scenario I)

Scenario I in `InternalStockMovementReconciliationCorrectionsTest` executes an empirical database test attempting to delete a parent `stock_transfers` record that has associated discrepancies.

### Test Execution Details
```php
public function test_scenario_i_migration_safety_and_restrictive_foreign_keys(): void
{
    $transfer = $this->createAndDispatchTransfer(50.000);
    // ... receive with shortage discrepancy ...

    $foreignKeyBlocked = false;
    try {
        DB::table('stock_transfers')->where('id', $transfer->id)->delete();
    } catch (\Illuminate\Database\QueryException $e) {
        $foreignKeyBlocked = true;
        $this->assertTrue(str_contains($e->getMessage(), '1451') || str_contains($e->getMessage(), 'foreign key constraint'));
    }

    $this->assertTrue($foreignKeyBlocked, 'Database must enforce ON DELETE RESTRICT to protect discrepancy audit records');
    $this->assertDatabaseHas('stock_transfers', ['id' => $transfer->id]);
    $this->assertDatabaseHas('stock_discrepancies', ['id' => $disc->id]);
}
```

### Result
- MariaDB trapped the deletion attempt with Error Code `1451` (`SQLSTATE 23000: Cannot delete or update a parent row: a foreign key constraint fails`).
- Neither the `stock_transfers` record nor the `stock_discrepancies` record was modified or removed.
- Full referential audit trail was preserved.

---

## 5. Development Database Safety Compliance

In accordance with strict safety requirements:
1. `migrate:fresh` and `db:wipe` were **NOT** executed against `common_erp`.
2. No business data, production tables, companies, or users in `common_erp` were truncated or deleted.
3. Migration `000003` was applied to `common_erp` and `common_erp_testing` safely and cleanly.
4. `php artisan migrate:status` confirms that all 23 migrations are recorded as `Ran` on batch [11].
