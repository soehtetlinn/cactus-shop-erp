<?php

namespace App\Importing;

use App\Accounting\AutoPoster;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockMove;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;

/**
 * One-time move from the old Google Sheet (Apps Script) to the ERP.
 * Reads an .xlsx export with the sheets "Products", "Stock In" and "Orders".
 * Safe to run again: rows that were already imported are skipped.
 */
class SheetImporter
{
    public const REF_OPENING = 'Opening stock (sheet)';

    public const REF_STOCK_IN = 'Stock in (sheet)';

    /** @var array<string, int> */
    public array $stats = [];

    /** @var array<string, array<int, string>> unknown SKU => [where] */
    public array $unknown = [];

    /** @var array<int, string> */
    public array $errors = [];

    public function run(string $path, bool $dryRun = false): array
    {
        $this->stats = ['products_created' => 0, 'products_updated' => 0, 'opening_moves' => 0, 'stock_in' => 0, 'stock_in_skipped' => 0,
            'orders_created' => 0, 'orders_skipped' => 0];
        $this->unknown = [];
        $this->errors = [];

        $sheets = $this->read($path);
        foreach (['Products', 'Stock In', 'Orders'] as $required) {
            if (! isset($sheets[$required])) {
                $this->errors[] = "Sheet \"{$required}\" not found (found: ".implode(', ', array_keys($sheets)).').';
            }
        }

        DB::beginTransaction();
        try {
            $openingDate = $this->openingDate($sheets);
            $this->products($sheets['Products'] ?? [], $openingDate);
            $this->stockIn($sheets['Stock In'] ?? []);
            $this->orders($sheets['Orders'] ?? []);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            Carbon::setTestNow();
        }

        return ['stats' => $this->stats, 'unknown' => $this->unknown, 'errors' => $this->errors, 'dry_run' => $dryRun];
    }

    // ---- sheets -------------------------------------------------------------

    private function products(array $rows, Carbon $openingDate): void
    {
        foreach ($rows as $n => $r) {
            $sku = $this->sku($r['sku'] ?? null);
            if (! $sku) {
                continue;
            }
            $cost = $this->num($r['cost_unit_thb'] ?? $r['cost_thb'] ?? $r['cost'] ?? null);
            $price = $this->num($r['sell_price_thb'] ?? $r['sell_price'] ?? $r['price'] ?? null);
            $reorder = $this->num($r['reorder_point'] ?? null);
            $name = trim((string) ($r['product_name'] ?? $r['name'] ?? '')) ?: $sku;

            $variant = ProductVariant::where('sku', $sku)->first();
            if (! $variant) {
                $product = Product::where('sku_prefix', $sku)->first() ?? Product::create(['name' => $name, 'sku_prefix' => $sku, 'category' => $r['category'] ?? null]);
                $variant = $product->variants()->create(['sku' => $sku, 'cost' => $cost ?? 0, 'sell_price' => $price ?? 0, 'reorder_point' => (int) ($reorder ?? 5)]);
                $this->stats['products_created']++;
            } else {
                $variant->update(array_filter(['cost' => $cost, 'sell_price' => $price, 'reorder_point' => $reorder !== null ? (int) $reorder : null], fn ($v) => $v !== null));
                $this->stats['products_updated']++;
            }

            $opening = (int) $this->num($r['opening_stock'] ?? 0);
            $already = StockMove::where('product_variant_id', $variant->id)->where('reference', self::REF_OPENING)->exists();
            if ($opening !== 0 && ! $already) {
                $this->at($openingDate, fn () => StockMove::create([
                    'product_variant_id' => $variant->id, 'qty' => $opening, 'type' => 'adjustment',
                    'reference' => self::REF_OPENING, 'unit_cost' => $variant->cost,
                ]));
                $this->stats['opening_moves']++;
            }
        }
    }

