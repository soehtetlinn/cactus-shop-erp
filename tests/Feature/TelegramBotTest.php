<?php

namespace Tests\Feature;

use App\Jobs\HandleTelegramUpdate;
use App\Jobs\ProcessTelegramAlbum;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\StockMove;
use App\Telegram\CaptionParser;
use App\Telegram\OrderNotifier;
use App\Telegram\ProductDrafter;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Owner Telegram bot. Telegram, Gemini and Apify are all faked. */
class TelegramBotTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = 111;

    private const STRANGER = 999;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('public');
        $this->seed(SettingsSeeder::class);
        config([
            'telegram.bot_token' => 'TEST:BOT', 'telegram.webhook_secret' => 'sekret', 'telegram.owner_ids' => [(string) self::OWNER],
            'telegram.miniapp_url' => 'https://shop.example/app', 'services.gemini.key' => 'g-key',
        ]);
        $this->fakeApis();
    }

    private function fakeApis(): void
    {
        // One Gemini answer that serves both the listing prompt and the 1688 hints prompt.
        $gemini = ['title_th' => 'เสื้อเชิ้ตลินิน ผู้ชาย', 'description_th' => 'ผ้าลินิน', 'name_en' => 'Linen shirt', 'name_my' => 'လီနင်ရှပ်', 'category' => 'Shirts',
            'keywords_cn' => ['亚麻衬衫 男'], 'keywords_en' => ['linen shirt'], 'attributes' => [], 'note' => 'Check fabric'];
        Http::fake([
            'api.telegram.org/botTEST:BOT/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'photos/a.jpg']]),
            'api.telegram.org/file/botTEST:BOT/*' => Http::response('JPEGBYTES'),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => []]),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($gemini)]]]]]]),
            'api.apify.com/*' => Http::response([['title' => 'Linen shirt men', 'price' => '25.5', 'offerId' => '6001']]),
        ]);
    }

    private function update(array $message, int $from = self::OWNER): void
    {
        $this->postJson('/telegram/webhook', ['update_id' => 1, 'message' => $message + [
            'message_id' => 5, 'from' => ['id' => $from], 'chat' => ['id' => $from, 'type' => 'private'],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk();
    }

    private function press(string $data, int $from = self::OWNER): void
    {
        $this->postJson('/telegram/webhook', ['update_id' => 2, 'callback_query' => [
            'id' => 'cb1', 'from' => ['id' => $from], 'data' => $data, 'message' => ['message_id' => 9, 'chat' => ['id' => $from]],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk();
    }

    /** @return array<int, array> sendMessage payloads */
    private function sent(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0])
            ->filter(fn (Request $r) => str_ends_with($r->url(), '/sendMessage'))->map(fn (Request $r) => $r->data())->values()->all();
    }

    private function lastText(): string
    {
        return (string) (collect($this->sent())->last()['text'] ?? '');
    }

    public function test_caption_parser_reads_english_burmese_and_thai(): void
    {
        $p = CaptionParser::parse('Linen shirt cost 120 sell 390 stock 10 size S,M,L https://detail.1688.com/offer/1.html');
        $this->assertSame([120.0, 390.0, 10, ['S', 'M', 'L'], 'https://detail.1688.com/offer/1.html', 'Linen shirt'],
            [$p['cost'], $p['sell'], $p['stock'], $p['sizes'], $p['link'], $p['name']]);

        $p = CaptionParser::parse('ရှပ်အင်္ကျီ ဝယ်ဈေး ၁၂၀ ရောင်းဈေး 350 ၅ ခု ဆိုဒ် M/L/XL');
        $this->assertSame([120.0, 350.0, 5, ['M', 'L', 'XL']], [$p['cost'], $p['sell'], $p['stock'], $p['sizes']]);

        $p = CaptionParser::parse('เสื้อ ต้นทุน 99 ราคาขาย 299 สต็อก 3 ไซส์ free size');
        $this->assertSame([99.0, 299.0, 3, ['Free size']], [$p['cost'], $p['sell'], $p['stock'], $p['sizes']]);

        $p = CaptionParser::parse('Summer dress 450 M L');
        $this->assertSame([null, 450.0, ['M', 'L']], [$p['cost'], $p['sell'], $p['sizes']]);

        $p = CaptionParser::parse('ဝယ် 100 3pcs');
        $this->assertSame([100.0, null, 3], [$p['cost'], $p['sell'], $p['stock']]);

        $this->assertTrue(CaptionParser::isFind('find 200g'));
        $this->assertTrue(CaptionParser::isFind('ရှာ'));
        $this->assertTrue(CaptionParser::isFind('หา ให้หน่อย'));
        $this->assertFalse(CaptionParser::isFind('shirt 390'));
        $this->assertSame(200, CaptionParser::weightGrams('find 200g'));
        $this->assertSame(300, CaptionParser::weightGrams('find 0.3kg'));
    }

    public function test_webhook_is_off_without_token_and_checks_the_secret(): void
    {
        Bus::fake();
        $this->postJson('/telegram/webhook', ['update_id' => 1], ['X-Telegram-Bot-Api-Secret-Token' => 'wrong'])->assertForbidden();
        $this->postJson('/telegram/webhook', ['update_id' => 1])->assertForbidden();
        $this->postJson('/telegram/webhook', ['update_id' => 1], ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk();
        Bus::assertDispatched(HandleTelegramUpdate::class);

        config(['telegram.bot_token' => '']);
        $this->postJson('/telegram/webhook', ['update_id' => 1], ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertNotFound();
    }

    public function test_strangers_get_their_id_or_the_shop_button_only(): void
    {
        $this->update(['text' => '/id'], self::STRANGER);
        $this->assertStringContainsString((string) self::STRANGER, $this->lastText());
        $this->assertStringContainsString('TELEGRAM_OWNER_IDS', $this->lastText());

        $this->update(['text' => '/orders'], self::STRANGER);
        $this->assertSame('https://shop.example/app', $this->sent()[1]['reply_markup']['inline_keyboard'][0][0]['web_app']['url']);

        config(['telegram.miniapp_url' => '']);
        $this->update(['text' => 'hello'], self::STRANGER);
        $this->assertArrayNotHasKey('reply_markup', $this->sent()[2]);
    }

    public function test_orders_today_by_platform_without_cancelled(): void
    {
        $product = Product::create(['name' => 'Pot', 'sku_prefix' => 'POT']);
        $v = ProductVariant::create(['product_id' => $product->id, 'sku' => 'POT-1', 'cost' => 10, 'sell_price' => 100]);
        $mk = function ($platform, $no, $price, $status = 'Open', $when = null) use ($v) {
            $o = SalesOrder::create(['platform' => $platform, 'order_no' => $no, 'ordered_at' => $when ?? now(), 'status' => $status]);
            $o->lines()->create(['product_variant_id' => $v->id, 'qty' => 1, 'unit_price' => $price]);
        };
        $mk('TikTok', 'T1', 100);
        $mk('TikTok', 'T2', 150);
        $mk('Shopee', 'S1', 80);
        $mk('Shopee', 'S2', 999, 'Cancelled');
        $mk('Lazada', 'L1', 500, 'Open', now()->subDays(2));

        $this->update(['text' => '/orders']);
        $t = $this->lastText();
        $this->assertStringContainsString('TikTok: 2 ခု · ฿250.00', $t);
        $this->assertStringContainsString('Shopee: 1 ခု · ฿80.00', $t);
        $this->assertStringNotContainsString('Lazada', $t);
        $this->assertStringContainsString('3 ခု · ฿330.00', $t);
        $this->assertSame('HTML', $this->sent()[0]['parse_mode']);
    }

    public function test_stock_lists_out_and_low(): void
    {
        $product = Product::create(['name' => 'Pot <b>', 'sku_prefix' => 'POT']);
        ProductVariant::create(['product_id' => $product->id, 'sku' => 'OUT-1', 'reorder_point' => 5]);
        $low = ProductVariant::create(['product_id' => $product->id, 'sku' => 'LOW-1', 'reorder_point' => 5]);
        $ok = ProductVariant::create(['product_id' => $product->id, 'sku' => 'OK-1', 'reorder_point' => 5]);
        StockMove::create(['product_variant_id' => $low->id, 'qty' => 2, 'type' => 'adjustment']);
        StockMove::create(['product_variant_id' => $ok->id, 'qty' => 50, 'type' => 'adjustment']);

        $this->update(['text' => '/stock']);
        $t = $this->lastText();
        $this->assertStringContainsString('OUT-1', $t);
        $this->assertStringContainsString('LOW-1', $t);
        $this->assertStringContainsString('ကျန် 2', $t);
        $this->assertStringNotContainsString('OK-1', $t);
        $this->assertStringContainsString('Pot &lt;b&gt;', $t);
    }

    public function test_photo_with_caption_creates_a_draft_that_approve_publishes(): void
    {
        $this->update(['photo' => [['file_id' => 'small'], ['file_id' => 'BIG']], 'caption' => 'Linen shirt ဝယ် 120 size S,M,L stock 4']);

        $p = Product::latest('id')->first();
        $this->assertSame('เสื้อเชิ้ตลินิน ผู้ชาย', $p->name);
        $this->assertSame('Linen shirt', $p->name_en);
        $this->assertSame('လီနင်ရှပ်', $p->name_my);
        $this->assertFalse($p->active);
        $this->assertFalse($p->published);
        $this->assertCount(1, $p->photos);
        Storage::disk('public')->assertExists($p->photos[0]);
        $this->assertSame(3, $p->variants()->count());
        // Only cost given: sell = 120 / (1 − 0.17 − 0.30) = 226.4 → 229
        $this->assertEquals(229, (float) $p->variants()->first()->sell_price);
        $this->assertEquals(120, (float) $p->variants()->first()->cost);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'getFile') && $r['file_id'] === 'BIG');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage') && isset($r['generationConfig']['responseSchema']));

        $reply = collect($this->sent())->last();
        $this->assertStringContainsString('Draft', $reply['text']);
        $this->assertSame("ok:{$p->id}", $reply['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        $this->press("ok:{$p->id}");
        $p->refresh();
        $this->assertTrue($p->active);
        $this->assertTrue($p->published);
        $this->assertSame(0, StockMove::count()); // stock with several sizes is entered per size in the ERP
    }

    public function test_single_variant_draft_gets_stock_on_approve_and_discard_deletes_drafts_only(): void
    {
        $this->update(['photo' => [['file_id' => 'A']], 'caption' => 'Cactus pot 199 5 ခု']);
        $p = Product::latest('id')->first();
        $this->assertSame(1, $p->variants()->count());
        $this->assertEquals(199, (float) $p->variants()->first()->sell_price);
        $this->press("ok:{$p->id}");
        $this->assertSame(5, $p->variants()->first()->on_hand);

        $this->press("del:{$p->id}"); // already approved: kept
        $this->assertNotNull(Product::find($p->id));

        $this->update(['photo' => [['file_id' => 'B']], 'caption' => 'Another 99']);
        $draft = Product::latest('id')->first();
        $path = $draft->photos[0];
        $this->press("del:{$draft->id}");
        $this->assertNull(Product::find($draft->id));
        Storage::disk('public')->assertMissing($path);

        $this->press("del:{$p->id}", self::STRANGER); // strangers cannot press buttons
        $this->assertNotNull(Product::find($p->id));
    }

    public function test_photo_without_caption_asks_and_the_buttons_work(): void
    {
        $this->update(['photo' => [['file_id' => 'X']]]);
        $buttons = collect($this->sent())->last()['reply_markup']['inline_keyboard'][0];
        $this->assertSame('📦 ပစ္စည်းတင်', $buttons[0]['text']);
        $this->assertStringStartsWith('find:', $buttons[1]['callback_data']);
        $this->assertSame(0, Product::count());

        $this->press($buttons[0]['callback_data']);
        $this->assertSame(1, Product::count());

        $this->press($buttons[0]['callback_data']); // used up
        $this->assertStringContainsString('ပြန်ပို့ပါ', $this->lastText());
    }

    public function test_find_caption_searches_1688_with_landed_cost(): void
    {
        config(['telegram.apify_token' => 'apify-t', 'telegram.apify_1688_actor' => 'someone~search-1688']);

        $this->update(['photo' => [['file_id' => 'F']], 'caption' => 'find 200g']);
        $t = $this->lastText();
        // 25.5 × 5.3 + 0.2 kg × 15 = 138.15
        $this->assertStringContainsString('¥25.5 → ~฿138.15', $t);
        $this->assertStringContainsString('https://detail.1688.com/offer/6001.html', $t);
        $this->assertSame(0, Product::count());

        // Without Apify: Gemini search words with 1688 links
        config(['telegram.apify_token' => null]);
        $this->update(['photo' => [['file_id' => 'F']], 'caption' => 'ရှာ']);
        $this->assertStringContainsString('s.1688.com/selloffer', $this->lastText());
    }

    public function test_album_is_collected_into_one_draft(): void
    {
        Bus::fake([ProcessTelegramAlbum::class]);
        $this->update(['photo' => [['file_id' => 'P1']], 'media_group_id' => 'G1', 'caption' => 'Dress 450']);
        $this->update(['photo' => [['file_id' => 'P2']], 'media_group_id' => 'G1']);
        $this->update(['photo' => [['file_id' => 'P3']], 'media_group_id' => 'G1']);
        Bus::assertDispatchedTimes(ProcessTelegramAlbum::class, 1);
        $this->assertSame(0, Product::count());

        app()->call([new ProcessTelegramAlbum('G1'), 'handle']);
        $p = Product::first();
        $this->assertCount(3, $p->photos);
        $this->assertEquals(450, (float) $p->variants()->first()->sell_price);
    }

    public function test_new_order_notifications_start_from_a_watermark(): void
    {
        $product = Product::create(['name' => 'Pot', 'sku_prefix' => 'POT']);
        $v = ProductVariant::create(['product_id' => $product->id, 'sku' => 'POT-1', 'reorder_point' => 5]);
        StockMove::create(['product_variant_id' => $v->id, 'qty' => 3, 'type' => 'adjustment']);
        $mk = function ($no) use ($v) {
            $o = SalesOrder::create(['platform' => 'Shopee', 'order_no' => $no, 'ordered_at' => now(), 'source' => 'API']);
            $o->lines()->create(['product_variant_id' => $v->id, 'external_sku' => 'POT-1', 'qty' => 2, 'unit_price' => 50]);
        };
        $mk('OLD-1');

        $n = app(OrderNotifier::class);
        $this->assertSame(0, $n->run()); // first run: watermark only
        $this->assertSame([], $this->sent());

        $mk('NEW-1');
        $this->assertSame(1, $n->run());
        $t = $this->lastText();
        $this->assertStringContainsString('🛒 <b>Order အသစ် · Shopee</b>', $t);
        $this->assertStringContainsString('#NEW-1', $t);
        $this->assertStringContainsString('POT-1 × 2 (ကျန် 3 ⚠️LOW)', $t);
        $this->assertStringContainsString('฿100.00', $t);
        $this->assertStringNotContainsString('OLD-1', $t);
        $this->assertSame(0, $n->run());

        foreach (range(1, 12) as $i) {
            $mk("BULK-{$i}");
        }
        $this->assertSame(12, $n->run());
        $this->assertCount(3, $this->sent()); // 1 + two messages (10 + 2)
    }

    public function test_sync_command_and_help(): void
    {
        $this->update(['text' => '/sync']);
        $this->assertSame('✅ done', $this->lastText());
        $this->update(['text' => '/start']);
        $this->assertStringContainsString('/orders', $this->lastText());
        $this->update(['text' => '/find']);
        $this->assertStringContainsString('find 200g', $this->lastText());
    }

    public function test_webhook_command_sets_secret_and_suggest_sell_rounds(): void
    {
        config(['app.url' => 'https://erp.example']);
        $this->artisan('telegram:webhook on')->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/setWebhook') && $r['url'] === 'https://erp.example/telegram/webhook' && $r['secret_token'] === 'sekret');

        config(['telegram.bot_token' => '']);
        $this->artisan('telegram:webhook info')->assertFailed();

        Setting::where('key', 'margin_target')->update(['value' => '0.33']);
        \Illuminate\Support\Facades\Cache::forget('settings.all');
        $this->assertEquals(209, ProductDrafter::suggestSell(100)); // 100 / (1 − 0.17 − 0.33) = 200 → rounded up to …9
    }
}
