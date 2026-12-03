<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phase B hook: a 1688 offer matched from a product photo. */
class SourcingCandidate extends Model
{
    protected $fillable = ['listing_id', 'product_id', 'photo_path', 'offer_id', 'url', 'title', 'price_cny', 'sold', 'shop', 'raw_skus', 'chosen'];

    protected $casts = [
        'price_cny' => 'decimal:2',
        'sold' => 'integer',
        'raw_skus' => 'array',
        'chosen' => 'boolean',
    ];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
