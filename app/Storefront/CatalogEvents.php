<?php

namespace App\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StockMove;

/** Clear the cached catalog whenever something it shows changes. */
class CatalogEvents
{
    public static function register(): void
    {
        $forget = fn () => Catalog::forget();
        foreach ([Product::class, ProductVariant::class, Setting::class] as $model) {
            $model::saved($forget);
            $model::deleted($forget);
        }
        StockMove::created($forget);
    }
}
