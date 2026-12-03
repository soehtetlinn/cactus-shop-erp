<?php

namespace App\Spreadsheets;

use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sales orders, one row per order line (like a platform order export).
 * Rows with the same platform + order_no form one order. An order that already exists
 * is skipped (no duplicates). Status Shipped / Completed books the stock out;
 * Cancelled / Returned are recorded without stock.
 */
class SalesOrdersSheet extends Sheet
{
    /** @var array<int, string> order id => wanted status */
    private array $pending = [];

    /** @var array<string, int> "platform|order_no" => order id created in this import */
    private array $createdHere = [];

    public function entity(): string
    {
        return 'orders';
    }

    public function query(): Builder
    {
        return SalesOrderLine::query()->with(['salesOrder', 'variant.product'])->orderByDesc('sales_order_id');
    }

    public function exportColumns(): array
    {
        return [
            'platform' => fn ($l) => $l->salesOrder?->platform,
            'order_no' => fn ($l) => $l->salesOrder?->order_no,
            'ordered_at' => fn ($l) => $l->salesOrder?->ordered_at,
            'status' => fn ($l) => $l->salesOrder?->status,
            'customer' => fn ($l) => $l->salesOrder?->customer,
            'sku' => fn ($l) => $l->variant?->sku,
            'product_name' => fn ($l) => $l->variant?->product?->name,
            'qty' => fn ($l) => $l->qty,
            'unit_price' => fn ($l) => (float) $l->unit_price,
            'line_total' => fn ($l) => (float) $l->line_total,
            'fee_rate' => fn ($l) => (float) $l->salesOrder?->fee_rate,
            'unit_cost' => fn ($l) => $l->unit_cost === null ? null : (float) $l->unit_cost,
            'shipping_fee' => fn ($l) => (float) $l->salesOrder?->shipping_fee,
            'source' => fn ($l) => $l->salesOrder?->source,
        ];
    }

    public function templateHeaders(): array
    {
        return ['platform', 'order_no', 'ordered_at', 'status', 'customer', 'sku', 'qty', 'unit_price', 'shipping_fee'];
    }

    public function templateExample(): array
    {
        return ['TikTok', '578123456789', now()->format('Y-m-d H:i'), 'Shipped', '', 'TSH-M-RED', 1, 199, 0];
    }

    public function importRow(array $row): void
    {
        $platform = $this->platform($this->required($row, 'platform'));
        $orderNo = $this->required($row, 'order_no');
        $sku = strtoupper($this->required($row, 'sku'));
        $variant = ProductVariant::where('sku', $sku)->first()
            ?? throw new \RuntimeException("unknown SKU {$sku}");

        $key = "{$platform}|{$orderNo}";
        $order = SalesOrder::where('platform', $platform)->where('order_no', $orderNo)->first();

        if ($order && ! isset($this->createdHere[$key])) {
            throw new \RuntimeException("order {$platform} {$orderNo} already exists (skipped)");
        }

        $isNew = ! $order;
        if ($isNew) {
            $order = SalesOrder::create([
                'platform' => $platform,
                'order_no' => $orderNo,
                'ordered_at' => filled($row['ordered_at'] ?? null) ? Carbon::parse($row['ordered_at']) : now(),
                'customer' => $row['customer'] ?? null,
                'shipping_fee' => $this->number($row, 'shipping_fee', 0),
                'source' => 'Import',
            ]);
        }

        $order->lines()->create([
            'product_variant_id' => $variant->id,
            'qty' => (int) $this->number($row, 'qty', 1),
            'unit_price' => $this->number($row, 'unit_price', (float) $variant->sell_price),
        ]);

        // Only remembered once the row fully succeeded (a failed row is rolled back).
        if ($isNew) {
            $this->createdHere[$key] = $order->id;
            $this->pending[$order->id] = $this->status($row['status'] ?? 'Open');
        }
    }

    /** Apply statuses once all lines of each order exist. */
    public function afterImport(): void
    {
        foreach ($this->pending as $id => $status) {
            $order = SalesOrder::find($id);
            if (! $order) {
                continue;
            }
            match ($status) {
                'Shipped' => $order->ship(),
                'Completed' => $order->complete(),
                'Cancelled' => $order->cancel(),
                'Returned' => (function () use ($order) {
                    $order->ship();
                    $order->markReturned();
                })(),
                default => null,
            };
        }
    }

    private function platform(string $value): string
    {
        foreach (array_keys(SalesOrder::PLATFORMS) as $platform) {
            if (strcasecmp($platform, trim($value)) === 0) {
                return $platform;
            }
        }
        throw new \RuntimeException("unknown platform {$value} (use TikTok, Shopee, Lazada or Manual)");
    }

    private function status(string $value): string
    {
        foreach (array_keys(SalesOrder::STATUSES) as $status) {
            if (strcasecmp($status, trim($value)) === 0) {
                return $status;
            }
        }

        return 'Open';
    }
}
