<?php

namespace App\Spreadsheets;

use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Purchase order lines (one row per SKU). Rows with the same po_no go into one PO;
 * a new po_no creates a Draft PO. Received POs are never changed.
 */
class PurchaseLinesSheet extends Sheet
{
    /** @var array<int, true> */
    private array $touched = [];

    public function entity(): string
    {
        return 'purchase-lines';
    }

    public function query(): Builder
    {
        return PurchaseOrderLine::query()->with(['purchaseOrder.supplier', 'variant.product'])->orderByDesc('purchase_order_id');
    }

    public function exportColumns(): array
    {
        return [
            'po_no' => fn ($l) => $l->purchaseOrder?->po_no,
            'ordered_at' => fn ($l) => $l->purchaseOrder?->ordered_at?->toDateString(),
            'status' => fn ($l) => $l->purchaseOrder?->status,
            'supplier' => fn ($l) => $l->purchaseOrder?->supplier?->name,
            'sku' => fn ($l) => $l->variant?->sku,
            'product_name' => fn ($l) => $l->variant?->product?->name,
            'qty' => fn ($l) => $l->qty,
            'price_cny' => fn ($l) => (float) $l->price_cny,
            'weight_g' => fn ($l) => $l->weight_g,
            'cny_rate' => fn ($l) => (float) $l->purchaseOrder?->cny_rate,
            'cargo_thb_per_kg' => fn ($l) => (float) $l->purchaseOrder?->cargo_thb_per_kg,
            'landed_unit_cost' => fn ($l) => (float) $l->landed_unit_cost,
            'line_total_thb' => fn ($l) => round($l->qty * (float) $l->landed_unit_cost, 2),
        ];
    }

    public function templateHeaders(): array
    {
        return ['po_no', 'ordered_at', 'supplier', 'sku', 'qty', 'price_cny', 'weight_g', 'cny_rate', 'cargo_thb_per_kg'];
    }

    public function templateExample(): array
    {
        return ['PO-1688-001', now()->toDateString(), '1688 shop name', 'TSH-M-RED', 50, 8.5, 200, 5.3, 15];
    }

    public function importRow(array $row): void
    {
        $sku = strtoupper($this->required($row, 'sku'));
        $variant = ProductVariant::where('sku', $sku)->first()
            ?? throw new \RuntimeException("unknown SKU {$sku} (import variants first)");

        $poNo = trim((string) ($row['po_no'] ?? '')) ?: null;
        $po = $poNo ? PurchaseOrder::where('po_no', $poNo)->first() : null;

        if ($po && ! in_array($po->status, ['Draft', 'Ordered'], true)) {
            throw new \RuntimeException("PO {$po->po_no} is {$po->status}; cannot add lines");
        }

        if (! $po) {
            $supplierId = filled($row['supplier'] ?? null)
                ? Supplier::firstOrCreate(['name' => trim((string) $row['supplier'])])->id
                : null;
            $po = PurchaseOrder::create(array_filter([
                'po_no' => $poNo,
                'supplier_id' => $supplierId,
                'ordered_at' => filled($row['ordered_at'] ?? null) ? Carbon::parse($row['ordered_at']) : now(),
                'cny_rate' => $this->number($row, 'cny_rate'),
                'cargo_thb_per_kg' => $this->number($row, 'cargo_thb_per_kg'),
            ], fn ($v) => $v !== null));
        }

        $po->lines()->create([
            'product_variant_id' => $variant->id,
            'qty' => (int) ($this->number($row, 'qty') ?? throw new \RuntimeException('qty is required')),
            'price_cny' => $this->number($row, 'price_cny', 0),
            'weight_g' => ($w = $this->number($row, 'weight_g')) !== null ? (int) $w : $variant->weight_g,
        ]);

        $this->touched[$po->id] = true;
    }

    public function afterImport(): void
    {
        PurchaseOrder::whereIn('id', array_keys($this->touched))->get()->each->recalculateLandedCosts();
    }
}
