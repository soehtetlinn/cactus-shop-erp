<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class PurchaseOrder extends Model
{
    public const STATUSES = ['Draft' => 'Draft', 'Ordered' => 'Ordered', 'Received' => 'Received', 'Cancelled' => 'Cancelled'];

    protected $attributes = ['status' => 'Draft', 'other_cost_thb' => 0];

    protected $fillable = ['po_no', 'supplier_id', 'warehouse_id', 'ordered_at', 'status', 'cny_rate', 'cargo_thb_per_kg', 'other_cost_thb', 'received_at', 'note'];

    protected $casts = [
        'ordered_at' => 'date',
        'received_at' => 'datetime',
        'cny_rate' => 'decimal:4',
        'cargo_thb_per_kg' => 'decimal:2',
        'other_cost_thb' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (PurchaseOrder $po) {
            $po->warehouse_id ??= Warehouse::defaultId();
            $po->cny_rate ??= (float) Setting::get('cny_rate', 5.3);
            $po->cargo_thb_per_kg ??= (float) Setting::get('cargo_thb_per_kg', 15);
            $po->po_no ??= static::nextNumber();
        });
    }

    public static function nextNumber(): string
    {
        $prefix = 'PO'.now()->format('ym').'-';
        $last = static::where('po_no', 'like', $prefix.'%')->orderByDesc('po_no')->value('po_no');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /**
     * Landed cost per unit (THB) = price_cny × rate + weight_kg × cargo/kg + share of other costs (by qty).
     */
    public function recalculateLandedCosts(): void
    {
        $this->loadMissing('lines.variant');
        $units = max(1, (int) $this->lines->sum('qty'));
        $otherPerUnit = (float) $this->other_cost_thb / $units;

        foreach ($this->lines as $line) {
            $weightG = $line->weight_g ?? $line->variant?->weight_g ?? 0;
            $landed = (float) $line->price_cny * (float) $this->cny_rate
                + ($weightG / 1000) * (float) $this->cargo_thb_per_kg
                + $otherPerUnit;
            $line->landed_unit_cost = round($landed, 2);
            $line->saveQuietly();
        }
    }

    public function totalCny(): float
    {
        return (float) $this->lines->sum(fn ($l) => $l->qty * (float) $l->price_cny);
    }

    public function totalLandedThb(): float
    {
        return (float) $this->lines->sum(fn ($l) => $l->qty * (float) $l->landed_unit_cost);
    }

    public function canReceive(): bool
    {
        return in_array($this->status, ['Draft', 'Ordered'], true) && $this->lines()->exists();
    }

    /**
     * Receive the goods: one purchase_in stock move per line and the variant's
     * average cost updated with the landed cost.
     */
    public function receive(): void
    {
        if (! $this->canReceive()) {
            throw new \RuntimeException("PO {$this->po_no} cannot be received (status {$this->status}).");
        }

        DB::transaction(function () {
            $this->recalculateLandedCosts();
            $this->load('lines.variant');

            foreach ($this->lines as $line) {
                $variant = $line->variant;
                $onHand = max(0, $variant->on_hand);
                $newQty = $onHand + $line->qty;
                $variant->cost = $newQty > 0
                    ? round(($onHand * (float) $variant->cost + $line->qty * (float) $line->landed_unit_cost) / $newQty, 2)
                    : $line->landed_unit_cost;
                $variant->save();

                StockMove::create([
                    'product_variant_id' => $variant->id,
                    'warehouse_id' => $this->warehouse_id,
                    'qty' => $line->qty,
                    'type' => 'purchase_in',
                    'source_type' => $line->getMorphClass(),
                    'source_id' => $line->id,
                    'reference' => $this->po_no,
                    'unit_cost' => $line->landed_unit_cost,
                ]);
            }

            $this->forceFill(['status' => 'Received', 'received_at' => now()])->save();
        });
    }
}
