<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceipt extends Model
{
    protected $fillable = [
        'receipt_number',
        'bast_number',
        'receipt_type',
        'purchase_order_id',
        'vendor_id',
        'delivery_note_number',
        'received_date',
        'received_by',
        'inspection_status',
        'inspected_by',
        'inspected_at',
        'inspection_checklist_json',
        'inspection_notes',
        'accepted_total_amount',
        'oracle_receipt_number',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'inspected_at' => 'datetime',
            'accepted_total_amount' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
