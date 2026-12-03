<?php

namespace App\Filament\Pages;

use App\Reports\ProfitReport as Report;
use App\Spreadsheets\SpreadsheetService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use UnitEnum;

/** Profit by month and platform: revenue − fees − shipping − COGS − expenses. */
class ProfitReport extends Page
{
    protected string $view = 'filament.pages.profit-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Profit report';

    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->endOfMonth()->toDateString();
    }

    protected function range(): array
    {
        $from = rescue(fn () => Carbon::parse($this->from)->startOfDay(), now()->startOfYear(), false);
        $to = rescue(fn () => Carbon::parse($this->to)->endOfDay(), now()->endOfMonth(), false);

        return [$from, $to];
    }

    protected function getViewData(): array
    {
        [$from, $to] = $this->range();
        $report = app(Report::class);

        return [
            'rows' => $report->byMonthAndPlatform($from, $to),
            'byPlatform' => $report->byPlatform($from, $to),
            'totals' => $report->totals($from, $to),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function () {
                    [$from, $to] = $this->range();
                    $rows = app(Report::class)->byMonthAndPlatform($from, $to);
                    $path = storage_path('app/private/exports/profit-'.uniqid().'.xlsx');
                    @mkdir(dirname($path), 0775, true);
                    $writer = new Writer;
                    $writer->openToFile($path);
                    $writer->addRow(Row::fromValues(['month', 'platform', 'orders', 'units', 'revenue', 'fees', 'shipping', 'cogs', 'expenses', 'profit']));
                    foreach ($rows as $r) {
                        $writer->addRow(Row::fromValues(array_values($r)));
                    }
                    $writer->close();

                    return response()->download($path, "profit-{$from->toDateString()}-to-{$to->toDateString()}.xlsx")->deleteFileAfterSend();
                }),
        ];
    }
}
