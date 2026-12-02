<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockTransfer extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'stock_request_id',
        'resolves_discrepancy_id',
        'transfer_no',
        'dispatch_reference',
        'transfer_date',
        'source_branch_id',
        'source_godown_id',
        'dest_branch_id',
        'dest_godown_id',
        'status',
        'dispatched_by',
        'dispatched_at',
        'received_by',
        'received_at',
        'remarks',
        'receiver_remarks',
        'created_by',
    ];

    protected $casts = [
        'transfer_date' => 'date',
        'dispatched_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function sourceBranch()
    {
        return $this->belongsTo(Branch::class, 'source_branch_id');
    }

    public function destBranch()
    {
        return $this->belongsTo(Branch::class, 'dest_branch_id');
    }

    public function sourceGodown()
    {
        return $this->belongsTo(Godown::class, 'source_godown_id');
    }

    public function destGodown()
    {
        return $this->belongsTo(Godown::class, 'dest_godown_id');
    }

    public function dispatcher()
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function request()
    {
        return $this->belongsTo(StockRequest::class, 'stock_request_id');
    }

    public function discrepancies()
    {
        return $this->hasMany(StockDiscrepancy::class, 'stock_transfer_id');
    }

    public function items()
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function resolvesDiscrepancy()
    {
        return $this->belongsTo(StockDiscrepancy::class, 'resolves_discrepancy_id');
    }

    public function receipts()
    {
        return $this->hasMany(StockTransferReceipt::class, 'stock_transfer_id');
    }

    protected static function booted()
    {
        static::deleting(function ($transfer) {
            if ($transfer->discrepancies()->exists()) {
                throw new \Exception("Cannot delete Stock Transfer #{$transfer->transfer_no} because historical discrepancy audit records exist.");
            }
            if ($transfer->receipts()->exists()) {
                throw new \Exception("Cannot delete Stock Transfer #{$transfer->transfer_no} because historical receipt audit records exist.");
            }
        });
    }
}

