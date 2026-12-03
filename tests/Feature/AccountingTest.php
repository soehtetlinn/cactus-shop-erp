<?php

namespace Tests\Feature;

use App\Accounting\Reports;
use App\Filament\Pages\AccountingReports;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\Journals\JournalResource;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Payout;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\StockMove;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([SettingsSeeder::class, RolesSeeder::class, AccountingSeeder::class]);
    }

    private function bal(string $code, ?string $to = null): float
    {
        return Account::byCode($code)->balance(null, $to);
    }

    private function variant()
    {
        $p = Product::create(['name' => 'Shirt', 'sku_prefix' => 'TSH']);

        return $p->variants()->create(['sku' => 'TSH-M', 'variant_label' => 'M', 'sell_price' => 199, 'weight_g' => 200]);
    }

    public function test_full_cycle_posts_balanced_entries(): void
    {
        $v = $this->variant();

        // Receive 10 units at landed 56.00 (10 CNY × 5.3 + 0.2 kg × 15) → inventory 560
        $po = PurchaseOrder::create(['ordered_at' => now()]);
        $po->lines()->create(['product_variant_id' => $v->id, 'qty' => 10, 'price_cny' => 10]);
        $po->receive();
        $this->assertEquals(560.00, $this->bal('1201'));
        $this->assertEquals(560.00, $this->bal('2101'));

        // Ship 2 on TikTok at 199 (fee 17% = 67.66, shipping 0)
        $order = SalesOrder::create(['platform' => 'TikTok', 'order_no' => 'T-1', 'ordered_at' => now()]);
        $order->lines()->create(['product_variant_id' => $v->id, 'qty' => 2, 'unit_price' => 199]);
        $order->ship();
        $this->assertEquals(398.00, $this->bal('4101'));
        $this->assertEquals(67.66, $this->bal('5201'));
        $this->assertEquals(112.00, $this->bal('5101'));
        $this->assertEquals(448.00, $this->bal('1201'));
        $this->assertEquals(330.34, $this->bal('1111'));

        // Completing must not double-post
        $order->complete();
        $this->assertSame(1, JournalEntry::where('source_kind', 'sale')->count());

        // Payout clears the receivable
        Payout::create(['platform' => 'TikTok', 'date' => now(), 'amount' => 330.34]);
        $this->assertEquals(0.00, $this->bal('1111'));
        $this->assertEquals(330.34, $this->bal('1102'));

        // Expense paid from bank
        Expense::create(['date' => now(), 'category' => 'ads', 'amount' => 100]);
        $this->assertEquals(100.00, $this->bal('5203'));
        $this->assertEquals(230.34, $this->bal('1102'));

        // Every posted entry balances, trial balance balances, balance sheet balances
        foreach (JournalEntry::posted()->get() as $e) {
            $this->assertTrue($e->isBalanced(), "Entry {$e->number} unbalanced");
        }
        $tb = app(Reports::class)->trialBalance(null, null);
        $this->assertEquals($tb['totals']['balance_debit'], $tb['totals']['balance_credit']);
        $bs = app(Reports::class)->balanceSheet(now()->toDateString());
        $this->assertTrue($bs['balanced']);

        // P&L: 398 − 67.66 − 112 − 100 = 118.34
        $this->assertEquals(118.34, app(Reports::class)->profitAndLoss(null, null)['net_profit']);
    }

    public function test_vat_is_off_by_default_and_splits_output_and_input_vat_when_on(): void
    {
        $this->assertSame('0', Setting::get('vat_registered'));
        $v = $this->variant();
        StockMove::create(['product_variant_id' => $v->id, 'qty' => 5, 'type' => 'adjustment', 'reference' => 'Opening stock', 'unit_cost' => 50]);

        Setting::where('key', 'vat_registered')->update(['value' => '1']);
        \Illuminate\Support\Facades\Cache::forget('settings.all');

        // 107 incl. VAT -> 100 sales + 7 Output VAT; fee 17% = 18.19 -> 17.00 + 1.19 Input VAT
        $order = SalesOrder::create(['platform' => 'TikTok', 'order_no' => 'V-1', 'ordered_at' => now()]);
        $order->lines()->create(['product_variant_id' => $v->id, 'qty' => 1, 'unit_price' => 107]);
        $order->ship();
        $this->assertEquals(100.00, $this->bal('4101'));
        $this->assertEquals(7.00, $this->bal('2201'));
        $this->assertEquals(17.00, $this->bal('5201'));
        $this->assertEquals(1.19, $this->bal('1301'));
        $this->assertEquals(88.81, $this->bal('1111'));

        // Expense 214 incl. VAT -> 200 + 14 Input VAT
        Expense::create(['date' => now(), 'category' => 'packaging', 'amount' => 214]);
        $this->assertEquals(200.00, $this->bal('5204'));
        $this->assertEquals(15.19, $this->bal('1301'));

        // Return reverses the VAT too
        $order->markReturned();
        $this->assertEquals(0.00, $this->bal('2201'));
        foreach (JournalEntry::posted()->get() as $e) {
            $this->assertTrue($e->isBalanced(), "Entry {$e->number} unbalanced");
        }
    }

    public function test_return_reverses_sale_and_expense_edit_reposts(): void
    {
        $v = $this->variant();
        StockMove::create(['product_variant_id' => $v->id, 'qty' => 5, 'type' => 'adjustment', 'reference' => 'Opening stock', 'unit_cost' => 50]);
        $this->assertEquals(250.00, $this->bal('1201'));
        $this->assertEquals(250.00, $this->bal('3101'));

        $order = SalesOrder::create(['platform' => 'Shopee', 'order_no' => 'S-1', 'ordered_at' => now()]);
        $order->lines()->create(['product_variant_id' => $v->id, 'qty' => 1, 'unit_price' => 150]);
        $order->ship();
        $order->markReturned();
        $this->assertEquals(0.00, $this->bal('4102'));
        $this->assertEquals(0.00, $this->bal('1112'));
        $this->assertEquals(250.00, $this->bal('1201'));

        $e = Expense::create(['date' => now(), 'category' => 'packaging', 'amount' => 40]);
        $e->update(['amount' => 60]);
        $this->assertEquals(60.00, $this->bal('5204'));
        $e->delete();
        $this->assertEquals(0.00, $this->bal('5204'));
    }

    public function test_manual_entry_must_balance_and_respects_lock_date(): void
    {
        $misc = Journal::byCode('MISC');
        $entry = JournalEntry::create(['journal_id' => $misc->id, 'date' => '2026-01-10', 'memo' => 'Capital']);
        $entry->items()->create(['account_id' => Account::byCode('1102')->id, 'debit' => 1000]);
        $entry->items()->create(['account_id' => Account::byCode('3101')->id, 'credit' => 900]);

        try {
            $entry->post();
            $this->fail('Unbalanced entry was posted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not balanced', $e->getMessage());
        }

        $entry->items()->where('credit', 900)->update(['credit' => 1000]);
        $entry->post();
        $this->assertSame('MISC/2026/00001', $entry->number);

        $this->expectException(\RuntimeException::class);
        $entry->delete();
    }

    public function test_locked_period_blocks_posting(): void
    {
        Setting::updateOrCreate(['key' => 'accounting_lock_date'], ['value' => '2026-06-30']);
        $entry = JournalEntry::create(['journal_id' => Journal::byCode('MISC')->id, 'date' => '2026-06-15']);
        $entry->items()->create(['account_id' => Account::byCode('1101')->id, 'debit' => 10]);
        $entry->items()->create(['account_id' => Account::byCode('3101')->id, 'credit' => 10]);

        $this->expectExceptionMessage('lock date');
        $entry->post();
    }

    public function test_accounting_pages_render_and_export(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
        Expense::create(['date' => now(), 'category' => 'ads', 'amount' => 100]);
        $entry = JournalEntry::first();

        foreach ([AccountResource::getUrl('index'), JournalResource::getUrl('index'), JournalEntryResource::getUrl('index'),
            JournalEntryResource::getUrl('create'), JournalEntryResource::getUrl('edit', ['record' => $entry]),
            PayoutResource::getUrl('index'), AccountingReports::getUrl()] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }

        foreach (array_keys(Reports::TYPES) as $type) {
            $this->assertNotEmpty(app(Reports::class)->rows($type, null, null));
            \Livewire\Livewire::test(AccountingReports::class)->set('report', $type)->assertOk()->callAction('excel')->assertFileDownloaded();
        }
        \Livewire\Livewire::test(AccountingReports::class)->set('report', 'balance_sheet')->callAction('pdf')->assertFileDownloaded();
    }

    public function test_accountant_can_open_accounting_but_staff_cannot(): void
    {
        $acc = User::factory()->create();
        $acc->assignRole('Accountant');
        $staff = User::factory()->create();
        $staff->assignRole('Staff');

        $this->actingAs($acc)->get(JournalEntryResource::getUrl('index'))->assertOk();
        $this->actingAs($acc)->get(AccountingReports::getUrl())->assertOk();
        $this->actingAs($staff)->get(JournalEntryResource::getUrl('index'))->assertForbidden();
    }
}
