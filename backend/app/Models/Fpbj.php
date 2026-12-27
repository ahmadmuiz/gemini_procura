<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Fpbj extends Model
{
    protected $fillable = [
        'fpbj_number',
        'rfq_id',
        'title',
        'procurement_type',
        'department',
        'cost_center',
        'coa_id',
        'budget_id',
        'preferred_vendor_id',
        'justification',
        'needed_by_date',
        'estimated_subtotal',
        'ppn_amount',
        'estimated_total',
        'status',
        'requested_by',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'needed_by_date' => 'date',
            'estimated_subtotal' => 'decimal:2',
            'ppn_amount' => 'decimal:2',
            'estimated_total' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function coa(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'coa_id');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function preferredVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'preferred_vendor_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FpbjItem::class);
    }

    public function purchaseRequisition(): HasOne
    {
        return $this->hasOne(PurchaseRequisition::class);
    }
}
