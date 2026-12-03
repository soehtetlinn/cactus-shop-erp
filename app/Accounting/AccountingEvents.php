<?php

namespace App\Accounting;

use App\Models\Expense;
use App\Models\Payout;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMove;

/** Wires model events to the AutoPoster. */
class AccountingEvents
{
    public static function register(): void
    {
        $poster = fn () => app(AutoPoster::class);

        PurchaseOrder::updated(function (PurchaseOrder $po) use ($poster) {
            if ($po->wasChanged('status') && $po->status === 'Received') {
                $poster()->purchaseReceived($po);
            }
        });

        SalesOrder::updated(function (SalesOrder $order) use ($poster) {
            if (! $order->wasChanged('status')) {
                return;
            }
            $from = $order->getOriginal('status');
            if ($from === 'Open' && in_array($order->status, SalesOrder::REVENUE_STATUSES, true)) {
                $poster()->orderShipped($order);
            } elseif (in_array($order->status, ['Cancelled', 'Returned'], true) && in_array($from, SalesOrder::REVENUE_STATUSES, true)) {
                $poster()->orderReversed($order);
            }
        });

        Expense::saved(function (Expense $expense) use ($poster) {
            if ($expense->wasRecentlyCreated || $expense->wasChanged(['amount', 'category', 'date'])) {
                $poster()->expenseSaved($expense);
            }
        });
        Expense::deleted(fn (Expense $e) => $poster()->sourceDeleted($e, 'expense'));

        Payout::created(fn (Payout $p) => $poster()->payoutRecorded($p));
        Payout::deleted(fn (Payout $p) => $poster()->sourceDeleted($p, 'payout'));

        StockMove::created(function (StockMove $move) use ($poster) {
            if ($move->type === 'adjustment') {
                $poster()->stockAdjusted($move);
            }
        });
    }
}
