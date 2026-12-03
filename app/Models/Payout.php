<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money a marketplace paid out to the bank (settlement). Posted as Dr Bank / Cr marketplace receivable. */
class Payout extends Model
{
    protected $fillable = ['platform', 'date', 'amount', 'reference', 'note'];

    protected $casts = ['date' => 'date', 'amount' => 'decimal:2'];
}
