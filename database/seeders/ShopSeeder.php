<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Public shop / storefront settings (brand only — never the owner's personal name). */
class ShopSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'shop_name' => ['Cactus Shop', 'Brand name shown on the website and catalog'],
            'brand_color' => ['#14532d', 'Brand colour (hex) for listing image cards'],
            'shop_tagline' => ['', 'Short tagline for the website'],
            'contact_telegram' => ['', 'Telegram link for customers, e.g. https://t.me/yourshop'],
            'contact_line' => ['', 'LINE link for customers, e.g. https://line.me/R/ti/p/@yourshop'],
            'page_tiktok' => ['', 'TikTok Shop page URL'],
            'page_shopee' => ['', 'Shopee shop URL'],
            'page_lazada' => ['', 'Lazada shop URL'],
            'low_stock_threshold' => ['5', 'Catalog shows the exact stock only at or below this number'],
            'storefront_url' => ['', 'Public URL of the static website (for sitemap / canonical links)'],
        ];

        foreach ($defaults as $key => [$value, $description]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'description' => $description]);
        }
    }
}
