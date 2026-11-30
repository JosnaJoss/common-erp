<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Audit Protection & Physical Custody Tracking for stock_discrepancies
        Schema::table('stock_discrepancies', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_discrepancies', 'quarantine_batch_id')) {
                $table->foreignId('quarantine_batch_id')->nullable()->after('batch_id')->constrained('stock_batches')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_discrepancies', 'deleted_at')) {
                $table->softDeletes()->after('updated_at');
            }
        });

        // 2. Audit Protection for stock_discrepancy_approvals
        Schema::table('stock_discrepancy_approvals', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_discrepancy_approvals', 'deleted_at')) {
                $table->softDeletes()->after('updated_at');
            }
        });
    }

    public function down(): void
    {
        // Safe rollback: preserve audit integrity. Never silently discard quarantine references or historical soft deletes if records exist.
        Schema::table('stock_discrepancies', function (Blueprint $table) {
            if (Schema::hasColumn('stock_discrepancies', 'quarantine_batch_id')) {
                // Safely drop foreign key constraint without dropping data column to preserve physical custody links
                try {
                    $table->dropForeign(['quarantine_batch_id']);
                } catch (\Throwable $e) {
                    // Ignore if foreign key was already dropped or modified
                }
            }
        });
    }
};
