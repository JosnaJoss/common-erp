<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Helper to look up exact foreign key constraint name for a table.column on MySQL/MariaDB.
     */
    protected function getForeignKeyName(string $table, string $column): ?string
    {
        $dbName = DB::connection()->getDatabaseName();
        $row = DB::selectOne(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = ?
               AND TABLE_NAME = ?
               AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL
             LIMIT 1",
            [$dbName, $table, $column]
        );

        return $row?->CONSTRAINT_NAME;
    }

    /**
     * Safely replace a foreign key constraint with ON DELETE RESTRICT.
     */
    protected function enforceRestrictiveForeignKey(
        string $table,
        string $column,
        string $referencedTable,
        string $referencedColumn = 'id'
    ): void {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $existingFk = $this->getForeignKeyName($table, $column);
        Schema::table($table, function (Blueprint $blueprint) use ($existingFk, $column, $referencedTable, $referencedColumn) {
            if ($existingFk) {
                $blueprint->dropForeign($existingFk);
            }
            $blueprint->foreign($column)
                ->references($referencedColumn)
                ->on($referencedTable)
                ->restrictOnDelete();
        });
    }

    public function up(): void
    {
        // 1. Add separated financial approval and physical disposal tracking columns on stock_discrepancies
        Schema::table('stock_discrepancies', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_discrepancies', 'financial_approved_by')) {
                $table->foreignId('financial_approved_by')->nullable()->after('stock_adjustment_id')->constrained('users')->restrictOnDelete();
            }
            if (!Schema::hasColumn('stock_discrepancies', 'financial_approved_at')) {
                $table->timestamp('financial_approved_at')->nullable()->after('financial_approved_by');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'disposed_qty')) {
                $table->decimal('disposed_qty', 15, 3)->default(0)->after('resolved_qty');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'disposal_type')) {
                $table->string('disposal_type', 50)->nullable()->after('physical_disposition');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'disposed_by')) {
                $table->foreignId('disposed_by')->nullable()->after('disposal_type')->constrained('users')->restrictOnDelete();
            }
            if (!Schema::hasColumn('stock_discrepancies', 'disposed_at')) {
                $table->timestamp('disposed_at')->nullable()->after('disposed_by');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'disposal_remarks')) {
                $table->text('disposal_remarks')->nullable()->after('disposed_at');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'disposal_evidence_ref')) {
                $table->string('disposal_evidence_ref', 255)->nullable()->after('disposal_remarks');
            }
        });

        // 2. Link replacement dispatches explicitly to their source discrepancy so dispatch != confirmed receipt
        Schema::table('stock_transfers', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_transfers', 'resolves_discrepancy_id')) {
                $table->foreignId('resolves_discrepancy_id')
                    ->nullable()
                    ->after('stock_request_id')
                    ->constrained('stock_discrepancies')
                    ->restrictOnDelete();
            }
        });

        // 3. Replace unsafe CASCADE / SET NULL foreign keys with ON DELETE RESTRICT to protect receipt & batch audit history
        $this->enforceRestrictiveForeignKey('stock_transfer_receipt_items', 'stock_transfer_receipt_id', 'stock_transfer_receipts');
        $this->enforceRestrictiveForeignKey('stock_transfer_receipt_items', 'batch_id', 'stock_batches');
        $this->enforceRestrictiveForeignKey('stock_discrepancies', 'batch_id', 'stock_batches');
        $this->enforceRestrictiveForeignKey('stock_discrepancies', 'quarantine_batch_id', 'stock_batches');
        $this->enforceRestrictiveForeignKey('stock_discrepancies', 'stock_transfer_item_id', 'stock_transfer_items');
        $this->enforceRestrictiveForeignKey('stock_transfer_items', 'stock_transfer_id', 'stock_transfers');
        $this->enforceRestrictiveForeignKey('stock_transfer_items', 'batch_id', 'stock_batches');
    }

    public function down(): void
    {
        // Fail-closed rollback protection: NEVER destroy historical receipt, disposal, or discrepancy records.
        $hasReceiptHistory = Schema::hasTable('stock_transfer_receipts') && DB::table('stock_transfer_receipts')->exists();
        $hasReceiptItemHistory = Schema::hasTable('stock_transfer_receipt_items') && DB::table('stock_transfer_receipt_items')->exists();
        $hasDiscrepancyHistory = Schema::hasTable('stock_discrepancies') && DB::table('stock_discrepancies')->exists();
        $hasApprovalHistory = Schema::hasTable('stock_discrepancy_approvals') && DB::table('stock_discrepancy_approvals')->exists();

        if ($hasReceiptHistory || $hasReceiptItemHistory || $hasDiscrepancyHistory || $hasApprovalHistory) {
            throw new \RuntimeException(
                'SAFE ROLLBACK REFUSED: Historical stock transfer receipt, discrepancy, or physical disposal audit records exist. ' .
                'Rolling back schema would compromise audit traceability and receipt history. Aborting rollback safely.'
            );
        }

        // Only when zero historical audit rows exist: remove newly added additive columns while keeping restrictive FKs intact.
        Schema::table('stock_transfers', function (Blueprint $table) {
            if (Schema::hasColumn('stock_transfers', 'resolves_discrepancy_id')) {
                $fk = $this->getForeignKeyName('stock_transfers', 'resolves_discrepancy_id');
                if ($fk) {
                    $table->dropForeign($fk);
                }
                $table->dropColumn('resolves_discrepancy_id');
            }
        });

        Schema::table('stock_discrepancies', function (Blueprint $table) {
            if (Schema::hasColumn('stock_discrepancies', 'financial_approved_by')) {
                $fk = $this->getForeignKeyName('stock_discrepancies', 'financial_approved_by');
                if ($fk) {
                    $table->dropForeign($fk);
                }
                $table->dropColumn('financial_approved_by');
            }
            if (Schema::hasColumn('stock_discrepancies', 'disposed_by')) {
                $fk = $this->getForeignKeyName('stock_discrepancies', 'disposed_by');
                if ($fk) {
                    $table->dropForeign($fk);
                }
                $table->dropColumn('disposed_by');
            }

            $dropCols = array_values(array_filter([
                'financial_approved_at',
                'disposed_qty',
                'disposal_type',
                'disposed_at',
                'disposal_remarks',
                'disposal_evidence_ref',
            ], fn ($col) => Schema::hasColumn('stock_discrepancies', $col)));

            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
