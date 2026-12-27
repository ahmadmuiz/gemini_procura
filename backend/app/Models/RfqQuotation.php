<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqQuotation extends Model
{
    protected $fillable = [
        'rfq_id',
        'vendor_id',
        'quotation_number',
        'quoted_amount',
        'quoted_ppn',
        'quoted_grand_total',
        'delivery_days',
        'validity_days',
        'technical_score',
        'commercial_score',
        'exceeds_hps',
        'notes',
        'status',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'quoted_amount' => 'decimal:2',
            'quoted_ppn' => 'decimal:2',
            'quoted_grand_total' => 'decimal:2',
            'technical_score' => 'decimal:2',
            'commercial_score' => 'decimal:2',
            'exceeds_hps' => 'boolean',
            'submitted_at' => 'datetime',
        ];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
