<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Item;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockBatch;
use App\Models\StockDiscrepancy;
use App\Models\StockDiscrepancyApproval;
use App\Models\StockMovement;
use App\Models\StockRequest;
use App\Models\StockRequestItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Services\AccountingService;
use Illuminate\Support\Facades\DB;
use Exception;

class InventoryService
{
    /**
     * Process stock inward (e.g. Purchase, GRN, Production, Return In)
     * Uses pessimistic row locking (lockForUpdate) and savepoint retry on unique batch creation
     * to remain safe under concurrent receipt transactions.
     */
    public function recordInward(
        int $companyId,
        ?int $branchId,
        int $godownId,
        int $itemId,
        float $quantity,
        float $unitCost,
        string $batchNo = 'DEFAULT',
        ?string $expiryDate = null,
        string $referenceType = 'PurchaseEntry',
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remarks = null
    ): StockMovement {
        if (!is_numeric($quantity) || $quantity <= 0) {
            throw new Exception("Inward quantity must be greater than zero.");
        }
        if (!is_numeric($unitCost) || $unitCost < 0) {
            throw new Exception("Inward unit cost cannot be negative.");
        }

        $normalizedBatchNo = trim($batchNo) !== '' ? trim($batchNo) : 'DEFAULT';

        return DB::transaction(function () use (
            $companyId, $branchId, $godownId, $itemId, $quantity, $unitCost, $normalizedBatchNo, $expiryDate,
            $referenceType, $referenceId, $referenceNo, $remarks
        ) {
            // Eliminate InnoDB gap-lock + insert-intention deadlock under concurrent batch creation
            // by ensuring the unique batch row exists via INSERT IGNORE before acquiring FOR UPDATE row lock.
            if (DB::getDriverName() === 'mysql') {
                DB::table('stock_batches')->insertOrIgnore([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'godown_id' => $godownId,
                    'item_id' => $itemId,
                    'batch_no' => $normalizedBatchNo,
                    'batch_name' => 'Batch ' . $normalizedBatchNo,
                    'quantity' => 0,
                    'cost_price' => $unitCost,
                    'added_date' => now()->toDateString(),
                    'expiry_date' => $expiryDate,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $batch = StockBatch::where('godown_id', $godownId)
                ->where('item_id', $itemId)
                ->where('batch_no', $normalizedBatchNo)
                ->lockForUpdate()
                ->first();

            if (!$batch) {
                $batch = StockBatch::create([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'godown_id' => $godownId,
                    'item_id' => $itemId,
                    'batch_no' => $normalizedBatchNo,
                    'batch_name' => 'Batch ' . $normalizedBatchNo,
                    'quantity' => 0,
                    'cost_price' => $unitCost,
                    'added_date' => now(),
                    'expiry_date' => $expiryDate,
                    'status' => 'active',
                ]);
                $batch = StockBatch::where('id', $batch->id)->lockForUpdate()->first();
            }

            $batch->quantity = round((float)$batch->quantity + $quantity, 3);
            if ($unitCost > 0) {
                $batch->cost_price = $unitCost;
            }
            $batch->save();

            // Total godown balance after under lock
            $balanceAfter = StockBatch::where('godown_id', $godownId)
                ->where('item_id', $itemId)
                ->lockForUpdate()
                ->sum('quantity');

            // Record movement + save
            return StockMovement::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'godown_id' => $godownId,
                'item_id' => $itemId,
                'batch_id' => $batch->id,
                'movement_date' => now()->toDateString(),
                'movement_type' => 'inward',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reference_no' => $referenceNo,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'balance_after' => $balanceAfter,
                'remarks' => $remarks ?: "Stock Inward via {$referenceType}",
                'created_by' => auth()->id(),
            ]);
        }, 3);
    }

    /**
     * Process stock outward (e.g. Sales, Dispatch, Issue, Return Out)
     * Uses pessimistic row locking (lockForUpdate) and prevents releasing quarantined stock.
     */
    public function recordOutward(
        int $companyId,
        ?int $branchId,
        int $godownId,
        int $itemId,
        float $quantity,
        string $batchNo = 'DEFAULT',
        string $referenceType = 'SalesInvoice',
        ?int $referenceId = null,
        ?string $referenceNo = null,
        ?string $remarks = null,
        bool $allowNegative = false
    ): StockMovement {
        if (!is_numeric($quantity) || $quantity <= 0) {
            throw new Exception("Outward quantity must be greater than zero.");
        }

        $normalizedBatchNo = trim($batchNo) !== '' ? trim($batchNo) : 'DEFAULT';

        return DB::transaction(function () use (
            $companyId, $branchId, $godownId, $itemId, $quantity, $normalizedBatchNo,
            $referenceType, $referenceId, $referenceNo, $remarks, $allowNegative
        ) {
            $batch = StockBatch::where('godown_id', $godownId)
                ->where('item_id', $itemId)
                ->where('batch_no', $normalizedBatchNo)
                ->lockForUpdate()
                ->first();

            if ($batch && $batch->status === 'quarantined' && !in_array($referenceType, ['StockDiscrepancyDisposal', 'StockAdjustment'])) {
                throw new Exception("Quarantine control: Cannot release or consume quarantined stock from Batch '{$normalizedBatchNo}' without authorized discrepancy resolution.");
            }

            $availableQty = $batch ? (float)$batch->quantity : 0;

            if (!$allowNegative && $availableQty + 0.0001 < $quantity) {
                $item = Item::find($itemId);
                $itemName = $item ? $item->name : "Item #{$itemId}";
                throw new Exception("Insufficient stock for '{$itemName}' in selected godown. Available: {$availableQty}, Requested: {$quantity}");
            }

            if (!$batch) {
                $batch = StockBatch::create([
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'godown_id' => $godownId,
                    'item_id' => $itemId,
                    'batch_no' => $normalizedBatchNo,
                    'quantity' => 0,
                    'cost_price' => 0,
                    'added_date' => now(),
                    'status' => 'active',
                ]);
                $batch = StockBatch::where('id', $batch->id)->lockForUpdate()->first();
            }

            $batch->quantity = round((float)$batch->quantity - $quantity, 3);
            $batch->save();

            $balanceAfter = StockBatch::where('godown_id', $godownId)
                ->where('item_id', $itemId)
                ->lockForUpdate()
                ->sum('quantity');

            return StockMovement::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'godown_id' => $godownId,
                'item_id' => $itemId,
                'batch_id' => $batch->id,
                'movement_date' => now()->toDateString(),
                'movement_type' => 'outward',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reference_no' => $referenceNo,
                'quantity' => -$quantity,
                'unit_cost' => (float)$batch->cost_price,
                'balance_after' => $balanceAfter,
                'remarks' => $remarks ?: "Stock Outward via {$referenceType}",
                'created_by' => auth()->id(),
            ]);
        });
    }

    /**
     * Transfer stock between godowns with consistent lock ordering to avoid deadlocks.
     */
    public function transferStock(
        int $companyId,
        int $sourceGodownId,
        int $destGodownId,
        int $itemId,
        float $quantity,
        string $batchNo = 'DEFAULT',
        ?string $referenceNo = null
    ): void {
        DB::transaction(function () use (
            $companyId, $sourceGodownId, $destGodownId, $itemId, $quantity, $batchNo, $referenceNo
        ) {
            $normalizedBatchNo = trim($batchNo) !== '' ? trim($batchNo) : 'DEFAULT';

            // Consistent lock ordering by godown_id ASC to prevent AB-BA deadlocks
            $orderedGodownIds = [$sourceGodownId, $destGodownId];
            sort($orderedGodownIds);
            foreach ($orderedGodownIds as $gId) {
                StockBatch::where('godown_id', $gId)
                    ->where('item_id', $itemId)
                    ->where('batch_no', $normalizedBatchNo)
                    ->lockForUpdate()
                    ->first();
            }

            $sourceBatch = StockBatch::where('godown_id', $sourceGodownId)
                ->where('item_id', $itemId)
                ->where('batch_no', $normalizedBatchNo)
                ->lockForUpdate()
                ->first();
            $unitCost = $sourceBatch ? (float)$sourceBatch->cost_price : 0;
            $expiryDate = $sourceBatch?->expiry_date?->toDateString();

            // Outward from source
            $this->recordOutward(
                $companyId, null, $sourceGodownId, $itemId, $quantity, $normalizedBatchNo,
                'StockTransfer', null, $referenceNo, "Transferred to Godown #{$destGodownId}"
            );

            // Inward to destination
            $this->recordInward(
                $companyId, null, $destGodownId, $itemId, $quantity, $unitCost, $normalizedBatchNo,
                $expiryDate, 'StockTransfer', null, $referenceNo, "Transferred from Godown #{$sourceGodownId}"
            );
        });
    }

    /**
     * Dispatch a stock transfer (deducts stock from source, marks in_transit)
     */
    public function dispatchTransfer(\App\Models\StockTransfer $transfer, int $userId): void
    {
        DB::transaction(function () use ($transfer, $userId) {
            $transfer = StockTransfer::where('id', $transfer->id)->lockForUpdate()->first();
            if (!$transfer) {
                throw new Exception("Stock transfer record not found.");
            }

            $this->authorizeInventoryActor(
                $userId,
                $transfer->company_id,
                'transfers',
                ['add', 'edit', 'approve', 'all'],
                $transfer->source_branch_id
            );

            if ($transfer->status !== 'pending') {
                throw new Exception("Only pending transfers can be dispatched.");
            }

            foreach ($transfer->items()->orderBy('id')->lockForUpdate()->get() as $item) {
                $batchNo = $item->batch ? $item->batch->batch_no : 'DEFAULT';
                $this->recordOutward(
                    $transfer->company_id,
                    $transfer->source_branch_id,
                    $transfer->source_godown_id,
                    $item->item_id,
                    (float)$item->quantity,
                    $batchNo,
                    'StockTransfer',
                    $transfer->id,
                    $transfer->transfer_no,
                    "Dispatched to Godown #{$transfer->dest_godown_id}"
                );

                $item->update([
                    'dispatched_qty' => $item->quantity,
                    'in_transit_qty' => $item->quantity,
                ]);
            }

            $transfer->update([
                'status' => 'in_transit',
                'dispatched_by' => $userId,
                'dispatched_at' => now(),
            ]);
        });
    }

    /**
     * Receive / Confirm a stock transfer safely routed through discrepancy-aware receipt validation.
     * Prevents legacy bypass, validates separation of duties, and ensures transfer cannot be closed with open discrepancies.
     */
    public function receiveTransfer(\App\Models\StockTransfer $transfer, int $userId): void
    {
        DB::transaction(function () use ($transfer, $userId) {
            $transfer = StockTransfer::where('id', $transfer->id)->lockForUpdate()->first();
            if (!$transfer) {
                throw new Exception("Stock transfer record not found.");
            }

            $destGodown = $transfer->destGodown;
            $this->authorizeInventoryActor(
                $userId,
                $transfer->company_id,
                'transfers',
                ['add', 'edit', 'approve', 'all'],
                $transfer->dest_branch_id ?? $destGodown?->branch_id,
                $destGodown?->department_id
            );

            if ($transfer->status === 'completed') {
                throw new Exception("Transfer is already completed.");
            }

            // Enforce separation of duties: Dispatcher cannot confirm receipt unless super-admin
            if ($transfer->dispatched_by && (int)$transfer->dispatched_by === $userId) {
                $user = \App\Models\User::find($userId);
                if ($user && !$user->isSuperAdmin()) {
                    throw new Exception("Separation of duties violation: The dispatcher cannot confirm receipt on behalf of the receiving department.");
                }
            }

            // Prevent blind full receipt if unresolved discrepancies exist
            $hasOpenDiscrepancies = StockDiscrepancy::where('stock_transfer_id', $transfer->id)
                ->whereNotIn('status', ['resolved', 'cancelled'])
                ->exists();
            if ($hasOpenDiscrepancies) {
                throw new Exception("Cannot perform standard full receipt on Transfer #{$transfer->transfer_no} because unresolved discrepancies exist. Perform receipt count verification.");
            }

            // If not yet dispatched, dispatch it first so source stock is cleanly deducted
            if ($transfer->status === 'pending') {
                $this->dispatchTransfer($transfer, $userId);
                $transfer->refresh();
            }

            // Build validated receipt lines based on outstanding in-transit quantities
            $receivedLines = [];
            foreach ($transfer->items()->orderBy('id')->get() as $item) {
                $outstanding = (float)$item->in_transit_qty > 0 
                    ? (float)$item->in_transit_qty 
                    : ((float)$item->dispatched_qty > 0 ? (float)$item->dispatched_qty : (float)$item->quantity);

                $receivedLines[] = [
                    'transfer_item_id' => $item->id,
                    'received_qty' => $outstanding,
                    'damaged_qty' => 0.0,
                    'shortage_qty' => 0.0,
                ];
            }

            // Delegate to discrepancy-aware receiving engine to ensure consistent inventory ledger and receipt auditing
            $this->receiveTransferWithDiscrepancies(
                $transfer,
                $receivedLines,
                $userId,
                'Full delivery receipt confirmed'
            );
        });
    }

    /**
     * Ensure a delivery van has an associated mobile stock godown
     */
    public function ensureMobileVanGodown(\App\Models\Vehicle $vehicle): \App\Models\Godown
    {
        $code = 'VAN-' . preg_replace('/[^A-Za-z0-9]/', '', strtoupper($vehicle->registration_number));
        return \App\Models\Godown::firstOrCreate(
            [
                'company_id' => $vehicle->company_id,
                'vehicle_id' => $vehicle->id,
            ],
            [
                'branch_id' => $vehicle->branch_id,
                'name' => "Mobile Van Stock ({$vehicle->vehicle_name} - {$vehicle->registration_number})",
                'code' => $code,
                'location_type' => 'van_mobile',
                'responsible_staff' => $vehicle->assigned_driver ?? 'Assigned Driver',
                'address' => 'Mobile Fleet Unit',
                'status' => 'active',
            ]
        );
    }

    /**
     * Revert inward stock quantity (e.g. when editing a purchase bill)
     */
    public function revertInward(int $godownId, int $itemId, float $quantity, string $batchNo = 'DEFAULT'): void
    {
        $batch = StockBatch::where('godown_id', $godownId)
            ->where('item_id', $itemId)
            ->where('batch_no', $batchNo ?: 'DEFAULT')
            ->first();

        if ($batch) {
            $batch->quantity = max(0, (float)$batch->quantity - $quantity);
            $batch->save();
        }
    }

    /**
     * Revert outward stock quantity (e.g. when editing a sales invoice)
     */
    public function revertOutward(int $godownId, int $itemId, float $quantity, string $batchNo = 'DEFAULT'): void
    {
        $batch = StockBatch::where('godown_id', $godownId)
            ->where('item_id', $itemId)
            ->where('batch_no', $batchNo ?: 'DEFAULT')
            ->first();

        if ($batch) {
            $batch->quantity = (float)$batch->quantity + $quantity;
            $batch->save();
        }
    }

    // ==================== INTERNAL STOCK MOVEMENT METHODS ====================

    /**
     * Create an internal stock request from a department.
     */
    public function createStockRequest(array $data, array $items, int $userId): StockRequest
    {
        return DB::transaction(function () use ($data, $items, $userId) {
            $companyId = (int)$data['company_id'];
            $branchId = isset($data['branch_id']) ? (int)$data['branch_id'] : null;
            $fromDeptId = (int)$data['from_department_id'];
            $sourceGodownId = (int)$data['source_godown_id'];

            $fromDept = Department::where('id', $fromDeptId)->where('company_id', $companyId)->firstOrFail();
            $sourceGodown = Godown::where('id', $sourceGodownId)->where('company_id', $companyId)->firstOrFail();

            $this->authorizeInventoryActor(
                $userId,
                $companyId,
                'requests',
                ['add', 'edit', 'approve', 'all'],
                $branchId ?: $fromDept->branch_id,
                $fromDept->id
            );

            $fromGodownId = $data['from_godown_id'] ?? null;
            if ($fromDept->maintains_stock && empty($fromGodownId)) {
                $fromGodownId = $fromDept->default_godown_id;
            }

            if ($fromDept->maintains_stock && empty($fromGodownId)) {
                throw new Exception("Department '{$fromDept->name}' maintains stock but has no designated stock location configured.");
            }

            $dateCompact = date('Ymd');
            $reqNo = $data['request_no'] ?? ('REQ-' . $dateCompact . '-' . rand(1000, 9999));
            while (StockRequest::where('company_id', $companyId)->where('request_no', $reqNo)->exists()) {
                $reqNo = 'REQ-' . $dateCompact . '-' . rand(1000, 9999);
            }

            $request = StockRequest::create([
                'company_id' => $companyId,
                'branch_id' => $branchId ?: $fromDept->branch_id,
                'request_no' => $reqNo,
                'movement_type' => $data['movement_type'] ?? 'Item Request',
                'request_date' => $data['request_date'] ?? now()->toDateString(),
                'required_date' => $data['required_date'] ?? null,
                'priority' => $data['priority'] ?? 'medium',
                'from_department_id' => $fromDeptId,
                'to_department_id' => $data['to_department_id'] ?? $sourceGodown->department_id,
                'from_godown_id' => $fromGodownId,
                'source_godown_id' => $sourceGodownId,
                'reference_file' => $data['reference_file'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'status' => 'requested',
                'created_by' => $userId,
            ]);

            foreach ($items as $itemData) {
                $rawQty = $itemData['requested_qty'] ?? $itemData['quantity'] ?? null;
                if ($rawQty === null || !is_numeric($rawQty) || (float)$rawQty <= 0) {
                    throw new Exception("Requested quantity must be a valid positive number.");
                }
                $qty = (float)$rawQty;

                $item = Item::where('id', $itemData['item_id'])->where('company_id', $companyId)->firstOrFail();

                StockRequestItem::create([
                    'stock_request_id' => $request->id,
                    'item_id' => $item->id,
                    'unit_id' => $itemData['unit_id'] ?? $item->unit_id,
                    'requested_qty' => $qty,
                    'approved_qty' => 0,
                    'dispatched_qty' => 0,
                    'received_qty' => 0,
                    'preferred_batch_id' => $itemData['preferred_batch_id'] ?? null,
                    'remarks' => $itemData['remarks'] ?? null,
                ]);
            }

            return $request;
        });
    }

    /**
     * Approve or partially approve a stock request.
     */
    public function approveStockRequest(StockRequest $request, array $approvedItems, int $userId, ?string $remarks = null): void
    {
        DB::transaction(function () use ($request, $approvedItems, $userId, $remarks) {
            $request = StockRequest::where('id', $request->id)->lockForUpdate()->firstOrFail();

            $this->authorizeInventoryActor(
                $userId,
                $request->company_id,
                'requests',
                ['approve', 'all'],
                $request->branch_id
            );

            if (!in_array($request->status, ['requested', 'pending', 'partially_approved'])) {
                throw new Exception("Only requested or pending stock requests can be approved.");
            }

            $totalRequested = 0;
            $totalApproved = 0;
            $anyApproved = false;

            foreach ($request->items()->orderBy('id')->lockForUpdate()->get() as $reqItem) {
                $approvedQty = null;
                foreach ($approvedItems as $app) {
                    if ((int)($app['id'] ?? 0) === $reqItem->id || (int)($app['stock_request_item_id'] ?? 0) === $reqItem->id) {
                        if (!isset($app['approved_qty']) || !is_numeric($app['approved_qty'])) {
                            throw new Exception("Invalid non-numeric approved quantity for Item #{$reqItem->item_id}.");
                        }
                        $approvedQty = (float)$app['approved_qty'];
                        break;
                    }
                }

                if ($approvedQty === null) {
                    $approvedQty = (float)$reqItem->requested_qty;
                }

                if ($approvedQty < 0) {
                    throw new Exception("Approved quantity cannot be negative ({$approvedQty}) for Item #{$reqItem->item_id}.");
                }

                if ($approvedQty > (float)$reqItem->requested_qty) {
                    throw new Exception("Approved quantity ({$approvedQty}) cannot exceed requested quantity ({$reqItem->requested_qty}) for Item #{$reqItem->item_id}.");
                }

                $reqItem->update(['approved_qty' => $approvedQty]);

                $totalRequested += (float)$reqItem->requested_qty;
                $totalApproved += $approvedQty;
                if ($approvedQty > 0) {
                    $anyApproved = true;
                }
            }

            $newStatus = 'approved';
            if (!$anyApproved) {
                $newStatus = 'rejected';
            } elseif ($totalApproved < $totalRequested) {
                $newStatus = 'partially_approved';
            }

            $request->update([
                'status' => $newStatus,
                'approved_by' => $userId,
                'approved_at' => now(),
                'remarks' => $remarks ?: $request->remarks,
            ]);
        });
    }

    /**
     * Reject a stock request with mandatory reason.
     */
    public function rejectStockRequest(StockRequest $request, string $reason, int $userId): void
    {
        DB::transaction(function () use ($request, $reason, $userId) {
            $request = StockRequest::where('id', $request->id)->lockForUpdate()->firstOrFail();

            $this->authorizeInventoryActor(
                $userId,
                $request->company_id,
                'requests',
                ['approve', 'all'],
                $request->branch_id
            );

            if (!in_array($request->status, ['requested', 'pending', 'partially_approved'])) {
                throw new Exception("Only requested or pending stock requests can be rejected.");
            }

            if (trim($reason) === '') {
                throw new Exception("Rejection reason is mandatory.");
            }

            $request->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);
        });
    }

    /**
     * Dispatch stock against an approved stock request (Batch-wise dispatch, sets In-Transit).
     */
    public function dispatchStockRequest(
        StockRequest $request,
        array $dispatchLines,
        int $userId,
        ?string $dispatchReference = null,
        ?string $remarks = null
    ): StockTransfer {
        return DB::transaction(function () use ($request, $dispatchLines, $userId, $dispatchReference, $remarks) {
            $request = StockRequest::where('id', $request->id)->lockForUpdate()->firstOrFail();

            $this->authorizeInventoryActor(
                $userId,
                $request->company_id,
                'transfers',
                ['add', 'edit', 'approve', 'all'],
                $request->branch_id
            );

            if (!in_array($request->status, ['approved', 'partially_approved'])) {
                throw new Exception("Stock can only be dispatched for approved or partially approved requests.");
            }

            $companyId = $request->company_id;
            $sourceGodownId = $request->source_godown_id;
            $destGodownId = $request->from_godown_id ?? $request->source_godown_id;

            // Validate raw dispatch quantities BEFORE creating transfer header
            $validatedLines = [];
            foreach ($dispatchLines as $line) {
                $rawDispatchQty = $line['dispatch_quantity'] ?? null;
                if ($rawDispatchQty === null || !is_numeric($rawDispatchQty)) {
                    throw new Exception("Invalid non-numeric dispatch quantity.");
                }
                $dispatchQty = (float)$rawDispatchQty;
                if ($dispatchQty < 0) {
                    throw new Exception("Dispatch quantity cannot be negative ({$dispatchQty}).");
                }
                if ($dispatchQty > 0) {
                    $validatedLines[] = ['line' => $line, 'qty' => $dispatchQty];
                }
            }

            if (empty($validatedLines)) {
                throw new Exception("At least one dispatch line must have a positive quantity.");
            }

            $transferNo = 'TRF-' . date('Ymd') . '-' . rand(1000, 9999);
            while (StockTransfer::where('company_id', $companyId)->where('transfer_no', $transferNo)->exists()) {
                $transferNo = 'TRF-' . date('Ymd') . '-' . rand(1000, 9999);
            }

            $transfer = StockTransfer::create([
                'company_id' => $companyId,
                'stock_request_id' => $request->id,
                'transfer_no' => $transferNo,
                'dispatch_reference' => $dispatchReference,
                'transfer_date' => now()->toDateString(),
                'source_branch_id' => $request->branch_id,
                'source_godown_id' => $sourceGodownId,
                'dest_branch_id' => $request->branch_id,
                'dest_godown_id' => $destGodownId,
                'status' => 'in_transit',
                'dispatched_by' => $userId,
                'dispatched_at' => now(),
                'remarks' => $remarks ?: "Dispatch against Request #{$request->request_no}",
                'created_by' => $userId,
            ]);

            foreach ($validatedLines as $entry) {
                $line = $entry['line'];
                $dispatchQty = $entry['qty'];

                $reqItemId = (int)$line['stock_request_item_id'];
                $reqItem = StockRequestItem::where('id', $reqItemId)
                    ->where('stock_request_id', $request->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $remainingApproved = round((float)$reqItem->approved_qty - (float)$reqItem->dispatched_qty, 3);
                if ($dispatchQty > $remainingApproved + 0.0001) {
                    throw new Exception("Dispatch quantity ({$dispatchQty}) exceeds remaining approved quantity ({$remainingApproved}) for Item #{$reqItem->item_id}.");
                }

                // Batch verification & stock deduction at source
                $batchNo = trim((string)($line['batch_no'] ?? '')) !== '' ? trim((string)$line['batch_no']) : 'DEFAULT';
                $batch = StockBatch::where('godown_id', $sourceGodownId)
                    ->where('item_id', $reqItem->item_id)
                    ->where('batch_no', $batchNo)
                    ->lockForUpdate()
                    ->first();

                if ($batch && $batch->status === 'quarantined') {
                    throw new Exception("Quarantine control: Cannot dispatch quarantined Batch '{$batchNo}' for Item #{$reqItem->item_id}.");
                }

                $availableQty = $batch ? (float)$batch->quantity : 0;
                if ($availableQty + 0.0001 < $dispatchQty) {
                    $itemModel = Item::find($reqItem->item_id);
                    $itemName = $itemModel ? $itemModel->name : "Item #{$reqItem->item_id}";
                    throw new Exception("Insufficient stock for '{$itemName}' in Batch '{$batchNo}' at source warehouse. Available: {$availableQty}, Dispatched: {$dispatchQty}.");
                }

                // Deduct from source godown
                $this->recordOutward(
                    $companyId,
                    $request->branch_id,
                    $sourceGodownId,
                    $reqItem->item_id,
                    $dispatchQty,
                    $batchNo,
                    'StockTransfer',
                    $transfer->id,
                    $transferNo,
                    "Dispatched to {$request->fromDepartment->name} (Request #{$request->request_no})"
                );

                // Create transfer item line
                StockTransferItem::create([
                    'stock_transfer_id' => $transfer->id,
                    'stock_request_item_id' => $reqItem->id,
                    'item_id' => $reqItem->item_id,
                    'batch_id' => $batch ? $batch->id : null,
                    'quantity' => $dispatchQty,
                    'dispatched_qty' => $dispatchQty,
                    'received_qty' => 0,
                    'damaged_qty' => 0,
                    'shortage_qty' => 0,
                    'in_transit_qty' => $dispatchQty,
                ]);

                // Update request item dispatched quantity
                $reqItem->increment('dispatched_qty', $dispatchQty);
            }

            return $transfer;
        });
    }

    /**
     * Confirm receipt of transfer with discrepancy reporting (Receiver side confirmation).
     * Validates all raw receipt quantities prior to normalization, enforces user/location/SoD authorization,
     * prevents duplicate/over-receipts under row locks, and preserves in-transit quantities.
     */
    public function receiveTransferWithDiscrepancies(
        StockTransfer $transfer,
        array $receivedLines,
        int $userId,
        ?string $receiverRemarks = null
    ): void {
        DB::transaction(function () use ($transfer, $receivedLines, $userId, $receiverRemarks) {
            $transfer = StockTransfer::where('id', $transfer->id)->lockForUpdate()->first();
            if (!$transfer) {
                throw new Exception("Stock transfer record not found.");
            }

            if (!in_array($transfer->status, ['in_transit', 'partially_received'])) {
                throw new Exception("Transfer status '{$transfer->status}' is not eligible for receipt. Only dispatched ('in_transit' or 'partially_received') transfers can be received.");
            }

            // Authorization: Company membership, permission, and destination branch/department authority
            $destGodown = $transfer->destGodown;
            $user = $this->authorizeInventoryActor(
                $userId,
                $transfer->company_id,
                'transfers',
                ['add', 'edit', 'approve', 'all'],
                $transfer->dest_branch_id ?? $destGodown?->branch_id,
                $destGodown?->department_id,
                ['discrepancies']
            );

            // Separation of duty check: Dispatcher should not confirm receipt unless super-admin
            if ($transfer->dispatched_by && (int)$transfer->dispatched_by === $userId && !$user->isSuperAdmin()) {
                throw new Exception("Separation of duties violation: The dispatcher cannot confirm receipt on behalf of the receiving department.");
            }

            $transferItems = $transfer->items()->orderBy('id')->lockForUpdate()->get();
            if ($transferItems->isEmpty()) {
                throw new Exception("Transfer #{$transfer->transfer_no} has no line items to receive.");
            }

            // 1. Pre-validate ALL raw input quantities BEFORE normalization or creating any receipt records
            $parsedLines = [];
            $totalAccountedAcrossReceipt = 0.0;
            $allCompleted = true;

            foreach ($transferItems as $transferItem) {
                $line = null;
                foreach ($receivedLines as $rl) {
                    if ((int)($rl['transfer_item_id'] ?? 0) === $transferItem->id || (int)($rl['id'] ?? 0) === $transferItem->id) {
                        $line = $rl;
                        break;
                    }
                }

                $dispatchedQty = (float)$transferItem->dispatched_qty;
                $alreadyReceived = (float)$transferItem->received_qty;
                $alreadyDamaged = (float)$transferItem->damaged_qty;
                $currentInTransit = (float)$transferItem->in_transit_qty;

                if ($currentInTransit <= 0 && $line !== null) {
                    // Reject attempts to re-receive an already closed line unless all quantities are explicitly 0
                    $rawR = $line['received_qty'] ?? 0;
                    $rawD = $line['damaged_qty'] ?? 0;
                    $rawS = $line['shortage_qty'] ?? 0;
                    if (!is_numeric($rawR) || !is_numeric($rawD) || !is_numeric($rawS)) {
                        throw new Exception("Invalid non-numeric quantity for Item #{$transferItem->item_id}.");
                    }
                    if ((float)$rawR < 0 || (float)$rawD < 0 || (float)$rawS < 0) {
                        throw new Exception("Quantities cannot be negative for Item #{$transferItem->item_id}.");
                    }
                    if ((float)$rawR > 0 || (float)$rawD > 0 || (float)$rawS > 0) {
                        throw new Exception("Transfer item #{$transferItem->id} has no remaining in-transit quantity.");
                    }
                    continue;
                }

                if ($line === null) {
                    if ($currentInTransit > 0) {
                        $allCompleted = false;
                    }
                    continue;
                }

                // Strict raw validation BEFORE any max(0, ...) or float casting
                $rawReceived = $line['received_qty'] ?? 0;
                $rawDamaged = $line['damaged_qty'] ?? 0;
                $rawShortage = $line['shortage_qty'] ?? null;

                if (!is_numeric($rawReceived)) {
                    throw new Exception("Invalid non-numeric received quantity for Item #{$transferItem->item_id}.");
                }
                if (!is_numeric($rawDamaged)) {
                    throw new Exception("Invalid non-numeric damaged quantity for Item #{$transferItem->item_id}.");
                }
                if ($rawShortage !== null && !is_numeric($rawShortage)) {
                    throw new Exception("Invalid non-numeric shortage quantity for Item #{$transferItem->item_id}.");
                }

                $receivedQty = (float)$rawReceived;
                $damagedQty = (float)$rawDamaged;

                if ($receivedQty < 0) {
                    throw new Exception("Received quantity cannot be negative ({$receivedQty}) for Item #{$transferItem->item_id}.");
                }
                if ($damagedQty < 0) {
                    throw new Exception("Damaged quantity cannot be negative ({$damagedQty}) for Item #{$transferItem->item_id}.");
                }

                if ($rawShortage !== null) {
                    $shortageQty = (float)$rawShortage;
                    if ($shortageQty < 0) {
                        throw new Exception("Shortage quantity cannot be negative ({$shortageQty}) for Item #{$transferItem->item_id}.");
                    }
                } elseif (!empty($line['is_final_receipt']) || !empty($line['report_shortage'])) {
                    if ($receivedQty + $damagedQty > $currentInTransit + 0.0001) {
                        throw new Exception("Received plus damaged quantity (" . ($receivedQty + $damagedQty) . ") exceeds outstanding in-transit quantity ({$currentInTransit}) for Item #{$transferItem->item_id}.");
                    }
                    $shortageQty = max(0.0, round($currentInTransit - ($receivedQty + $damagedQty), 3));
                } else {
                    $shortageQty = 0.0;
                }

                if ($receivedQty + $damagedQty > $currentInTransit + 0.0001) {
                    throw new Exception("Total received plus damaged quantity (" . ($receivedQty + $damagedQty) . ") exceeds outstanding in-transit quantity ({$currentInTransit}) for Item #{$transferItem->item_id}.");
                }

                $totalAccountedInThisReceipt = round($receivedQty + $damagedQty + $shortageQty, 3);
                if ($totalAccountedInThisReceipt > $currentInTransit + 0.0001) {
                    throw new Exception("Total receipt quantity ({$totalAccountedInThisReceipt}) exceeds outstanding in-transit quantity ({$currentInTransit}) for Item #{$transferItem->item_id}.");
                }

                if ($alreadyReceived + $receivedQty > $dispatchedQty + 0.0001) {
                    throw new Exception("Cumulative received quantity cannot exceed dispatched quantity ({$dispatchedQty}) for Item #{$transferItem->item_id}.");
                }

                if ($totalAccountedInThisReceipt <= 0) {
                    if ($currentInTransit > 0) {
                        $allCompleted = false;
                    }
                    continue;
                }

                $totalAccountedAcrossReceipt += $totalAccountedInThisReceipt;
                $parsedLines[] = [
                    'transferItem' => $transferItem,
                    'line' => $line,
                    'receivedQty' => $receivedQty,
                    'damagedQty' => $damagedQty,
                    'shortageQty' => $shortageQty,
                    'totalAccounted' => $totalAccountedInThisReceipt,
                    'dispatchedQty' => $dispatchedQty,
                    'alreadyReceived' => $alreadyReceived,
                    'alreadyDamaged' => $alreadyDamaged,
                    'currentInTransit' => $currentInTransit,
                ];
            }

            if ($totalAccountedAcrossReceipt <= 0) {
                throw new Exception("At least one receipt line must have a positive accepted, damaged, or shortage quantity.");
            }

            // 2. Create traceable receipt header
            $receiptNo = 'RCPT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $receipt = \App\Models\StockTransferReceipt::create([
                'company_id' => $transfer->company_id,
                'stock_transfer_id' => $transfer->id,
                'receipt_no' => $receiptNo,
                'receipt_date' => now()->toDateString(),
                'received_by' => $userId,
                'receiver_remarks' => $receiverRemarks,
            ]);

            foreach ($parsedLines as $entry) {
                /** @var StockTransferItem $transferItem */
                $transferItem = $entry['transferItem'];
                $line = $entry['line'];
                $receivedQty = $entry['receivedQty'];
                $damagedQty = $entry['damagedQty'];
                $shortageQty = $entry['shortageQty'];
                $totalAccountedInThisReceipt = $entry['totalAccounted'];
                $dispatchedQty = $entry['dispatchedQty'];
                $alreadyReceived = $entry['alreadyReceived'];
                $alreadyDamaged = $entry['alreadyDamaged'];
                $currentInTransit = $entry['currentInTransit'];

                $newInTransit = max(0.0, round($currentInTransit - $totalAccountedInThisReceipt, 3));

                // 3. Record traceable receipt item
                \App\Models\StockTransferReceiptItem::create([
                    'stock_transfer_receipt_id' => $receipt->id,
                    'stock_transfer_item_id' => $transferItem->id,
                    'item_id' => $transferItem->item_id,
                    'batch_id' => $transferItem->batch_id,
                    'received_qty' => $receivedQty,
                    'damaged_qty' => $damagedQty,
                    'shortage_qty' => $shortageQty,
                    'remarks' => $line['remarks'] ?? null,
                ]);

                // 4. Inward accepted sound stock into destination godown (active batch)
                if ($receivedQty > 0) {
                    $sourceBatch = $transferItem->batch;
                    $batchNo = $sourceBatch ? $sourceBatch->batch_no : 'DEFAULT';
                    $unitCost = $sourceBatch ? (float)$sourceBatch->cost_price : 0;
                    $expiryDate = $sourceBatch?->expiry_date?->toDateString();

                    $this->recordInward(
                        $transfer->company_id,
                        $transfer->dest_branch_id,
                        $transfer->dest_godown_id,
                        $transferItem->item_id,
                        $receivedQty,
                        $unitCost,
                        $batchNo,
                        $expiryDate,
                        'StockTransfer',
                        $transfer->id,
                        $transfer->transfer_no,
                        "Accepted goods received on {$receiptNo} from Godown #{$transfer->source_godown_id}"
                    );
                }

                // 5. Physical Custody Tracking for Damaged Goods (Quarantined Batch at Destination Godown)
                $quarantineBatch = null;
                if ($damagedQty > 0) {
                    $sourceBatch = $transferItem->batch;
                    $origBatchNo = $sourceBatch ? $sourceBatch->batch_no : 'DEFAULT';
                    $dmgBatchNo = $origBatchNo . '-QUARANTINE';
                    $unitCost = $sourceBatch ? (float)$sourceBatch->cost_price : 0;
                    $expiryDate = $sourceBatch?->expiry_date?->toDateString();

                    $this->recordInward(
                        $transfer->company_id,
                        $transfer->dest_branch_id,
                        $transfer->dest_godown_id,
                        $transferItem->item_id,
                        $damagedQty,
                        $unitCost,
                        $dmgBatchNo,
                        $expiryDate,
                        'StockTransfer',
                        $transfer->id,
                        $transfer->transfer_no,
                        "Damaged goods received into quarantine on {$receiptNo} from Godown #{$transfer->source_godown_id}"
                    );

                    $quarantineBatch = StockBatch::where('godown_id', $transfer->dest_godown_id)
                        ->where('item_id', $transferItem->item_id)
                        ->where('batch_no', $dmgBatchNo)
                        ->lockForUpdate()
                        ->first();
                    if ($quarantineBatch) {
                        $quarantineBatch->update(['status' => 'quarantined']);
                    }
                }

                // 6. Update transfer item metrics cumulatively
                $newReceivedTotal = $alreadyReceived + $receivedQty;
                $newDamagedTotal = $alreadyDamaged + $damagedQty;

                $transferItem->update([
                    'received_qty' => $newReceivedTotal,
                    'damaged_qty' => $newDamagedTotal,
                    'shortage_qty' => (float)$transferItem->shortage_qty + $shortageQty,
                    'in_transit_qty' => $newInTransit,
                ]);

                // 7. Update stock request item received quantity
                if ($transferItem->requestItem && $receivedQty > 0) {
                    $transferItem->requestItem->increment('received_qty', $receivedQty);
                }

                // 8. Record Damaged Goods Discrepancy (Physical custody at destination godown)
                if ($damagedQty > 0) {
                    $existingDamaged = StockDiscrepancy::where('stock_transfer_item_id', $transferItem->id)
                        ->where('discrepancy_type', 'damaged_goods')
                        ->where('status', 'reported')
                        ->lockForUpdate()
                        ->first();

                    if ($existingDamaged) {
                        $existingDamaged->increment('discrepancy_qty', $damagedQty);
                        $existingDamaged->increment('original_discrepancy_qty', $damagedQty);
                    } else {
                        StockDiscrepancy::create([
                            'company_id' => $transfer->company_id,
                            'branch_id' => $transfer->dest_branch_id,
                            'stock_transfer_id' => $transfer->id,
                            'stock_transfer_item_id' => $transferItem->id,
                            'stock_request_id' => $transfer->stock_request_id,
                            'item_id' => $transferItem->item_id,
                            'batch_id' => $transferItem->batch_id,
                            'quarantine_batch_id' => $quarantineBatch?->id,
                            'source_godown_id' => $transfer->source_godown_id,
                            'dest_godown_id' => $transfer->dest_godown_id,
                            'dispatched_qty' => $dispatchedQty,
                            'received_qty' => $receivedQty,
                            'discrepancy_qty' => $damagedQty,
                            'original_discrepancy_qty' => $damagedQty,
                            'resolved_qty' => 0.0,
                            'disposed_qty' => 0.0,
                            'discrepancy_type' => 'damaged_goods',
                            'reason' => $line['discrepancy_reason'] ?? 'Damaged goods upon delivery verification',
                            'remarks' => $line['remarks'] ?? $receiverRemarks,
                            'status' => 'reported',
                            'created_by' => $userId,
                        ]);
                    }
                }

                // 9. Record Missing Goods Discrepancy (Transit Shortage) ONLY when explicitly reported
                if ($shortageQty > 0) {
                    $existingShortage = StockDiscrepancy::where('stock_transfer_item_id', $transferItem->id)
                        ->where('discrepancy_type', 'shortage')
                        ->where('status', 'reported')
                        ->lockForUpdate()
                        ->first();

                    if ($existingShortage) {
                        $existingShortage->increment('discrepancy_qty', $shortageQty);
                        $existingShortage->increment('original_discrepancy_qty', $shortageQty);
                    } else {
                        StockDiscrepancy::create([
                            'company_id' => $transfer->company_id,
                            'branch_id' => $transfer->dest_branch_id,
                            'stock_transfer_id' => $transfer->id,
                            'stock_transfer_item_id' => $transferItem->id,
                            'stock_request_id' => $transfer->stock_request_id,
                            'item_id' => $transferItem->item_id,
                            'batch_id' => $transferItem->batch_id,
                            'source_godown_id' => $transfer->source_godown_id,
                            'dest_godown_id' => $transfer->dest_godown_id,
                            'dispatched_qty' => $dispatchedQty,
                            'received_qty' => $receivedQty,
                            'discrepancy_qty' => $shortageQty,
                            'original_discrepancy_qty' => $shortageQty,
                            'resolved_qty' => 0.0,
                            'disposed_qty' => 0.0,
                            'discrepancy_type' => 'shortage',
                            'reason' => $line['discrepancy_reason'] ?? 'Missing goods upon delivery verification (transit shortage)',
                            'remarks' => $line['remarks'] ?? $receiverRemarks,
                            'status' => 'reported',
                            'created_by' => $userId,
                        ]);
                    }
                }

                if ($newInTransit > 0 || $damagedQty > 0 || $shortageQty > 0) {
                    $allCompleted = false;
                }
            }

            // Determine final transfer status: Cannot be completed if open discrepancies exist or remaining in transit
            $hasOpenDiscrepancies = StockDiscrepancy::where('stock_transfer_id', $transfer->id)
                ->whereNotIn('status', ['resolved', 'cancelled'])
                ->exists();
            $hasRemainingInTransit = StockTransferItem::where('stock_transfer_id', $transfer->id)
                ->where('in_transit_qty', '>', 0)
                ->exists();

            $finalStatus = (!$hasOpenDiscrepancies && !$hasRemainingInTransit && $allCompleted) ? 'completed' : 'partially_received';

            $transfer->update([
                'status' => $finalStatus,
                'received_by' => $userId,
                'received_at' => now(),
                'receiver_remarks' => $receiverRemarks,
            ]);

            // If this transfer was a replacement dispatch for an open discrepancy, resolve it ONLY when actually received
            if ($transfer->resolves_discrepancy_id && $finalStatus === 'completed') {
                $linkedDisc = StockDiscrepancy::where('id', $transfer->resolves_discrepancy_id)->lockForUpdate()->first();
                if ($linkedDisc && $linkedDisc->status === 'pending_additional_dispatch') {
                    $receivedTotalForDisc = (float)$transferItems->sum('received_qty');
                    $origQty = (float)($linkedDisc->original_discrepancy_qty ?? $linkedDisc->discrepancy_qty);
                    $remaining = max(0.0, round($origQty - ((float)$linkedDisc->resolved_qty + $receivedTotalForDisc), 3));
                    $isDiscResolved = ($remaining <= 0.0001);

                    $linkedDisc->update([
                        'discrepancy_qty' => $remaining,
                        'resolved_qty' => (float)$linkedDisc->resolved_qty + $receivedTotalForDisc,
                        'status' => $isDiscResolved ? 'resolved' : 'under_investigation',
                        'physical_disposition' => $isDiscResolved ? 'replacement_delivered_and_received' : 'partially_delivered',
                        'resolved_by' => $isDiscResolved ? $userId : null,
                        'resolved_at' => $isDiscResolved ? now() : null,
                    ]);

                    StockDiscrepancyApproval::create([
                        'stock_discrepancy_id' => $linkedDisc->id,
                        'approver_id' => $userId,
                        'action' => 'replacement_received',
                        'decision_remarks' => "Replacement Transfer #{$transfer->transfer_no} physically received on {$receiptNo}.",
                        'quantity' => $receivedTotalForDisc,
                        'estimated_value' => round($receivedTotalForDisc * $this->resolveUnitCost($linkedDisc->batch, $linkedDisc->item, $linkedDisc->quarantineBatch), 2),
                    ]);

                    // Also check parent original transfer completion
                    $origParent = StockTransfer::where('id', $linkedDisc->stock_transfer_id)->lockForUpdate()->first();
                    if ($origParent) {
                        $origUnresolved = StockDiscrepancy::where('stock_transfer_id', $origParent->id)
                            ->whereNotIn('status', ['resolved', 'cancelled'])
                            ->count();
                        $origInTransit = StockTransferItem::where('stock_transfer_id', $origParent->id)
                            ->where('in_transit_qty', '>', 0)
                            ->count();
                        if ($origUnresolved === 0 && $origInTransit === 0) {
                            $origParent->update(['status' => 'completed']);
                        }
                    }
                }
            }
        });
    }

    /**
     * Mark discrepancy under investigation.
     */
    public function investigateDiscrepancy(StockDiscrepancy $discrepancy, string $investigationRemarks, int $userId): void
    {
        DB::transaction(function () use ($discrepancy, $investigationRemarks, $userId) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'discrepancies',
                ['add', 'edit', 'approve', 'all'],
                $discrepancy->branch_id
            );

            if (!in_array($discrepancy->status, ['reported', 'under_investigation', 'rejected'])) {
                throw new Exception("Discrepancy #{$discrepancy->id} cannot be investigated from status '{$discrepancy->status}'.");
            }

            $discrepancy->update([
                'status' => 'under_investigation',
                'investigation_remarks' => $investigationRemarks,
                'investigated_by' => $userId,
                'investigated_at' => now(),
            ]);
        });
    }

    /**
     * Submit discrepancy for write-off approval.
     * Enforces authorization and reliable costing validation without artificial fallbacks.
     */
    public function submitDiscrepancyWriteOff(StockDiscrepancy $discrepancy, string $reason, int $userId): void
    {
        DB::transaction(function () use ($discrepancy, $reason, $userId) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'discrepancies',
                ['add', 'edit', 'approve', 'all'],
                $discrepancy->branch_id
            );

            if (!in_array($discrepancy->status, ['reported', 'under_investigation', 'rejected'])) {
                throw new Exception("Discrepancy #{$discrepancy->id} cannot be submitted for write-off from status '{$discrepancy->status}'.");
            }

            $qty = (float)$discrepancy->discrepancy_qty;
            if ($qty <= 0) {
                throw new Exception("Write-off quantity must be greater than zero.");
            }

            // Zero artificial fallback: Verify reliable costing exists
            $unitCost = $this->resolveUnitCost($discrepancy->batch, $discrepancy->item, $discrepancy->quarantineBatch);
            if ($unitCost <= 0) {
                throw new Exception("Cannot submit write-off request: Missing reliable inventory valuation for Item '{$discrepancy->item->name}'. Establish an authorized batch cost before submitting.");
            }

            $discrepancy->update([
                'status' => 'pending_approval',
                'resolution_type' => 'loss_write_off',
                'resolution_notes' => $reason,
            ]);

            StockDiscrepancyApproval::create([
                'stock_discrepancy_id' => $discrepancy->id,
                'approver_id' => $userId,
                'action' => 'submitted',
                'decision_remarks' => $reason,
                'quantity' => $qty,
                'estimated_value' => round($qty * $unitCost, 2),
            ]);
        });
    }

    /**
     * Approve discrepancy financial write-off with double-entry accounting journal posting.
     * Financial approval authorizes accounting write-down ONLY and does NOT confirm physical disposal
     * when damaged/quarantined goods remain in physical custody.
     */
    public function approveDiscrepancyWriteOff(StockDiscrepancy $discrepancy, int $userId, ?string $remarks = null): void
    {
        DB::transaction(function () use ($discrepancy, $userId, $remarks) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            if ($discrepancy->status === 'resolved') {
                throw new Exception("Discrepancy #{$discrepancy->id} has already been resolved.");
            }
            if ($discrepancy->status === 'pending_physical_disposal') {
                throw new Exception("Discrepancy #{$discrepancy->id} write-off has already been financially approved and is awaiting physical disposal confirmation.");
            }
            if ($discrepancy->status === 'cancelled') {
                throw new Exception("Discrepancy #{$discrepancy->id} has been cancelled and cannot be approved.");
            }

            if ($discrepancy->stock_adjustment_id) {
                throw new Exception("Stock adjustment has already been created for Discrepancy #{$discrepancy->id}.");
            }

            // 1. Strict Separation of duties check: Reporter, dispatcher, receiver, or submitter can NEVER approve write-off
            $submittedByIds = StockDiscrepancyApproval::where('stock_discrepancy_id', $discrepancy->id)
                ->where('action', 'submitted')
                ->pluck('approver_id')
                ->map(fn ($id) => (int)$id)
                ->all();

            $transfer = $discrepancy->transfer;
            $dispatcherId = $transfer?->dispatched_by;
            $receiverId = $transfer?->received_by;

            if (($discrepancy->created_by && (int)$discrepancy->created_by === $userId) ||
                in_array($userId, $submittedByIds, true) ||
                ($dispatcherId && (int)$dispatcherId === $userId) ||
                ($receiverId && (int)$receiverId === $userId)) {
                throw new Exception("Separation of duties violation: The user who reported, received, dispatched, or requested the discrepancy write-off cannot approve it.");
            }

            // 2. Enforce formal approval workflow: must be in 'pending_approval' status
            if ($discrepancy->status !== 'pending_approval') {
                throw new Exception("Discrepancy #{$discrepancy->id} must be formally submitted for approval before it can be approved. Current status: '{$discrepancy->status}'. Submit the discrepancy first.");
            }

            // 3. Authorization check using configurable discrepancy approval permission ONLY
            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'discrepancies',
                ['approve_write_off', 'approve', 'all'],
                $discrepancy->branch_id
            );

            $companyId = $discrepancy->company_id;
            $qty = (float)$discrepancy->discrepancy_qty;
            if ($qty <= 0) {
                throw new Exception("Write-off quantity must be greater than zero.");
            }

            // 4. Valuation Check: Zero artificial or selling-price fallbacks. Verified inventory cost is mandatory.
            $unitCost = $this->resolveUnitCost($discrepancy->batch, $discrepancy->item, $discrepancy->quarantineBatch);
            if ($unitCost <= 0) {
                throw new Exception("Cannot approve financial write-off: Missing reliable inventory valuation. No verified inventory cost established for Batch #{$discrepancy->batch_id} or Item '{$discrepancy->item->name}'.");
            }
            $totalLossValue = round($qty * $unitCost, 2);

            $isDamaged = in_array($discrepancy->discrepancy_type, ['damaged_goods', 'quality_rejection']);
            $targetGodownId = $isDamaged ? $discrepancy->dest_godown_id : $discrepancy->source_godown_id;
            $targetBatchId = ($isDamaged && $discrepancy->quarantine_batch_id)
                ? $discrepancy->quarantine_batch_id
                : $discrepancy->batch_id;

            // 5. Damaged Stock Write-off Validation & Row Locks:
            // Financially write down book cost to 0.00 while preserving physical quarantine quantity until explicit physical disposal!
            $qBatch = null;
            $availableQ = 0.0;
            if ($isDamaged) {
                if (!$discrepancy->quarantine_batch_id) {
                    throw new Exception("Damaged discrepancy #{$discrepancy->id} does not have an associated quarantine batch.");
                }
                $qBatch = StockBatch::where('id', $discrepancy->quarantine_batch_id)->lockForUpdate()->first();
                if (!$qBatch) {
                    throw new Exception("Quarantine batch #{$discrepancy->quarantine_batch_id} does not exist in the database.");
                }
                if ($qBatch->company_id !== $companyId) {
                    throw new Exception("Company mismatch: Quarantine batch belongs to company #{$qBatch->company_id}, discrepancy belongs to #{$companyId}.");
                }
                if ($qBatch->godown_id !== $discrepancy->dest_godown_id) {
                    throw new Exception("Location mismatch: Quarantine batch is in Godown #{$qBatch->godown_id}, expected destination Godown #{$discrepancy->dest_godown_id}.");
                }
                if ($qBatch->item_id !== $discrepancy->item_id) {
                    throw new Exception("Item mismatch: Quarantine batch item is #{$qBatch->item_id}, expected #{$discrepancy->item_id}.");
                }
                $availableQ = (float)$qBatch->quantity;
                if ($qty > $availableQ + 0.0001) {
                    throw new Exception("Requested write-off quantity ({$qty}) exceeds available quarantine batch balance ({$availableQ}) for Quarantine Batch #{$qBatch->id}. Silent reduction to zero is rejected.");
                }

                // Financial write-down of quarantine carrying cost; physical quantity stays in quarantine pending physical disposal
                $qBatch->update(['cost_price' => 0.00]);
            }

            $adjNo = 'WO-DISC-' . date('Ymd') . '-' . rand(1000, 9999);

            // 6. Create Stock Adjustment record documenting financial write-off authorization
            $adj = StockAdjustment::create([
                'company_id' => $companyId,
                'branch_id' => $discrepancy->branch_id,
                'godown_id' => $targetGodownId,
                'adjustment_no' => $adjNo,
                'adjustment_date' => now()->toDateString(),
                'reason' => "Approved financial write-off: {$discrepancy->discrepancy_type} ({$discrepancy->reason})",
                'status' => 'approved',
                'approved_by' => $userId,
                'approval_remarks' => $remarks ?: "Approved financial write-off for Transfer #{$discrepancy->transfer->transfer_no}",
                'created_by' => $userId,
            ]);

            StockAdjustmentItem::create([
                'stock_adjustment_id' => $adj->id,
                'item_id' => $discrepancy->item_id,
                'batch_id' => $targetBatchId,
                'current_stock' => $isDamaged ? $availableQ : 0,
                'actual_stock' => $isDamaged ? max(0.0, round($availableQ - $qty, 3)) : 0,
                'adjustment_qty' => $qty,
                'type' => 'decrease',
            ]);

            // 7. Post financial double-entry journal
            if ($totalLossValue > 0) {
                $accountingService = new AccountingService();
                $stockAssetLedger = $accountingService->getOrCreateStandardLedger(
                    $companyId, 'Stock on Hand', 'Current Assets', 'Assets'
                );

                $lossLedgerName = $isDamaged
                    ? 'Damaged & Expired Stock Expense'
                    : 'Inventory Shortage & Loss';

                $lossLedger = $accountingService->getOrCreateStandardLedger(
                    $companyId, $lossLedgerName, 'Direct Expenses & Purchases', 'Expenses'
                );

                $lines = [
                    [
                        'ledger_id' => $lossLedger->id,
                        'debit' => $totalLossValue,
                        'credit' => 0,
                        'narration' => "Loss write-off for Transfer #{$discrepancy->transfer->transfer_no}: {$discrepancy->reason}",
                    ],
                    [
                        'ledger_id' => $stockAssetLedger->id,
                        'debit' => 0,
                        'credit' => $totalLossValue,
                        'narration' => "Inventory asset reduction due to written-off discrepancy",
                    ],
                ];

                $jv = $accountingService->createJournalEntry(
                    $companyId,
                    $discrepancy->branch_id,
                    'Journal',
                    now()->toDateString(),
                    "Discrepancy Write-off {$adjNo} on {$discrepancy->item->name} ({$qty} units)",
                    $lines,
                    'StockDiscrepancy',
                    $discrepancy->id,
                    $adjNo
                );

                $adj->update(['journal_entry_id' => $jv->id]);
            }

            // Preserve original discrepancy quantity
            if ($discrepancy->original_discrepancy_qty === null || (float)$discrepancy->original_discrepancy_qty <= 0) {
                $discrepancy->original_discrepancy_qty = $qty;
            }

            // 8. Separate financial write-off from physical disposal for physical damaged stock:
            // Damaged stock remains 'pending_physical_disposal' until an authorized user confirms physical disposal.
            if ($isDamaged) {
                $discrepancy->update([
                    'status' => 'pending_physical_disposal',
                    'resolution_type' => 'loss_write_off',
                    'physical_disposition' => 'pending_physical_disposal',
                    'original_discrepancy_qty' => $discrepancy->original_discrepancy_qty,
                    'stock_adjustment_id' => $adj->id,
                    'financial_approved_by' => $userId,
                    'financial_approved_at' => now(),
                ]);
            } else {
                // Non-physical transit shortage: no physical goods in custody to dispose of
                $discrepancy->update([
                    'status' => 'resolved',
                    'resolution_type' => 'loss_write_off',
                    'physical_disposition' => 'confirmed_lost_in_transit',
                    'original_discrepancy_qty' => $discrepancy->original_discrepancy_qty,
                    'resolved_qty' => (float)$discrepancy->resolved_qty + $qty,
                    'stock_adjustment_id' => $adj->id,
                    'financial_approved_by' => $userId,
                    'financial_approved_at' => now(),
                    'resolved_by' => $userId,
                    'resolved_at' => now(),
                ]);
            }

            StockDiscrepancyApproval::create([
                'stock_discrepancy_id' => $discrepancy->id,
                'approver_id' => $userId,
                'action' => 'approved',
                'decision_remarks' => $remarks ?: 'Financial write-off approved and posted to General Ledger.',
                'quantity' => $qty,
                'estimated_value' => $totalLossValue,
            ]);

            // 9. Check parent transfer completion (will remain partially_received while pending_physical_disposal)
            $parentTransfer = StockTransfer::where('id', $discrepancy->stock_transfer_id)->lockForUpdate()->first();
            $unresolvedCount = StockDiscrepancy::where('stock_transfer_id', $parentTransfer->id)
                ->whereNotIn('status', ['resolved', 'cancelled'])
                ->count();
            $remainingInTransit = StockTransferItem::where('stock_transfer_id', $parentTransfer->id)
                ->where('in_transit_qty', '>', 0)
                ->count();

            if ($unresolvedCount === 0 && $remainingInTransit === 0) {
                $parentTransfer->update(['status' => 'completed']);
            }
        });
    }

    /**
     * Explicit physical disposal confirmation step for financially written-off damaged/quarantined goods.
     * Supports partial physical disposal and records authorized user, disposal quantity, disposal type,
     * date/time, and evidence/remarks independently of financial approval.
     */
    public function confirmPhysicalDisposal(
        StockDiscrepancy $discrepancy,
        float $disposalQty,
        string $disposalType,
        int $userId,
        string $remarks,
        ?string $evidenceRef = null
    ): void {
        DB::transaction(function () use ($discrepancy, $disposalQty, $disposalType, $userId, $remarks, $evidenceRef) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            if ($discrepancy->status !== 'pending_physical_disposal') {
                throw new Exception("Discrepancy #{$discrepancy->id} must be financially approved for write-off ('pending_physical_disposal') before confirming physical disposal. Current status: '{$discrepancy->status}'.");
            }

            $allowedDisposalTypes = [
                'scrapped',
                'destroyed',
                'incinerated',
                'salvaged',
                'landfill_disposal',
                'returned_to_vendor',
            ];
            if (!in_array($disposalType, $allowedDisposalTypes)) {
                throw new Exception("Invalid disposal type '{$disposalType}'. Permitted types: " . implode(', ', $allowedDisposalTypes));
            }

            if (trim($remarks) === '') {
                throw new Exception("Disposal remarks or evidence description is mandatory.");
            }

            if (!is_numeric($disposalQty) || $disposalQty <= 0) {
                throw new Exception("Physical disposal quantity must be greater than zero.");
            }

            // Authorization check: requires discrepancy approval/edit/dispose authority in company & destination location
            $destGodown = $discrepancy->destGodown;
            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'discrepancies',
                ['approve_write_off', 'approve', 'dispose', 'edit', 'all'],
                $discrepancy->branch_id ?? $destGodown?->branch_id,
                $destGodown?->department_id
            );

            if (!$discrepancy->quarantine_batch_id) {
                throw new Exception("Discrepancy #{$discrepancy->id} has no quarantine batch linked for physical disposal.");
            }

            $qBatch = StockBatch::where('id', $discrepancy->quarantine_batch_id)->lockForUpdate()->first();
            if (!$qBatch) {
                throw new Exception("Quarantine batch #{$discrepancy->quarantine_batch_id} not found.");
            }

            $originalQty = (float)($discrepancy->original_discrepancy_qty ?? $discrepancy->discrepancy_qty);
            $alreadyDisposed = (float)$discrepancy->disposed_qty;
            $remainingToDispose = max(0.0, round($originalQty - $alreadyDisposed, 3));

            if ($disposalQty > $remainingToDispose + 0.0001) {
                throw new Exception("Physical disposal quantity ({$disposalQty}) exceeds remaining undisposed quantity ({$remainingToDispose}).");
            }

            $availableQ = (float)$qBatch->quantity;
            if ($disposalQty > $availableQ + 0.0001) {
                throw new Exception("Physical disposal quantity ({$disposalQty}) exceeds available quarantine batch balance ({$availableQ}).");
            }

            $newQ = max(0.0, round($availableQ - $disposalQty, 3));
            $qBatch->update(['quantity' => $newQ]);

            $disposalRef = 'DISP-' . $discrepancy->id . '-' . date('YmdHis');

            StockMovement::create([
                'company_id' => $discrepancy->company_id,
                'branch_id' => $discrepancy->branch_id,
                'godown_id' => $discrepancy->dest_godown_id,
                'item_id' => $discrepancy->item_id,
                'batch_id' => $qBatch->id,
                'movement_date' => now()->toDateString(),
                'movement_type' => 'adjustment_sub',
                'reference_type' => 'StockDiscrepancyDisposal',
                'reference_id' => $discrepancy->id,
                'reference_no' => $disposalRef,
                'quantity' => -$disposalQty,
                'unit_cost' => 0.00, // Financial value was previously written off via StockAdjustment
                'balance_after' => $newQ,
                'remarks' => "Physical disposal [{$disposalType}] for Discrepancy #{$discrepancy->id}: {$remarks}" . ($evidenceRef ? " (Evidence: {$evidenceRef})" : ''),
                'created_by' => $userId,
            ]);

            $newDisposedTotal = round($alreadyDisposed + $disposalQty, 3);
            $newRemaining = max(0.0, round($originalQty - $newDisposedTotal, 3));
            $isFullyDisposed = ($newRemaining <= 0.0001);

            StockDiscrepancyApproval::create([
                'stock_discrepancy_id' => $discrepancy->id,
                'approver_id' => $userId,
                'action' => 'physical_disposal',
                'decision_remarks' => "Type: {$disposalType} | Qty: {$disposalQty} | Remaining: {$newRemaining} | Evidence: " . ($evidenceRef ?: 'N/A') . " | Remarks: {$remarks}",
                'quantity' => $disposalQty,
                'estimated_value' => 0.00,
            ]);

            $discrepancy->update([
                'disposed_qty' => $newDisposedTotal,
                'resolved_qty' => $newDisposedTotal,
                'discrepancy_qty' => $newRemaining,
                'disposal_type' => $disposalType,
                'disposed_by' => $userId,
                'disposed_at' => now(),
                'disposal_remarks' => $remarks,
                'disposal_evidence_ref' => $evidenceRef,
                'physical_disposition' => $isFullyDisposed ? 'physically_disposed_and_scrapped' : 'partially_physically_disposed',
                'status' => $isFullyDisposed ? 'resolved' : 'pending_physical_disposal',
                'resolved_by' => $isFullyDisposed ? $userId : null,
                'resolved_at' => $isFullyDisposed ? now() : null,
            ]);

            if ($isFullyDisposed) {
                $parentTransfer = StockTransfer::where('id', $discrepancy->stock_transfer_id)->lockForUpdate()->first();
                if ($parentTransfer) {
                    $unresolvedCount = StockDiscrepancy::where('stock_transfer_id', $parentTransfer->id)
                        ->whereNotIn('status', ['resolved', 'cancelled'])
                        ->count();
                    $remainingInTransit = StockTransferItem::where('stock_transfer_id', $parentTransfer->id)
                        ->where('in_transit_qty', '>', 0)
                        ->count();

                    if ($unresolvedCount === 0 && $remainingInTransit === 0) {
                        $parentTransfer->update(['status' => 'completed']);
                    }
                }
            }
        });
    }

    /**
     * Reject discrepancy write-off.
     * Validates status, permissions, and separation of duties; never modifies stock or accounting balances.
     */
    public function rejectDiscrepancyWriteOff(StockDiscrepancy $discrepancy, int $userId, string $reason): void
    {
        DB::transaction(function () use ($discrepancy, $userId, $reason) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            if (trim($reason) === '') {
                throw new Exception("Rejection reason is mandatory.");
            }

            if (!in_array($discrepancy->status, ['pending_approval', 'under_investigation'])) {
                throw new Exception("Discrepancy #{$discrepancy->id} cannot be rejected from status '{$discrepancy->status}'.");
            }

            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'discrepancies',
                ['approve_write_off', 'approve', 'all'],
                $discrepancy->branch_id
            );

            // Separation of duties: Reporter, submitter, dispatcher, or receiver cannot reject their own write-off
            $submittedByIds = StockDiscrepancyApproval::where('stock_discrepancy_id', $discrepancy->id)
                ->where('action', 'submitted')
                ->pluck('approver_id')
                ->map(fn ($id) => (int)$id)
                ->all();
            $transfer = $discrepancy->transfer;

            if (($discrepancy->created_by && (int)$discrepancy->created_by === $userId) ||
                in_array($userId, $submittedByIds, true) ||
                ($transfer?->dispatched_by && (int)$transfer->dispatched_by === $userId) ||
                ($transfer?->received_by && (int)$transfer->received_by === $userId)) {
                throw new Exception("Separation of duties violation: The user who reported, received, dispatched, or requested the discrepancy cannot review or reject it.");
            }

            $unitCost = $this->resolveUnitCost($discrepancy->batch, $discrepancy->item, $discrepancy->quarantineBatch);

            $discrepancy->update([
                'status' => 'rejected',
                'investigation_remarks' => "Write-off rejected: {$reason}",
            ]);

            StockDiscrepancyApproval::create([
                'stock_discrepancy_id' => $discrepancy->id,
                'approver_id' => $userId,
                'action' => 'rejected',
                'decision_remarks' => $reason,
                'quantity' => $discrepancy->discrepancy_qty,
                'estimated_value' => round((float)$discrepancy->discrepancy_qty * $unitCost, 2),
            ]);
        });
    }

    /**
     * Resolve discrepancy by dispatching remaining replacement stock.
     * Note: A replacement dispatch does NOT mark the discrepancy as received/resolved until confirmed received.
     */
    public function resolveDiscrepancyAdditionalDispatch(
        StockDiscrepancy $discrepancy,
        array $dispatchData,
        int $userId
    ): StockTransfer {
        return DB::transaction(function () use ($discrepancy, $dispatchData, $userId) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            if (!in_array($discrepancy->status, ['reported', 'under_investigation', 'rejected'])) {
                throw new Exception("Replacement dispatch cannot be created from discrepancy status '{$discrepancy->status}'.");
            }

            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'transfers',
                ['add', 'edit', 'approve', 'all'],
                $discrepancy->branch_id,
                null,
                ['discrepancies']
            );

            $companyId = $discrepancy->company_id;
            $rawQty = $dispatchData['quantity'] ?? $discrepancy->discrepancy_qty;
            if (!is_numeric($rawQty) || (float)$rawQty <= 0) {
                throw new Exception("Replacement dispatch quantity must be greater than zero.");
            }
            $qty = (float)$rawQty;
            if ($qty > (float)$discrepancy->discrepancy_qty + 0.0001) {
                throw new Exception("Replacement dispatch quantity ({$qty}) exceeds outstanding discrepancy ({$discrepancy->discrepancy_qty}).");
            }

            $batchNo = $dispatchData['batch_no'] ?? 'DEFAULT';

            $batch = StockBatch::where('godown_id', $discrepancy->source_godown_id)
                ->where('item_id', $discrepancy->item_id)
                ->where('batch_no', $batchNo)
                ->lockForUpdate()
                ->first();

            if ($batch && $batch->status === 'quarantined') {
                throw new Exception("Quarantine control: Cannot dispatch quarantined Batch '{$batchNo}' as replacement stock.");
            }

            $avail = $batch ? (float)$batch->quantity : 0;
            if ($avail < $qty) {
                throw new Exception("Insufficient stock in source godown for replacement dispatch. Available: {$avail}, Required: {$qty}.");
            }

            $transferNo = 'TRF-REP-' . date('Ymd') . '-' . rand(1000, 9999);
            $newTransfer = StockTransfer::create([
                'company_id' => $companyId,
                'stock_request_id' => $discrepancy->stock_request_id,
                'resolves_discrepancy_id' => $discrepancy->id,
                'transfer_no' => $transferNo,
                'dispatch_reference' => "Replacement for Discrepancy #{$discrepancy->id}",
                'transfer_date' => now()->toDateString(),
                'source_branch_id' => $discrepancy->branch_id,
                'source_godown_id' => $discrepancy->source_godown_id,
                'dest_branch_id' => $discrepancy->branch_id,
                'dest_godown_id' => $discrepancy->dest_godown_id,
                'status' => 'in_transit',
                'dispatched_by' => $userId,
                'dispatched_at' => now(),
                'remarks' => "Additional dispatch resolving Discrepancy #{$discrepancy->id}",
                'created_by' => $userId,
            ]);

            $this->recordOutward(
                $companyId,
                $discrepancy->branch_id,
                $discrepancy->source_godown_id,
                $discrepancy->item_id,
                $qty,
                $batchNo,
                'StockTransfer',
                $newTransfer->id,
                $transferNo,
                "Replacement dispatch for Discrepancy #{$discrepancy->id}"
            );

            StockTransferItem::create([
                'stock_transfer_id' => $newTransfer->id,
                'stock_request_item_id' => $discrepancy->transferItem?->stock_request_item_id,
                'item_id' => $discrepancy->item_id,
                'batch_id' => $batch ? $batch->id : null,
                'quantity' => $qty,
                'dispatched_qty' => $qty,
                'received_qty' => 0,
                'damaged_qty' => 0,
                'shortage_qty' => 0,
                'in_transit_qty' => $qty,
            ]);

            if ($discrepancy->original_discrepancy_qty === null || (float)$discrepancy->original_discrepancy_qty <= 0) {
                $discrepancy->original_discrepancy_qty = $discrepancy->discrepancy_qty;
            }

            // Dispatch does NOT mark resolved_by/resolved_at — waits until confirmed physically received
            $discrepancy->update([
                'status' => 'pending_additional_dispatch',
                'resolution_type' => 'additional_dispatch',
                'physical_disposition' => 'replacement_in_transit',
                'original_discrepancy_qty' => $discrepancy->original_discrepancy_qty,
                'resolution_notes' => "Replacement transfer {$transferNo} dispatched (in transit).",
            ]);

            return $newTransfer;
        });
    }

    /**
     * Resolve discrepancy when confirmed received in separate delivery.
     * Enforces company/permission/location/SoD authorization, discrepancy & transfer lifecycle checks,
     * duplicate reference prevention, and partial separate delivery tracking.
     */
    public function resolveDiscrepancySeparateDelivery(
        StockDiscrepancy $discrepancy,
        float $deliveredQty,
        int $userId,
        string $notes,
        ?string $deliveryReference = null
    ): void {
        DB::transaction(function () use ($discrepancy, $deliveredQty, $userId, $notes, $deliveryReference) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            // 1. Validate discrepancy lifecycle & type
            if (in_array($discrepancy->status, ['resolved', 'cancelled'])) {
                throw new Exception("Discrepancy #{$discrepancy->id} is already {$discrepancy->status}.");
            }
            if (!in_array($discrepancy->status, ['reported', 'under_investigation', 'rejected'])) {
                throw new Exception("Separate delivery cannot be confirmed when discrepancy status is '{$discrepancy->status}'.");
            }
            if (in_array($discrepancy->discrepancy_type, ['damaged_goods', 'quality_rejection'])) {
                throw new Exception("Separate delivery confirmation is not valid for '{$discrepancy->discrepancy_type}' discrepancies.");
            }

            // 2. Validate parent transfer lifecycle
            $parentTransfer = StockTransfer::where('id', $discrepancy->stock_transfer_id)->lockForUpdate()->first();
            if (!$parentTransfer || !in_array($parentTransfer->status, ['in_transit', 'partially_received'])) {
                throw new Exception("Parent transfer status '" . ($parentTransfer?->status ?? 'missing') . "' is not eligible for separate delivery reconciliation.");
            }

            // 3. Enforce company, permission, destination branch/department authority & separation of duties
            $destGodown = $discrepancy->destGodown;
            $user = $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'transfers',
                ['add', 'edit', 'approve', 'all'],
                $discrepancy->branch_id ?? $destGodown?->branch_id,
                $destGodown?->department_id,
                ['discrepancies']
            );

            if ($parentTransfer->dispatched_by && (int)$parentTransfer->dispatched_by === $userId && !$user->isSuperAdmin()) {
                throw new Exception("Separation of duties violation: The dispatcher cannot confirm separate delivery receipt on behalf of the receiving department.");
            }

            // 4. Duplicate separate delivery prevention (by explicit delivery reference if provided)
            $trimmedRef = $deliveryReference !== null ? trim($deliveryReference) : '';
            if ($trimmedRef !== '') {
                $duplicateRef = StockMovement::where('reference_type', 'StockDiscrepancy')
                    ->where('reference_id', $discrepancy->id)
                    ->where('reference_no', $trimmedRef)
                    ->exists();
                if ($duplicateRef) {
                    throw new Exception("Duplicate separate delivery: Reference '{$trimmedRef}' has already been recorded for Discrepancy #{$discrepancy->id}.");
                }
            }

            // Preserve original discrepancy quantity for audit history
            if ($discrepancy->original_discrepancy_qty === null || (float)$discrepancy->original_discrepancy_qty <= 0) {
                $discrepancy->original_discrepancy_qty = $discrepancy->discrepancy_qty;
            }

            $currentOutstanding = (float)$discrepancy->discrepancy_qty;
            if (!is_numeric($deliveredQty) || $deliveredQty <= 0) {
                throw new Exception("Delivered quantity must be greater than zero.");
            }
            if ($deliveredQty > $currentOutstanding + 0.0001) {
                throw new Exception("Delivered quantity ({$deliveredQty}) exceeds outstanding discrepancy quantity ({$currentOutstanding}).");
            }

            // Inward delivered stock to destination godown
            $sourceBatch = $discrepancy->batch;
            $batchNo = $sourceBatch ? $sourceBatch->batch_no : 'DEFAULT';
            $unitCost = $this->resolveUnitCost($sourceBatch, $discrepancy->item, $discrepancy->quarantineBatch);
            $deliveryRef = $trimmedRef !== ''
                ? $trimmedRef
                : ('DELIV-DISC-' . $discrepancy->id . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2))));

            $this->recordInward(
                $discrepancy->company_id,
                $discrepancy->branch_id,
                $discrepancy->dest_godown_id,
                $discrepancy->item_id,
                $deliveredQty,
                $unitCost,
                $batchNo,
                $sourceBatch?->expiry_date?->toDateString(),
                'StockDiscrepancy',
                $discrepancy->id,
                $deliveryRef,
                "Separate delivery confirmed: {$notes}"
            );

            // Update transfer item received quantity & shortage quantity
            if ($discrepancy->transferItem) {
                $tItem = StockTransferItem::where('id', $discrepancy->transferItem->id)->lockForUpdate()->first();
                $tItem->increment('received_qty', $deliveredQty);
                $tItem->decrement('shortage_qty', min($deliveredQty, (float)$tItem->shortage_qty));
            }

            // Calculate new balances
            $newOutstanding = max(0.0, round($currentOutstanding - $deliveredQty, 3));
            $newResolvedQty = (float)$discrepancy->resolved_qty + $deliveredQty;
            $isFullyResolved = ($newOutstanding <= 0.0001);

            // Record each delivery independently in audit history
            StockDiscrepancyApproval::create([
                'stock_discrepancy_id' => $discrepancy->id,
                'approver_id' => $userId,
                'action' => 'separate_delivery',
                'decision_remarks' => "Ref: {$deliveryRef} | Partial delivery of {$deliveredQty} units confirmed (Remaining: {$newOutstanding} units). Notes: {$notes}",
                'quantity' => $deliveredQty,
                'estimated_value' => round($deliveredQty * $unitCost, 2),
            ]);

            $discrepancy->update([
                'discrepancy_qty' => $newOutstanding,
                'resolved_qty' => $newResolvedQty,
                'original_discrepancy_qty' => $discrepancy->original_discrepancy_qty,
                'status' => $isFullyResolved ? 'resolved' : 'under_investigation',
                'resolution_type' => 'separate_delivery',
                'physical_disposition' => $isFullyResolved ? 'delivered_and_stocked' : 'partially_delivered',
                'resolution_notes' => $isFullyResolved ? $notes : "Partial delivery of {$deliveredQty} confirmed. Outstanding: {$newOutstanding}. Notes: {$notes}",
                'resolved_by' => $isFullyResolved ? $userId : $discrepancy->resolved_by,
                'resolved_at' => $isFullyResolved ? now() : $discrepancy->resolved_at,
            ]);

            // Re-evaluate parent transfer status: CANNOT be completed while unresolved quantities remain
            $unresolvedCount = StockDiscrepancy::where('stock_transfer_id', $parentTransfer->id)
                ->whereNotIn('status', ['resolved', 'cancelled'])
                ->count();
            $remainingInTransit = StockTransferItem::where('stock_transfer_id', $parentTransfer->id)
                ->where('in_transit_qty', '>', 0)
                ->count();

            if ($unresolvedCount === 0 && $remainingInTransit === 0) {
                $parentTransfer->update(['status' => 'completed']);
            }
        });
    }

    /**
     * Cancel outstanding discrepancy requirement with mandatory explicit physical reconciliation.
     * Requires explicit physical disposition (no unsafe default), enforces configurable permissions,
     * and preserves audit history.
     */
    public function cancelOutstandingDiscrepancy(
        StockDiscrepancy $discrepancy,
        int $userId,
        string $reason,
        ?string $physicalDisposition = null,
        ?float $reconciledQty = null
    ): void {
        DB::transaction(function () use ($discrepancy, $userId, $reason, $physicalDisposition, $reconciledQty) {
            $discrepancy = StockDiscrepancy::where('id', $discrepancy->id)->lockForUpdate()->first();
            if (!$discrepancy) {
                throw new Exception("Discrepancy record not found.");
            }

            if (in_array($discrepancy->status, ['resolved', 'cancelled', 'pending_physical_disposal'])) {
                throw new Exception("Discrepancy #{$discrepancy->id} cannot be cancelled from status '{$discrepancy->status}'.");
            }

            if (trim($reason) === '') {
                throw new Exception("Cancellation reason is mandatory.");
            }

            if ($physicalDisposition === null || trim($physicalDisposition) === '') {
                throw new Exception("Explicit physical disposition is mandatory when cancelling or reconciling an outstanding discrepancy.");
            }

            $allowedDispositions = [
                'confirmed_found_at_source',
                'confirmed_found_at_destination',
                'carrier_reimbursed',
                'receipt_count_corrected',
                'authorized_requirement_cancelled',
            ];

            if (!in_array($physicalDisposition, $allowedDispositions)) {
                throw new Exception("Invalid physical disposition '{$physicalDisposition}'. Permitted outcomes: " . implode(', ', $allowedDispositions));
            }

            $currentOutstanding = (float)$discrepancy->discrepancy_qty;
            $qtyToReconcile = $reconciledQty !== null ? (float)$reconciledQty : $currentOutstanding;

            if ($qtyToReconcile <= 0 || $qtyToReconcile > $currentOutstanding + 0.0001) {
                throw new Exception("Reconciled quantity ({$qtyToReconcile}) must be greater than zero and within outstanding discrepancy ({$currentOutstanding}).");
            }

            // Authorization check: requires discrepancy approval/edit/delete permission within company & branch
            $this->authorizeInventoryActor(
                $userId,
                $discrepancy->company_id,
                'discrepancies',
                ['approve_write_off', 'approve', 'edit', 'delete', 'all'],
                $discrepancy->branch_id
            );

            // If physical goods were found at destination, restore them to destination inventory
            if ($physicalDisposition === 'confirmed_found_at_destination') {
                $sourceBatch = $discrepancy->batch;
                $batchNo = $sourceBatch ? $sourceBatch->batch_no : 'DEFAULT';
                $unitCost = $this->resolveUnitCost($sourceBatch, $discrepancy->item, $discrepancy->quarantineBatch);

                $this->recordInward(
                    $discrepancy->company_id,
                    $discrepancy->branch_id,
                    $discrepancy->dest_godown_id,
                    $discrepancy->item_id,
                    $qtyToReconcile,
                    $unitCost,
                    $batchNo,
                    $sourceBatch?->expiry_date?->toDateString(),
                    'StockDiscrepancy',
                    $discrepancy->id,
                    "RECON-FOUND-DEST-{$discrepancy->id}",
                    "Found at destination godown upon physical re-audit: {$reason}"
                );
            } elseif ($physicalDisposition === 'confirmed_found_at_source') {
                // If goods were found remaining at source godown, restore them to source inventory
                $sourceBatch = $discrepancy->batch;
                $batchNo = $sourceBatch ? $sourceBatch->batch_no : 'DEFAULT';
                $unitCost = $this->resolveUnitCost($sourceBatch, $discrepancy->item, $discrepancy->quarantineBatch);

                $this->recordInward(
                    $discrepancy->company_id,
                    $discrepancy->transfer?->source_branch_id ?? $discrepancy->branch_id,
                    $discrepancy->source_godown_id,
                    $discrepancy->item_id,
                    $qtyToReconcile,
                    $unitCost,
                    $batchNo,
                    $sourceBatch?->expiry_date?->toDateString(),
                    'StockDiscrepancy',
                    $discrepancy->id,
                    "RECON-FOUND-SRC-{$discrepancy->id}",
                    "Found at source godown upon physical re-audit: {$reason}"
                );
            }

            // Update transfer item if linked
            if ($discrepancy->transferItem) {
                $tItem = StockTransferItem::where('id', $discrepancy->transferItem->id)->lockForUpdate()->first();
                $tItem->decrement('shortage_qty', min($qtyToReconcile, (float)$tItem->shortage_qty));
            }

            // Preserve original discrepancy quantity for audit history
            if ($discrepancy->original_discrepancy_qty === null || (float)$discrepancy->original_discrepancy_qty <= 0) {
                $discrepancy->original_discrepancy_qty = $discrepancy->discrepancy_qty;
            }

            $newOutstanding = max(0.0, round($currentOutstanding - $qtyToReconcile, 3));
            $isFullyResolved = ($newOutstanding <= 0.0001);

            // Record cancellation in approval audit history
            StockDiscrepancyApproval::create([
                'stock_discrepancy_id' => $discrepancy->id,
                'approver_id' => $userId,
                'action' => 'cancelled',
                'decision_remarks' => "Disposition: {$physicalDisposition}. Reconciled: {$qtyToReconcile}. Reason: {$reason}",
                'quantity' => $qtyToReconcile,
                'estimated_value' => round($qtyToReconcile * $this->resolveUnitCost($discrepancy->batch, $discrepancy->item, $discrepancy->quarantineBatch), 2),
            ]);

            $discrepancy->update([
                'discrepancy_qty' => $newOutstanding,
                'resolved_qty' => (float)$discrepancy->resolved_qty + $qtyToReconcile,
                'status' => $isFullyResolved ? 'resolved' : 'under_investigation',
                'resolution_type' => 'cancel_outstanding',
                'physical_disposition' => $physicalDisposition,
                'resolution_notes' => "Reconciled [{$physicalDisposition}]: {$reason}",
                'resolved_by' => $isFullyResolved ? $userId : $discrepancy->resolved_by,
                'resolved_at' => $isFullyResolved ? now() : $discrepancy->resolved_at,
            ]);

            $parentTransfer = StockTransfer::where('id', $discrepancy->stock_transfer_id)->lockForUpdate()->first();
            $unresolvedCount = StockDiscrepancy::where('stock_transfer_id', $parentTransfer->id)
                ->whereNotIn('status', ['resolved', 'cancelled'])
                ->count();
            $remainingInTransit = StockTransferItem::where('stock_transfer_id', $parentTransfer->id)
                ->where('in_transit_qty', '>', 0)
                ->count();

            if ($unresolvedCount === 0 && $remainingInTransit === 0) {
                $parentTransfer->update(['status' => 'completed']);
            }
        });
    }

    /**
     * Configure branch stock management mode.
     */
    public function configureBranchStock(Branch $branch, string $stockMode, ?int $centralGodownId, int $userId): void
    {
        $this->authorizeInventoryActor($userId, $branch->company_id, 'branch_stock_config', ['edit', 'approve', 'all'], $branch->id);

        if (!in_array($stockMode, ['centralized', 'multiple_locations'])) {
            throw new Exception("Invalid stock mode. Allowed: 'centralized', 'multiple_locations'.");
        }

        if ($centralGodownId) {
            Godown::where('id', $centralGodownId)->where('company_id', $branch->company_id)->firstOrFail();
        }

        $branch->update([
            'stock_mode' => $stockMode,
            'central_godown_id' => $centralGodownId,
        ]);
    }

    /**
     * Configure department stock maintenance settings safely.
     */
    public function configureDepartmentStock(
        Department $department,
        bool $maintainsStock,
        ?int $defaultGodownId,
        ?int $sourceGodownId,
        int $userId
    ): void {
        $this->authorizeInventoryActor($userId, $department->company_id, 'branch_stock_config', ['edit', 'approve', 'all'], $department->branch_id);

        // Safety check: Before changing a department from stock-holding to non-stock-holding,
        // ensure existing stock balance is 0 or warn/require transfer
        if ($department->maintains_stock && !$maintainsStock && $department->default_godown_id) {
            $stockBalance = (float)StockBatch::where('godown_id', $department->default_godown_id)->sum('quantity');
            if ($stockBalance > 0.001) {
                throw new Exception("Cannot switch department '{$department->name}' to non-stock-holding while its designated location (Godown #{$department->default_godown_id}) has an active stock balance of {$stockBalance} units. Please reconcile or transfer stock first.");
            }
        }

        $department->update([
            'maintains_stock' => $maintainsStock,
            'default_godown_id' => $maintainsStock ? $defaultGodownId : null,
            'source_godown_id' => $sourceGodownId,
        ]);
    }

    /**
     * Resolve authoritative inventory unit cost.
     * Uses batch actual/landed cost (stock_batches.cost_price) per the ERP's batch-specific valuation architecture.
     * NEVER falls back to selling price tiers (normal_price, min_price, max_price) or arbitrary defaults.
     */
    public function resolveUnitCost(?StockBatch $batch, ?Item $item = null, ?StockBatch $quarantineBatch = null): float
    {
        if ($batch && (float)$batch->cost_price > 0) {
            return (float)$batch->cost_price;
        }

        if ($quarantineBatch && (float)$quarantineBatch->cost_price > 0) {
            return (float)$quarantineBatch->cost_price;
        }

        if ($item) {
            if (isset($item->cost_price) && (float)$item->cost_price > 0) {
                return (float)$item->cost_price;
            }
            if (isset($item->purchase_price) && (float)$item->purchase_price > 0) {
                return (float)$item->purchase_price;
            }
        }

        return 0.0;
    }

    /**
     * Service-level authorization enforcement: validates active user, company membership,
     * configurable role permissions, and branch / department location authority.
     */
    protected function authorizeInventoryActor(
        int $userId,
        int $companyId,
        string $primaryScreen,
        array $allowedActions,
        ?int $branchId = null,
        ?int $departmentId = null,
        array $alternateScreens = []
    ): \App\Models\User {
        $user = \App\Models\User::with(['role', 'staff'])->find($userId);
        if (!$user || !$user->is_active) {
            throw new Exception("Unauthorized: Active user account #{$userId} not found.");
        }

        if ($user->isSuperAdmin()) {
            return $user;
        }

        $belongsToCompany = ((int)$user->company_id === $companyId) ||
            DB::table('user_company_branches')
                ->where('user_id', $user->id)
                ->where('company_id', $companyId)
                ->exists();

        if (!$belongsToCompany) {
            throw new Exception("Unauthorized: User does not belong to Company #{$companyId}.");
        }

        $hasPerm = $user->hasAnyPermission($primaryScreen, $allowedActions);
        if (!$hasPerm) {
            foreach ($alternateScreens as $altScreen) {
                if ($user->hasAnyPermission($altScreen, $allowedActions)) {
                    $hasPerm = true;
                    break;
                }
            }
        }

        if (!$hasPerm) {
            throw new Exception("Unauthorized: User lacks required '{$primaryScreen}' permission.");
        }

        if ($branchId !== null && !$user->hasBranchAuthority($companyId, $branchId)) {
            throw new Exception("Unauthorized: User does not have authority over Branch #{$branchId} stock location.");
        }

        if ($departmentId !== null && !$user->hasDepartmentAuthority($departmentId)) {
            throw new Exception("Unauthorized: User does not have authority over Department #{$departmentId}.");
        }

        return $user;
    }
}

