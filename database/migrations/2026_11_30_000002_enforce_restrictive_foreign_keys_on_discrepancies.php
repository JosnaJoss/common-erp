<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            // 1. Enforce database-level restrictive foreign keys on stock_discrepancies
            Schema::table('stock_discrepancies', function (Blueprint $table) {
                $table->dropForeign('stock_discrepancies_company_id_foreign');
                $table->dropForeign('stock_discrepancies_stock_transfer_id_foreign');
                $table->dropForeign('stock_discrepancies_item_id_foreign');
                $table->dropForeign('stock_discrepancies_source_godown_id_foreign');
                $table->dropForeign('stock_discrepancies_dest_godown_id_foreign');

                $table->foreign('company_id')->references('id')->on('companies')->restrictOnDelete();
                $table->foreign('stock_transfer_id')->references('id')->on('stock_transfers')->restrictOnDelete();
                $table->foreign('item_id')->references('id')->on('items')->restrictOnDelete();
                $table->foreign('source_godown_id')->references('id')->on('godowns')->restrictOnDelete();
                $table->foreign('dest_godown_id')->references('id')->on('godowns')->restrictOnDelete();
            });

            // 2. Enforce database-level restrictive foreign keys on stock_discrepancy_approvals
            Schema::table('stock_discrepancy_approvals', function (Blueprint $table) {
                $table->dropForeign('stock_discrepancy_approvals_stock_discrepancy_id_foreign');
                $table->dropForeign('stock_discrepancy_approvals_approver_id_foreign');

                $table->foreign('stock_discrepancy_id')->references('id')->on('stock_discrepancies')->restrictOnDelete();
                $table->foreign('approver_id')->references('id')->on('users')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Safe rollback: Do NOT restore dangerous cascade deletion on historical audit records.
        // Referential integrity remains restrictive (ON DELETE RESTRICT / NO ACTION) to preserve audit trails.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('stock_discrepancy_approvals', function (Blueprint $table) {
                // Keep foreign keys restrictive even on rollback to prevent accidental cascade deletion
                $table->dropForeign(['stock_discrepancy_id']);
                $table->dropForeign(['approver_id']);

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
};
