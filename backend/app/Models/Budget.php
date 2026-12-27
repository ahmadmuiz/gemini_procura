<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Budget extends Model
{
    protected $fillable = [
        'budget_code',
        'fiscal_year',
        'name',
        'department',
        'cost_center',
        'coa_id',
        'total_amount',
        'committed_amount',
        'realized_amount',
        'status',
    ];

    protected $appends = ['available_amount', 'utilization_percent'];

    protected function casts(): array
    {
        return [
            'fiscal_year' => 'integer',
            'total_amount' => 'decimal:2',
            'committed_amount' => 'decimal:2',
            'realized_amount' => 'decimal:2',
        ];
    }

    public function coa(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'coa_id');
    }

    public function getAvailableAmountAttribute(): float
    {
        return round(
            max(0, (float) $this->total_amount - (float) $this->committed_amount - (float) $this->realized_amount),
            2
        );
    }

    public function getUtilizationPercentAttribute(): float
    {
        $total = (float) $this->total_amount;
        if ($total <= 0) {
            return 0.0;
        }
        $used = (float) $this->committed_amount + (float) $this->realized_amount;
        return round(($used / $total) * 100, 2);
    }
}
