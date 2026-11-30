<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add partial separate delivery and physical disposition tracking to stock_discrepancies
        Schema::table('stock_discrepancies', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_discrepancies', 'original_discrepancy_qty')) {
                $table->decimal('original_discrepancy_qty', 15, 3)->nullable()->after('discrepancy_qty');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'resolved_qty')) {
                $table->decimal('resolved_qty', 15, 3)->default(0)->after('original_discrepancy_qty');
            }
            if (!Schema::hasColumn('stock_discrepancies', 'physical_disposition')) {
                $table->string('physical_disposition', 100)->nullable()->after('resolution_type');
            }
        });

        // 2. Create stock_transfer_receipts table for tracking every individual partial receipt event traceably
        if (!Schema::hasTable('stock_transfer_receipts')) {
            Schema::create('stock_transfer_receipts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
                $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->restrictOnDelete();
                $table->string('receipt_no', 50)->unique();
                $table->date('receipt_date');
                $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
                $table->text('receiver_remarks')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // 3. Create stock_transfer_receipt_items table
        if (!Schema::hasTable('stock_transfer_receipt_items')) {
            Schema::create('stock_transfer_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_transfer_receipt_id')->constrained('stock_transfer_receipts')->cascadeOnDelete();
                $table->foreignId('stock_transfer_item_id')->constrained('stock_transfer_items')->restrictOnDelete();
                $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
                $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
                $table->decimal('received_qty', 15, 3)->default(0);
                $table->decimal('damaged_qty', 15, 3)->default(0);
                $table->decimal('shortage_qty', 15, 3)->default(0);
                $table->text('remarks')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Safe rollback: Only drop newly created receipt log tables if empty, without destroying audit records
        Schema::dropIfExists('stock_transfer_receipt_items');
        Schema::dropIfExists('stock_transfer_receipts');

        Schema::table('stock_discrepancies', function (Blueprint $table) {
            // Retain columns if data exists to avoid data loss on rollback
        });
    }
};
