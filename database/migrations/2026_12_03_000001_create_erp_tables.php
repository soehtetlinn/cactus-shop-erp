<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cactus ERP, phase A: products with variants, a stock-move ledger, purchasing
 * (1688 → Thailand landed cost), sales orders, expenses, listings and settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('value')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        // ---- Products (templates), attributes and variants -------------------------------
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku_prefix', 40)->nullable()->unique(); // base for generated variant SKUs
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // Size, Color, ...
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_attribute_id')->constrained()->cascadeOnDelete();
            $table->string('value');            // e.g. "M", "Red"
            $table->string('code', 20)->nullable(); // used in SKUs, e.g. "M", "RED"
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['product_attribute_id', 'value']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku')->unique();
            $table->string('variant_label')->nullable(); // "M / Red"
            $table->decimal('cost', 12, 2)->default(0);       // average landed cost, THB
            $table->decimal('sell_price', 12, 2)->default(0); // THB
            $table->unsignedInteger('weight_g')->nullable();
            $table->string('barcode')->nullable();
            $table->integer('reorder_point')->default(5);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_variant_attribute_value', function (Blueprint $table) {
            $table->foreignId('product_variant_id');
            $table->foreignId('product_attribute_value_id');
            $table->primary(['product_variant_id', 'product_attribute_value_id'], 'pvav_primary');
            // Short names: MySQL limits identifiers to 64 characters.
            $table->foreign('product_variant_id', 'pvav_variant_fk')->references('id')->on('product_variants')->cascadeOnDelete();
            $table->foreign('product_attribute_value_id', 'pvav_value_fk')->references('id')->on('product_attribute_values')->cascadeOnDelete();
        });

        // ---- Stock ledger ---------------------------------------------------------------
        Schema::create('stock_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->integer('qty'); // + in, - out
            $table->string('type', 20); // purchase_in, sale_out, return_in, adjustment
            $table->nullableMorphs('source'); // PurchaseOrder / SalesOrder line that caused it
            $table->string('reference')->nullable(); // PO no., order no., note
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->dateTime('moved_at');
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['product_variant_id', 'warehouse_id']);
            $table->index(['type', 'moved_at']);
        });

        // ---- Purchasing -----------------------------------------------------------------
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('shop_name_1688')->nullable();
            $table->string('url')->nullable();
            $table->string('contact')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_no')->unique();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('ordered_at');
            $table->string('status', 20)->default('Draft'); // Draft, Ordered, Received, Cancelled
            $table->decimal('cny_rate', 8, 4)->default(5.3);         // THB per 1 CNY
            $table->decimal('cargo_thb_per_kg', 10, 2)->default(15);  // China → Thailand cargo
            $table->decimal('other_cost_thb', 12, 2)->default(0);     // spread over units by qty
            $table->dateTime('received_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty');
            $table->decimal('price_cny', 12, 2)->default(0);       // per unit
            $table->unsignedInteger('weight_g')->nullable();       // per unit
            $table->decimal('landed_unit_cost', 12, 2)->default(0); // THB, calculated
            $table->timestamps();
        });

        // ---- Sales ----------------------------------------------------------------------
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20); // TikTok, Shopee, Lazada, Manual
            $table->string('order_no');
            $table->dateTime('ordered_at');
            $table->string('status', 20)->default('Open'); // Open, Shipped, Completed, Cancelled, Returned
            $table->string('customer')->nullable();
            $table->decimal('fee_rate', 6, 4)->default(0); // copied from settings when created
            $table->decimal('shipping_fee', 12, 2)->default(0); // seller-paid shipping, THB
            $table->string('source', 20)->default('Manual'); // Manual, API, Import
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->dateTime('shipped_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'order_no']);
            $table->index(['status', 'ordered_at']);
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->decimal('unit_cost', 12, 2)->nullable(); // COGS snapshot when shipped
            $table->timestamps();
        });

        // ---- Accounting -----------------------------------------------------------------
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('category', 20); // ads, packaging, shipping, other
            $table->string('platform', 20)->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['date', 'category']);
        });

        // ---- Listings and integrations --------------------------------------------------
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('photo_path')->nullable(); // Drive link or storage path
            $table->string('status', 20)->default('Draft'); // Draft, Approved, Error
            $table->boolean('approved')->default(false);
            $table->string('sku')->nullable()->index(); // base SKU / sku_prefix
            $table->string('title_th')->nullable();
            $table->string('title_en')->nullable();
            $table->text('description_th')->nullable();
            $table->json('product_attributes')->nullable();
            $table->json('variants')->nullable(); // [{sku, label, cost, price, stock, weight_g}]
            $table->decimal('cost', 12, 2)->nullable();
            $table->integer('stock')->nullable();
            $table->decimal('price_tiktok', 12, 2)->nullable();
            $table->decimal('price_shopee', 12, 2)->nullable();
            $table->decimal('price_lazada', 12, 2)->nullable();
            $table->unsignedInteger('weight_g')->nullable();
            $table->string('package_cm')->nullable(); // 20x15x10
            $table->string('category_guess')->nullable();
            $table->text('hashtags')->nullable();
            $table->text('video_script')->nullable();
            $table->text('check_notes')->nullable();
            $table->string('supplier_link')->nullable();
            $table->timestamps();
        });

        // Phase B hook: 1688 matches found from a photo (Apify image search), chosen by the user.
        Schema::create('sourcing_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('photo_path')->nullable();
            $table->string('offer_id')->nullable()->index();
            $table->string('url')->nullable();
            $table->string('title')->nullable();
            $table->decimal('price_cny', 12, 2)->nullable();
            $table->unsignedInteger('sold')->nullable();
            $table->string('shop')->nullable();
            $table->json('raw_skus')->nullable(); // offer SKU list: sizes/colours, prices, stock, weight
            $table->boolean('chosen')->default(false);
            $table->timestamps();
        });

        Schema::create('platform_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('shop_name')->nullable();
            $table->string('shop_cipher')->nullable();
            $table->text('access_token')->nullable();  // encrypted cast
            $table->text('refresh_token')->nullable(); // encrypted cast
            $table->dateTime('access_expires_at')->nullable();
            $table->dateTime('refresh_expires_at')->nullable();
            $table->timestamps();
            $table->unique(['platform', 'shop_name']);
        });

        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 40);          // products, orders, ...
            $table->string('file_name')->nullable();
            $table->string('source', 20)->default('Import'); // Import, API
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->string('status', 20)->default('OK'); // OK, Partial, Error
            $table->text('message')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'import_logs', 'platform_tokens', 'sourcing_candidates', 'listings', 'expenses',
            'sales_order_lines', 'sales_orders', 'purchase_order_lines', 'purchase_orders', 'suppliers',
            'stock_moves', 'product_variant_attribute_value', 'product_variants', 'product_attribute_values',
            'product_attributes', 'products', 'warehouses', 'settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
