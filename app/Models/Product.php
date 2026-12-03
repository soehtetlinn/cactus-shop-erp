<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Product template (Odoo-style). Sellable units are its variants. */
class Product extends Model
{
    protected $fillable = ['name', 'sku_prefix', 'category', 'description', 'image_path', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function skuBase(): string
    {
        return Str::upper($this->sku_prefix ?: 'P'.$this->getKey());
    }

    /**
     * Create one variant for every combination of the chosen attribute values.
     * Existing combinations are skipped. Returns the number created.
     *
     * @param  array<int, array<int>>  $valueIds  attribute id => [value ids]
     */
    public function generateVariants(array $valueIds, float $cost = 0, float $sellPrice = 0, ?int $weightG = null): int
    {
        $groups = collect($valueIds)
            ->map(fn ($ids) => ProductAttributeValue::with('attribute')->whereIn('id', (array) $ids)->orderBy('sort')->orderBy('id')->get())
            ->filter(fn (Collection $values) => $values->isNotEmpty())
            ->values();

        if ($groups->isEmpty()) {
            return 0;
        }

        $combos = [[]];
        foreach ($groups as $values) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($values as $value) {
                    $next[] = [...$combo, $value];
                }
            }
            $combos = $next;
        }

        $existing = $this->variants()->with('attributeValues')->get()
            ->map(fn (ProductVariant $v) => $v->attributeValues->pluck('id')->sort()->values()->implode(','))
            ->all();

        $created = 0;
        DB::transaction(function () use ($combos, $existing, $cost, $sellPrice, $weightG, &$created) {
            foreach ($combos as $combo) {
                $key = collect($combo)->pluck('id')->sort()->values()->implode(',');
                if (in_array($key, $existing, true)) {
                    continue;
                }

                $sku = $this->skuBase().'-'.collect($combo)->map->skuCode()->implode('-');
                $sku = ProductVariant::uniqueSku($sku);

                $variant = $this->variants()->create([
                    'sku' => $sku,
                    'variant_label' => collect($combo)->pluck('value')->implode(' / '),
                    'cost' => $cost,
                    'sell_price' => $sellPrice,
                    'weight_g' => $weightG,
                ]);
                $variant->attributeValues()->sync(collect($combo)->pluck('id'));
                $created++;
            }
        });

        return $created;
    }
}
