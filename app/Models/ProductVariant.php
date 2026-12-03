<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    protected $attributes = ['cost' => 0, 'sell_price' => 0, 'reorder_point' => 5, 'active' => true];

    protected $fillable = ['product_id', 'sku', 'variant_label', 'cost', 'sell_price', 'weight_g', 'barcode', 'reorder_point', 'active'];

    protected $casts = [
        'cost' => 'decimal:2',
        'sell_price' => 'decimal:2',
        'weight_g' => 'integer',
        'reorder_point' => 'integer',
        'active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(ProductAttributeValue::class, 'product_variant_attribute_value');
    }

    public function stockMoves(): HasMany
    {
        return $this->hasMany(StockMove::class);
    }

    /** Adds on_hand (sum of the stock ledger) as a subquery column. */
    public function scopeWithOnHand(Builder $query): Builder
    {
        return $query->withSum('stockMoves as on_hand', 'qty');
    }

    /** Only variants at or below their reorder point. */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->where('active', true)->whereRaw(
            '(select coalesce(sum(qty), 0) from stock_moves where stock_moves.product_variant_id = product_variants.id) <= product_variants.reorder_point'
        );
    }

    public function getOnHandAttribute($value): int
    {
        return (int) ($value ?? $this->stockMoves()->sum('qty'));
    }

    public function getStockStatusAttribute(): string
    {
        return match (true) {
            $this->on_hand <= 0 => 'OUT',
            $this->on_hand <= (int) $this->reorder_point => 'LOW',
            default => 'OK',
        };
    }

    public function getStockValueAttribute(): float
    {
        return max(0, $this->on_hand) * (float) $this->cost;
    }

    /** "SKU — Product name (M / Red)" for dropdowns. */
    public function getDisplayNameAttribute(): string
    {
        $name = $this->product?->name ?? '';

        return trim("{$this->sku} — {$name}".($this->variant_label ? " ({$this->variant_label})" : ''));
    }

    public static function uniqueSku(string $sku): string
    {
        $candidate = $sku;
        $i = 2;
        while (static::where('sku', $candidate)->exists()) {
            $candidate = "{$sku}-{$i}";
            $i++;
        }

        return $candidate;
    }

    public static function counts(): array
    {
        $low = static::query()->lowStock()->withOnHand()->get();

        return [
            'OUT' => $low->filter(fn ($v) => $v->on_hand <= 0)->count(),
            'LOW' => $low->filter(fn ($v) => $v->on_hand > 0)->count(),
        ];
    }
}
