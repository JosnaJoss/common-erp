<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Item;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use App\Models\StockAdjustment;
use App\Models\StockBatch;
use App\Models\StockDiscrepancy;
use App\Models\StockDiscrepancyApproval;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\StockTransferReceipt;
use App\Models\StockTransferReceiptItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryService;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Comprehensive Final Correction Regression & Concurrency Test Suite.
 * Covers Categories A through I:
 *   A. Inventory valuation & selling-price fallback prevention
 *   B. Financial write-off vs physical disposal separation
 *   C. Migration & historical receipt/batch record protection
 *   D. Receipt quantity validation before normalization
 *   E. Discrepancy cancellation & approval authorization / SoD
 *   F. Separate delivery & replacement dispatch authorization
 *   G. Real multi-process database concurrency safety
 *   H. Controller, route, branch/location, & legacy workflow security
 *   I. Fail-closed test database isolation
 */
class FinalStockMovementSecurityAndSafetyCorrectionsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;
    protected User $warehouseStaff;
    protected User $discrepancyApprover;
    protected User $salesClerk;
    protected User $noAccessUser;
    protected Company $company;
    protected Company $otherCompany;
    protected Branch $branch;
    protected Godown $mainWarehouse;
    protected Godown $productionStore;
    protected Department $productionDept;
    protected Unit $unit;
    protected InventoryService $inventoryService;

    protected function setUp(): void
    {
        parent::setUp();

        $activeDb = DB::connection()->getDatabaseName();
        $this->assertEquals('common_erp_testing', $activeDb);

        $this->company = Company::find(1) ?? Company::first();
        $this->otherCompany = Company::where('id', '!=', $this->company->id)->firstOrFail();
        $this->branch = Branch::where('company_id', $this->company->id)->firstOrFail();
        $this->superAdmin = User::where('email', 'admin@erp.com')->firstOrFail();

        // Role 1: Operational Warehouse Staff (transfers + discrepancies add/edit/view, NO approve)
        $whRole = Role::firstOrCreate(
            ['slug' => 'final-corr-warehouse-staff', 'company_id' => $this->company->id],
            ['name' => 'Final Corr Warehouse Staff', 'is_system' => false]
        );
        $whPermIds = Permission::whereIn('screen', ['transfers', 'discrepancies', 'requests', 'stock_overview'])
            ->whereIn('action', ['view', 'add', 'edit'])
            ->pluck('id');
        $whRole->permissions()->sync($whPermIds);

        // Role 2: Discrepancy Approver (has discrepancies approve + view ONLY)
        $approverRole = Role::firstOrCreate(
            ['slug' => 'final-corr-disc-approver', 'company_id' => $this->company->id],
            ['name' => 'Final Corr Discrepancy Approver', 'is_system' => false]
        );
        $approverPermIds = Permission::where('screen', 'discrepancies')
            ->whereIn('action', ['view', 'approve'])
            ->pluck('id');
        $approverRole->permissions()->sync($approverPermIds);

        // Role 3: Sales Clerk (has inventory.adjustments.approve & inventory.transfers.approve, NO discrepancies.approve)
        $salesRole = Role::firstOrCreate(
            ['slug' => 'final-corr-sales-clerk', 'company_id' => $this->company->id],
            ['name' => 'Final Corr Sales Clerk', 'is_system' => false]
        );
        $salesPermIds = Permission::whereIn('screen', ['adjustments', 'requests'])
            ->whereIn('action', ['view', 'add', 'approve'])
            ->pluck('id');
        $salesRole->permissions()->sync($salesPermIds);

        // Role 4: Zero-inventory access role
        $emptyRole = Role::firstOrCreate(
            ['slug' => 'final-corr-no-inv', 'company_id' => $this->company->id],
            ['name' => 'Final Corr No Inventory', 'is_system' => false]
        );
        $emptyRole->permissions()->sync([]);

        $this->warehouseStaff = User::create([
            'name' => 'WH Operator',
            'email' => 'fc.wh.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'role_id' => $whRole->id,
            'is_active' => true,
        ]);

        $this->discrepancyApprover = User::create([
            'name' => 'Discrepancy Finance Approver',
            'email' => 'fc.approver.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'role_id' => $approverRole->id,
            'is_active' => true,
        ]);

        $this->salesClerk = User::create([
            'name' => 'Non-Discrepancy Approver',
            'email' => 'fc.sales.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'role_id' => $salesRole->id,
            'is_active' => true,
        ]);

        $this->noAccessUser = User::create([
            'name' => 'No Access User',
            'email' => 'fc.noaccess.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'role_id' => $emptyRole->id,
            'is_active' => true,
        ]);

        $this->mainWarehouse = Godown::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'FC Main Warehouse',
            'code' => 'FC-WH-' . rand(100, 999),
            'location_type' => 'warehouse',
            'status' => 'active',
        ]);

        $this->productionStore = Godown::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'FC Production Store',
            'code' => 'FC-PR-' . rand(100, 999),
            'location_type' => 'production_unit',
            'status' => 'active',
        ]);

        $this->productionDept = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'FC Production Dept',
            'code' => 'FC-DEPT-' . rand(100, 999),
            'department_type' => 'production',
            'maintains_stock' => true,
            'default_godown_id' => $this->productionStore->id,
            'source_godown_id' => $this->mainWarehouse->id,
            'status' => 'active',
        ]);

        $this->productionStore->update(['department_id' => $this->productionDept->id]);

        $this->unit = Unit::firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Kilogram'],
            ['symbol' => 'KG', 'unit_type' => 'weight', 'conversion_factor' => 1.0, 'status' => 'active']
        );

        $this->inventoryService = new InventoryService();
    }

    protected function makeItem(float $minPrice = 130.00, float $normalPrice = 150.00, float $maxPrice = 180.00): Item
    {
        return Item::create([
            'company_id' => $this->company->id,
            'code' => 'FC-ITEM-' . strtoupper(bin2hex(random_bytes(3))),
            'name' => 'FC Turmeric Powder',
            'unit_id' => $this->unit->id,
            'status' => 'active',
            'min_price' => $minPrice,
            'normal_price' => $normalPrice,
            'max_price' => $maxPrice,
        ]);
    }

    protected function dispatchTransferHelper(Item $item, float $batchCost, float $qty = 50.000, string $batchNo = 'BAT-FC-01'): array
    {
        $batch = StockBatch::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'godown_id' => $this->mainWarehouse->id,
            'item_id' => $item->id,
            'batch_no' => $batchNo,
            'quantity' => 500.000,
            'cost_price' => $batchCost,
            'status' => 'active',
        ]);

        $req = $this->inventoryService->createStockRequest(
            [
                'company_id' => $this->company->id,
                'branch_id' => $this->branch->id,
                'from_department_id' => $this->productionDept->id,
                'source_godown_id' => $this->mainWarehouse->id,
                'from_godown_id' => $this->productionStore->id,
            ],
            [['item_id' => $item->id, 'requested_qty' => $qty]],
            $this->superAdmin->id
        );

        $this->inventoryService->approveStockRequest(
            $req,
            [['id' => $req->items->first()->id, 'approved_qty' => $qty]],
            $this->superAdmin->id
        );

        $transfer = $this->inventoryService->dispatchStockRequest(
            $req,
            [['stock_request_item_id' => $req->items->first()->id, 'batch_no' => $batchNo, 'dispatch_quantity' => $qty]],
            $this->superAdmin->id
        );

        return [$transfer, $batch];
    }

    // =========================================================================
    // A. INVENTORY VALUATION & COSTING TESTS
    // =========================================================================

    public function test_a_batch_cost_used_never_selling_price_and_accounting_matches(): void
    {
        // Actual batch cost = 100.00, while normal_price = 150.00, min_price = 130.00
        $item = $this->makeItem(130.00, 150.00, 180.00);
        [$transfer, $batch] = $this->dispatchTransferHelper($item, 100.00, 20.000, 'BAT-COST-100');

        $tItem = $transfer->items->first();
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [['transfer_item_id' => $tItem->id, 'received_qty' => 15.000, 'shortage_qty' => 5.000]],
            $this->warehouseStaff->id,
            '5 kg missing'
        );

        $disc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->firstOrFail();

        // Submit and approve 5 kg write-off
        $this->inventoryService->submitDiscrepancyWriteOff($disc, 'Verified loss', $this->warehouseStaff->id);
        $this->inventoryService->approveDiscrepancyWriteOff($disc, $this->discrepancyApprover->id, 'Approved at actual cost');

        $disc->refresh();
        $adj = StockAdjustment::findOrFail($disc->stock_adjustment_id);
        $jv = JournalEntry::with('lines')->findOrFail($adj->journal_entry_id);

        // Must be valued at 5 * 100.00 = 500.00, NOT 5 * 150 = 750.00 or 5 * 130 = 650.00
        $this->assertEquals(500.00, (float)$jv->total_debit);
        $this->assertEquals(500.00, (float)$jv->total_credit);
    }

    public function test_a_selling_prices_cannot_become_inventory_cost_when_batch_cost_missing(): void
    {
        // Item has positive min_price (130) & normal_price (150), NO batch cost (0.00 or null batch)
        $item = $this->makeItem(130.00, 150.00, 180.00);

        $this->assertEquals(0.0, $this->inventoryService->resolveUnitCost(null, $item));

        $zeroCostBatch = StockBatch::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'godown_id' => $this->mainWarehouse->id,
            'item_id' => $item->id,
            'batch_no' => 'BAT-ZERO-COST',
            'quantity' => 50.000,
            'cost_price' => 0.00,
            'status' => 'active',
        ]);
        $this->assertEquals(0.0, $this->inventoryService->resolveUnitCost($zeroCostBatch, $item));

        $transfer = StockTransfer::create([
            'company_id' => $this->company->id,
            'transfer_no' => 'TRF-NOCOST-' . rand(100, 999),
            'transfer_date' => now()->toDateString(),
            'source_godown_id' => $this->mainWarehouse->id,
            'dest_godown_id' => $this->productionStore->id,
            'status' => 'partially_received',
            'dispatched_by' => $this->superAdmin->id,
            'received_by' => $this->warehouseStaff->id,
            'created_by' => $this->superAdmin->id,
        ]);

        $disc = StockDiscrepancy::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'stock_transfer_id' => $transfer->id,
            'item_id' => $item->id,
            'batch_id' => $zeroCostBatch->id,
            'source_godown_id' => $this->mainWarehouse->id,
            'dest_godown_id' => $this->productionStore->id,
            'dispatched_qty' => 10.000,
            'received_qty' => 5.000,
            'discrepancy_qty' => 5.000,
            'original_discrepancy_qty' => 5.000,
            'discrepancy_type' => 'shortage',
            'reason' => 'Missing stock without cost',
            'status' => 'reported',
            'created_by' => $this->warehouseStaff->id,
        ]);

        // Submission blocked despite positive normal_price & min_price
        try {
            $this->inventoryService->submitDiscrepancyWriteOff($disc, 'Attempt write-off', $this->warehouseStaff->id);
            $this->fail('Expected Exception blocking write-off when only selling prices exist');
        } catch (Exception $e) {
            $this->assertStringContainsString('Missing reliable inventory valuation', $e->getMessage());
        }

        // Direct approval also blocked even if status were pending_approval
        $disc->update(['status' => 'pending_approval']);
        try {
            $this->inventoryService->approveDiscrepancyWriteOff($disc, $this->discrepancyApprover->id);
            $this->fail('Expected Exception blocking financial approval without verified inventory cost');
        } catch (Exception $e) {
            $this->assertStringContainsString('Missing reliable inventory valuation', $e->getMessage());
        }
    }

    // =========================================================================
    // B. FINANCIAL WRITE-OFF VS PHYSICAL DISPOSAL SEPARATION & QUARANTINE
    // =========================================================================

    public function test_b_financial_approval_separated_from_physical_disposal_and_partial_disposal(): void
    {
        $item = $this->makeItem(130.00, 150.00, 180.00);
        [$transfer, $batch] = $this->dispatchTransferHelper($item, 100.00, 20.000, 'BAT-DMG-100');
        $tItem = $transfer->items->first();

        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [['transfer_item_id' => $tItem->id, 'received_qty' => 15.000, 'damaged_qty' => 5.000]],
            $this->warehouseStaff->id,
            '5 kg damaged bags'
        );

        $disc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->firstOrFail();
        $qBatch = StockBatch::findOrFail($disc->quarantine_batch_id);

        // Quarantined goods cannot be consumed/dispatched via recordOutward
        try {
            $this->inventoryService->recordOutward(
                $this->company->id,
                $this->branch->id,
                $this->productionStore->id,
                $item->id,
                1.000,
                $qBatch->batch_no,
                'SalesInvoice'
            );
            $this->fail('Expected quarantine control error preventing consumption of quarantined goods');
        } catch (Exception $e) {
            $this->assertStringContainsString('Quarantine control', $e->getMessage());
        }

        // 1. Submit & Approve financial write-off
        $this->inventoryService->submitDiscrepancyWriteOff($disc, 'Water damaged unrecoverable', $this->warehouseStaff->id);
        $this->inventoryService->approveDiscrepancyWriteOff($disc, $this->discrepancyApprover->id, 'Financial loss authorized');

        $disc->refresh();
        $qBatch->refresh();
        $transfer->refresh();

        // Financial approval MUST NOT mark goods physically disposed or resolved
        $this->assertEquals('pending_physical_disposal', $disc->status);
        $this->assertEquals('pending_physical_disposal', $disc->physical_disposition);
        $this->assertEquals($this->discrepancyApprover->id, $disc->financial_approved_by);
        $this->assertNotNull($disc->financial_approved_at);
        $this->assertNull($disc->disposed_by);
        $this->assertNull($disc->resolved_by);
        $this->assertEquals(5.000, (float)$qBatch->quantity, 'Physical goods stay in quarantine pending physical disposal');
        $this->assertEquals('partially_received', $transfer->status);

        // 2. Unauthorized user cannot confirm physical disposal
        try {
            $this->inventoryService->confirmPhysicalDisposal($disc, 5.000, 'scrapped', $this->noAccessUser->id, 'Attempt scrap');
            $this->fail('Expected unauthorized exception for user without disposal permissions');
        } catch (Exception $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
        }

        // 3. Partial physical disposal (3 kg out of 5 kg) cannot resolve entire discrepancy
        $this->inventoryService->confirmPhysicalDisposal(
            $disc,
            3.000,
            'scrapped',
            $this->discrepancyApprover->id,
            'First 3 kg crushed at scrap yard',
            'SCRAP-PART-1'
        );

        $disc->refresh();
        $qBatch->refresh();
        $transfer->refresh();

        $this->assertEquals('pending_physical_disposal', $disc->status);
        $this->assertEquals('partially_physically_disposed', $disc->physical_disposition);
        $this->assertEquals(3.000, (float)$disc->disposed_qty);
        $this->assertEquals(2.000, (float)$disc->discrepancy_qty);
        $this->assertEquals(2.000, (float)$qBatch->quantity);
        $this->assertEquals('partially_received', $transfer->status);

        // 4. Final physical disposal (remaining 2 kg)
        $this->inventoryService->confirmPhysicalDisposal(
            $disc,
            2.000,
            'incinerated',
            $this->discrepancyApprover->id,
            'Remaining 2 kg incinerated',
            'INCIN-PART-2'
        );

        $disc->refresh();
        $qBatch->refresh();
        $transfer->refresh();

        $this->assertEquals('resolved', $disc->status);
        $this->assertEquals('physically_disposed_and_scrapped', $disc->physical_disposition);
        $this->assertEquals(5.000, (float)$disc->disposed_qty);
        $this->assertEquals(0.000, (float)$disc->discrepancy_qty);
        $this->assertEquals(0.000, (float)$qBatch->quantity);
        $this->assertEquals('incinerated', $disc->disposal_type);
        $this->assertEquals('INCIN-PART-2', $disc->disposal_evidence_ref);
        $this->assertEquals('completed', $transfer->status);

        // 5. Financial records & Physical disposal records independently traceable
        $this->assertNotNull($disc->stock_adjustment_id);
        $this->assertDatabaseHas('stock_discrepancy_approvals', ['stock_discrepancy_id' => $disc->id, 'action' => 'approved']);
        $this->assertEquals(2, StockDiscrepancyApproval::where('stock_discrepancy_id', $disc->id)->where('action', 'physical_disposal')->count());
        $this->assertEquals(2, StockMovement::where('reference_type', 'StockDiscrepancyDisposal')->where('reference_id', $disc->id)->count());
    }

    // =========================================================================
    // C. MIGRATION & HISTORICAL RECORD PRESERVATION
    // =========================================================================

    public function test_c_receipt_history_restrictive_fks_and_safe_rollback_refusal(): void
    {
        $item = $this->makeItem();
        [$transfer, $batch] = $this->dispatchTransferHelper($item, 100.00, 10.000, 'BAT-MIG-01');
        $tItem = $transfer->items->first();

        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [['transfer_item_id' => $tItem->id, 'received_qty' => 8.000, 'shortage_qty' => 2.000]],
            $this->warehouseStaff->id
        );

        $receipt = StockTransferReceipt::where('stock_transfer_id', $transfer->id)->firstOrFail();
        $receiptItem = StockTransferReceiptItem::where('stock_transfer_receipt_id', $receipt->id)->firstOrFail();

        // 1. Eloquent delete on receipt & receipt item blocked
        try {
            $receipt->delete();
            $this->fail('Expected Exception preventing receipt deletion');
        } catch (Exception $e) {
            $this->assertStringContainsString('historical receipt audit records must be preserved', $e->getMessage());
        }

        try {
            $receiptItem->delete();
            $this->fail('Expected Exception preventing receipt item deletion');
        } catch (Exception $e) {
            $this->assertStringContainsString('historical receipt line traceability must be preserved', $e->getMessage());
        }

        // 2. DB-level cascade deletion blocked by ON DELETE RESTRICT
        $fkBlocked = false;
        try {
            DB::table('stock_transfer_receipts')->where('id', $receipt->id)->delete();
        } catch (QueryException $e) {
            $fkBlocked = true;
        }
        $this->assertTrue($fkBlocked, 'Database must enforce ON DELETE RESTRICT on stock_transfer_receipt_items.stock_transfer_receipt_id');

        // 3. Batch deletion blocked while referenced by receipt / transfer / discrepancy
        try {
            $batch->delete();
            $this->fail('Expected Exception preventing batch deletion');
        } catch (Exception $e) {
            $this->assertStringContainsString('Cannot delete Stock Batch', $e->getMessage());
        }

        $batchDbBlocked = false;
        try {
            DB::table('stock_batches')->where('id', $batch->id)->delete();
        } catch (QueryException $e) {
            $batchDbBlocked = true;
        }
        $this->assertTrue($batchDbBlocked, 'Database must enforce ON DELETE RESTRICT for batch references');

        // 4. Verify MySQL information_schema DELETE_RULE = RESTRICT on critical history FKs
        $rules = DB::select(
            "SELECT tc.TABLE_NAME, kcu.COLUMN_NAME, rc.DELETE_RULE
             FROM information_schema.REFERENTIAL_CONSTRAINTS rc
             JOIN information_schema.TABLE_CONSTRAINTS tc ON tc.CONSTRAINT_NAME = rc.CONSTRAINT_NAME AND tc.TABLE_SCHEMA = rc.CONSTRAINT_SCHEMA
             JOIN information_schema.KEY_COLUMN_USAGE kcu ON kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME AND kcu.TABLE_SCHEMA = rc.CONSTRAINT_SCHEMA AND kcu.TABLE_NAME = tc.TABLE_NAME
             WHERE rc.CONSTRAINT_SCHEMA = 'common_erp_testing'
               AND (
                   (tc.TABLE_NAME = 'stock_transfer_receipt_items' AND kcu.COLUMN_NAME IN ('stock_transfer_receipt_id', 'batch_id', 'stock_transfer_item_id', 'item_id'))
                   OR (tc.TABLE_NAME = 'stock_discrepancies' AND kcu.COLUMN_NAME IN ('batch_id', 'quarantine_batch_id', 'stock_transfer_id', 'stock_transfer_item_id'))
                   OR (tc.TABLE_NAME = 'stock_transfer_items' AND kcu.COLUMN_NAME IN ('stock_transfer_id', 'batch_id'))
               )"
        );
        $this->assertCount(10, $rules);
        foreach ($rules as $r) {
            $this->assertEquals('RESTRICT', $r->DELETE_RULE, "{$r->TABLE_NAME}.{$r->COLUMN_NAME} must be RESTRICT");
        }

        // 5. Verify forward migration down() safely refuses rollback when receipt/discrepancy rows exist (before any DDL)
        $migration = require database_path('migrations/2026_12_02_000001_harden_receipt_batch_foreign_keys_and_disposal_tracking.php');
        try {
            $migration->down();
            $this->fail('Expected RuntimeException refusing rollback while historical records exist');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('SAFE ROLLBACK REFUSED', $e->getMessage());
        }

        $this->assertDatabaseHas('stock_transfer_receipts', ['id' => $receipt->id]);
        $this->assertDatabaseHas('stock_transfer_receipt_items', ['id' => $receiptItem->id]);
    }

    // =========================================================================
    // D. RECEIPT QUANTITY VALIDATION BEFORE NORMALIZATION
    // =========================================================================

    public function test_d_negative_and_non_numeric_receipt_quantities_rejected_before_normalization(): void
    {
        $item = $this->makeItem();
        [$transfer] = $this->dispatchTransferHelper($item, 100.00, 20.000, 'BAT-VAL-01');
        $tItem = $transfer->items->first();

        // 1. Negative received quantity
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [['transfer_item_id' => $tItem->id, 'received_qty' => -5]],
                $this->warehouseStaff->id
            );
            $this->fail('Negative received_qty must be rejected');
        } catch (Exception $e) {
            $this->assertStringContainsString('cannot be negative', $e->getMessage());
        }

        // 2. Negative damaged quantity
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [['transfer_item_id' => $tItem->id, 'received_qty' => 10, 'damaged_qty' => -2]],
                $this->warehouseStaff->id
            );
            $this->fail('Negative damaged_qty must be rejected');
        } catch (Exception $e) {
            $this->assertStringContainsString('cannot be negative', $e->getMessage());
        }

        // 3. Non-numeric received quantity
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [['transfer_item_id' => $tItem->id, 'received_qty' => 'abc']],
                $this->warehouseStaff->id
            );
            $this->fail('Non-numeric received_qty must be rejected');
        } catch (Exception $e) {
            $this->assertStringContainsString('non-numeric', $e->getMessage());
        }

        // 4. All-zero receipt rejected
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [['transfer_item_id' => $tItem->id, 'received_qty' => 0, 'damaged_qty' => 0]],
                $this->warehouseStaff->id
            );
            $this->fail('All-zero receipt must be rejected');
        } catch (Exception $e) {
            $this->assertStringContainsString('positive accepted, damaged, or shortage quantity', $e->getMessage());
        }

        // 5. Received + Damaged > Dispatched rejected
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [['transfer_item_id' => $tItem->id, 'received_qty' => 15, 'damaged_qty' => 10]],
                $this->warehouseStaff->id
            );
            $this->fail('Received + Damaged exceeding dispatched must be rejected');
        } catch (Exception $e) {
            $this->assertStringContainsString('exceeds outstanding in-transit quantity', $e->getMessage());
        }

        // 6. Zero received_qty with positive damaged_qty IS valid (100% damaged delivery)
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [['transfer_item_id' => $tItem->id, 'received_qty' => 0, 'damaged_qty' => 5]],
            $this->warehouseStaff->id
        );
        $tItem->refresh();
        $this->assertEquals(15.000, (float)$tItem->in_transit_qty);
        $this->assertEquals(5.000, (float)$tItem->damaged_qty);
    }

    // =========================================================================
    // E. DISCREPANCY AUTHORIZATION, LIFECYCLE & SEPARATION OF DUTIES
    // =========================================================================

    public function test_e_discrepancy_cancellation_and_approval_authorization_controls(): void
    {
        $item = $this->makeItem();
        [$transfer] = $this->dispatchTransferHelper($item, 100.00, 20.000, 'BAT-AUTH-01');
        $tItem = $transfer->items->first();

        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [['transfer_item_id' => $tItem->id, 'received_qty' => 15.000, 'shortage_qty' => 5.000]],
            $this->warehouseStaff->id
        );
        $disc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->firstOrFail();

        // 1. Missing physical disposition on cancel rejected
        try {
            $this->inventoryService->cancelOutstandingDiscrepancy($disc, $this->discrepancyApprover->id, 'No longer needed', null);
            $this->fail('Missing disposition must be rejected');
        } catch (Exception $e) {
            $this->assertStringContainsString('Explicit physical disposition is mandatory', $e->getMessage());
        }

        // 2. Unauthorized user cannot cancel discrepancy
        try {
            $this->inventoryService->cancelOutstandingDiscrepancy($disc, $this->noAccessUser->id, 'Try cancel', 'authorized_requirement_cancelled');
            $this->fail('Unauthorized cancellation must fail');
        } catch (Exception $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
        }

        // 3. Submit write-off -> User with adjustments.approve (Sales Clerk) CANNOT approve discrepancies
        $this->inventoryService->submitDiscrepancyWriteOff($disc, 'Request write-off', $this->warehouseStaff->id);

        try {
            $this->inventoryService->approveDiscrepancyWriteOff($disc, $this->salesClerk->id);
            $this->fail('Sales clerk without discrepancies.approve must be blocked');
        } catch (Exception $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
        }

        // 4. Unauthorized user cannot reject, and even an authorized approver who reported/submitted/dispatched cannot reject (SoD)
        try {
            $this->inventoryService->rejectDiscrepancyWriteOff($disc, $this->warehouseStaff->id, 'Unauthorized self reject');
            $this->fail('User without discrepancies.approve must be blocked');
        } catch (Exception $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
        }

        // Approver-role user who submitted the write-off cannot approve or reject it (SoD)
        $dualRoleApprover = User::create([
            'name' => 'Self Submitter Approver',
            'email' => 'fc.dual.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'role_id' => $this->discrepancyApprover->role_id,
            'is_active' => true,
        ]);
        StockDiscrepancyApproval::create([
            'stock_discrepancy_id' => $disc->id,
            'approver_id' => $dualRoleApprover->id,
            'action' => 'submitted',
            'decision_remarks' => 'Submitted by dual user',
            'quantity' => 5.000,
            'estimated_value' => 500.00,
        ]);
        try {
            $this->inventoryService->rejectDiscrepancyWriteOff($disc, $dualRoleApprover->id, 'Self reject');
            $this->fail('Submitter cannot reject own write-off');
        } catch (Exception $e) {
            $this->assertStringContainsString('Separation of duties violation', $e->getMessage());
        }

        // 5. Rejected write-off leaves inventory & GL untouched
        $jvCountBefore = JournalEntry::count();
        $this->inventoryService->rejectDiscrepancyWriteOff($disc, $this->discrepancyApprover->id, 'Need carrier claim report');
        $disc->refresh();
        $this->assertEquals('rejected', $disc->status);
        $this->assertEquals($jvCountBefore, JournalEntry::count());

        // Cannot reject an already rejected discrepancy
        try {
            $this->inventoryService->rejectDiscrepancyWriteOff($disc, $this->discrepancyApprover->id, 'Duplicate reject');
            $this->fail('Duplicate rejection must fail');
        } catch (Exception $e) {
            $this->assertStringContainsString('cannot be rejected from status', $e->getMessage());
        }

        // 6. Resubmit -> Approve once -> Duplicate approval blocked
        $this->inventoryService->submitDiscrepancyWriteOff($disc, 'Carrier report attached', $this->warehouseStaff->id);
        $this->inventoryService->approveDiscrepancyWriteOff($disc, $this->discrepancyApprover->id, 'Approved');

        $jvCountAfterFirst = JournalEntry::count();
        try {
            $this->inventoryService->approveDiscrepancyWriteOff($disc, $this->discrepancyApprover->id, 'Duplicate approve');
            $this->fail('Duplicate approval must be blocked');
        } catch (Exception $e) {
            $this->assertStringContainsString('already been resolved', $e->getMessage());
        }
        $this->assertEquals($jvCountAfterFirst, JournalEntry::count());
    }

    // =========================================================================
    // F. SEPARATE DELIVERY & REPLACEMENT DISPATCH LIFECYCLE
    // =========================================================================

    public function test_f_separate_delivery_authorization_duplicate_prevention_and_replacement_receipt(): void
    {
        $item = $this->makeItem();
        [$transfer] = $this->dispatchTransferHelper($item, 100.00, 30.000, 'BAT-SEPDEL-01');
        $tItem = $transfer->items->first();

        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [['transfer_item_id' => $tItem->id, 'received_qty' => 20.000, 'shortage_qty' => 10.000]],
            $this->warehouseStaff->id
        );
        $disc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->firstOrFail();

        // 1. Unauthorized user cannot confirm separate delivery
        try {
            $this->inventoryService->resolveDiscrepancySeparateDelivery($disc, 5.000, $this->noAccessUser->id, 'Unauth attempt');
            $this->fail('Unauthorized separate delivery must fail');
        } catch (Exception $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
        }

        // 2. Dispatcher cannot confirm separate delivery (SoD)
        try {
            // Give a non-superadmin dispatcher role check via a dispatcher user
            $dispatcher2 = User::create([
                'name' => 'Disp 2',
                'email' => 'fc.disp2.' . uniqid() . '@test.com',
                'password' => bcrypt('password'),
                'company_id' => $this->company->id,
                'role_id' => $this->warehouseStaff->role_id,
                'is_active' => true,
            ]);
            $transfer->update(['dispatched_by' => $dispatcher2->id]);
            $this->inventoryService->resolveDiscrepancySeparateDelivery($disc, 5.000, $dispatcher2->id, 'Self deliver');
            $this->fail('Dispatcher SoD on separate delivery must fail');
        } catch (Exception $e) {
            $this->assertStringContainsString('Separation of duties violation', $e->getMessage());
        }

        // 3. Authorized partial separate delivery with explicit reference + duplicate reference check
        $this->inventoryService->resolveDiscrepancySeparateDelivery($disc, 4.000, $this->warehouseStaff->id, 'Van 2 partial', 'WAYBILL-SEP-101');
        try {
            $this->inventoryService->resolveDiscrepancySeparateDelivery($disc, 4.000, $this->warehouseStaff->id, 'Duplicate click', 'WAYBILL-SEP-101');
            $this->fail('Duplicate delivery reference must be blocked');
        } catch (Exception $e) {
            $this->assertStringContainsString('Duplicate separate delivery', $e->getMessage());
        }

        // 4. Replacement dispatch for remaining 6 kg: dispatch does NOT mark discrepancy resolved until received!
        $repTransfer = $this->inventoryService->resolveDiscrepancyAdditionalDispatch($disc, ['quantity' => 6.000, 'batch_no' => 'BAT-SEPDEL-01'], $this->superAdmin->id);
        $disc->refresh();
        $this->assertEquals('pending_additional_dispatch', $disc->status);
        $this->assertNull($disc->resolved_by);
        $this->assertNull($disc->resolved_at);

        // Now receive the replacement transfer -> discrepancy & parent transfer resolve
        $repItem = $repTransfer->items->first();
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $repTransfer,
            [['transfer_item_id' => $repItem->id, 'received_qty' => 6.000]],
            $this->warehouseStaff->id,
            'Replacement shipment received'
        );

        $disc->refresh();
        $transfer->refresh();
        $this->assertEquals('resolved', $disc->status);
        $this->assertEquals('replacement_delivered_and_received', $disc->physical_disposition);
        $this->assertEquals($this->warehouseStaff->id, $disc->resolved_by);
        $this->assertEquals('completed', $transfer->status);
    }

    // =========================================================================
    // G. REAL MULTI-PROCESS CONCURRENCY TESTS
    // =========================================================================

    public function test_g_real_concurrent_processes_protect_batch_inward_outward_and_transfer_receipt(): void
    {
        // Note: Real OS processes require committed rows visible across two separate MySQL connections.
        // We create isolated uniquely coded records outside the test's uncommitted transaction using a separate PDO/artisan script,
        // execute two parallel PHP child processes simultaneously via proc_open(), assert concurrency invariants, and clean up in finally!
        $suffix = strtoupper(bin2hex(random_bytes(3)));
        $pdo = new \PDO('mysql:host=127.0.0.1;port=3306;dbname=common_erp_testing', 'root', '');
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $created = [];
        try {
            // Setup committed test entities on common_erp_testing via Eloquent separate connection/raw SQL
            $whCode = "CONC-WH-$suffix";
            $stCode = "CONC-ST-$suffix";
            $itemCode = "CONC-IT-$suffix";
            $trfNo = "CONC-TRF-$suffix";

            $pdo->prepare("INSERT INTO godowns (company_id, branch_id, name, code, location_type, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'warehouse', 'active', NOW(), NOW())")
                ->execute([$this->company->id, $this->branch->id, "Conc WH $suffix", $whCode]);
            $whId = (int)$pdo->lastInsertId();
            $created['godowns'][] = $whId;

            $pdo->prepare("INSERT INTO godowns (company_id, branch_id, name, code, location_type, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'production_unit', 'active', NOW(), NOW())")
                ->execute([$this->company->id, $this->branch->id, "Conc Store $suffix", $stCode]);
            $stId = (int)$pdo->lastInsertId();
            $created['godowns'][] = $stId;

            $pdo->prepare("INSERT INTO items (company_id, unit_id, name, code, item_type, min_price, normal_price, max_price, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'both', 100, 120, 150, 'active', NOW(), NOW())")
                ->execute([$this->company->id, $this->unit->id, "Conc Item $suffix", $itemCode]);
            $itemId = (int)$pdo->lastInsertId();
            $created['items'][] = $itemId;

            // Source batch with 20 kg for concurrent outward test + transfer batch
            $pdo->prepare("INSERT INTO stock_batches (company_id, branch_id, godown_id, item_id, batch_no, batch_name, quantity, cost_price, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'CONC-BAT-OUT', 'Conc Out', 20.000, 100.00, 'active', NOW(), NOW())")
                ->execute([$this->company->id, $this->branch->id, $whId, $itemId]);
            $outBatchId = (int)$pdo->lastInsertId();

            $pdo->prepare("INSERT INTO stock_batches (company_id, branch_id, godown_id, item_id, batch_no, batch_name, quantity, cost_price, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'CONC-BAT-TRF', 'Conc Trf', 100.000, 100.00, 'active', NOW(), NOW())")
                ->execute([$this->company->id, $this->branch->id, $whId, $itemId]);
            $trfBatchId = (int)$pdo->lastInsertId();

            // Transfer with 50 kg in transit
            $pdo->prepare("INSERT INTO stock_transfers (company_id, transfer_no, transfer_date, source_branch_id, source_godown_id, dest_branch_id, dest_godown_id, status, dispatched_by, dispatched_at, created_by, created_at, updated_at) VALUES (?, ?, CURDATE(), ?, ?, ?, ?, 'in_transit', ?, NOW(), ?, NOW(), NOW())")
                ->execute([$this->company->id, $trfNo, $this->branch->id, $whId, $this->branch->id, $stId, $this->superAdmin->id, $this->superAdmin->id]);
            $transferId = (int)$pdo->lastInsertId();
            $created['transfer_id'] = $transferId;

            $pdo->prepare("INSERT INTO stock_transfer_items (stock_transfer_id, item_id, batch_id, quantity, dispatched_qty, received_qty, damaged_qty, shortage_qty, in_transit_qty, created_at, updated_at) VALUES (?, ?, ?, 50.000, 50.000, 0.000, 0.000, 0.000, 50.000, NOW(), NOW())")
                ->execute([$transferId, $itemId, $trfBatchId]);
            $transferItemId = (int)$pdo->lastInsertId();

            // Helper to spawn two parallel PHP processes synchronized by a common wall-clock barrier
            $runConcurrentPair = function (string $phpBody) {
                $scriptPath = storage_path('app/conc_worker_' . uniqid() . '.php');
                file_put_contents($scriptPath, $phpBody);
                $startAt = microtime(true) + 0.4; // Both workers spin until shared timestamp

                $procs = [];
                $pipes = [];
                for ($i = 0; $i < 2; $i++) {
                    $cmd = 'php ' . escapeshellarg($scriptPath) . ' ' . $i . ' ' . sprintf('%.6f', $startAt);
                    $procs[$i] = proc_open($cmd, [
                        0 => ['pipe', 'r'],
                        1 => ['pipe', 'w'],
                        2 => ['pipe', 'w'],
                    ], $pipes[$i], base_path());
                }

                $outputs = [];
                for ($i = 0; $i < 2; $i++) {
                    fclose($pipes[$i][0]);
                    $stdout = stream_get_contents($pipes[$i][1]);
                    $stderr = stream_get_contents($pipes[$i][2]);
                    fclose($pipes[$i][1]);
                    fclose($pipes[$i][2]);
                    proc_close($procs[$i]);
                    $outputs[$i] = trim($stdout ?: $stderr);
                }

                @unlink($scriptPath);
                return $outputs;
            };

            $bootstrapHeader = "<?php\nrequire 'vendor/autoload.php';\n\$app = require 'bootstrap/app.php';\n\$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();\nconfig(['database.default' => 'mysql', 'database.connections.mysql.database' => 'common_erp_testing']);\n\\Illuminate\\Support\\Facades\\DB::purge('mysql');\nTests\\TestCase::assertIsolatedTestDatabase();\n\$workerId = (int)\$argv[1];\n\$startAt = (float)\$argv[2];\nwhile (microtime(true) < \$startAt) { usleep(1000); }\n\$svc = new App\\Services\\InventoryService();\n";

            // 1. Two simultaneous recordInward calls creating & incrementing the SAME new batch (12 + 18 = 30, 1 batch row)
            $inwardRes = $runConcurrentPair($bootstrapHeader . "try {\n  \$svc->recordInward({$this->company->id}, {$this->branch->id}, {$whId}, {$itemId}, (\$workerId === 0 ? 12.0 : 18.0), 110.0, 'CONC-NEW-BAT');\n  echo 'OK';\n} catch (Throwable \$e) {\n  echo 'ERR:' . \$e->getMessage();\n}\n");
            $this->assertEquals(['OK', 'OK'], $inwardRes, 'Both concurrent batch inflows must succeed without duplicate-key errors or lost updates');

            $newBatchRows = $pdo->query("SELECT quantity FROM stock_batches WHERE godown_id = {$whId} AND item_id = {$itemId} AND batch_no = 'CONC-BAT-OUT'")->fetchColumn();
            $concBatchRows = $pdo->query("SELECT quantity FROM stock_batches WHERE godown_id = {$whId} AND item_id = {$itemId} AND batch_no = 'CONC-NEW-BAT'")->fetchAll(\PDO::FETCH_COLUMN);
            $this->assertCount(1, $concBatchRows, 'Must create exactly 1 logical batch row under concurrency');
            $this->assertEquals(30.000, (float)$concBatchRows[0], 'Concurrent inflows 12 + 18 must total exactly 30.000');

            // 2. Two simultaneous recordOutward calls requesting 15 kg each from a 20 kg batch -> 1 wins (5 left), 1 blocked (no negative stock!)
            $outwardRes = $runConcurrentPair($bootstrapHeader . "try {\n  \$svc->recordOutward({$this->company->id}, {$this->branch->id}, {$whId}, {$itemId}, 15.0, 'CONC-BAT-OUT');\n  echo 'OK';\n} catch (Throwable \$e) {\n  echo 'ERR:' . \$e->getMessage();\n}\n");
            $okCount = count(array_filter($outwardRes, fn($r) => $r === 'OK'));
            $errCount = count(array_filter($outwardRes, fn($r) => str_starts_with($r, 'ERR:')));
            $this->assertEquals(1, $okCount, 'Exactly one 15kg outward must succeed from 20kg batch. Got: ' . implode(' | ', $outwardRes));
            $this->assertEquals(1, $errCount, 'Second concurrent outward must be blocked');
            $remOutQty = (float)$pdo->query("SELECT quantity FROM stock_batches WHERE id = {$outBatchId}")->fetchColumn();
            $this->assertEquals(5.000, $remOutQty, 'Batch stock must never go negative under concurrent outward');

            // 3. Two simultaneous receipts of 35 kg against the same 50 kg outstanding transfer -> 1 wins (15 left), 1 blocked!
            $rcptRes = $runConcurrentPair($bootstrapHeader . "\$trf = App\\Models\\StockTransfer::find({$transferId});\ntry {\n  \$svc->receiveTransferWithDiscrepancies(\$trf, [['transfer_item_id' => {$transferItemId}, 'received_qty' => 35.0]], {$this->superAdmin->id}, 'Concurrent partial');\n  echo 'OK';\n} catch (Throwable \$e) {\n  echo 'ERR:' . \$e->getMessage();\n}\n");
            $rcptOk = count(array_filter($rcptRes, fn($r) => $r === 'OK'));
            $rcptErr = count(array_filter($rcptRes, fn($r) => str_starts_with($r, 'ERR:')));
            $this->assertEquals(1, $rcptOk, 'Exactly one 35kg partial receipt must succeed out of 50kg. Got: ' . implode(' | ', $rcptRes));
            $this->assertEquals(1, $rcptErr, 'Second concurrent 35kg receipt must fail with in-transit exceeded');

            $tItemRow = $pdo->query("SELECT received_qty, in_transit_qty FROM stock_transfer_items WHERE id = {$transferItemId}")->fetch(\PDO::FETCH_ASSOC);
            $this->assertEquals(35.000, (float)$tItemRow['received_qty']);
            $this->assertEquals(15.000, (float)$tItemRow['in_transit_qty']);
            $rcptHeaderCount = (int)$pdo->query("SELECT COUNT(*) FROM stock_transfer_receipts WHERE stock_transfer_id = {$transferId}")->fetchColumn();
            $this->assertEquals(1, $rcptHeaderCount, 'Failed concurrent receipt transaction must not leave partial receipt headers');

            // 4. Two simultaneous duplicate full-confirmation attempts on remaining 15 kg -> exactly 1 completes, 1 blocked
            $dupConfirmRes = $runConcurrentPair($bootstrapHeader . "\$trf = App\\Models\\StockTransfer::find({$transferId});\ntry {\n  \$svc->receiveTransfer(\$trf, {$this->superAdmin->id});\n  echo 'OK';\n} catch (Throwable \$e) {\n  echo 'ERR:' . \$e->getMessage();\n}\n");
            $dupOk = count(array_filter($dupConfirmRes, fn($r) => $r === 'OK'));
            $dupErr = count(array_filter($dupConfirmRes, fn($r) => str_starts_with($r, 'ERR:')));
            $this->assertEquals(1, $dupOk, 'Exactly one concurrent receiveTransfer completion must succeed. Got: ' . implode(' | ', $dupConfirmRes));
            $this->assertEquals(1, $dupErr, 'Duplicate concurrent receiveTransfer confirmation must be rejected');

            $tItemFinal = $pdo->query("SELECT received_qty, in_transit_qty FROM stock_transfer_items WHERE id = {$transferItemId}")->fetch(\PDO::FETCH_ASSOC);
            $this->assertEquals(50.000, (float)$tItemFinal['received_qty']);
            $this->assertEquals(0.000, (float)$tItemFinal['in_transit_qty']);
            $rcptFinalCount = (int)$pdo->query("SELECT COUNT(*) FROM stock_transfer_receipts WHERE stock_transfer_id = {$transferId}")->fetchColumn();
            $this->assertEquals(2, $rcptFinalCount, 'Total receipt events must be exactly 2 (35kg partial + 15kg final)');
            $destQty = (float)$pdo->query("SELECT quantity FROM stock_batches WHERE godown_id = {$stId} AND item_id = {$itemId} AND batch_no = 'CONC-BAT-TRF'")->fetchColumn();
            $this->assertEquals(50.000, $destQty, 'Destination store must hold exact 50.000 kg across concurrent receipts');
        } finally {
            // Deterministic cleanup of temporary committed rows in common_erp_testing ONLY
            if (!empty($created['transfer_id'])) {
                $tId = (int)$created['transfer_id'];
                $pdo->exec("DELETE stri FROM stock_transfer_receipt_items stri JOIN stock_transfer_receipts str ON str.id = stri.stock_transfer_receipt_id WHERE str.stock_transfer_id = {$tId}");
                $pdo->exec("DELETE FROM stock_transfer_receipts WHERE stock_transfer_id = {$tId}");
                $pdo->exec("DELETE FROM stock_transfer_items WHERE stock_transfer_id = {$tId}");
                $pdo->exec("DELETE FROM stock_transfers WHERE id = {$tId}");
            }
            if (!empty($created['items'])) {
                $iIds = implode(',', array_map('intval', $created['items']));
                $pdo->exec("DELETE FROM stock_movements WHERE item_id IN ({$iIds})");
                $pdo->exec("DELETE FROM stock_batches WHERE item_id IN ({$iIds})");
                $pdo->exec("DELETE FROM items WHERE id IN ({$iIds})");
            }
            if (!empty($created['godowns'])) {
                $gIds = implode(',', array_map('intval', $created['godowns']));
                $pdo->exec("DELETE FROM godowns WHERE id IN ({$gIds})");
            }
        }
    }

    // =========================================================================
    // H. CONTROLLER, ROUTE, LOCATION AUTHORITY & LEGACY BYPASS SECURITY
    // =========================================================================

    public function test_h_controller_routes_enforce_permissions_location_authority_and_no_legacy_bypass(): void
    {
        $item = $this->makeItem();
        [$transfer] = $this->dispatchTransferHelper($item, 100.00, 20.000, 'BAT-HTTP-01');
        $tItem = $transfer->items->first();

        // 1. User without inventory permissions gets 403 across inventory endpoints
        $this->actingAs($this->noAccessUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.transfers.receipt.store', $transfer->id), [
                'items' => [['transfer_item_id' => $tItem->id, 'received_qty' => 10]],
            ])
            ->assertStatus(403);

        $this->actingAs($this->noAccessUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.requests.store'), [
                'from_department_id' => $this->productionDept->id,
                'source_godown_id' => $this->mainWarehouse->id,
                'request_date' => now()->toDateString(),
                'priority' => 'medium',
                'items' => [['item_id' => $item->id, 'quantity' => 5]],
            ])
            ->assertStatus(403);

        // 2. Non-superadmin cannot bypass staged workflow using legacy transfers.store mode=completed
        $this->actingAs($this->warehouseStaff)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.transfers.store'), [
                'source_godown_id' => $this->mainWarehouse->id,
                'dest_godown_id' => $this->productionStore->id,
                'item_id' => $item->id,
                'quantity' => 5,
                'batch_no' => 'BAT-HTTP-01',
                'transfer_date' => now()->toDateString(),
                'mode' => 'completed',
            ])
            ->assertStatus(403);

        // 3. Branch-scoped user from Branch B gets 403 when trying to confirm receipt in Branch A
        $otherBranch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'FC Remote Branch B',
            'code' => 'FC-BR-B-' . rand(100, 999),
            'status' => 'active',
        ]);
        $branchBUser = User::create([
            'name' => 'Branch B Operator',
            'email' => 'fc.brb.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'branch_id' => $otherBranch->id,
            'role_id' => $this->warehouseStaff->role_id,
            'is_active' => true,
        ]);

        $this->actingAs($branchBUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.transfers.receipt.store', $transfer->id), [
                'items' => [['transfer_item_id' => $tItem->id, 'received_qty' => 10]],
            ])
            ->assertStatus(403);

        // 4. Department-scoped staff user from Dept B gets 403 when trying to receive into Dept A store
        $otherDept = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'FC Packing Dept B',
            'code' => 'FC-PK-' . rand(100, 999),
            'department_type' => 'packing',
            'status' => 'active',
        ]);
        $deptBStaff = Staff::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'department_id' => $otherDept->id,
            'employee_id' => 'FC-EMP-' . rand(1000, 9999),
            'first_name' => 'DeptB',
            'last_name' => 'Worker',
            'status' => 'active',
        ]);
        $deptBUser = User::create([
            'name' => 'Dept B Worker',
            'email' => 'fc.deptb.' . uniqid() . '@test.com',
            'password' => bcrypt('password'),
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'staff_id' => $deptBStaff->id,
            'role_id' => $this->warehouseStaff->role_id,
            'is_active' => true,
        ]);

        $this->actingAs($deptBUser)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.transfers.receipt.store', $transfer->id), [
                'items' => [['transfer_item_id' => $tItem->id, 'received_qty' => 10]],
            ])
            ->assertStatus(403);

        // 5. Authorized receiver confirms damaged receipt via HTTP -> Financial approve -> Physical disposal via HTTP
        $this->actingAs($this->warehouseStaff)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.transfers.receipt.store', $transfer->id), [
                'items' => [['transfer_item_id' => $tItem->id, 'received_qty' => 15, 'damaged_qty' => 5]],
                'receiver_remarks' => 'HTTP receipt test',
            ])
            ->assertRedirect(route('inventory.transfers'));

        $disc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->firstOrFail();

        // Missing physical_disposition via HTTP cancel route must fail validation
        $this->actingAs($this->discrepancyApprover)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.discrepancies.cancel', $disc->id), ['reason' => 'Cancel attempt'])
            ->assertSessionHasErrors('physical_disposition');

        // Submit & approve write-off via HTTP, confirm physical disposal via HTTP
        $this->actingAs($this->warehouseStaff)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.discrepancies.write_off.submit', $disc->id), ['reason' => 'Damaged in transit']);

        // Sales clerk without discrepancies.approve gets 403 on write-off approval route
        $this->actingAs($this->salesClerk)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.discrepancies.write_off.approve', $disc->id))
            ->assertStatus(403);

        $this->actingAs($this->discrepancyApprover)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.discrepancies.write_off.approve', $disc->id), ['remarks' => 'Approved HTTP'])
            ->assertSessionHas('success');

        $disc->refresh();
        $this->assertEquals('pending_physical_disposal', $disc->status);

        $this->actingAs($this->discrepancyApprover)
            ->withSession(['active_company_id' => $this->company->id])
            ->post(route('inventory.discrepancies.physical_disposal', $disc->id), [
                'disposal_qty' => 5,
                'disposal_type' => 'scrapped',
                'disposal_remarks' => 'Scrapped via HTTP endpoint',
                'disposal_evidence_ref' => 'HTTP-SCRAP-01',
            ])
            ->assertSessionHas('success');

        $disc->refresh();
        $this->assertEquals('resolved', $disc->status);
    }

    // =========================================================================
    // I. FAIL-CLOSED TEST DATABASE ISOLATION
    // =========================================================================

    public function test_i_database_isolation_fail_closed_and_ignores_allow_bypass(): void
    {
        $this->assertEquals('mysql', DB::connection()->getDriverName());
        $this->assertEquals('common_erp_testing', DB::connection()->getDatabaseName());

        // 1. Refuses common_erp even if ALLOW_TESTS_ON_DEV_DB=true is set
        $prevAllow = $_ENV['ALLOW_TESTS_ON_DEV_DB'] ?? null;
        putenv('ALLOW_TESTS_ON_DEV_DB=true');
        $_ENV['ALLOW_TESTS_ON_DEV_DB'] = 'true';

        try {
            try {
                TestCase::assertIsolatedTestDatabase('common_erp', 'mysql');
                $this->fail('Expected RuntimeException blocking common_erp');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('common_erp', $e->getMessage());
            }

            try {
                TestCase::assertIsolatedTestDatabase('production_other_db', 'mysql');
                $this->fail('Expected RuntimeException blocking non-test DB');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('common_erp_testing', $e->getMessage());
            }

            try {
                TestCase::assertIsolatedTestDatabase(':memory:', 'sqlite');
                $this->fail('Expected RuntimeException blocking sqlite');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('common_erp_testing', $e->getMessage());
            }
        } finally {
            if ($prevAllow === null) {
                putenv('ALLOW_TESTS_ON_DEV_DB');
                unset($_ENV['ALLOW_TESTS_ON_DEV_DB']);
            } else {
                putenv("ALLOW_TESTS_ON_DEV_DB={$prevAllow}");
                $_ENV['ALLOW_TESTS_ON_DEV_DB'] = $prevAllow;
            }
        }

        // Valid isolated database passes
        TestCase::assertIsolatedTestDatabase('common_erp_testing', 'mysql');
        $this->assertTrue(true);
    }
}
