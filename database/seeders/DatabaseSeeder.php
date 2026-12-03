<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed only the shop settings. No fake products, orders or users.
     */
    public function run(): void
    {
        $this->call([SettingsSeeder::class, RolesSeeder::class, AccountingSeeder::class, ShopSeeder::class]);
    }
}
