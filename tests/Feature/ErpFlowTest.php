<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** End-to-end business rules: variants, landed cost, receive, ship, return, listing approval. */
class ErpFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingsSeeder::class);
    }

    private function makeVariant(): ProductVariant
    {
        $size = ProductAttribute::where('name', 'Size')->first();
        $color = ProductAttribute::where('name', 'Color')->first();
        $s = $size->values()->create(['value' => 'M']);
        $c = $color->values()->create(['value' => 'Red']);

        $product = Product::create(['name' => 'Shirt', 'sku_prefix' => 'TSH']);
        $product->generateVariants([$size->id => [$s->id], $color->id => [$c->id]], 0, 199, 200);

        return $product->variants()->first();
    }

    public function test_variant_generation_builds_skus_and_skips_duplicates(): void
    {
        $size = ProductAttribute::where('name', 'Size')->first();
        $color = ProductAttribute::where('name', 'Color')->first();
        $sizes = collect(['S', 'M'])->map(fn ($v) => $size->values()->create(['value' => $v]));
        $red = $color->values()->create(['value' => 'Red']);
        $product = Product::create(['name' => 'Shirt', 'sku_prefix' => 'tsh']);

        $values = [$size->id => $sizes->pluck('id')->all(), $color->id => [$red->id]];

        $this->assertSame(2, $product->generateVariants($values, 0, 199));
        $this->assertEqualsCanonicalizing(['TSH-S-RED', 'TSH-M-RED'], $product->variants()->pluck('sku')->all());
        $this->assertSame('S / Red', $product->variants()->where('sku', 'TSH-S-RED')->value('variant_label'));
        $this->assertSame(0, $product->generateVariants($values));
    }

    public function test_purchase_order_landed_cost_and_receive_updates_stock_and_average_cost(): void
    {
        $variant = $this->makeVariant(); // 200 g

        $po = PurchaseOrder::create(['ordered_at' => now(), 'other_cost_thb' => 20]);
        $this->assertEquals(5.3, (float) $po->cny_rate);
        $this->assertEquals(15, (float) $po->cargo_thb_per_kg);
        $this->assertStringStartsWith('PO', $po->po_no);

        $po->lines()->create(['product_variant_id' => $variant->id, 'qty' => 10, 'price_cny' => 10]);
        $po->recalculateLandedCosts();

        // 10 CNY × 5.3 + 0.2 kg × 15 + 20 THB / 10 units = 53 + 3 + 2
        $this->assertEquals(58.00, (float) $po->lines()->first()->landed_unit_cost);

        $po->receive();
        $variant->refresh();

        $this->assertSame('Received', $po->fresh()->status);
        $this->assertSame(10, $variant->on_hand);
        $this->assertEquals(58.00, (float) $variant->cost);
        $this->assertSame('OK', $variant->stock_status);

        $this->expectException(\RuntimeException::class);
        $po->fresh()->receive(); // cannot receive twice
    }

    public function test_sales_order_ship_and_return_move_stock_and_profit(): void
    {
        $variant = $this->makeVariant();
        $po = PurchaseOrder::create(['ordered_at' => now()]);
        $po->lines()->create(['product_variant_id' => $variant->id, 'qty' => 10, 'price_cny' => 10]);
        $po->receive(); // cost = 53 + 3 = 56

        $order = SalesOrder::create(['platform' => 'TikTok', 'order_no' => 'T-1', 'ordered_at' => now()]);
        $order->lines()->create(['product_variant_id' => $variant->id, 'qty' => 3, 'unit_price' => 199]);
        $this->assertEquals(0.17, (float) $order->fee_rate);

        $order->ship();
        $order->refresh()->load('lines');

        $this->assertSame('Shipped', $order->status);
        $this->assertSame(7, $variant->fresh()->on_hand);
        $this->assertEquals(597.00, $order->total);
        $this->assertEquals(101.49, $order->fee_amount);   // 597 × 0.17
        $this->assertEquals(168.00, $order->cogs);         // 3 × 56
        $this->assertEquals(327.51, $order->profit);

        $order->markReturned();
        $this->assertSame('Returned', $order->fresh()->status);
        $this->assertSame(10, $variant->fresh()->on_hand);
    }

    public function test_cancelling_an_open_order_does_not_touch_stock(): void
    {
        $variant = $this->makeVariant();
        $order = SalesOrder::create(['platform' => 'Shopee', 'order_no' => 'S-1', 'ordered_at' => now()]);
        $order->lines()->create(['product_variant_id' => $variant->id, 'qty' => 1, 'unit_price' => 100]);

        $order->cancel();

        $this->assertSame('Cancelled', $order->fresh()->status);
        $this->assertSame(0, $variant->fresh()->on_hand);
        $this->assertSame('OUT', $variant->fresh()->stock_status);
    }

    public function test_listing_approve_creates_product_variant_and_opening_stock(): void
    {
        $listing = Listing::create(['sku' => 'LST1', 'title_th' => 'ทดสอบ', 'cost' => 40, 'price_tiktok' => 150, 'stock' => 5]);

        $product = $listing->approve();

        $this->assertSame('ทดสอบ', $product->name);
        $this->assertTrue($listing->fresh()->approved);
        $variant = $product->variants()->first();
        $this->assertSame('LST1', $variant->sku);
        $this->assertSame(5, $variant->on_hand);
        $this->assertSame('LOW', $variant->stock_status); // 5 <= reorder point 5

        // Approving again does not duplicate the variant.
        $listing->fresh()->approve();
        $this->assertSame(1, ProductVariant::where('sku', 'LST1')->count());
    }
}
