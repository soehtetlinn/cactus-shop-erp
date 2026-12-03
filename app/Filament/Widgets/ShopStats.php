<?php

namespace App\Filament\Widgets;

use App\Models\ProductVariant;
use App\Reports\ProfitReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

class ShopStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'This month';

    protected function getStats(): array
    {
        $report = app(ProfitReport::class);
        $month = $report->totals(now()->startOfMonth(), now()->endOfMonth());
        $week = $report->totals(now()->subDays(6)->startOfDay(), now()->endOfDay());
        $alerts = ProductVariant::counts();
        $thb = fn (float $v) => Number::currency($v, 'THB', 'th');

        $margin = $month['revenue'] > 0 ? round($month['profit'] / $month['revenue'] * 100, 1) : null;

        return [
            Stat::make('Revenue', $thb($month['revenue']))
                ->description("{$month['orders']} orders shipped / completed")
                ->color('primary'),
            Stat::make('Profit', $thb($month['profit']))
                ->description($margin === null ? 'after fees, COGS, shipping, expenses' : "{$margin}% margin after fees, COGS, expenses")
                ->color($month['profit'] < 0 ? 'danger' : 'success'),
            Stat::make('Last 7 days revenue', $thb($week['revenue']))
                ->description('Profit '.$thb($week['profit'])),
            Stat::make('Units sold', Number::format($month['units']))
                ->description('This month'),
            Stat::make('Stock alerts', $alerts['OUT'] + $alerts['LOW'])
                ->description("{$alerts['OUT']} out of stock · {$alerts['LOW']} low")
                ->color($alerts['OUT'] > 0 ? 'danger' : ($alerts['LOW'] > 0 ? 'warning' : 'success')),
        ];
    }
}
