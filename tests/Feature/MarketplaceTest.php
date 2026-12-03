<?php

namespace Tests\Feature;

use App\Filament\Pages\MarketplaceConnections;
use App\Marketplace\LazadaClient;
use App\Marketplace\MarketplaceSync;
use App\Marketplace\ShopeeClient;
use App\Marketplace\TikTokClient;
use App\Models\JournalEntry;
use App\Models\PlatformStock;
use App\Models\PlatformToken;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockMove;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Marketplace connections. Every HTTP call is faked; nothing leaves the test. */
class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->seed([SettingsSeeder::class, RolesSeeder::class, AccountingSeeder::class]);

        config([
            'marketplace.callback_url' => 'https://erp.test/marketplace/callback',
            'marketplace.tiktok.app_key' => 'tkey', 'marketplace.tiktok.app_secret' => 'tsecret', 'marketplace.tiktok.service_id' => '7001',
            'marketplace.shopee.partner_id' => '2001', 'marketplace.shopee.partner_key' => 'skey',
            'marketplace.lazada.app_key' => '1001', 'marketplace.lazada.app_secret' => 'lsecret',
        ]);

        $product = Product::create(['name' => 'Cactus pot', 'sku_prefix' => 'POT']);
        $this->variant = ProductVariant::create(['product_id' => $product->id, 'sku' => 'POT-S', 'cost' => 40, 'sell_price' => 99]);
        StockMove::create(['product_variant_id' => $this->variant->id, 'warehouse_id' => \App\Models\Warehouse::defaultId(), 'qty' => 20, 'type' => 'adjustment', 'unit_cost' => 40]);
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->assignRole('Admin');

        return $u;
    }

    private function token(string $platform, array $extra = []): PlatformToken
    {
        return PlatformToken::create($extra + [
            'platform' => $platform, 'shop_name' => "{$platform} shop", 'shop_cipher' => 'CIPHER', 'shop_id' => '555',
            'access_token' => 'ACCESS', 'refresh_token' => 'REFRESH',
            'access_expires_at' => now()->addDays(5), 'refresh_expires_at' => now()->addDays(300),
        ]);
    }

    public function test_platforms_stay_off_without_keys(): void
    {
        config(['marketplace.tiktok.app_key' => '', 'marketplace.shopee.partner_key' => null, 'marketplace.lazada.app_secret' => '']);

        foreach (MarketplaceSync::clients() as $client) {
            $this->assertFalse($client->enabled());
        }
        $this->assertSame(['skipped' => 'keys not set in .env'], app(MarketplaceSync::class)->run('tiktok'));

        $this->actingAs($this->admin())->get('/marketplace/callback?state=tiktok&code=x')->assertNotFound();
        $this->get(MarketplaceConnections::getUrl())->assertOk()->assertSee('keys not in .env');
        Http::assertNothingSent();
    }

    public function test_only_admins_can_use_the_page_and_callback(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('Manager');

        $this->get('/marketplace/callback?state=tiktok&code=x')->assertRedirect(); // guest -> sign in
        $this->actingAs($staff)->get('/marketplace/callback?state=tiktok&code=x')->assertForbidden();
        $this->get(MarketplaceConnections::getUrl())->assertForbidden();
    }

    public function test_signatures_follow_each_platform_rule(): void
    {
        // TikTok: secret + path + sorted k/v (no sign, no access_token) + body + secret
        $expected = hash_hmac('sha256', 'tsecret/order/202309/orders/searchapp_keytkeypage_size50timestamp100{"a":1}tsecret', 'tsecret');
        $this->assertSame($expected, TikTokClient::sign('tsecret', '/order/202309/orders/search',
            ['timestamp' => 100, 'app_key' => 'tkey', 'page_size' => 50, 'access_token' => 'x', 'sign' => 'old'], '{"a":1}'));

        // Shopee: partner_id + path + timestamp + access_token + shop_id
        $this->assertSame(hash_hmac('sha256', '2001/api/v2/order/get_order_list100ACCESS555', 'skey'),
            ShopeeClient::sign('skey', '2001', '/api/v2/order/get_order_list', 100, 'ACCESS', '555'));

        // Lazada: UPPERCASE(path + sorted k/v)
        $this->assertSame(strtoupper(hash_hmac('sha256', '/orders/getapp_key1001limit100timestamp5', 'lsecret')),
            LazadaClient::sign('lsecret', '/orders/get', ['timestamp' => 5, 'limit' => 100, 'app_key' => '1001']));
    }

    public function test_tiktok_connect_stores_encrypted_tokens_and_shop_cipher(): void
    {
        Http::fake([
            'auth.tiktok-shops.com/api/v2/token/get*' => Http::response(['code' => 0, 'data' => [
                'access_token' => 'AT-1', 'refresh_token' => 'RT-1',
                'access_token_expire_in' => now()->addDays(7)->getTimestamp(), 'refresh_token_expire_in' => now()->addDays(60)->getTimestamp(),
            ]]),
            'open-api.tiktokglobalshop.com/authorization/202309/shops*' => Http::response(['code' => 0, 'data' => ['shops' => [['cipher' => 'ROW_abc', 'name' => 'Cactus TH', 'id' => '7']]]]),
        ]);

        $this->actingAs($this->admin())->get('/marketplace/callback?code=CODE1&state=tiktok')->assertRedirect(MarketplaceConnections::getUrl());

        $t = PlatformToken::for('TikTok');
        $this->assertSame('Cactus TH', $t->shop_name);
        $this->assertSame('ROW_abc', $t->shop_cipher);
        $this->assertSame('AT-1', $t->access_token);
        $raw = DB::table('platform_tokens')->where('id', $t->id)->first();
        $this->assertNotSame('AT-1', $raw->access_token);
        $this->assertNotSame('RT-1', $raw->refresh_token);
        $this->assertTrue($t->refresh_expires_at->gt(now()->addDays(59)));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'auth_code=CODE1') && str_contains($r->url(), 'grant_type=authorized_code'));
        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), '/authorization/202309/shops')) {
                return false;
            }
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);

            return $r->hasHeader('x-tts-access-token', 'AT-1') && ! isset($q['shop_cipher'])
                && $q['sign'] === TikTokClient::sign('tsecret', '/authorization/202309/shops', $q);
        });
    }

    public function test_tiktok_orders_are_idempotent_and_status_changes_flow_into_stock_and_accounting(): void
    {
        $this->token('TikTok');
        $status = 'AWAITING_SHIPMENT';
        Http::fake(function (Request $r) use (&$status) {
            if (str_contains($r->url(), '/order/202309/orders/search')) {
                parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
                $this->assertSame($q['sign'], TikTokClient::sign('tsecret', '/order/202309/orders/search', $q, $r->body()));
                $this->assertSame('CIPHER', $q['shop_cipher']);
                $page2 = ($q['page_token'] ?? '') === 'P2';

                return Http::response(['code' => 0, 'data' => $page2
                    ? ['orders' => [['id' => '900', 'create_time' => 1764400000, 'status' => 'AWAITING_SHIPMENT', 'line_items' => [['seller_sku' => 'UNKNOWN-1', 'sale_price' => '10']]]], 'next_page_token' => '']
                    : ['orders' => [['id' => '800', 'create_time' => 1764400000, 'status' => $status, 'line_items' => [
                        ['seller_sku' => 'POT-S', 'sale_price' => '89.00'], ['seller_sku' => 'POT-S', 'sale_price' => '89.00'],
                    ]]], 'next_page_token' => 'P2'],
                ]);
            }
            if (str_contains($r->url(), '/product/202309/products/search')) {
                return Http::response(['code' => 0, 'data' => ['products' => [['skus' => [
                    ['seller_sku' => 'POT-S', 'inventory' => [['quantity' => 12], ['quantity' => 3]]],
                    ['seller_sku' => 'GHOST', 'inventory' => [['quantity' => 1]]],
                ]]], 'next_page_token' => '']]);
            }

            return Http::response(['code' => 1, 'message' => 'unexpected '.$r->url()], 500);
        });

        $sync = app(MarketplaceSync::class);
        $r = $sync->run('tiktok');
        $this->assertSame(1, $r['created']);
        $this->assertSame(['UNKNOWN-1'], $r['unmatched_skus']);
        $this->assertSame(2, $r['stock_skus']);

        $order = SalesOrder::where('platform', 'TikTok')->where('order_no', '800')->first();
        $this->assertSame('API', $order->source);
        $this->assertSame('Open', $order->status);
        $this->assertCount(1, $order->lines);
        $this->assertSame(2, $order->lines[0]->qty);
        $this->assertEquals(178, $order->total);
        $this->assertNull(SalesOrder::where('order_no', '900')->first());

        // Same window again: nothing new.
        $r = $sync->run('tiktok');
        $this->assertSame(0, $r['created']);
        $this->assertSame(1, SalesOrder::count());
        $this->assertSame(1, $order->lines()->count());

        // Platform stock vs ERP stock
        $this->assertSame(15, PlatformStock::where('seller_sku', 'POT-S')->value('quantity'));
        $this->assertSame($this->variant->id, PlatformStock::where('seller_sku', 'POT-S')->value('product_variant_id'));
        $this->assertNull(PlatformStock::where('seller_sku', 'GHOST')->value('product_variant_id'));

        // Completed on TikTok -> shipped + completed in the ERP, stock leaves, sale is posted.
        $status = 'COMPLETED';
        $sync->run('tiktok', false);
        $order->refresh();
        $this->assertSame('Completed', $order->status);
        $this->assertSame(18, $this->variant->fresh()->on_hand);
        $this->assertTrue(JournalEntry::where('source_kind', 'sale')->exists());

        // Cancelled afterwards -> goods back, sale reversed by the existing auto-reverse.
        $status = 'CANCELLED';
        $sync->run('tiktok', false);
        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertSame(20, $this->variant->fresh()->on_hand);
        $this->assertTrue(JournalEntry::where('source_kind', 'sale_reversal')->exists());
        $this->assertNull(PlatformToken::for('TikTok')->last_error);
    }

    public function test_shopee_connect_refresh_orders_and_stock(): void
    {
        $url = app(ShopeeClient::class)->authorizeUrl();
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://partner.shopeemobile.com/api/v2/shop/auth_partner?', $url);
        $this->assertSame('https://erp.test/marketplace/callback?p=shopee', $q['redirect']);
        $this->assertSame(ShopeeClient::sign('skey', '2001', '/api/v2/shop/auth_partner', (int) $q['timestamp']), $q['sign']);

        $refreshes = 0;
        Http::fake(function (Request $r) use (&$refreshes) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            if (isset($q['access_token'])) {
                $this->assertSame(ShopeeClient::sign('skey', '2001', $path, (int) $q['timestamp'], $q['access_token'], (string) $q['shop_id']), $q['sign']);
            }

            return match ($path) {
                '/api/v2/auth/token/get' => Http::response(['access_token' => 'SA-1', 'refresh_token' => 'SR-1', 'expire_in' => 14400, 'error' => '']),
                '/api/v2/auth/access_token/get' => Http::response(['access_token' => 'SA-'.(++$refreshes + 1), 'refresh_token' => 'SR-'.($refreshes + 1), 'expire_in' => 14400, 'error' => '']),
                '/api/v2/shop/get_shop_info' => Http::response(['shop_name' => 'Cactus Shopee', 'error' => '']),
                '/api/v2/order/get_order_list' => Http::response(['error' => '', 'response' => ['order_list' => [['order_sn' => 'SN1']], 'more' => false, 'next_cursor' => '']]),
                '/api/v2/order/get_order_detail' => Http::response(['error' => '', 'response' => ['order_list' => [[
                    'order_sn' => 'SN1', 'order_status' => 'SHIPPED', 'create_time' => 1764400000,
                    'item_list' => [['item_sku' => 'PARENT', 'model_sku' => 'POT-S', 'model_quantity_purchased' => 3, 'model_discounted_price' => 95]],
                ]]]]),
                '/api/v2/product/get_item_list' => Http::response(['error' => '', 'response' => ['item' => [['item_id' => 1], ['item_id' => 2]], 'has_next_page' => false]]),
                '/api/v2/product/get_item_base_info' => Http::response(['error' => '', 'response' => ['item_list' => [
                    ['item_id' => 1, 'has_model' => true],
                    ['item_id' => 2, 'has_model' => false, 'item_sku' => 'SINGLE', 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 4]]],
                ]]]),
                '/api/v2/product/get_model_list' => Http::response(['error' => '', 'response' => ['model' => [
                    ['model_sku' => 'POT-S', 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 7]]],
                ]]]),
                default => Http::response(['error' => 'unexpected', 'message' => $path], 404),
            };
        });

        $this->actingAs($this->admin())->get('/marketplace/callback?p=shopee&code=C1&shop_id=555')->assertRedirect();
        $t = PlatformToken::for('Shopee');
        $this->assertSame('Cactus Shopee', $t->shop_name);
        $this->assertSame('555', $t->shop_id);

        // Expiring access token is refreshed first; the rotated refresh token is saved.
        $t->forceFill(['access_expires_at' => now()->addMinutes(10)])->save();
        $r = app(MarketplaceSync::class)->run('shopee');
        $this->assertSame(1, $refreshes);
        $this->assertSame('SR-2', PlatformToken::for('Shopee')->refresh_token);
        $this->assertSame(1, $r['created']);

        $order = SalesOrder::where('platform', 'Shopee')->where('order_no', 'SN1')->first();
        $this->assertSame('Shipped', $order->status);
        $this->assertSame(3, $order->lines()->first()->qty);
        $this->assertEquals(95, (float) $order->lines()->first()->unit_price);
        $this->assertSame(17, $this->variant->fresh()->on_hand);

        $this->assertSame(7, PlatformStock::where('platform', 'Shopee')->where('seller_sku', 'POT-S')->value('quantity'));
        $this->assertSame(4, PlatformStock::where('platform', 'Shopee')->where('seller_sku', 'SINGLE')->value('quantity'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'get_order_detail') && str_contains($r->url(), 'response_optional_fields=item_list%2Ctotal_amount'));
    }

    public function test_lazada_orders_returns_and_stock(): void
    {
        $this->token('Lazada');
        $itemStatus = 'shipped';
        Http::fake(function (Request $r) use (&$itemStatus) {
            $path = substr(parse_url($r->url(), PHP_URL_PATH), strlen('/rest'));
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $this->assertSame(LazadaClient::sign('lsecret', $path, $q), $q['sign']);
            $this->assertSame('sha256', $q['sign_method']);
            $this->assertSame('ACCESS', $q['access_token']);

            return match ($path) {
                '/orders/get' => Http::response(['code' => '0', 'data' => ['orders' => [['order_id' => 4001, 'created_at' => '2026-11-29 21:05:11 +0700']]]]),
                '/orders/items/get' => Http::response(['code' => '0', 'data' => [['order_id' => 4001, 'order_items' => [
                    ['sku' => 'POT-S', 'paid_price' => 90, 'status' => $itemStatus],
                    ['sku' => 'POT-S', 'paid_price' => 90, 'status' => $itemStatus],
                    ['sku' => 'POT-S', 'paid_price' => 90, 'status' => 'canceled'],
                ]]]]),
                '/products/get' => Http::response(['code' => '0', 'data' => ['products' => [['skus' => [['SellerSku' => 'POT-S', 'quantity' => 9]]]]]]),
                default => Http::response(['code' => 'X', 'message' => 'unexpected'], 404),
            };
        });

        $sync = app(MarketplaceSync::class);
        $r = $sync->run('lazada');
        $this->assertSame(1, $r['created'], json_encode($r));
        $order = SalesOrder::where('platform', 'Lazada')->first();
        $this->assertSame('4001', $order->order_no);
        $this->assertSame('Shipped', $order->status);
        $this->assertSame(2, $order->lines()->first()->qty); // cancelled item left out
        $this->assertSame('2026-11-29 14:05:11', $order->ordered_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(9, PlatformStock::where('platform', 'Lazada')->value('quantity'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/orders/items/get') && str_contains(urldecode($r->url()), 'order_ids=[4001]'));

        $itemStatus = 'returned';
        $sync->run('lazada', false);
        $this->assertSame('Returned', $order->fresh()->status);
        $this->assertSame(20, $this->variant->fresh()->on_hand);
    }

    public function test_api_errors_are_kept_on_the_connection_not_thrown(): void
    {
        $this->token('TikTok');
        Http::fake(['*' => Http::response(['code' => 105001, 'message' => 'Access token is invalid'])]);

        $r = app(MarketplaceSync::class)->run('tiktok');
        $this->assertStringContainsString('Access token is invalid', $r['error']);
        $this->assertStringContainsString('Access token is invalid', PlatformToken::for('TikTok')->last_error);
    }

    public function test_expiry_alert_goes_out_once_a_day(): void
    {
        config(['marketplace.alert.telegram_bot_token' => 'BOT', 'marketplace.alert.telegram_chat_id' => '42']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->token('Shopee', ['refresh_expires_at' => now()->addDays(5)]);
        $this->token('Lazada', ['refresh_expires_at' => now()->addDays(90)]);

        $sync = app(MarketplaceSync::class);
        $this->assertSame(['Shopee'], $sync->alertExpiring());
        $this->assertSame([], $sync->alertExpiring());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'botBOT/sendMessage') && $r['chat_id'] === '42' && str_contains($r['text'], 'Shopee'));
    }

    public function test_connections_page_shows_status_and_stock_comparison(): void
    {
        $this->token('TikTok', ['last_synced_at' => now()]);
        PlatformStock::create(['platform' => 'TikTok', 'seller_sku' => 'POT-S', 'product_variant_id' => $this->variant->id, 'quantity' => 15, 'synced_at' => now()]);

        $this->actingAs($this->admin())->get(MarketplaceConnections::getUrl())
            ->assertOk()->assertSee('TikTok shop')->assertSee('Authorize')->assertSee('POT-S')
            ->assertSee('services.tiktokshop.com/open/authorize', false);
    }
}
