<?php

namespace Database\Seeders;

use App\Models\ProductAttribute;
use App\Models\Setting;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/** Settings, the default warehouse and the Size / Color attributes. No fake products. */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'fee_tiktok' => ['0.17', 'TikTok Shop fee (fraction of sale)'],
            'fee_shopee' => ['0.14', 'Shopee fee (fraction of sale)'],
            'fee_lazada' => ['0.13', 'Lazada fee (fraction of sale)'],
            'fee_manual' => ['0', 'Fee for manual / direct sales'],
            'margin_target' => ['0.30', 'Target profit margin (fraction of sale)'],
            'cny_rate' => ['5.3', 'THB per 1 CNY (default for new purchase orders)'],
            'cargo_thb_per_kg' => ['15', 'China → Thailand cargo, THB per kg (default for new POs)'],
        ];

        foreach ($defaults as $key => [$value, $description]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'description' => $description]);
        }

        Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main warehouse', 'is_default' => true]);

        foreach (['Size' => 1, 'Color' => 2] as $name => $sort) {
            ProductAttribute::firstOrCreate(['name' => $name], ['sort' => $sort]);
        }
    }
}
