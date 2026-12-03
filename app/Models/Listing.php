<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Listing extends Model
{
    public const STATUSES = ['Draft' => 'Draft', 'Approved' => 'Approved', 'Error' => 'Error'];

    protected $attributes = ['status' => 'Draft', 'approved' => false];

    protected $fillable = [
        'product_id', 'photo_path', 'status', 'approved', 'sku', 'title_th', 'title_en', 'description_th', 'product_attributes',
        'variants', 'cost', 'stock', 'price_tiktok', 'price_shopee', 'price_lazada', 'weight_g', 'package_cm', 'category_guess',
        'hashtags', 'video_script', 'check_notes', 'supplier_link',
    ];

    protected $casts = [
        'approved' => 'boolean',
        'product_attributes' => 'array',
        'variants' => 'array',
        'cost' => 'decimal:2',
        'price_tiktok' => 'decimal:2',
        'price_shopee' => 'decimal:2',
        'price_lazada' => 'decimal:2',
        'stock' => 'integer',
        'weight_g' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sourcingCandidates(): HasMany
    {
        return $this->hasMany(SourcingCandidate::class);
    }

    /**
     * Approve (like the Apps Script): create the product and its variants if the SKU is new.
     * Variants come from the `variants` list ([{sku, label, cost, price, stock, weight_g}]),
     * or a single variant with the listing's SKU. Opening stock becomes an adjustment move.
     */
    public function approve(): Product
    {
        if (blank($this->sku)) {
            throw new \RuntimeException('SKU is required before approving.');
        }

        return DB::transaction(function () {
            $product = $this->product
                ?? Product::where('sku_prefix', $this->sku)->first()
                ?? Product::create([
                    'name' => $this->title_th ?: ($this->title_en ?: $this->sku),
                    'sku_prefix' => $this->sku,
                    'category' => $this->category_guess,
                    'description' => $this->description_th,
                    'image_path' => $this->photo_path,
                ]);

            $rows = collect($this->variants ?: [[
                'sku' => $this->sku, 'label' => null, 'cost' => $this->cost, 'price' => $this->price_tiktok,
                'stock' => $this->stock, 'weight_g' => $this->weight_g,
            ]]);

            foreach ($rows as $row) {
                $sku = $row['sku'] ?? null;
                if (blank($sku) || ProductVariant::where('sku', $sku)->exists()) {
                    continue;
                }
                $variant = $product->variants()->create([
                    'sku' => $sku,
                    'variant_label' => $row['label'] ?? null,
                    'cost' => $row['cost'] ?? $this->cost ?? 0,
                    'sell_price' => $row['price'] ?? $this->price_tiktok ?? $this->price_shopee ?? $this->price_lazada ?? 0,
                    'weight_g' => $row['weight_g'] ?? $this->weight_g,
                ]);
                if ((int) ($row['stock'] ?? 0) !== 0) {
                    StockMove::create([
                        'product_variant_id' => $variant->id,
                        'qty' => (int) $row['stock'],
                        'type' => 'adjustment',
                        'reference' => 'Opening stock (listing #'.$this->id.')',
                        'unit_cost' => $variant->cost,
                    ]);
                }
            }

            $this->forceFill(['approved' => true, 'status' => 'Approved', 'product_id' => $product->id])->save();

            return $product;
        });
    }
}
