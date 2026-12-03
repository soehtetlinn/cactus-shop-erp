<?php

namespace App\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Public, read-only product catalog (v1) shared by the Telegram Mini App and the static site.
 * Never contains cost, supplier, owner name, email or phone.
 */
class Catalog
{
    public const CACHE_KEY = 'shop.catalog.v1';

    public const TTL = 300;

    public function cached(): array
    {
        return Cache::remember(self::CACHE_KEY, self::TTL, fn () => $this->build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Exact stock only when low; 0 when sold out; otherwise null. */
    public static function publicStock(int $onHand, int $threshold): ?int
    {
        if ($onHand <= 0) {
            return 0;
        }

        return $onHand <= $threshold ? $onHand : null;
    }

    public function build(?string $assetBase = null): array
    {
        $threshold = (int) Setting::get('low_stock_threshold', 5);
        $nz = fn ($v) => filled($v) ? (string) $v : null;

        $products = Product::query()
            ->visible()
            ->with(['variants' => fn ($q) => $q->where('active', true)->withOnHand()->orderBy('sku')])
            ->orderBy('sort')->orderBy('name')
            ->get()
            ->filter(fn (Product $p) => $p->variants->isNotEmpty())
            ->values();

        $items = $products->map(function (Product $p) use ($threshold, $nz, $assetBase) {
            $variants = $p->variants->map(fn (ProductVariant $v) => [
                'name' => $v->variant_label ?: $v->sku,
                'sku' => $v->sku,
                'price' => round((float) $v->sell_price, 2),
                'in_stock' => (int) $v->on_hand > 0,
                'stock' => self::publicStock((int) $v->on_hand, $threshold),
            ])->values()->all();

            $onHand = (int) $p->variants->sum(fn ($v) => max(0, (int) $v->on_hand));
            $prices = $p->variants->pluck('sell_price')->map(fn ($x) => (float) $x)->filter(fn ($x) => $x > 0);

            return [
                'id' => $p->id,
                'sku' => $p->skuBase(),
                'name' => ['th' => $p->name, 'en' => $p->name_en ?: $p->name, 'my' => $p->name_my ?: ($p->name_en ?: $p->name)],
                'description' => [
                    'th' => (string) $p->description,
                    'en' => (string) ($p->description_en ?: $p->description),
                    'my' => (string) ($p->description_my ?: $p->description_en ?: $p->description),
                ],
                'category' => $p->category ?: null,
                'price' => $prices->isNotEmpty() ? round($prices->min(), 2) : 0.0,
                'compare_at' => $p->compare_at_price !== null ? round((float) $p->compare_at_price, 2) : null,
                'photos' => array_values(array_filter(array_map(fn ($path) => Product::publicUrl($path, $assetBase), $p->photoList()))),
                'variants' => $variants,
                'links' => ['tiktok' => $nz($p->url_tiktok), 'shopee' => $nz($p->url_shopee), 'lazada' => $nz($p->url_lazada)],
                'badge' => $nz($p->badge),
                'sort' => (int) $p->sort,
                'in_stock' => $onHand > 0,
                'stock' => self::publicStock($onHand, $threshold),
                'slug' => $p->slug ?: (string) $p->id,
            ];
        })->all();

        return [
            'version' => 1,
            'updated' => now()->toIso8601String(),
            'shop' => [
                'name' => (string) Setting::get('shop_name', config('app.name')),
                'tagline' => (string) Setting::get('shop_tagline', ''),
                'currency' => 'THB',
                'contact' => ['telegram' => $nz(Setting::get('contact_telegram')), 'line' => $nz(Setting::get('contact_line'))],
                'pages' => ['tiktok' => $nz(Setting::get('page_tiktok')), 'shopee' => $nz(Setting::get('page_shopee')), 'lazada' => $nz(Setting::get('page_lazada'))],
            ],
            'categories' => collect($items)->pluck('category')->filter()->unique()->sort()->values()->all(),
            'products' => $items,
        ];
    }
}
