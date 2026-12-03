<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Marketing\ListingImage;
use App\Marketing\SceneGenerator;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** 1:1 and 9:16 listing cards (GD) and the optional Cloudflare FLUX background scene. HTTP is faked. */
class ListingImageTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('public');
        $this->seed([SettingsSeeder::class, ShopSeeder::class, RolesSeeder::class]);

        Storage::disk('public')->put('products/p1.jpg', $this->jpeg(600, 800, [200, 120, 40]));
        $this->product = Product::create(['name' => 'กระถางแคคตัสเซรามิก สีขาว ทรงกลม ขนาดเล็ก', 'sku_prefix' => 'POT',
            'image_path' => 'products/p1.jpg', 'compare_at_price' => 590]);
        ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'POT-1', 'sell_price' => 390]);
    }

    private function jpeg(int $w, int $h, array $rgb): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, ...$rgb));
        ob_start();
        imagejpeg($img);

        return (string) ob_get_clean();
    }

    public function test_square_and_story_cards_are_made_and_attached(): void
    {
        $this->assertNotNull(ListingImage::font());
        $paths = app(ListingImage::class)->generate($this->product);

        $this->assertSame(['square', 'story'], array_keys($paths));
        $disk = Storage::disk('public');
        [$w, $h] = getimagesizefromstring($disk->get($paths['square']));
        $this->assertSame([1080, 1080], [$w, $h]);
        [$w, $h] = getimagesizefromstring($disk->get($paths['story']));
        $this->assertSame([1080, 1920], [$w, $h]);
        $this->assertEquals($paths, $this->product->fresh()->listing_images);
        Http::assertNothingSent(); // no CF keys: no scene call
    }

    public function test_cards_work_without_a_photo_and_without_an_old_price(): void
    {
        $this->product->update(['image_path' => null, 'compare_at_price' => null]);
        $paths = app(ListingImage::class)->generate($this->product);
        Storage::disk('public')->assertExists($paths['story']);
    }

    public function test_optional_flux_scene_forbids_people_hands_and_text(): void
    {
        config(['services.cloudflare_ai.account_id' => 'acc1', 'services.cloudflare_ai.token' => 'cf-token']);
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true, 'result' => ['image' => base64_encode($this->jpeg(1024, 1024, [230, 240, 230]))]])]);

        $paths = app(ListingImage::class)->generate($this->product);

        Storage::disk('public')->assertExists($paths['scene']);
        Http::assertSent(function (Request $r) {
            $p = strtolower($r['prompt']);

            return str_contains($r->url(), '/accounts/acc1/ai/run/@cf/black-forest-labs/flux-1-schnell')
                && $r->hasHeader('Authorization', 'Bearer cf-token')
                && str_contains($p, 'no people') && str_contains($p, 'no hands') && str_contains($p, 'no text')
                && str_contains($p, 'no product');
        });
    }

    public function test_scene_failure_still_makes_the_cards(): void
    {
        config(['services.cloudflare_ai.account_id' => 'acc1', 'services.cloudflare_ai.token' => 'cf-token']);
        Http::fake(['api.cloudflare.com/*' => Http::response(['success' => false], 500)]);

        $paths = app(ListingImage::class)->generate($this->product);
        $this->assertArrayNotHasKey('scene', $paths);
        Storage::disk('public')->assertExists($paths['square']);
        $this->assertTrue(SceneGenerator::enabled());
    }

    public function test_product_page_action_makes_the_images(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        Livewire::test(EditProduct::class, ['record' => $this->product->getRouteKey()])
            ->callAction('listingImages')
            ->assertNotified('Listing images ready');

        $this->assertNotEmpty($this->product->fresh()->listing_images);
    }

    public function test_bot_approve_sends_both_cards(): void
    {
        config(['telegram.bot_token' => 'TEST:BOT', 'telegram.webhook_secret' => 'sekret', 'telegram.owner_ids' => ['111']]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $this->product->update(['active' => false, 'published' => false]);

        $this->postJson('/telegram/webhook', ['update_id' => 3, 'callback_query' => [
            'id' => 'cb', 'from' => ['id' => 111], 'data' => "ok:{$this->product->id}", 'message' => ['message_id' => 1, 'chat' => ['id' => 111]],
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'sekret'])->assertOk();

        $this->assertTrue($this->product->fresh()->published);
        $photos = collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/sendPhoto'));
        $this->assertCount(2, $photos);
    }
}
