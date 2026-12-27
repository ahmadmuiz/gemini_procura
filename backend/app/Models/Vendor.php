<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Vendor extends Model
{
    protected $fillable = [
        'vendor_code',
        'name',
        'npwp',
        'nib',
        'category',
        'qualification',
        'email',
        'phone',
        'address',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'oracle_vendor_id',
        'rating',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
