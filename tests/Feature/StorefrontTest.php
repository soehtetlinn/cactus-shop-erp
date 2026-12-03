<?php

namespace Tests\Feature;

use App\Filament\Resources\AdCampaigns\AdCampaignResource;
use App\Filament\Resources\ContentPosts\ContentPostResource;
use App\Filament\Resources\Keywords\KeywordResource;
use App\Filament\Resources\Products\ProductResource;
use App\Models\AdCampaign;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\User;
use App\Storefront\Catalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Setting::where('key', 'shop_name')->update(['value' => 'Green Spike']);
        Setting::where('key', 'contact_line')->update(['value' => 'https://line.me/R/ti/p/@greenspike']);
        Catalog::forget();
    }

    private function product(array $attrs = [], array $stock = ['TSH-M' => 3, 'TSH-L' => 20, 'TSH-XL' => 0]): Product
    {
        $p = Product::create($attrs + [
            'name' => 'เสื้อยืดแคคตัส', 'name_en' => 'Cactus T-shirt', 'sku_prefix' => 'TSH', 'category' => 'Shirts',
            'description' => 'ผ้าฝ้าย 100%', 'published' => true, 'url_shopee' => 'https://shopee.co.th/x', 'compare_at_price' => 299,
        ]);
        Supplier::create(['name' => 'Secret Factory 1688']);
        foreach ($stock as $sku => $qty) {
            $v = $p->variants()->create(['sku' => $sku, 'variant_label' => substr($sku, 4), 'sell_price' => 199, 'cost' => 56.5]);
            if ($qty) {
                StockMove::create(['product_variant_id' => $v->id, 'qty' => $qty, 'type' => 'adjustment', 'reference' => 'Opening stock', 'unit_cost' => 56.5]);
            }
        }

        return $p;
    }

    public function test_catalog_api_shape_stock_rule_and_privacy(): void
    {
        $this->product();
        Product::create(['name' => 'Hidden', 'sku_prefix' => 'HID', 'published' => false])->variants()->create(['sku' => 'HID-1', 'sell_price' => 10]);

        $res = $this->getJson('/api/shop/catalog')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');
        $json = $res->json();

        $this->assertSame(1, $json['version']);
        $this->assertSame('Green Spike', $json['shop']['name']);
        $this->assertSame('THB', $json['shop']['currency']);
        $this->assertSame(['Shirts'], $json['categories']);
        $this->assertCount(1, $json['products']);

        $p = $json['products'][0];
        $this->assertSame('Cactus T-shirt', $p['name']['en']);
        $this->assertSame(['th', 'en', 'my'], array_keys($p['description']));
        $this->assertEquals(199, $p['price']);
        $this->assertEquals(299, $p['compare_at']);
        $this->assertSame('https://shopee.co.th/x', $p['links']['shopee']);
        $this->assertTrue($p['in_stock']);
        $this->assertNull($p['stock']); // 23 in total > threshold 5

        $variants = collect($p['variants'])->keyBy('sku');
        $this->assertSame(3, $variants['TSH-M']['stock']);
        $this->assertNull($variants['TSH-L']['stock']);
        $this->assertSame(0, $variants['TSH-XL']['stock']);
        $this->assertFalse($variants['TSH-XL']['in_stock']);

        $raw = $res->getContent();
        foreach (['56.5', 'cost', 'Secret Factory', 'supplier', 'email', 'phone'] as $forbidden) {
            $this->assertStringNotContainsStringIgnoringCase($forbidden, $raw);
        }
        $this->assertStringNotContainsString(User::first()?->name ?? 'zzz-no-user', $raw);
    }

    public function test_catalog_cache_is_cleared_when_products_change(): void
    {
        $this->getJson('/api/shop/catalog')->assertJsonCount(0, 'products');
        $this->product();
        $this->getJson('/api/shop/catalog')->assertJsonCount(1, 'products');
    }

    public function test_unknown_api_route_returns_json_error(): void
    {
        $this->getJson('/api/nope')->assertNotFound()->assertJsonStructure(['error']);
    }

    public function test_storefront_build_writes_pages_sitemap_and_schema(): void
    {
        $p = $this->product();
        $out = storage_path('framework/testing/storefront');
        $this->artisan('storefront:build', ['--url' => 'https://shop.example.test', '--out' => $out])->assertSuccessful();

        $index = File::get($out.'/index.html');
        $this->assertStringContainsString('Green Spike', $index);
        $this->assertStringContainsString('Cactus T-shirt', $index);
        $this->assertStringContainsString('data-lang="th"', $index);

        $page = File::get($out.'/p/'.$p->fresh()->slug.'/index.html');
        $this->assertStringContainsString('"@type":"Product"', $page);
        $this->assertStringContainsString('https://shopee.co.th/x', $page);
        $this->assertStringContainsString('https://line.me/R/ti/p/@greenspike', $page);
        $this->assertStringContainsString('https://shop.example.test/p/cactus-t-shirt/', File::get($out.'/sitemap.xml'));
        $this->assertStringContainsString('Sitemap: https://shop.example.test/sitemap.xml', File::get($out.'/robots.txt'));
        $this->assertStringNotContainsString('56.5', $page.$index.File::get($out.'/catalog.json'));

        File::deleteDirectory($out);
    }

    public function test_seo_score_and_marketing_pages(): void
    {
        $p = $this->product(['focus_keyword' => 'เสื้อยืดแคคตัส']);
        $this->assertGreaterThan(30, $p->seoReport()['score']);
        $this->assertEquals(3.5, (new AdCampaign(['spend' => 100, 'revenue' => 350]))->roas);

        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
        foreach ([KeywordResource::getUrl('index'), ContentPostResource::getUrl('index'), AdCampaignResource::getUrl('index'),
            ProductResource::getUrl('index'), ProductResource::getUrl('edit', ['record' => $p])] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }
    }
}
