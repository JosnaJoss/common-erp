<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockTransferReceiptItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_transfer_receipt_id',
        'stock_transfer_item_id',
        'item_id',
        'batch_id',
        'received_qty',
        'damaged_qty',
        'shortage_qty',
        'remarks',
    ];

    public function receipt()
    {
        return $this->belongsTo(StockTransferReceipt::class, 'stock_transfer_receipt_id');
    }

    public function transferItem()
    {
        return $this->belongsTo(StockTransferItem::class, 'stock_transfer_item_id');
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function batch()
    {
        return $this->belongsTo(StockBatch::class, 'batch_id');
    }

    protected static function booted()
    {
        static::deleting(function ($item) {
            throw new \Exception("Cannot delete Stock Transfer Receipt Item #{$item->id} because historical receipt line traceability must be preserved.");
        });
    }
}
