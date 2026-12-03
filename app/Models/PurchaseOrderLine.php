<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    protected $fillable = ['purchase_order_id', 'product_variant_id', 'qty', 'price_cny', 'weight_g', 'landed_unit_cost'];

    protected $casts = [
        'qty' => 'integer',
        'price_cny' => 'decimal:2',
        'weight_g' => 'integer',
        'landed_unit_cost' => 'decimal:2',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
