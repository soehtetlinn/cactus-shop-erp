<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One line of the stock ledger. Stock on hand = sum(qty). */
class StockMove extends Model
{
    public const TYPES = [
        'purchase_in' => 'Purchase in',
        'sale_out' => 'Sale out',
        'return_in' => 'Return in',
        'adjustment' => 'Adjustment',
    ];

    protected $fillable = ['product_variant_id', 'warehouse_id', 'qty', 'type', 'source_type', 'source_id', 'reference', 'unit_cost', 'moved_at', 'note'];

    protected $casts = [
        'qty' => 'integer',
        'unit_cost' => 'decimal:2',
        'moved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (StockMove $move) {
            $move->warehouse_id ??= Warehouse::defaultId();
            $move->moved_at ??= now();
        });
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
