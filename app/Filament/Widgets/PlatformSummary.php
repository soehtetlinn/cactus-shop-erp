<?php

namespace App\Filament\Widgets;

use App\Reports\ProfitReport;
use Filament\Widgets\Widget;

/** Per-platform revenue, fees, COGS and profit for the current month. */
class PlatformSummary extends Widget
{
    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.platform-summary';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return [
            'rows' => app(ProfitReport::class)->byPlatform(now()->startOfMonth(), now()->endOfMonth()),
            'month' => now()->format('F Y'),
        ];
    }
}
