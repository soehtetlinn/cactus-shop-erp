<?php

namespace App\Spreadsheets;

use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Products and their variants, one row per variant (like a price list).
 * Import upserts by SKU; the product is matched by product_name (created if new).
 * Attribute columns are "size", "color" (any attribute name works).
 */
class VariantsSheet extends Sheet
{
    public function entity(): string
    {
        return 'variants';
    }

    public function query(): Builder
    {
        return ProductVariant::query()->with(['product', 'attributeValues.attribute'])->withOnHand()->orderBy('sku');
    }

    public function exportColumns(): array
    {
        $columns = [
            'sku' => fn ($v) => $v->sku,
            'product_name' => fn ($v) => $v->product?->name,
            'category' => fn ($v) => $v->product?->category,
            'variant_label' => fn ($v) => $v->variant_label,
        ];
        foreach ($this->attributeNames() as $name) {
            $columns[strtolower($name)] = fn ($v) => $v->attributeValues->first(fn ($val) => $val->attribute?->name === $name)?->value;
        }

        return $columns + [
            'cost' => fn ($v) => (float) $v->cost,
            'sell_price' => fn ($v) => (float) $v->sell_price,
            'weight_g' => fn ($v) => $v->weight_g,
            'barcode' => fn ($v) => $v->barcode,
            'reorder_point' => fn ($v) => $v->reorder_point,
            'active' => fn ($v) => $v->active ? 'yes' : 'no',
            'on_hand' => fn ($v) => $v->on_hand,
            'stock_status' => fn ($v) => $v->stock_status,
        ];
    }

    public function templateHeaders(): array
    {
        return ['sku', 'product_name', 'category', ...array_map('strtolower', $this->attributeNames()), 'cost', 'sell_price', 'weight_g', 'barcode', 'reorder_point', 'active'];
    }

    public function templateExample(): array
    {
        $example = ['TSH-M-RED', 'Cotton T-shirt', 'Clothing'];
        foreach ($this->attributeNames() as $name) {
            $example[] = match ($name) {
                'Size' => 'M',
                'Color' => 'Red',
                default => '',
            };
        }

        return [...$example, 45, 199, 200, '', 5, 'yes'];
    }

    public function importRow(array $row): void
    {
        $sku = strtoupper($this->required($row, 'sku'));
        $variant = ProductVariant::where('sku', $sku)->first();

        if (! $variant) {
            $productName = $this->required($row, 'product_name');
            $product = Product::firstOrCreate(['name' => $productName], ['category' => $row['category'] ?? null]);
            $variant = new ProductVariant(['sku' => $sku, 'product_id' => $product->id]);
        } elseif (filled($row['product_name'] ?? null) && $variant->product?->name !== $row['product_name']) {
            $variant->product_id = Product::firstOrCreate(['name' => trim($row['product_name'])])->id;
        }

        foreach (['cost', 'sell_price'] as $field) {
            if (($value = $this->number($row, $field)) !== null) {
                $variant->{$field} = $value;
            }
        }
        foreach (['weight_g', 'reorder_point'] as $field) {
            if (($value = $this->number($row, $field)) !== null) {
                $variant->{$field} = (int) $value;
            }
        }
        if (array_key_exists('barcode', $row)) {
            $variant->barcode = filled($row['barcode']) ? (string) $row['barcode'] : null;
        }
        if (array_key_exists('active', $row)) {
            $variant->active = $this->bool($row, 'active');
        }

        // Attribute columns (size, color, ...): create the value if needed and link it.
        $valueIds = [];
        $labels = [];
        foreach (ProductAttribute::orderBy('sort')->get() as $attribute) {
            $key = strtolower($attribute->name);
            if (filled($row[$key] ?? null)) {
                $value = $attribute->values()->firstOrCreate(['value' => trim((string) $row[$key])]);
                $valueIds[] = $value->id;
                $labels[] = $value->value;
            }
        }
        if ($labels) {
            $variant->variant_label = implode(' / ', $labels);
        } elseif (filled($row['variant_label'] ?? null)) {
            $variant->variant_label = $row['variant_label'];
        }

        $variant->save();
        if ($valueIds) {
            $variant->attributeValues()->sync($valueIds);
        }
    }

    private function attributeNames(): array
    {
        return ProductAttribute::orderBy('sort')->pluck('name')->all();
    }
}