    private function stockIn(array $rows): void
    {
        usort($rows, fn ($a, $b) => $this->date($a['date'] ?? null) <=> $this->date($b['date'] ?? null));
        foreach ($rows as $r) {
            $sku = $this->sku($r['sku'] ?? null);
            $qty = (int) $this->num($r['qty'] ?? 0);
            if (! $sku || $qty === 0) {
                continue;
            }
            $variant = ProductVariant::where('sku', $sku)->first();
            if (! $variant) {
                $this->unknown[$sku][] = 'Stock In';

                continue;
            }
            $date = $this->date($r['date'] ?? null) ?? now();
            $exists = StockMove::where('product_variant_id', $variant->id)->where('type', 'purchase_in')
                ->where('reference', self::REF_STOCK_IN)->where('qty', $qty)->whereDate('moved_at', $date->toDateString())->exists();
            if ($exists) {
                $this->stats['stock_in_skipped']++;

                continue;
            }

            $unit = $this->num($r['unit_cost_thb'] ?? $r['unit_cost'] ?? null) ?? (float) $variant->cost;
            $this->at($date, function () use ($variant, $qty, $unit, $r) {
                $onHand = max(0, $variant->on_hand);
                $newQty = $onHand + $qty;
                if ($newQty > 0) {
                    $variant->update(['cost' => round(($onHand * (float) $variant->cost + $qty * $unit) / $newQty, 2)]);
                }
                $move = StockMove::create([
                    'product_variant_id' => $variant->id, 'qty' => $qty, 'type' => 'purchase_in', 'reference' => self::REF_STOCK_IN,
                    'unit_cost' => $unit, 'note' => trim(implode(' · ', array_filter([$r['supplier'] ?? null, $r['note'] ?? null]))) ?: null,
                ]);
                $value = round($qty * $unit, 2);
                app(AutoPoster::class)->book('PUR', now(), self::REF_STOCK_IN, 'Stock in '.$variant->sku, $move, 'receipt', [
                    ['1201', $value, 0, 'Inventory received'], ['2101', 0, $value, 'Payable to supplier'],
                ], $r['supplier'] ?? null);
            });
            $this->stats['stock_in']++;
        }
    }

    private function orders(array $rows): void
    {
        $groups = [];
        foreach ($rows as $r) {
            $orderNo = trim((string) ($r['order_id'] ?? ''));
            if ($orderNo === '') {
                continue;
            }
            $platform = $this->platform($r['platform'] ?? null);
            $groups[$platform.'|'.$orderNo][] = $r + ['_platform' => $platform, '_order' => $orderNo];
        }
        uasort($groups, fn ($a, $b) => $this->date($a[0]['date'] ?? null) <=> $this->date($b[0]['date'] ?? null));

        foreach ($groups as $lines) {
            $first = $lines[0];
            if (SalesOrder::where('platform', $first['_platform'])->where('order_no', $first['_order'])->exists()) {
                $this->stats['orders_skipped']++;

                continue;
            }

            $known = [];
            foreach ($lines as $l) {
                $sku = $this->sku($l['sku'] ?? null);
                $variant = $sku ? ProductVariant::where('sku', $sku)->first() : null;
                if (! $variant) {
                    if ($sku) {
                        $this->unknown[$sku][] = 'Orders '.$first['_order'];
                    }

                    continue;
                }
                $qty = max(1, (int) $this->num($l['qty'] ?? 1));
                $amount = $this->num($l['sale_amount_thb'] ?? $l['sale_amount'] ?? null);
                $known[] = ['product_variant_id' => $variant->id, 'qty' => $qty, 'unit_price' => $amount !== null ? round($amount / $qty, 2) : (float) $variant->sell_price];
            }
            if (! $known) {
                $this->stats['orders_skipped']++;

                continue;
            }

            $date = $this->date($first['date'] ?? null) ?? now();
            $status = $this->status($first['status'] ?? null);
            try {
                $this->at($date, function () use ($first, $known, $status) {
                    $source = trim((string) ($first['source'] ?? ''));
                    $order = SalesOrder::create([
                        'platform' => $first['_platform'], 'order_no' => $first['_order'], 'ordered_at' => now(),
                        'source' => 'Import', 'customer' => $source !== '' ? Str::limit('Source: '.$source, 190) : null,
                    ]);
                    foreach ($known as $line) {
                        $order->lines()->create($line);
                    }
                    match ($status) {
                        'Shipped' => $order->ship(),
                        'Completed' => $order->complete(),
                        'Cancelled' => $order->cancel(),
                        'Returned' => (function () use ($order) { $order->ship(); $order->markReturned(); })(),
                        default => null,
                    };
                });
                $this->stats['orders_created']++;
            } catch (\RuntimeException $e) {
                $this->errors[] = "Order {$first['_order']}: ".$e->getMessage();
            }
        }
    }

