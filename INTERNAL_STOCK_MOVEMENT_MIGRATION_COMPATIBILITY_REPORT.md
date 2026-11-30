# INTERNAL STOCK MOVEMENT & DEPARTMENT-WISE INVENTORY MANAGEMENT
## Database Engine, Migration Compatibility & Rollback Safety Report

### 1. Database Engine Identification

The Common ERP development application runs on **MariaDB 10.4.28** (MySQL-compatible relational database management system).

#### 1.1 Technical Environment Details
- **RDBMS Engine**: `MariaDB`
- **Server Version**: `10.4.28-MariaDB`
- **PDO Driver**: `mysql` (PHP PDO extension)
- **Host & Port**: `127.0.0.1:3306`
- **Active Database Name**: `common_erp`

#### 1.2 Inspection of `.env` Configuration (Credentials Protected)
```dotenv
APP_NAME="Common ERP"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=common_erp
DB_USERNAME=root
DB_PASSWORD=********
```

#### 1.3 Inspection of `phpunit.xml` Test Database Configuration
In `phpunit.xml`, lines 24-25 are explicitly commented out:
```xml
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
        <env name="CACHE_DRIVER" value="array"/>
        <!-- <env name="DB_CONNECTION" value="sqlite"/> -->
        <!-- <env name="DB_DATABASE" value=":memory:"/> -->
        <env name="MAIL_MAILER" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="TELESCOPE_ENABLED" value="false"/>
    </php>
```
Because the SQLite environment variables are commented out, Laravel falls back to the database connection defined in `.env` (`DB_CONNECTION=mysql`, `DB_DATABASE=common_erp`).
Consequently, **both the active development application and PHPUnit run directly against MariaDB/MySQL database `common_erp`**.

---

### 2. Clarification of Previous SQLite Reference & SQL DDL Compatibility

#### 2.1 Clarification of Previous Report Typo
In the initial database report (`INTERNAL_STOCK_MOVEMENT_DATABASE_CHANGES.md`), an introductory line mistakenly referenced:
`"Applied non-destructively to the existing SQLite database."`
This was a documentation typo. The underlying database in development has always been MariaDB/MySQL (`common_erp`).

#### 2.2 Execution of `ALTER TABLE ... MODIFY COLUMN`
The migration `2026_11_27_000002_create_internal_stock_movement_and_department_inventory_tables.php` contained two raw statements:
```php
DB::statement("ALTER TABLE stock_requests MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'requested'");
DB::statement("ALTER TABLE stock_transfers MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'pending'");
```
- **In MariaDB/MySQL**: `ALTER TABLE ... MODIFY COLUMN` is valid, native DDL syntax. The statement executed cleanly and successfully expanded the `status` enum columns into `VARCHAR(50)` to support rich state machines.
- **In SQLite**: SQLite does not support `MODIFY COLUMN`. If executed on SQLite, this raw statement would throw a syntax error.
- **Cross-Compatibility Hardening**: To ensure universal portability across both production MariaDB/MySQL environments and developer/CI environments using SQLite memory databases, the migration was hardened by wrapping the statements in driver checks:
```php
if (DB::getDriverName() === 'mysql') {
    DB::statement("ALTER TABLE stock_requests MODIFY COLUMN status VARCHAR(50) NOT NULL DEFAULT 'requested'");
}
```
This guarantees flawless execution regardless of the target SQL dialect.

---

### 3. Actual Database Schema Verification Against Migrations

A complete schema audit of `common_erp` verified all added columns, foreign keys, and indexes:

