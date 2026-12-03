<?php

namespace App\Spreadsheets;

use App\Models\ProductVariant;
use App\Models\StockMove;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Stock adjustments / stock count.
 * - "qty" adds or removes stock (+5 / -2).
 * - or "counted_qty": the real count; the difference to the system stock is booked.
 * Export lists the whole stock ledger.
 */
class StockAdjustmentsSheet extends Sheet
{
    public function entity(): string
    {
        return 'stock-moves';
    }

    public function query(): Builder
    {
        return StockMove::query()->with(['variant.product', 'warehouse'])->orderByDesc('moved_at');
    }

    public function exportColumns(): array
    {
        return [
            'date' => fn ($m) => $m->moved_at,
            'sku' => fn ($m) => $m->variant?->sku,
            'product_name' => fn ($m) => $m->variant?->product?->name,
            'variant' => fn ($m) => $m->variant?->variant_label,
            'warehouse' => fn ($m) => $m->warehouse?->code,
            'type' => fn ($m) => $m->type,
            'qty' => fn ($m) => $m->qty,
            'unit_cost' => fn ($m) => $m->unit_cost === null ? null : (float) $m->unit_cost,
            'reference' => fn ($m) => $m->reference,
            'note' => fn ($m) => $m->note,
        ];
    }

    public function templateHeaders(): array
    {
        return ['sku', 'qty', 'counted_qty', 'date', 'note'];
    }

    public function templateExample(): array
    {
        return ['TSH-M-RED', '', 12, now()->toDateString(), 'Stock count'];
    }

    public function importRow(array $row): void
    {
        $sku = strtoupper($this->required($row, 'sku'));
        $variant = ProductVariant::where('sku', $sku)->first()
            ?? throw new \RuntimeException("unknown SKU {$sku}");

        $counted = $this->number($row, 'counted_qty');
        $qty = $counted !== null
            ? (int) $counted - $variant->on_hand
            : (int) ($this->number($row, 'qty') ?? throw new \RuntimeException('qty or counted_qty is required'));

        if ($qty === 0) {
            return; // nothing to book
        }

        StockMove::create([
            'product_variant_id' => $variant->id,
            'warehouse_id' => Warehouse::defaultId(),
            'qty' => $qty,
            'type' => 'adjustment',
            'reference' => $counted !== null ? 'Stock count' : 'Adjustment',
            'unit_cost' => $variant->cost,
            'moved_at' => filled($row['date'] ?? null) ? Carbon::parse($row['date']) : now(),
            'note' => $row['note'] ?? null,
        ]);
    }
}
