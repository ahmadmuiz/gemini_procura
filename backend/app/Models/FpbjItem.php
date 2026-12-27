<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FpbjItem extends Model
{
    protected $fillable = [
        'fpbj_id',
        'catalog_item_id',
        'coa_id',
        'item_type',
        'item_name',
        'specification',
        'quantity',
        'unit',
        'unit_price',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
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
}
