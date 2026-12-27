<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    protected $fillable = [
        'goods_receipt_id',
        'purchase_order_item_id',
        'item_type',
        'item_name',
        'unit',
        'ordered_qty',
        'received_qty',
        'accepted_qty',
        'rejected_qty',
        'unit_price',
        'condition_status',
        'inspection_remark',
    ];

    protected function casts(): array
    {
        return [
            'ordered_qty' => 'decimal:2',
            'received_qty' => 'decimal:2',
            'accepted_qty' => 'decimal:2',
            'rejected_qty' => 'decimal:2',
            'unit_price' => 'decimal:2',
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }
}
