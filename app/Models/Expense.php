<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    public const CATEGORIES = ['ads' => 'Ads', 'packaging' => 'Packaging', 'shipping' => 'Shipping', 'other' => 'Other'];

    protected $fillable = ['date', 'category', 'platform', 'amount', 'note'];

    protected $casts = [
        'date' => 'date',
        'amount' => 'decimal:2',
    ];
}
