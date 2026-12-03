<?php

namespace App\Accounting;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Payout;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Setting;
use App\Models\StockMove;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turns business events into posted double-entry journal entries.
 *
 *  PO received        Dr 1201 Inventory              Cr 2101 Payable
 *  Order shipped      Dr 11xx Receivable (platform)  Cr 41xx Sales (platform)
 *                     Dr 5201 Fees / 5202 Shipping   Cr 11xx Receivable
 *                     Dr 5101 COGS                   Cr 1201 Inventory
 *  Cancel / return    reversal of the shipment entry
 *  Payout             Dr 1102 Bank                   Cr 11xx Receivable
 *  Expense            Dr 52xx Expense                Cr 1102 Bank (setting)
 *  Stock adjustment   Dr/Cr 1201 Inventory  vs 5102 Adjustments (opening stock: 3101 Capital)
 */
class AutoPoster
{
    public const PLATFORM_ACCOUNTS = [
        'TikTok' => ['1111', '4101'],
        'Shopee' => ['1112', '4102'],
        'Lazada' => ['1113', '4103'],
        'Manual' => ['1114', '4104'],
    ];

    public const EXPENSE_ACCOUNTS = ['ads' => '5203', 'packaging' => '5204', 'shipping' => '5202', 'other' => '5299'];

    public static function enabled(): bool
    {
        return (string) Setting::get('accounting_auto_post', '1') === '1' && Account::query()->exists();
    }

    public static function platformAccounts(?string $platform): array
    {
        return self::PLATFORM_ACCOUNTS[$platform] ?? self::PLATFORM_ACCOUNTS['Manual'];
    }

    // ---- events -------------------------------------------------------------

    public function purchaseReceived(PurchaseOrder $po): ?JournalEntry
    {
        $po->loadMissing('lines', 'supplier');
        $value = round($po->lines->sum(fn ($l) => $l->qty * (float) $l->landed_unit_cost), 2);

        return $this->book('PUR', $po->received_at ?? now(), $po->po_no, 'Goods received '.$po->po_no, $po, 'receipt', [
            ['1201', $value, 0, 'Inventory received'],
            ['2101', 0, $value, 'Payable to supplier'],
        ], $po->supplier?->name);
    }

    public function orderShipped(SalesOrder $order): ?JournalEntry
    {
        if ($this->openEntry($order, 'sale')) {
            return null; // already booked
        }
        [$receivable, $sales] = self::platformAccounts($order->platform);
        $total = round((float) $order->total, 2);
        $fee = round((float) $order->fee_amount, 2);
        $shipping = round((float) $order->shipping_fee, 2);
        $cogs = round((float) $order->cogs, 2);

        return $this->book('SAL', $order->shipped_at ?? now(), $order->order_no, "{$order->platform} order {$order->order_no}", $order, 'sale', [
            [$receivable, $total, 0, 'Sale'],
            [$sales, 0, $total, 'Sale'],
            ['5201', $fee, 0, 'Platform fee'],
            [$receivable, 0, $fee, 'Platform fee'],
            ['5202', $shipping, 0, 'Shipping paid by shop'],
            [$receivable, 0, $shipping, 'Shipping paid by shop'],
            ['5101', $cogs, 0, 'Cost of goods sold'],
            ['1201', 0, $cogs, 'Cost of goods sold'],
        ], $order->customer);
    }

    public function orderReversed(SalesOrder $order): ?JournalEntry
    {
        return $this->openEntry($order, 'sale')?->reverse(now()->toDateString(), 'sale_reversal');
    }

    public function payoutRecorded(Payout $payout): ?JournalEntry
    {
        [$receivable] = self::platformAccounts($payout->platform);

        return $this->book('BNK', $payout->date, $payout->reference, "{$payout->platform} payout", $payout, 'payout', [
            ['1102', (float) $payout->amount, 0, 'Payout received'],
            [$receivable, 0, (float) $payout->amount, 'Payout received'],
        ], $payout->platform);
    }

