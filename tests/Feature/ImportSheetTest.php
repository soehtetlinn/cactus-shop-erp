<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockMove;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImportSheetTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->file = storage_path('framework/testing/sheet-'.uniqid().'.xlsx');
        @mkdir(dirname($this->file), 0775, true);

        $writer = new Writer;
        $writer->openToFile($this->file);
        $writer->getCurrentSheet()->setName('Products');
        foreach ([
            ['SKU', 'Product Name', 'Cost / unit (THB)', 'Sell Price (THB)', 'Opening Stock', 'Reorder Point', 'Notes'],
            ['CAC-S', 'Cactus mug small', 50, 149, 10, 3, 'x'],
            ['CAC-L', 'Cactus mug large', '70', '฿199', 0, '', ''],
        ] as $r) {
            $writer->addRow(Row::fromValues($r));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Stock In');
        foreach ([
            ['Date', 'SKU', 'Qty', 'Unit Cost (THB)', 'Supplier', 'Note'],
            ['2026-11-02', 'CAC-L', 20, 70, '1688 shop', 'first lot'],
            ['2026-11-03', 'NOPE-1', 5, 10, '', ''],
        ] as $r) {
            $writer->addRow(Row::fromValues($r));
        }
        $writer->addNewSheetAndMakeItCurrent()->setName('Orders');
        foreach ([
            ['Date', 'Platform', 'Order ID', 'SKU', 'Qty', 'Sale Amount (THB)', 'Status', 'Source'],
            ['2026-11-05', 'TikTok Shop', 'T-100', 'CAC-S', 2, 298, 'Completed', 'Live'],
            ['2026-11-05', 'TikTok Shop', 'T-100', 'CAC-L', 1, 199, 'Completed', 'Live'],
            ['2026-11-06', 'Shopee', 'S-200', 'CAC-L', 1, 199, 'Cancelled', ''],
            ['2026-11-07', 'Lazada', 'L-300', 'CAC-S', 1, 149, 'Returned', ''],
            ['2026-11-08', 'Shopee', 'S-201', 'GHOST', 1, 99, 'Shipped', ''],
        ] as $r) {
            $writer->addRow(Row::fromValues($r));
        }
        $writer->close();
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->artisan('shop:import-sheet', ['file' => $this->file, '--dry-run' => true])
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();
        $this->assertSame(0, ProductVariant::count());
        $this->assertSame(0, SalesOrder::count());
    }

    public function test_import_maps_everything_and_is_idempotent(): void
    {
        $this->artisan('shop:import-sheet', ['file' => $this->file])->expectsOutputToContain('NOPE-1')->assertSuccessful();

        $s = ProductVariant::where('sku', 'CAC-S')->first();
        $l = ProductVariant::where('sku', 'CAC-L')->first();
        $this->assertEquals(149, (float) $s->sell_price);
        $this->assertEquals(199, (float) $l->sell_price);
        $this->assertSame(3, $s->reorder_point);

        // CAC-S: 10 opening − 2 (T-100) − 1 +1 (L-300 returned) = 8; CAC-L: 20 in − 1 (T-100) = 19
        $this->assertSame(8, $s->fresh()->on_hand);
        $this->assertSame(19, $l->fresh()->on_hand);

        $this->assertSame(3, SalesOrder::count()); // GHOST order skipped
        $t = SalesOrder::where('order_no', 'T-100')->first();
        $this->assertSame('Completed', $t->status);
        $this->assertSame('TikTok', $t->platform);
        $this->assertSame('2026-11-05', $t->shipped_at->toDateString());
        $this->assertEquals(497, $t->total);
        $this->assertSame('Cancelled', SalesOrder::where('order_no', 'S-200')->value('status'));
        $this->assertSame('Returned', SalesOrder::where('order_no', 'L-300')->value('status'));

        $opening = StockMove::where('reference', 'Opening stock (sheet)')->first();
        $this->assertSame('2026-11-01', $opening->moved_at->toDateString());
        $this->assertTrue(JournalEntry::where('source_kind', 'sale')->whereDate('date', '2026-11-05')->exists());
        foreach (JournalEntry::posted()->get() as $e) {
            $this->assertTrue($e->isBalanced());
        }

        $moves = StockMove::count();
        $entries = JournalEntry::count();
        $this->artisan('shop:import-sheet', ['file' => $this->file])->assertSuccessful();
        $this->assertSame($moves, StockMove::count());
        $this->assertSame($entries, JournalEntry::count());
        $this->assertSame(3, SalesOrder::count());
    }
}
