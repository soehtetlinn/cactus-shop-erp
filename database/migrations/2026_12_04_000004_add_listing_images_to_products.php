<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Generated marketplace cards: {"square": "products/cards/..", "story": "..", "scene": ".."}
            $table->json('listing_images')->nullable()->after('photos');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('listing_images');
        });
    }
};
