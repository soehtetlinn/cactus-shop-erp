<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Keyword extends Model
{
    protected $fillable = ['keyword', 'language', 'volume', 'difficulty', 'product_id', 'note'];

    protected $attributes = ['language' => 'th'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
