<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'branch_id',
        'godown_id',
        'item_id',
        'batch_no',
        'batch_name',
        'quantity',
        'cost_price',
        'added_date',
        'expiry_date',
        'status',
    ];

    protected $casts = [
        'added_date' => 'date',
        'expiry_date' => 'date',
    ];

    public function godown()
    {
        return $this->belongsTo(Godown::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function receiptItems()
    {
        return $this->hasMany(StockTransferReceiptItem::class, 'batch_id');
    }

    public function transferItems()
    {
        return $this->hasMany(StockTransferItem::class, 'batch_id');
    }

    public function discrepancies()
    {
        return $this->hasMany(StockDiscrepancy::class, 'batch_id');
    }

    public function quarantineDiscrepancies()
    {
        return $this->hasMany(StockDiscrepancy::class, 'quarantine_batch_id');
    }

    protected static function booted()
    {
        static::deleting(function ($batch) {
            if (
                $batch->receiptItems()->exists() ||
                $batch->transferItems()->exists() ||
                $batch->discrepancies()->exists() ||
                $batch->quarantineDiscrepancies()->exists()
            ) {
                throw new \Exception("Cannot delete Stock Batch #{$batch->batch_no} because historical transfer, receipt, or discrepancy audit records reference it.");
            }
        });
    }
}

