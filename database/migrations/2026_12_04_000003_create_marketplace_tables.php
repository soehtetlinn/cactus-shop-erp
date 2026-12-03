<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_tokens', function (Blueprint $table) {
            $table->string('shop_id')->nullable()->after('shop_cipher');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_stock_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('last_summary')->nullable();
            $table->timestamp('alerted_at')->nullable();
        });

        // Idempotency key for API orders: (platform, order_no) on the order + seller SKU on the line.
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->string('external_sku')->nullable()->after('product_variant_id');
            $table->unique(['sales_order_id', 'external_sku']);
        });

        Schema::create('platform_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('seller_sku');
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'seller_sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_stocks');
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropUnique(['sales_order_id', 'external_sku']);
            $table->dropColumn('external_sku');
        });
        Schema::table('platform_tokens', function (Blueprint $table) {
            $table->dropColumn(['shop_id', 'last_synced_at', 'last_stock_synced_at', 'last_error', 'last_summary', 'alerted_at']);
        });
    }
};