    // ---- helpers ------------------------------------------------------------

    /** Run with "now" set to the row's date so stock moves and journal entries get that date. */
    private function at(Carbon $date, callable $fn): mixed
    {
        Carbon::setTestNow($date->copy()->setTime(12, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow();
        }
    }

    private function openingDate(array $sheets): Carbon
    {
        $dates = collect([...($sheets['Stock In'] ?? []), ...($sheets['Orders'] ?? [])])
            ->map(fn ($r) => $this->date($r['date'] ?? null))->filter();

        return $dates->isNotEmpty() ? $dates->min()->copy()->subDay() : now();
    }

    /** @return array<string, array<int, array<string, mixed>>> sheet name => rows keyed by snake_case header */
    private function read(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $out = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $name = trim($sheet->getName());
                $headers = null;
                $rows = [];
                foreach ($sheet->getRowIterator() as $row) {
                    $values = $row->toArray();
                    if ($headers === null) {
                        $headers = array_map(fn ($h) => Str::snake(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(trim((string) $h)))), $values);
                        $headers = array_map(fn ($h) => trim(preg_replace('/_+/', '_', $h), '_'), $headers);

                        continue;
                    }
                    if (collect($values)->filter(fn ($v) => trim((string) ($v instanceof DateTimeInterface ? 'x' : $v)) !== '')->isEmpty()) {
                        continue;
                    }
                    $assoc = [];
                    foreach ($headers as $i => $h) {
                        if ($h !== '') {
                            $assoc[$h] = $values[$i] ?? null;
                        }
                    }
                    $rows[] = $assoc;
                }
                $out[$name] = $rows;
            }
        } finally {
            $reader->close();
        }

        return $out;
    }

    private function sku(mixed $v): ?string
    {
        $v = Str::upper(trim((string) $v));

        return $v !== '' ? $v : null;
    }

    private function num(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $clean = preg_replace('/[^\d.\-]/', '', (string) $v);

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function date(mixed $v): ?Carbon
    {
        if ($v instanceof DateTimeInterface) {
            return Carbon::instance($v)->startOfDay();
        }
        if (is_numeric($v) && $v > 20000 && $v < 80000) { // Excel serial date
            return Carbon::create(1899, 12, 30)->addDays((int) $v);
        }
        if (is_string($v) && trim($v) !== '') {
            foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'm/d/Y', 'Y-m-d H:i:s', 'd/m/Y H:i:s'] as $format) {
                try {
                    $d = Carbon::createFromFormat('!'.$format, trim($v));
                    if ($d !== false && $d->year > 2000) {
                        return $d->startOfDay();
                    }
                } catch (\Throwable) {
                }
            }

            return rescue(fn () => Carbon::parse($v)->startOfDay(), null, false);
        }

        return null;
    }

    private function platform(mixed $v): string
    {
        $v = Str::lower(trim((string) $v));

        return match (true) {
            str_contains($v, 'tiktok') => 'TikTok',
            str_contains($v, 'shopee') => 'Shopee',
            str_contains($v, 'lazada') => 'Lazada',
            default => 'Manual',
        };
    }

    private function status(mixed $v): string
    {
        $v = Str::lower(trim((string) $v));

        return match (true) {
            str_contains($v, 'cancel') => 'Cancelled',
            str_contains($v, 'return') || str_contains($v, 'refund') => 'Returned',
            str_contains($v, 'complete') || str_contains($v, 'deliver') || str_contains($v, 'done') || str_contains($v, 'paid') => 'Completed',
            str_contains($v, 'ship') || str_contains($v, 'transit') => 'Shipped',
            $v === '' => 'Completed',
            default => 'Open',
        };
    }
}