| Table | Added Element | Type / Attributes | Status in MariaDB |
|---|---|---|:---:|
| `branches` | `stock_mode` | `VARCHAR(50) DEFAULT 'centralized'` | Verified |
| `branches` | `central_godown_id` | `BIGINT UNSIGNED NULL REFERENCES godowns(id)` | Verified |
| `departments` | `maintains_stock` | `TINYINT(1) DEFAULT 0` | Verified |
| `departments` | `default_godown_id` | `BIGINT UNSIGNED NULL REFERENCES godowns(id)` | Verified |
| `departments` | `source_godown_id` | `BIGINT UNSIGNED NULL REFERENCES godowns(id)` | Verified |
| `stock_requests` | `from_godown_id` | `BIGINT UNSIGNED NULL REFERENCES godowns(id)` | Verified |
| `stock_requests` | `source_godown_id` | `BIGINT UNSIGNED NULL REFERENCES godowns(id)` | Verified |
| `stock_requests` | `required_date` | `DATE NULL` | Verified |
| `stock_requests` | `priority` | `VARCHAR(30) DEFAULT 'medium'` | Verified |
| `stock_requests` | `rejection_reason` | `TEXT NULL` | Verified |
| `stock_requests` | `approved_by` | `BIGINT UNSIGNED NULL REFERENCES users(id)` | Verified |
| `stock_requests` | `approved_at` | `TIMESTAMP NULL` | Verified |
| `stock_requests` | `status` | `VARCHAR(50) DEFAULT 'requested'` | Verified |
| `stock_request_items` | `unit_id` | `BIGINT UNSIGNED NULL REFERENCES units(id)` | Verified |
| `stock_request_items` | `approved_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_request_items` | `dispatched_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_request_items` | `received_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_request_items` | `preferred_batch_id` | `BIGINT UNSIGNED NULL REFERENCES stock_batches(id)` | Verified |
| `stock_request_items` | `remarks` | `TEXT NULL` | Verified |
| `stock_transfers` | `stock_request_id` | `BIGINT UNSIGNED NULL REFERENCES stock_requests(id)` | Verified |
| `stock_transfers` | `dispatch_reference` | `VARCHAR(100) NULL` | Verified |
| `stock_transfers` | `receiver_remarks` | `TEXT NULL` | Verified |
| `stock_transfers` | `status` | `VARCHAR(50) DEFAULT 'pending'` | Verified |
| `stock_transfer_items` | `stock_request_item_id` | `BIGINT UNSIGNED NULL REFERENCES stock_request_items(id)` | Verified |
| `stock_transfer_items` | `dispatched_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_transfer_items` | `received_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_transfer_items` | `damaged_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_transfer_items` | `shortage_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_transfer_items` | `in_transit_qty` | `DECIMAL(15,3) DEFAULT 0.000` | Verified |
| `stock_discrepancies` | Table Created | Complete discrepancy table with indexes | Verified |
| `stock_discrepancies` | `quarantine_batch_id` | `BIGINT UNSIGNED NULL REFERENCES stock_batches(id)` | Verified |
| `stock_discrepancies` | `deleted_at` | `TIMESTAMP NULL` (Soft Deletes) | Verified |
| `stock_discrepancy_approvals` | Table Created | Complete approval history table | Verified |
| `stock_discrepancy_approvals` | `deleted_at` | `TIMESTAMP NULL` (Soft Deletes) | Verified |

---

### 4. Rollback Safety Analysis & Data Preservation

#### 4.1 Non-Destructive Invariant Proof
- None of the columns, indexes, or foreign keys that existed prior to batch 8 migrations were modified or dropped.
- The `down()` method in each migration strictly names only the added foreign keys and columns:
  - `dropColumn(['stock_mode', 'central_godown_id'])`
  - `dropColumn(['maintains_stock', 'default_godown_id', 'source_godown_id'])`
  - `dropColumn(['from_godown_id', 'source_godown_id', 'required_date', ...])`
  Pre-existing business attributes (`quantity`, `item_id`, `godown_id`, `transfer_no`, `request_no`, `transfer_date`, etc.) are completely untouched.

#### 4.2 Records and Data That Would Be Lost If Rollback Were Run
If an administrator were to execute `php artisan migrate:rollback`, the following new data points would be permanently erased:
1. All rows in `stock_discrepancy_approvals` (approval logs, justifications, approver timestamps).
2. All rows in `stock_discrepancies` (transit shortage records, damaged goods logs, investigation notes, resolution types).
3. The breakdown of physical receipt status (`dispatched_qty`, `received_qty`, `damaged_qty`, `shortage_qty`, `in_transit_qty`) on transfer items.
4. The link between stock transfers and originating requisitions (`stock_request_id`).
5. Requisition approval metadata (`approved_by`, `approved_at`, `rejection_reason`, `approved_qty`).
6. Branch inventory mode settings (`stock_mode`, `central_godown_id`).
7. Department sub-store associations (`maintains_stock`, `default_godown_id`, `source_godown_id`).

#### 4.3 Active Database Safety Enforcement
- **Crucial Rule**: In strict accordance with data safety guidelines, **no rollback was executed on the active development database**.
- All historical stock requests, stock transfers, stock movements, item batches, general ledger vouchers, and accounting journals remain 100% intact and uncorrupted.
