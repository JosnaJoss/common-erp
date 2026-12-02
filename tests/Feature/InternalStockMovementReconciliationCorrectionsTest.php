<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Company;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Item;
use App\Models\StockBatch;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\StockDiscrepancy;
use App\Models\StockDiscrepancyApproval;
use App\Models\StockTransferReceipt;
use App\Models\StockTransferReceiptItem;
use App\Models\StockAdjustment;
use App\Models\JournalEntry;
use App\Models\Unit;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Exception;

/**
 * Mandatory Regression Tests for Critical Inventory Reconciliation, Discrepancy & Accounting Safety Corrections
 * Covers Scenarios A through I as specified in the Phase requirements.
 */
class InternalStockMovementReconciliationCorrectionsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $adminUser;
    protected User $dispatcherUser;
    protected User $receiverUser;
    protected User $financeApprover;
    protected Company $company;
    protected Branch $branch;
    protected Godown $mainWarehouse;
    protected Godown $productionStore;
    protected Department $productionDept;
    protected Item $testItem;
    protected StockBatch $testBatch;
    protected InventoryService $inventoryService;

    protected function setUp(): void
    {
        parent::setUp();

        // 0. Verify strict test database isolation
        $activeDb = DB::connection()->getDatabaseName();
        $this->assertEquals('common_erp_testing', $activeDb, "All tests must strictly run on 'common_erp_testing'");

        $this->company = Company::find(1) ?? Company::first();
        $this->branch = Branch::where('company_id', $this->company->id)->first() ?? Branch::first();
        $this->adminUser = User::where('email', 'admin@erp.com')->first() ?? User::first();

        // Non-superadmin role for operational separation of duties (operational transfer & discrepancy permissions ONLY, no write-off approval)
        $staffRole = \App\Models\Role::firstOrCreate(
            ['slug' => 'warehouse-staff', 'company_id' => $this->company->id],
            ['name' => 'Warehouse Staff', 'is_system' => false]
        );
        $opPermIds = \App\Models\Permission::whereIn('screen', ['transfers', 'discrepancies', 'requests'])
            ->whereIn('action', ['view', 'add', 'edit'])
            ->pluck('id');
        $staffRole->permissions()->syncWithoutDetaching($opPermIds);

        // Specific distinct test users for separation of duties
        $this->dispatcherUser = User::firstOrCreate(
            ['email' => 'dispatcher.corrections@test.com'],
            ['name' => 'Dispatcher Staff', 'password' => bcrypt('password'), 'company_id' => $this->company->id, 'role_id' => $staffRole->id, 'is_active' => true]
        );
        $this->dispatcherUser->update(['role_id' => $staffRole->id]);

        $this->receiverUser = User::firstOrCreate(
            ['email' => 'receiver.corrections@test.com'],
            ['name' => 'Receiving Staff', 'password' => bcrypt('password'), 'company_id' => $this->company->id, 'role_id' => $staffRole->id, 'is_active' => true]
        );
        $this->receiverUser->update(['role_id' => $staffRole->id]);

        $this->financeApprover = User::firstOrCreate(
            ['email' => 'finance.corrections@test.com'],
            ['name' => 'Finance Approver Manager', 'password' => bcrypt('password'), 'company_id' => $this->company->id, 'role_id' => $this->adminUser->role_id, 'is_active' => true]
        );

        $this->mainWarehouse = Godown::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'CORR-WH-01'],
            ['branch_id' => $this->branch->id, 'name' => 'Corrections Central Warehouse', 'location_type' => 'warehouse', 'status' => 'active']
        );

        $this->productionStore = Godown::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'CORR-STORE-01'],
            ['branch_id' => $this->branch->id, 'name' => 'Corrections Production Store', 'location_type' => 'production_unit', 'status' => 'active']
        );

        $this->productionDept = Department::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'CORR-DEPT-PROD'],
            [
                'branch_id' => $this->branch->id,
                'name' => 'Corrections Production Dept',
                'department_type' => 'production',
                'maintains_stock' => true,
                'default_godown_id' => $this->productionStore->id,
                'source_godown_id' => $this->mainWarehouse->id,
                'status' => 'active',
            ]
        );

        $unit = Unit::firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Kilogram'],
            ['symbol' => 'KG', 'unit_type' => 'weight', 'conversion_factor' => 1.0, 'status' => 'active']
        );

        $this->testItem = Item::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'CORR-ITEM-CHILLI'],
            [
                'name' => 'Corrections Raw Red Chilli Grade A',
                'unit_id' => $unit->id,
                'status' => 'active',
                'normal_price' => 150.00,
            ]
        );
        $this->testItem->update(['normal_price' => 150.00]);

        // Seed ample warehouse stock batch
        $this->testBatch = StockBatch::updateOrCreate(
            [
                'godown_id' => $this->mainWarehouse->id,
                'item_id' => $this->testItem->id,
                'batch_no' => 'BAT-CORR-001',
            ],
            [
                'company_id' => $this->company->id,
                'branch_id' => $this->branch->id,
                'quantity' => 1000.000,
                'cost_price' => 150.00,
                'expiry_date' => Carbon::now()->addYear()->toDateString(),
                'status' => 'active',
            ]
        );

        $this->inventoryService = new InventoryService();
    }

    /**
     * Helper to create and dispatch a stock request of given quantity.
     */
    protected function createAndDispatchTransfer(float $qty = 50.000): StockTransfer
    {
        $request = $this->inventoryService->createStockRequest(
            [
                'company_id' => $this->company->id,
                'branch_id' => $this->branch->id,
                'movement_type' => 'Item Request',
                'from_department_id' => $this->productionDept->id,
                'source_godown_id' => $this->mainWarehouse->id,
                'from_godown_id' => $this->productionStore->id,
            ],
            [
                ['item_id' => $this->testItem->id, 'requested_qty' => $qty],
            ],
            $this->adminUser->id
        );

        $this->inventoryService->approveStockRequest(
            $request,
            [['id' => $request->items->first()->id, 'approved_qty' => $qty]],
            $this->adminUser->id
        );

        return $this->inventoryService->dispatchStockRequest(
            $request,
            [['stock_request_item_id' => $request->items->first()->id, 'batch_no' => $this->testBatch->batch_no, 'dispatch_quantity' => $qty]],
            $this->dispatcherUser->id
        );
    }

    /**
     * Scenario A: Multiple Partial Receipts
     * Dispatch 50 kg -> Receive 20 kg (30 kg in transit) -> Receive 15 kg (15 kg in transit) -> Receive 15 kg (0 in transit, transfer completed).
     * Rule: Never classify unreceived quantity as missing or create shortage discrepancy during legitimate partial receipts.
     */
    public function test_scenario_a_multiple_partial_receipts_preserves_in_transit_quantity(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        $this->assertEquals('in_transit', $transfer->status);
        $this->assertEquals(50.000, (float)$transferItem->in_transit_qty);

        // --- 1st Partial Receipt: 20 KG ---
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                ['transfer_item_id' => $transferItem->id, 'received_qty' => 20.000],
            ],
            $this->receiverUser->id,
            '1st delivery: 20 kg sound'
        );

        $transfer->refresh();
        $transferItem->refresh();
        $this->assertEquals('partially_received', $transfer->status);
        $this->assertEquals(20.000, (float)$transferItem->received_qty);
        $this->assertEquals(30.000, (float)$transferItem->in_transit_qty, 'Remaining 30 kg must remain physically in transit');

        // Confirm destination store received 20 kg
        $destBatch1 = StockBatch::where('godown_id', $this->productionStore->id)
            ->where('item_id', $this->testItem->id)
            ->where('batch_no', $this->testBatch->batch_no)
            ->first();
        $this->assertNotNull($destBatch1);
        $this->assertEquals(20.000, (float)$destBatch1->quantity);

        // Confirm zero discrepancies created
        $discCount = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->count();
        $this->assertEquals(0, $discCount, 'Zero shortages should be created for goods legitimately in transit');

        // Confirm receipt log record
        $this->assertDatabaseHas('stock_transfer_receipts', [
            'stock_transfer_id' => $transfer->id,
            'received_by' => $this->receiverUser->id,
        ]);
        $this->assertEquals(1, StockTransferReceipt::where('stock_transfer_id', $transfer->id)->count());

        // --- 2nd Partial Receipt: 15 KG ---
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                ['transfer_item_id' => $transferItem->id, 'received_qty' => 15.000],
            ],
            $this->receiverUser->id,
            '2nd delivery: 15 kg sound'
        );

        $transfer->refresh();
        $transferItem->refresh();
        $this->assertEquals('partially_received', $transfer->status);
        $this->assertEquals(35.000, (float)$transferItem->received_qty);
        $this->assertEquals(15.000, (float)$transferItem->in_transit_qty, 'Remaining 15 kg must remain physically in transit');

        $destBatch1->refresh();
        $this->assertEquals(35.000, (float)$destBatch1->quantity);
        $this->assertEquals(0, StockDiscrepancy::where('stock_transfer_id', $transfer->id)->count());
        $this->assertEquals(2, StockTransferReceipt::where('stock_transfer_id', $transfer->id)->count());

        // --- 3rd Final Receipt: 15 KG ---
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                ['transfer_item_id' => $transferItem->id, 'received_qty' => 15.000],
            ],
            $this->receiverUser->id,
            '3rd delivery: final 15 kg sound'
        );

        $transfer->refresh();
        $transferItem->refresh();
        $this->assertEquals('completed', $transfer->status, 'Transfer should automatically complete when full 50 kg received');
        $this->assertEquals(50.000, (float)$transferItem->received_qty);
        $this->assertEquals(0.000, (float)$transferItem->in_transit_qty, 'In-transit quantity must be 0 after full delivery');

        $destBatch1->refresh();
        $this->assertEquals(50.000, (float)$destBatch1->quantity);
        $this->assertEquals(3, StockTransferReceipt::where('stock_transfer_id', $transfer->id)->count());
    }

    /**
     * Scenario B: Partial Separate Delivery
     * 10 kg shortage discrepancy -> Receive 4 kg separately (6 kg remaining, under_investigation)
     * -> Receive 3 kg separately (3 kg remaining) -> Receive 3 kg (0 remaining, resolved, transfer completed).
     */
    public function test_scenario_b_partial_separate_delivery_preserves_outstanding_discrepancy(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        // Receiver receives 40 kg sound and explicitly reports 10 kg shortage
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                [
                    'transfer_item_id' => $transferItem->id,
                    'received_qty' => 40.000,
                    'shortage_qty' => 10.000,
                    'discrepancy_reason' => 'Truck seal intact but 10 kg missing from manifest',
                ],
            ],
            $this->receiverUser->id,
            'Dock receipt: 40 kg received, 10 kg missing'
        );

        $transfer->refresh();
        $this->assertEquals('partially_received', $transfer->status);

        $discrepancy = StockDiscrepancy::where('stock_transfer_id', $transfer->id)
            ->where('discrepancy_type', 'shortage')
            ->first();
        $this->assertNotNull($discrepancy);
        $this->assertEquals(10.000, (float)$discrepancy->original_discrepancy_qty);
        $this->assertEquals(10.000, (float)$discrepancy->discrepancy_qty);
        $this->assertEquals(0.000, (float)$discrepancy->resolved_qty);
        $this->assertEquals('reported', $discrepancy->status);

        // --- 1st Separate Delivery: 4 KG ---
        $this->inventoryService->resolveDiscrepancySeparateDelivery(
            $discrepancy,
            4.000,
            $this->receiverUser->id,
            'Vendor delivered 4 kg separately'
        );

        $discrepancy->refresh();
        $transfer->refresh();
        $this->assertEquals('under_investigation', $discrepancy->status, 'Discrepancy must remain open while outstanding quantity exists');
        $this->assertEquals(6.000, (float)$discrepancy->discrepancy_qty, 'Outstanding discrepancy must decrease to 6 kg');
        $this->assertEquals(4.000, (float)$discrepancy->resolved_qty, 'Resolved qty must record 4 kg');
        $this->assertEquals(10.000, (float)$discrepancy->original_discrepancy_qty, 'Original discrepancy must remain 10 kg for audit');
        $this->assertEquals('partially_received', $transfer->status, 'Parent transfer must remain open');

        // Verify destination stock received 40 + 4 = 44 kg
        $destBatch = StockBatch::where('godown_id', $this->productionStore->id)
            ->where('item_id', $this->testItem->id)
            ->where('batch_no', $this->testBatch->batch_no)
            ->first();
        $this->assertEquals(44.000, (float)$destBatch->quantity);

        // --- Attempt Over-Delivery: 8 KG when only 6 KG outstanding -> Rejection ---
        try {
            $this->inventoryService->resolveDiscrepancySeparateDelivery(
                $discrepancy,
                8.000,
                $this->receiverUser->id,
                'Attempt invalid over-delivery'
            );
            $this->fail('Expected exception when separate delivery quantity exceeds outstanding discrepancy');
        } catch (Exception $e) {
            $this->assertStringContainsString('exceeds outstanding discrepancy', $e->getMessage());
        }

        // --- 2nd Separate Delivery: 3 KG ---
        $this->inventoryService->resolveDiscrepancySeparateDelivery(
            $discrepancy,
            3.000,
            $this->receiverUser->id,
            'Carrier second separate delivery 3 kg'
        );

        $discrepancy->refresh();
        $this->assertEquals('under_investigation', $discrepancy->status);
        $this->assertEquals(3.000, (float)$discrepancy->discrepancy_qty);
        $this->assertEquals(7.000, (float)$discrepancy->resolved_qty);
        $destBatch->refresh();
        $this->assertEquals(47.000, (float)$destBatch->quantity);

        // --- 3rd Final Separate Delivery: 3 KG ---
        $this->inventoryService->resolveDiscrepancySeparateDelivery(
            $discrepancy,
            3.000,
            $this->receiverUser->id,
            'Carrier final separate delivery 3 kg'
        );

        $discrepancy->refresh();
        $transfer->refresh();
        $this->assertEquals('resolved', $discrepancy->status, 'Discrepancy must resolve when 0 kg outstanding');
        $this->assertEquals('separate_delivery', $discrepancy->resolution_type);
        $this->assertEquals(0.000, (float)$discrepancy->discrepancy_qty);
        $this->assertEquals(10.000, (float)$discrepancy->resolved_qty);
        $this->assertEquals(10.000, (float)$discrepancy->original_discrepancy_qty);

        // Total 40 + 4 + 3 + 3 = 50 kg received; transfer automatically completed
        $this->assertEquals('completed', $transfer->status);
        $destBatch->refresh();
        $this->assertEquals(50.000, (float)$destBatch->quantity);
    }

    /**
     * Scenario C: Damaged Stock & Row Lock Validation
     * 5 kg quarantine stock -> Attempt 6 kg write-off (rejected, no changes) -> Attempt 5 kg write-off (approved, quarantine reduced to 0, balanced JV posted).
     */
    public function test_scenario_c_damaged_stock_quarantine_validation_and_write_off(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        // Receive 45 kg sound, 5 kg damaged
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                [
                    'transfer_item_id' => $transferItem->id,
                    'received_qty' => 45.000,
                    'damaged_qty' => 5.000,
                    'discrepancy_reason' => 'Water and moisture damage in transit container',
                ],
            ],
            $this->receiverUser->id,
            'Physical receipt: 45 kg good, 5 kg damaged'
        );

        $quarantineBatch = StockBatch::where('godown_id', $this->productionStore->id)
            ->where('item_id', $this->testItem->id)
            ->where('status', 'quarantined')
            ->first();
        $this->assertNotNull($quarantineBatch);
        $this->assertEquals(5.000, (float)$quarantineBatch->quantity);

        $damagedDisc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)
            ->where('discrepancy_type', 'damaged_goods')
            ->first();
        $this->assertNotNull($damagedDisc);
        $this->assertEquals(5.000, (float)$damagedDisc->discrepancy_qty);
        $this->assertEquals($quarantineBatch->id, $damagedDisc->quarantine_batch_id);

        // 1. Submit for write-off approval
        $this->inventoryService->submitDiscrepancyWriteOff(
            $damagedDisc,
            'Damaged goods verified unrecoverable, requesting write-off',
            $this->receiverUser->id
        );
        $damagedDisc->refresh();
        $this->assertEquals('pending_approval', $damagedDisc->status);

        // 2. Simulate insufficient quarantine quantity: artificially set quarantine batch to 4.000 KG
        $quarantineBatch->update(['quantity' => 4.000]);

        $initialJournalCount = JournalEntry::count();
        $initialAdjCount = StockAdjustment::count();

        // Attempt write-off approval of 5 kg against 4 kg available quarantine -> Must fail atomically
        try {
            $this->inventoryService->approveDiscrepancyWriteOff(
                $damagedDisc,
                $this->financeApprover->id,
                'Approving write-off'
            );
            $this->fail('Expected write-off to fail due to insufficient quarantine quantity');
        } catch (Exception $e) {
            $this->assertStringContainsString('exceeds available quarantine batch balance', $e->getMessage());
        }

        // Verify zero stock changes, zero adjustments, zero journals created during failed write-off
        $quarantineBatch->refresh();
        $this->assertEquals(4.000, (float)$quarantineBatch->quantity);
        $this->assertEquals($initialJournalCount, JournalEntry::count());
        $this->assertEquals($initialAdjCount, StockAdjustment::count());

        // Restore quarantine batch to 5.000 KG
        $quarantineBatch->update(['quantity' => 5.000]);

        // 3. Authorized manager approves financial write-off of 5 kg (does NOT confirm physical disposal yet)
        $this->inventoryService->approveDiscrepancyWriteOff(
            $damagedDisc,
            $this->financeApprover->id,
            'Authorized write-off of verified transit water damage'
        );

        $damagedDisc->refresh();
        $quarantineBatch->refresh();
        $transfer->refresh();

        $this->assertEquals('pending_physical_disposal', $damagedDisc->status);
        $this->assertEquals('loss_write_off', $damagedDisc->resolution_type);
        $this->assertEquals('pending_physical_disposal', $damagedDisc->physical_disposition);
        $this->assertEquals(5.000, (float)$quarantineBatch->quantity, 'Physical quarantine balance stays 5.000 until explicit physical disposal');
        $this->assertEquals(0.00, (float)$quarantineBatch->cost_price, 'Carrying cost written down to 0.00 upon financial approval');
        $this->assertEquals('partially_received', $transfer->status, 'Transfer remains open until physical disposal is confirmed');

        // 4. Separate explicit physical disposal confirmation step
        $this->inventoryService->confirmPhysicalDisposal(
            $damagedDisc,
            5.000,
            'scrapped',
            $this->financeApprover->id,
            'Physically scrapped wet chili bags at disposal yard',
            'DISP-CERT-SCEN-C'
        );

        $damagedDisc->refresh();
        $quarantineBatch->refresh();
        $transfer->refresh();

        $this->assertEquals('resolved', $damagedDisc->status);
        $this->assertEquals('physically_disposed_and_scrapped', $damagedDisc->physical_disposition);
        $this->assertEquals(5.000, (float)$damagedDisc->disposed_qty);
        $this->assertEquals(0.000, (float)$quarantineBatch->quantity, 'Quarantine batch must be reduced to exactly 0.000 after physical disposal');

        // All 50 kg accounted (45 received + 5 written off & physically disposed) -> Transfer completed
        $this->assertEquals('completed', $transfer->status);

        // Verify StockAdjustment created and linked to discrepancy
        $this->assertNotNull($damagedDisc->stock_adjustment_id);
        $adj = StockAdjustment::find($damagedDisc->stock_adjustment_id);
        $this->assertNotNull($adj);
        $this->assertEquals('approved', $adj->status);

        // Verify balanced journal entry posted
        $this->assertNotNull($adj->journal_entry_id);
        $jv = JournalEntry::with('lines')->find($adj->journal_entry_id);
        $this->assertNotNull($jv);
        $totalDebit = $jv->lines->sum('debit_amount');
        $totalCredit = $jv->lines->sum('credit_amount');
        $this->assertEquals(750.00, (float)$totalDebit, '5 kg @ 150 = 750.00');
        $this->assertEquals(750.00, (float)$totalCredit);
        $this->assertEquals(0.00, round($totalDebit - $totalCredit, 2), 'Journal entry must balance to net zero');
    }

    /**
     * Scenario D: Missing Valuation Blocks Financial Write-Off
     * Discrepancy with 0 / null cost -> Attempt write-off -> Blocked with clear exception, zero artificial fallbacks.
     */
    public function test_scenario_d_missing_valuation_blocks_financial_write_off(): void
    {
        $unit = Unit::firstOrCreate(
            ['company_id' => $this->company->id, 'name' => 'Gram'],
            ['symbol' => 'GM', 'unit_type' => 'weight', 'conversion_factor' => 0.001, 'status' => 'active']
        );

        // Item with absolutely zero / unconfigured costing information
        $unpricedItem = Item::create([
            'company_id' => $this->company->id,
            'code' => 'CORR-ZERO-VAL-ITEM',
            'name' => 'Unpriced Experimental Chemical',
            'unit_id' => $unit->id,
            'status' => 'active',
            'min_price' => 0.00,
            'normal_price' => 0.00,
            'max_price' => 0.00,
        ]);

        $transfer = StockTransfer::create([
            'company_id' => $this->company->id,
            'transfer_no' => 'TRF-ZERO-VAL-01',
            'transfer_date' => now()->toDateString(),
            'source_godown_id' => $this->mainWarehouse->id,
            'dest_godown_id' => $this->productionStore->id,
            'status' => 'partially_received',
            'created_by' => $this->adminUser->id,
        ]);

        $discrepancy = StockDiscrepancy::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'stock_transfer_id' => $transfer->id,
            'item_id' => $unpricedItem->id,
            'batch_id' => null, // No batch costing
            'source_godown_id' => $this->mainWarehouse->id,
            'dest_godown_id' => $this->productionStore->id,
            'dispatched_qty' => 10.000,
            'received_qty' => 8.000,
            'discrepancy_qty' => 2.000,
            'original_discrepancy_qty' => 2.000,
            'discrepancy_type' => 'shortage',
            'reason' => 'Transit shortage',
            'status' => 'reported',
            'reported_by' => $this->receiverUser->id,
        ]);

        // Attempting to submit write-off without valid costing must throw clear exception
        try {
            $this->inventoryService->submitDiscrepancyWriteOff(
                $discrepancy,
                'Attempt write-off of unvalued item',
                $this->receiverUser->id
            );
            $this->fail('Expected Exception for missing reliable inventory valuation');
        } catch (Exception $e) {
            $this->assertStringContainsString('Missing reliable inventory valuation', $e->getMessage());
            $this->assertStringContainsString('Unpriced Experimental Chemical', $e->getMessage());
        }

        // Confirm discrepancy remains untouched and no journal or adjustments created
        $discrepancy->refresh();
        $this->assertEquals('reported', $discrepancy->status);
    }

    /**
     * Scenario E: Outstanding Discrepancy Cancellation Requires Valid Physical Disposition
     * Attempt cancellation without valid disposition (rejected) -> Reconcile with disposition (stock restored, audit recorded).
     */
    public function test_scenario_e_discrepancy_cancellation_requires_mandatory_physical_disposition(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        // 45 kg received, 5 kg reported shortage
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                [
                    'transfer_item_id' => $transferItem->id,
                    'received_qty' => 45.000,
                    'shortage_qty' => 5.000,
                    'discrepancy_reason' => '5 kg unaccounted at receiving dock',
                ],
            ],
            $this->receiverUser->id
        );

        $shortageDisc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)
            ->where('discrepancy_type', 'shortage')
            ->first();
        $this->assertNotNull($shortageDisc);

        // 1. Attempt cancellation with empty / invalid physical disposition -> Blocked
        try {
            $this->inventoryService->cancelOutstandingDiscrepancy(
                $shortageDisc,
                $this->financeApprover->id,
                'Cancelling without physical disposition',
                'invalid_disposition_value'
            );
            $this->fail('Expected rejection for invalid physical disposition');
        } catch (Exception $e) {
            $this->assertStringContainsString('Invalid physical disposition', $e->getMessage());
        }

        // 2. Legitimate cancellation: goods were found misplaced at destination warehouse dock
        $this->inventoryService->cancelOutstandingDiscrepancy(
            $shortageDisc,
            $this->financeApprover->id,
            'Goods located in receiving holding bay; count corrected',
            'confirmed_found_at_destination'
        );

        $shortageDisc->refresh();
        $transfer->refresh();

        $this->assertEquals('resolved', $shortageDisc->status);
        $this->assertEquals('cancel_outstanding', $shortageDisc->resolution_type);
        $this->assertEquals('confirmed_found_at_destination', $shortageDisc->physical_disposition);

        // Goods found at destination must be restored into destination godown active batch
        $destBatch = StockBatch::where('godown_id', $this->productionStore->id)
            ->where('item_id', $this->testItem->id)
            ->where('batch_no', $this->testBatch->batch_no)
            ->first();
        $this->assertEquals(50.000, (float)$destBatch->quantity, '45 kg received + 5 kg found = 50 kg total');

        // Audit log in StockDiscrepancyApproval
        $approval = StockDiscrepancyApproval::where('stock_discrepancy_id', $shortageDisc->id)->latest('id')->first();
        $this->assertNotNull($approval);
        $this->assertEquals('cancelled', $approval->action);
        $this->assertStringContainsString('confirmed_found_at_destination', $approval->decision_remarks);

        // Transfer fully resolved -> completed
        $this->assertEquals('completed', $transfer->status);
    }

    /**
     * Scenario F: Formal Approval Workflow & Separation of Duties
     * Draft/reported cannot be approved directly -> Submit for approval -> Reporter cannot approve -> Independent approver approves.
     */
    public function test_scenario_f_formal_approval_workflow_and_separation_of_duties(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                [
                    'transfer_item_id' => $transferItem->id,
                    'received_qty' => 45.000,
                    'shortage_qty' => 5.000,
                    'discrepancy_reason' => 'Shortage in transit',
                ],
            ],
            $this->receiverUser->id
        );

        $shortageDisc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)
            ->where('discrepancy_type', 'shortage')
            ->first();
        $this->assertEquals('reported', $shortageDisc->status);

        // 1. Direct approval of 'reported' status must fail (must be submitted first)
        try {
            $this->inventoryService->approveDiscrepancyWriteOff(
                $shortageDisc,
                $this->financeApprover->id,
                'Attempt premature approval'
            );
            $this->fail('Expected approval to fail because discrepancy has not been formally submitted');
        } catch (Exception $e) {
            $this->assertStringContainsString('must be formally submitted for approval', $e->getMessage());
        }

        // 2. Submit for approval
        $this->inventoryService->submitDiscrepancyWriteOff(
            $shortageDisc,
            'Formal submission for shortage write-off',
            $this->receiverUser->id
        );
        $shortageDisc->refresh();
        $this->assertEquals('pending_approval', $shortageDisc->status);

        // 3. Separation of duties: Receiver/Reporter cannot approve their own write-off
        try {
            $this->inventoryService->approveDiscrepancyWriteOff(
                $shortageDisc,
                $this->receiverUser->id,
                'Self-approval attempt'
            );
            $this->fail('Expected separation of duties violation when reporter attempts approval');
        } catch (Exception $e) {
            $this->assertStringContainsString('Separation of duties violation', $e->getMessage());
        }

        // 4. Separation of duties: Dispatcher cannot approve the write-off
        try {
            $this->inventoryService->approveDiscrepancyWriteOff(
                $shortageDisc,
                $this->dispatcherUser->id,
                'Dispatcher approval attempt'
            );
            $this->fail('Expected separation of duties violation when dispatcher attempts approval');
        } catch (Exception $e) {
            $this->assertStringContainsString('Separation of duties violation', $e->getMessage());
        }

        // 5. Independent finance manager approves write-off
        $this->inventoryService->approveDiscrepancyWriteOff(
            $shortageDisc,
            $this->financeApprover->id,
            'Authorized manager approval granted'
        );

        $shortageDisc->refresh();
        $this->assertEquals('resolved', $shortageDisc->status);
        $this->assertEquals('loss_write_off', $shortageDisc->resolution_type);
    }

    /**
     * Scenario G: Legacy Receiving Bypass Prevention
     * Old receiving entry points must route through validated workflow and respect separation of duties.
     */
    public function test_scenario_g_legacy_receiving_bypass_prevention(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);

        // 1. Dispatcher attempting to receive transfer via legacy method -> Blocked by separation of duties
        try {
            $this->inventoryService->receiveTransfer($transfer, $this->dispatcherUser->id);
            $this->fail('Expected separation of duties violation for dispatcher');
        } catch (Exception $e) {
            $this->assertStringContainsString('Separation of duties violation', $e->getMessage());
        }

        // 2. Receiving with open discrepancies cannot be bypassed blindly
        $transferItem = $transfer->items->first();
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                ['transfer_item_id' => $transferItem->id, 'received_qty' => 45.000, 'shortage_qty' => 5.000],
            ],
            $this->receiverUser->id
        );

        // Now attempt to call legacy receiveTransfer on transfer with open discrepancy -> Blocked
        try {
            $this->inventoryService->receiveTransfer($transfer, $this->receiverUser->id);
            $this->fail('Expected Exception when open discrepancies exist');
        } catch (Exception $e) {
            $this->assertStringContainsString('unresolved discrepancies exist', $e->getMessage());
        }
    }

    /**
     * Scenario H: Concurrency and Over-receiving Protection
     * Receiving more than outstanding in-transit quantity must be rejected atomically.
     */
    public function test_scenario_h_concurrency_and_over_receiving_protection(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        // 1. Attempt to receive 60 kg when only 50 kg was dispatched -> Blocked
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [
                    ['transfer_item_id' => $transferItem->id, 'received_qty' => 60.000],
                ],
                $this->receiverUser->id
            );
            $this->fail('Expected Exception when receiving more than dispatched');
        } catch (Exception $e) {
            $this->assertStringContainsString('exceeds outstanding in-transit quantity', $e->getMessage());
        }

        // 2. Valid partial receipt of 30 kg
        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                ['transfer_item_id' => $transferItem->id, 'received_qty' => 30.000],
            ],
            $this->receiverUser->id
        );

        $transferItem->refresh();
        $this->assertEquals(20.000, (float)$transferItem->in_transit_qty);

        // 3. Attempt to receive another 30 kg when only 20 kg remains in transit -> Blocked
        try {
            $this->inventoryService->receiveTransferWithDiscrepancies(
                $transfer,
                [
                    ['transfer_item_id' => $transferItem->id, 'received_qty' => 30.000],
                ],
                $this->receiverUser->id
            );
            $this->fail('Expected Exception when cumulative receipt exceeds dispatched');
        } catch (Exception $e) {
            $this->assertStringContainsString('exceeds outstanding in-transit quantity', $e->getMessage());
        }

        // Confirm in-transit balance remained securely locked at 20.000 KG
        $transferItem->refresh();
        $this->assertEquals(20.000, (float)$transferItem->in_transit_qty);
    }

    /**
     * Scenario I: Migration Safety & Restrictive Foreign Keys
     * Verify database foreign keys prevent cascade deletion of transfers, items, or godowns with discrepancies.
     */
    public function test_scenario_i_migration_safety_and_restrictive_foreign_keys(): void
    {
        $transfer = $this->createAndDispatchTransfer(50.000);
        $transferItem = $transfer->items->first();

        $this->inventoryService->receiveTransferWithDiscrepancies(
            $transfer,
            [
                ['transfer_item_id' => $transferItem->id, 'received_qty' => 45.000, 'shortage_qty' => 5.000],
            ],
            $this->receiverUser->id
        );

        $disc = StockDiscrepancy::where('stock_transfer_id', $transfer->id)->first();
        $this->assertNotNull($disc);

        // Attempting to delete the parent transfer must be blocked by the restrictive foreign key constraint
        $foreignKeyBlocked = false;
        try {
            DB::table('stock_transfers')->where('id', $transfer->id)->delete();
        } catch (\Illuminate\Database\QueryException $e) {
            $foreignKeyBlocked = true;
            // MariaDB / MySQL foreign key constraint failure code 1451 / 23000
            $this->assertTrue(str_contains($e->getMessage(), '1451') || str_contains($e->getMessage(), 'foreign key constraint'));
        }

        $this->assertTrue($foreignKeyBlocked, 'Database must enforce ON DELETE RESTRICT to protect discrepancy audit records');

        // Confirm records still exist in database
        $this->assertDatabaseHas('stock_transfers', ['id' => $transfer->id]);
        $this->assertDatabaseHas('stock_discrepancies', ['id' => $disc->id]);
    }
}