    public function expenseSaved(Expense $expense): ?JournalEntry
    {
        $this->openEntry($expense, 'expense')?->reverse(now()->toDateString(), 'expense_reversal');

        $account = self::EXPENSE_ACCOUNTS[$expense->category] ?? '5299';
        $paidFrom = (string) Setting::get('expense_paid_from', '1102');
        $journal = $paidFrom === '1101' ? 'CSH' : 'BNK';
        $amount = round((float) $expense->amount, 2);

        return $this->book($journal, $expense->date ?? now(), 'EXP-'.$expense->id, trim(($expense->note ?? '').' ('.$expense->category.')'), $expense, 'expense', [
            [$account, $amount, 0, $expense->note],
            [$paidFrom, 0, $amount, $expense->note],
        ], $expense->platform);
    }

    public function sourceDeleted(Model $source, string $kind): void
    {
        $this->openEntry($source, $kind)?->reverse(now()->toDateString(), $kind.'_reversal');
    }

    public function stockAdjusted(StockMove $move): ?JournalEntry
    {
        $unit = (float) ($move->unit_cost ?? $move->variant?->cost ?? 0);
        $value = round(abs($move->qty) * $unit, 2);
        $opening = str_starts_with((string) $move->reference, 'Opening');
        $other = $opening ? '3101' : '5102';
        $lines = $move->qty >= 0
            ? [['1201', $value, 0, 'Stock in'], [$other, 0, $value, $opening ? 'Opening stock' : 'Stock count difference']]
            : [[$other, $value, 0, 'Stock count difference'], ['1201', 0, $value, 'Stock out']];

        return $this->book('MISC', $move->moved_at ?? now(), $move->reference ?: 'ADJ-'.$move->id, 'Stock adjustment '.($move->variant?->sku ?? ''), $move, 'stock_adjustment', $lines);
    }

    // ---- core ---------------------------------------------------------------

    /** Latest posted entry of this kind for the source that has not been reversed yet. */
    public function openEntry(Model $source, string $kind): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->where('source_kind', $kind)
            ->posted()
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('journal_entries as r')->whereColumn('r.reversed_entry_id', 'journal_entries.id'))
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<int, array{0:string,1:float,2:float,3?:?string}>  $lines  [account code, debit, credit, label]
     */
    public function book(string $journalCode, mixed $date, ?string $reference, ?string $memo, Model $source, string $kind, array $lines, ?string $partner = null): ?JournalEntry
    {
        if (! self::enabled()) {
            return null;
        }

        $lines = array_values(array_filter($lines, fn ($l) => round((float) $l[1], 2) != 0 || round((float) $l[2], 2) != 0));
        if (! $lines) {
            return null;
        }

        $codes = array_unique(array_column($lines, 0));
        $accounts = Account::whereIn('code', $codes)->pluck('id', 'code');
        $journal = Journal::byCode($journalCode);
        if (! $journal || $accounts->count() !== count($codes)) {
            Log::warning("Auto-posting skipped for {$kind}: journal {$journalCode} or accounts ".implode(',', $codes).' missing.');

            return null;
        }

        $date = Carbon::parse($date)->toDateString();
        if (JournalEntry::isLocked($date)) {
            $date = JournalEntry::lockDate()->addDay()->toDateString();
        }

        return DB::transaction(function () use ($journal, $date, $reference, $memo, $source, $kind, $lines, $accounts, $partner) {
            $entry = JournalEntry::create([
                'journal_id' => $journal->id,
                'date' => $date,
                'reference' => $reference,
                'memo' => $memo,
                'source_type' => $source->getMorphClass(),
                'source_id' => $source->getKey(),
                'source_kind' => $kind,
            ]);

            foreach ($lines as $line) {
                $entry->items()->create([
                    'account_id' => $accounts[$line[0]],
                    'debit' => round((float) $line[1], 2),
                    'credit' => round((float) $line[2], 2),
                    'label' => $line[3] ?? null,
                    'partner' => $partner,
                ]);
            }

            $entry->post();

            return $entry;
        });
    }
}
