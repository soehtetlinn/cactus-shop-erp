<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stock a marketplace shows for a seller SKU (for comparison with ERP stock). */
class PlatformStock extends Model
{
    protected $fillable = ['platform', 'seller_sku', 'product_variant_id', 'quantity', 'synced_at'];

    protected $casts = ['quantity' => 'integer', 'synced_at' => 'datetime'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
