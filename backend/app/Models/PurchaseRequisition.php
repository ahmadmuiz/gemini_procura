<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PurchaseRequisition extends Model
{
    protected $fillable = [
        'pr_number',
        'fpbj_id',
        'oracle_pr_number',
        'oracle_sync_status',
        'oracle_synced_at',
        'oracle_idempotency_key',
        'oracle_payload_json',
        'oracle_response_json',
        'coa_id',
        'budget_id',
        'department',
        'cost_center',
        'subtotal',
        'ppn_amount',
        'total_amount',
        'budget_encumbered',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'oracle_synced_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'ppn_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'budget_encumbered' => 'boolean',
        ];
    }

    public function fpbj(): BelongsTo
    {
        return $this->belongsTo(Fpbj::class);
    }

    public function coa(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'coa_id');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionItem::class);
    }

    public function purchaseOrder(): HasOne
    {
        return $this->hasOne(PurchaseOrder::class);
    }
}
