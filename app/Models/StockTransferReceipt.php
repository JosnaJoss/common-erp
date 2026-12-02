<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class StockTransferReceipt extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id',
        'stock_transfer_id',
        'receipt_no',
        'receipt_date',
        'received_by',
        'receiver_remarks',
    ];

    protected $casts = [
        'receipt_date' => 'date',
    ];

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function items()
    {
        return $this->hasMany(StockTransferReceiptItem::class, 'stock_transfer_receipt_id');
    }

    protected static function booted()
    {
        static::deleting(function ($receipt) {
            throw new \Exception("Cannot delete Stock Transfer Receipt #{$receipt->receipt_no} because historical receipt audit records must be preserved.");
        });
    }
}
