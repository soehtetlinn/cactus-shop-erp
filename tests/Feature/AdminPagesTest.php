<?php

namespace Tests\Feature;

use App\Filament\Pages\ProfitReport;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\ImportLogs\ImportLogResource;
use App\Filament\Resources\Listings\ListingResource;
use App\Filament\Resources\ProductAttributes\ProductAttributeResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\ProductVariants\ProductVariantResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Filament\Resources\Settings\SettingResource;
use App\Filament\Resources\SourcingCandidates\SourcingCandidateResource;
use App\Filament\Resources\StockMoves\StockMoveResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Resources\Warehouses\WarehouseResource;
use App\Models\Listing;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every admin page renders (empty and with a little data), as a logged-in user. */
class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingsSeeder::class, RolesSeeder::class]);
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
    }

    private function indexUrls(): array
    {
        return [
            '/admin',
            ProfitReport::getUrl(),
            ProductResource::getUrl('index'),
            ProductResource::getUrl('create'),
            ProductVariantResource::getUrl('index'),
            ProductVariantResource::getUrl('create'),
            ProductAttributeResource::getUrl('index'),
            StockMoveResource::getUrl('index'),
            PurchaseOrderResource::getUrl('index'),
            PurchaseOrderResource::getUrl('create'),
            SupplierResource::getUrl('index'),
            SourcingCandidateResource::getUrl('index'),
            SalesOrderResource::getUrl('index'),
            SalesOrderResource::getUrl('create'),
            ListingResource::getUrl('index'),
            ListingResource::getUrl('create'),
            ExpenseResource::getUrl('index'),
            SettingResource::getUrl('index'),
            WarehouseResource::getUrl('index'),
            ImportLogResource::getUrl('index'),
            \App\Filament\Resources\Users\UserResource::getUrl('index'),
            '/admin/shield/roles',
            \App\Filament\Pages\MarketplaceConnections::getUrl(),
        ];
    }

    public function test_all_pages_render_when_empty(): void
    {
        foreach ($this->indexUrls() as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_pages_render_with_data(): void
    {
        $product = Product::create(['name' => 'Shirt', 'sku_prefix' => 'TSH']);
        $variant = $product->variants()->create(['sku' => 'TSH-M', 'variant_label' => 'M', 'sell_price' => 199, 'weight_g' => 200]);

        $po = PurchaseOrder::create(['ordered_at' => now()]);
        $po->lines()->create(['product_variant_id' => $variant->id, 'qty' => 10, 'price_cny' => 10]);
        $po->receive();

        $order = SalesOrder::create(['platform' => 'TikTok', 'order_no' => 'T-1', 'ordered_at' => now()]);
        $order->lines()->create(['product_variant_id' => $variant->id, 'qty' => 2, 'unit_price' => 199]);
        $order->ship();

        $listing = Listing::create(['sku' => 'L1', 'title_th' => 'ทดสอบ', 'variants' => [['sku' => 'L1-S', 'label' => 'S', 'price' => 99]]]);

        foreach ($this->indexUrls() as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk()->assertSee('TSH-M');
        $this->get(ProductVariantResource::getUrl('edit', ['record' => $variant]))->assertOk();
        $this->get(PurchaseOrderResource::getUrl('edit', ['record' => $po]))->assertOk();
        $this->get(SalesOrderResource::getUrl('edit', ['record' => $order]))->assertOk();
        $this->get(ListingResource::getUrl('edit', ['record' => $listing]))->assertOk();
        $this->get(ProfitReport::getUrl())->assertOk()->assertSee('TikTok');
    }
}
