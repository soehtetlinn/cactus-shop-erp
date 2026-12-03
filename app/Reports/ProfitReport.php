<?php

namespace App\Reports;

use App\Models\SalesOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Profit = revenue − platform fees − seller-paid shipping − cost of goods − expenses.
 * Revenue counts Shipped and Completed orders only (Cancelled / Returned do not count).
 */
class ProfitReport
{
    /**
     * Rows grouped by month and platform.
     *
     * @return array<int, array{month: string, platform: string, orders: int, units: int, revenue: float, fees: float, shipping: float, cogs: float, expenses: float, profit: float}>
     */
    public function byMonthAndPlatform(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = [];
        $blank = fn (string $month, string $platform) => [
            'month' => $month, 'platform' => $platform, 'orders' => 0, 'units' => 0,
            'revenue' => 0.0, 'fees' => 0.0, 'shipping' => 0.0, 'cogs' => 0.0, 'expenses' => 0.0, 'profit' => 0.0,
        ];

        $lines = DB::table('sales_order_lines as l')
            ->join('sales_orders as o', 'o.id', '=', 'l.sales_order_id')
            ->whereIn('o.status', SalesOrder::REVENUE_STATUSES)
            ->whereBetween('o.ordered_at', [$from, $to])
            ->groupByRaw("DATE_FORMAT(o.ordered_at, '%Y-%m'), o.platform")
            ->selectRaw("DATE_FORMAT(o.ordered_at, '%Y-%m') as month, o.platform,
                SUM(l.qty) as units, SUM(l.line_total) as revenue,
                SUM(l.line_total * o.fee_rate) as fees, SUM(l.qty * COALESCE(l.unit_cost, 0)) as cogs")
            ->get();

        foreach ($lines as $r) {
            $key = "{$r->month}|{$r->platform}";
            $rows[$key] ??= $blank($r->month, $r->platform);
            $rows[$key]['units'] = (int) $r->units;
            $rows[$key]['revenue'] = (float) $r->revenue;
            $rows[$key]['fees'] = (float) $r->fees;
            $rows[$key]['cogs'] = (float) $r->cogs;
        }

        $orders = DB::table('sales_orders')
            ->whereIn('status', SalesOrder::REVENUE_STATUSES)
            ->whereBetween('ordered_at', [$from, $to])
            ->groupByRaw("DATE_FORMAT(ordered_at, '%Y-%m'), platform")
            ->selectRaw("DATE_FORMAT(ordered_at, '%Y-%m') as month, platform, COUNT(*) as orders, SUM(shipping_fee) as shipping")
            ->get();

        foreach ($orders as $r) {
            $key = "{$r->month}|{$r->platform}";
            $rows[$key] ??= $blank($r->month, $r->platform);
            $rows[$key]['orders'] = (int) $r->orders;
            $rows[$key]['shipping'] = (float) $r->shipping;
        }

        $expenses = DB::table('expenses')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->groupByRaw("DATE_FORMAT(date, '%Y-%m'), platform")
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as month, platform, SUM(amount) as amount")
            ->get();

        foreach ($expenses as $r) {
            $platform = $r->platform ?: 'General';
            $key = "{$r->month}|{$platform}";
            $rows[$key] ??= $blank($r->month, $platform);
            $rows[$key]['expenses'] = (float) $r->amount;
        }

        foreach ($rows as &$row) {
            $row['profit'] = round($row['revenue'] - $row['fees'] - $row['shipping'] - $row['cogs'] - $row['expenses'], 2);
            foreach (['revenue', 'fees', 'shipping', 'cogs', 'expenses'] as $k) {
                $row[$k] = round($row[$k], 2);
            }
        }
        unset($row);

        uasort($rows, fn ($a, $b) => [$b['month'], $a['platform']] <=> [$a['month'], $b['platform']]);

        return array_values($rows);
    }

    /** Totals of all rows for the period. */
    public function totals(CarbonInterface $from, CarbonInterface $to): array
    {
        $totals = ['orders' => 0, 'units' => 0, 'revenue' => 0.0, 'fees' => 0.0, 'shipping' => 0.0, 'cogs' => 0.0, 'expenses' => 0.0, 'profit' => 0.0];
        foreach ($this->byMonthAndPlatform($from, $to) as $row) {
            foreach ($totals as $k => $v) {
                $totals[$k] += $row[$k];
            }
        }

        return $totals;
    }

    /** Totals per platform (no month split). */
    public function byPlatform(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        foreach ($this->byMonthAndPlatform($from, $to) as $row) {
            $p = $row['platform'];
            $out[$p] ??= ['platform' => $p, 'orders' => 0, 'units' => 0, 'revenue' => 0.0, 'fees' => 0.0, 'shipping' => 0.0, 'cogs' => 0.0, 'expenses' => 0.0, 'profit' => 0.0];
            foreach (['orders', 'units', 'revenue', 'fees', 'shipping', 'cogs', 'expenses', 'profit'] as $k) {
                $out[$p][$k] += $row[$k];
            }
        }
        ksort($out);

        return array_values($out);
    }
}
