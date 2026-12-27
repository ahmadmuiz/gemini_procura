<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Rfq extends Model
{
    protected $fillable = [
        'rfq_number',
        'title',
        'procurement_type',
        'procurement_method',
        'department',
        'description',
        'hps_total',
        'hps_ppn',
        'hps_grand_total',
        'hps_basis',
        'submission_deadline',
        'status',
        'selected_vendor_id',
        'selected_quotation_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'hps_total' => 'decimal:2',
            'hps_ppn' => 'decimal:2',
            'hps_grand_total' => 'decimal:2',
            'submission_deadline' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(RfqItem::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(RfqQuotation::class);
    }

    public function selectedVendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'selected_vendor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function fpbj(): HasOne
    {
        return $this->hasOne(Fpbj::class);
    }
}
