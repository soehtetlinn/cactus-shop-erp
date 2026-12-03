<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class SalesOrder extends Model
{
    public const PLATFORMS = ['TikTok' => 'TikTok', 'Shopee' => 'Shopee', 'Lazada' => 'Lazada', 'Manual' => 'Manual'];

    public const STATUSES = ['Open' => 'Open', 'Shipped' => 'Shipped', 'Completed' => 'Completed', 'Cancelled' => 'Cancelled', 'Returned' => 'Returned'];

    public const SOURCES = ['Manual' => 'Manual', 'API' => 'API', 'Import' => 'Import'];

    /** Statuses that count as revenue (goods have left). */
    public const REVENUE_STATUSES = ['Shipped', 'Completed'];

    protected $attributes = ['status' => 'Open', 'source' => 'Manual', 'shipping_fee' => 0];

    protected $fillable = ['platform', 'order_no', 'ordered_at', 'status', 'customer', 'fee_rate', 'shipping_fee', 'source', 'warehouse_id', 'shipped_at', 'note'];

    protected $casts = [
        'ordered_at' => 'datetime',
        'shipped_at' => 'datetime',
        'fee_rate' => 'decimal:4',
        'shipping_fee' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (SalesOrder $order) {
            $order->warehouse_id ??= Warehouse::defaultId();
            if ($order->fee_rate === null || (float) $order->fee_rate == 0.0) {
                $order->fee_rate = Setting::feeFor($order->platform);
            }
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stockMoves()
    {
        return StockMove::where('reference', $this->order_no)
            ->where('source_type', (new SalesOrderLine)->getMorphClass())
            ->whereIn('source_id', $this->lines()->pluck('id'));
    }

    public function getTotalAttribute(): float
    {
        return (float) $this->lines->sum('line_total');
    }

    public function getFeeAmountAttribute(): float
    {
        return round($this->total * (float) $this->fee_rate, 2);
    }

    public function getCogsAttribute(): float
    {
        return (float) $this->lines->sum(fn ($l) => $l->qty * (float) ($l->unit_cost ?? $l->variant?->cost ?? 0));
    }

    public function getProfitAttribute(): float
    {
        return round($this->total - $this->fee_amount - (float) $this->shipping_fee - $this->cogs, 2);
    }

    /** Ship: stock leaves (sale_out moves) and COGS is frozen at the current average cost. */
    public function ship(): void
    {
        if ($this->status !== 'Open') {
            throw new \RuntimeException("Order {$this->order_no} is {$this->status}; only Open orders can be shipped.");
        }
        if (! $this->lines()->exists()) {
            throw new \RuntimeException("Order {$this->order_no} has no lines.");
        }

        DB::transaction(function () {
            foreach ($this->lines()->with('variant')->get() as $line) {
                $line->unit_cost = $line->variant->cost;
                $line->save();

                StockMove::create([
                    'product_variant_id' => $line->product_variant_id,
                    'warehouse_id' => $this->warehouse_id,
                    'qty' => -$line->qty,
                    'type' => 'sale_out',
                    'source_type' => $line->getMorphClass(),
                    'source_id' => $line->id,
                    'reference' => $this->order_no,
                    'unit_cost' => $line->unit_cost,
                ]);
            }

            $this->forceFill(['status' => 'Shipped', 'shipped_at' => now()])->save();
        });
    }

    public function complete(): void
    {
        if ($this->status === 'Open') {
            $this->ship();
        }
        if ($this->status !== 'Shipped') {
            throw new \RuntimeException("Order {$this->order_no} is {$this->status}; cannot complete.");
        }
        $this->forceFill(['status' => 'Completed'])->save();
    }

    /** Cancel. If goods already left, they come back into stock. */
    public function cancel(): void
    {
        $this->reverse('Cancelled');
    }

    /** Customer return: goods come back into stock, revenue no longer counts. */
    public function markReturned(): void
    {
        if (! in_array($this->status, self::REVENUE_STATUSES, true)) {
            throw new \RuntimeException("Order {$this->order_no} is {$this->status}; only shipped/completed orders can be returned.");
        }
        $this->reverse('Returned');
    }

    private function reverse(string $newStatus): void
    {
        if (in_array($this->status, ['Cancelled', 'Returned'], true)) {
            throw new \RuntimeException("Order {$this->order_no} is already {$this->status}.");
        }

        DB::transaction(function () use ($newStatus) {
            if (in_array($this->status, self::REVENUE_STATUSES, true)) {
                foreach ($this->lines as $line) {
                    StockMove::create([
                        'product_variant_id' => $line->product_variant_id,
                        'warehouse_id' => $this->warehouse_id,
                        'qty' => $line->qty,
                        'type' => 'return_in',
                        'source_type' => $line->getMorphClass(),
                        'source_id' => $line->id,
                        'reference' => $this->order_no,
                        'unit_cost' => $line->unit_cost,
                        'note' => $newStatus,
                    ]);
                }
            }

            $this->forceFill(['status' => $newStatus])->save();
        });
    }
}
