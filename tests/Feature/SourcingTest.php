<?php

namespace Tests\Feature;

use App\Filament\Resources\Listings\ListingResource;
use App\Filament\Resources\SourcingCandidates\SourcingCandidateResource;
use App\Models\Listing;
use App\Models\Product;
use App\Models\SourcingCandidate;
use App\Models\User;
use App\Sourcing\Offer1688Parser;
use App\Sourcing\VariantDiscovery;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SourcingTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = <<<'HTML'
<html><head><title>纯棉T恤男短袖 - 阿里巴巴</title></head><body>
<script>window.__INIT_DATA = {"globalData":{"tempModel":{"offerId":"712345678901","companyName":"义乌某某服饰厂"},
"skuModel":{"skuProps":[{"prop":"颜色","value":[{"name":"黑色"},{"name":"白色"},{"name":"卡其色【加厚】"}]},{"prop":"尺码","value":[{"name":"M"},{"name":"L"}]}],
"skuInfoMap":{"黑色&gt;M":{"specAttrs":"黑色&gt;M","price":"12.50","canBookCount":300,"skuId":1},"黑色&gt;L":{"specAttrs":"黑色&gt;L","price":"13.00","canBookCount":120,"skuId":2},
"白色&gt;M":{"specAttrs":"白色&gt;M","price":"12.50","canBookCount":0,"skuId":3},"白色&gt;L":{"specAttrs":"白色&gt;L","price":"13.00","canBookCount":50,"skuId":4},
"卡其色【加厚】&gt;M":{"specAttrs":"卡其色【加厚】&gt;M","discountPrice":"15.00","canBookCount":10,"skuId":5},"卡其色【加厚】&gt;L":{"specAttrs":"卡其色【加厚】&gt;L","price":"15.50","canBookCount":10,"skuId":6}}},
"subject":"纯棉T恤男短袖 夏季"}};</script></body></html>
HTML;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_parser_reads_options_prices_and_stock_from_page_source(): void
    {
        $offer = app(Offer1688Parser::class)->parse(self::PAGE, 'https://detail.1688.com/offer/712345678901.html');

        $this->assertSame('712345678901', $offer['offer_id']);
        $this->assertSame('纯棉T恤男短袖 夏季', $offer['title']);
        $this->assertSame('义乌某某服饰厂', $offer['shop']);
        $this->assertSame(['黑色', '白色', '卡其色【加厚】'], $offer['attributes']['颜色']);
        $this->assertSame(['M', 'L'], $offer['attributes']['尺码']);
        $this->assertCount(6, $offer['skus']);
        $this->assertEquals(12.5, $offer['price_cny']);
        $this->assertSame(['颜色' => '黑色', '尺码' => 'L'], $offer['skus'][1]['props']);
        $this->assertSame(120, $offer['skus'][1]['stock']);
        $this->assertEquals(15.0, $offer['skus'][4]['price']);
    }

    public function test_parser_accepts_scraper_json_without_sku_map(): void
    {
        $json = json_encode(['data' => ['offerId' => 999999, 'subject' => 'Dress', 'skuProps' => [
            ['prop' => '颜色', 'value' => [['name' => '红色'], ['name' => '蓝色']]],
            ['prop' => '尺码', 'value' => ['S', 'M', 'L']],
        ], 'priceDisplay' => '20.00-25.00']], JSON_UNESCAPED_UNICODE);

        $offer = app(Offer1688Parser::class)->parse($json);
        $this->assertSame('999999', $offer['offer_id']);
        $this->assertCount(6, $offer['skus']);
        $this->assertEquals(20.0, $offer['price_cny']);
    }

    public function test_discover_and_create_variants_with_costs(): void
    {
        $listing = Listing::create(['sku' => 'TEE1', 'title_th' => 'เสื้อยืด']);
        $candidate = app(VariantDiscovery::class)->discover('https://detail.1688.com/offer/712345678901.html', self::PAGE, $listing);

        $this->assertSame(['Color', 'Size'], array_column($candidate->raw_skus['attributes'], 'name'));
        $this->assertSame(['Black', 'White', 'Khaki 加厚'], array_column($candidate->raw_skus['attributes'][0]['values'], 'value'));

        // Same offer again updates instead of duplicating
        app(VariantDiscovery::class)->discover('https://detail.1688.com/offer/712345678901.html', self::PAGE, $listing);
        $this->assertSame(1, SourcingCandidate::count());

        $product = Product::create(['name' => 'เสื้อยืด', 'sku_prefix' => 'TEE']);
        $n = app(VariantDiscovery::class)->createVariants($candidate, $product, 199, 200, ['Black', 'White', 'M', 'L']);

        $this->assertSame(4, $n);
        $skus = $product->variants()->pluck('cost', 'sku')->map(fn ($c) => (float) $c)->all();
        $this->assertEqualsCanonicalizing(['TEE-BLACK-M', 'TEE-BLACK-L', 'TEE-WHITE-M', 'TEE-WHITE-L'], array_keys($skus));
        // 13.00 CNY × 5.3 + 0.2 kg × 15 = 71.90
        $this->assertEquals(71.90, $skus['TEE-BLACK-L']);
        $this->assertEquals(69.25, $skus['TEE-WHITE-M']);
        $this->assertTrue($candidate->fresh()->chosen);
    }

    public function test_blocked_page_gives_clear_message(): void
    {
        Http::fake(['detail.1688.com/*' => Http::response('<html><script src="https://login.1688.com/x"></script></html>')]);

        $this->expectExceptionMessage('Ctrl+U');
        app(VariantDiscovery::class)->discover('https://detail.1688.com/offer/1234567.html');
    }

    public function test_n8n_endpoint_requires_token(): void
    {
        $this->postJson('/api/sourcing/offers', ['source' => self::PAGE])->assertStatus(503);

        config(['services.sourcing.token' => 'test-token-123']);
        $this->postJson('/api/sourcing/offers', ['source' => self::PAGE])->assertUnauthorized();
        $this->withToken('test-token-123')->postJson('/api/sourcing/offers', ['source' => self::PAGE])
            ->assertCreated()
            ->assertJsonPath('offer_id', '712345678901')
            ->assertJsonPath('attributes.Size', ['M', 'L'])
            ->assertJsonPath('sku_count', 6);
    }

    public function test_pages_render(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
        $listing = Listing::create(['sku' => 'TEE1', 'title_th' => 'เสื้อยืด', 'photo_path' => 'https://example.test/a.jpg']);
        $c = app(VariantDiscovery::class)->discover(null, self::PAGE, $listing);

        $this->get(SourcingCandidateResource::getUrl('index'))->assertOk()->assertSee('Color 3');
        $this->get(ListingResource::getUrl('index'))->assertOk();
        $this->get(ListingResource::getUrl('edit', ['record' => $listing]))->assertOk();
        $this->assertNotNull($c->id);
    }
}
