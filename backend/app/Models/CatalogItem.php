<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatalogItem extends Model
{
    protected $fillable = [
        'sku',
        'name',
        'item_type',
        'category',
        'unit',
        'reference_price',
        'default_coa_id',
        'specification',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'reference_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function defaultCoa(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'default_coa_id');
    }
}
