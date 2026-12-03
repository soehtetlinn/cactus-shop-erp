<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('published')->default(false)->after('active');
            $table->string('slug')->nullable()->unique()->after('published');
            $table->string('name_en')->nullable()->after('name');
            $table->string('name_my')->nullable()->after('name_en');
            $table->text('description_en')->nullable()->after('description');
            $table->text('description_my')->nullable()->after('description_en');
            $table->json('photos')->nullable()->after('image_path');
            $table->decimal('compare_at_price', 12, 2)->nullable()->after('photos');
            $table->string('badge', 40)->nullable()->after('compare_at_price');
            $table->integer('sort')->default(0)->after('badge');
            $table->string('url_tiktok')->nullable();
            $table->string('url_shopee')->nullable();
            $table->string('url_lazada')->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->string('focus_keyword')->nullable();
        });

        Schema::create('keywords', function (Blueprint $table) {
            $table->id();
            $table->string('keyword');
            $table->string('language', 5)->default('th');
            $table->unsignedInteger('volume')->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['keyword', 'language']);
        });

        Schema::create('content_posts', function (Blueprint $table) {
            $table->id();
            $table->date('publish_on');
            $table->string('channel', 20); // tiktok, facebook, instagram, line, telegram, shopee, lazada, website
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('caption')->nullable();
            $table->string('status', 15)->default('idea'); // idea, draft, scheduled, published
            $table->string('url')->nullable();
            $table->timestamps();
            $table->index('publish_on');
        });

        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('name');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->date('start_on')->nullable();
            $table->date('end_on')->nullable();
            $table->decimal('budget', 12, 2)->nullable();
            $table->decimal('spend', 12, 2)->default(0);
            $table->decimal('revenue', 12, 2)->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('orders')->default(0);
            $table->string('status', 15)->default('active');
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_campaigns');
        Schema::dropIfExists('content_posts');
        Schema::dropIfExists('keywords');
        Schema::table('products', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['published', 'slug', 'name_en', 'name_my', 'description_en', 'description_my', 'photos', 'compare_at_price', 'badge', 'sort',
                'url_tiktok', 'url_shopee', 'url_lazada', 'seo_title', 'seo_description', 'focus_keyword']);
        });
    }
};
