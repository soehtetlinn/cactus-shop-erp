<?php

namespace App\Filament\Pages;

use App\Accounting\Reports;
use App\Models\Account;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use UnitEnum;

/** General ledger, trial balance, profit & loss and balance sheet with Excel / PDF export. */
class AccountingReports extends Page
{
    protected string $view = 'filament.pages.accounting-reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Accounting reports';

    public string $report = 'profit_loss';

    public string $from = '';

    public string $to = '';

    public ?int $accountId = null;

    public function mount(): void
    {
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->toDateString();
    }

    private function dates(): array
    {
        $from = rescue(fn () => Carbon::parse($this->from)->toDateString(), null, false);
        $to = rescue(fn () => Carbon::parse($this->to)->toDateString(), now()->toDateString(), false);

        return [$from, $to];
    }

    private function data(): array
    {
        [$from, $to] = $this->dates();
        $r = app(Reports::class);

        return match ($this->report) {
            'trial_balance' => $r->trialBalance($from, $to),
            'balance_sheet' => $r->balanceSheet($to),
            'general_ledger' => ['accounts' => $r->generalLedger($from, $to, $this->accountId)],
            default => $r->profitAndLoss($from, $to),
        };
    }

    protected function getViewData(): array
    {
        [$from, $to] = $this->dates();

        return [
            'types' => Reports::TYPES,
            'accounts' => Account::orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]),
            'data' => $this->data(),
            'fromDate' => $from,
            'toDate' => $to,
        ];
    }

    private function fileName(string $ext): string
    {
        [$from, $to] = $this->dates();

        return str_replace('_', '-', $this->report).'-'.($this->report === 'balance_sheet' ? $to : ($from ?? 'start').'-to-'.$to).'.'.$ext;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('excel')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->action(function () {
                    [$from, $to] = $this->dates();
                    $path = storage_path('app/private/exports/'.uniqid('acc-').'.xlsx');
                    @mkdir(dirname($path), 0775, true);
                    $writer = new Writer;
                    $writer->openToFile($path);
                    foreach (app(Reports::class)->rows($this->report, $from, $to) as $row) {
                        $writer->addRow(Row::fromValues(array_values($row)));
                    }
                    $writer->close();

                    return response()->download($path, $this->fileName('xlsx'))->deleteFileAfterSend();
                }),
            Action::make('pdf')
                ->label('Export PDF')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->action(function () {
                    [$from, $to] = $this->dates();
                    $pdf = Pdf::loadView('pdf.accounting-report', [
                        'title' => Reports::TYPES[$this->report] ?? 'Report',
                        'report' => $this->report,
                        'data' => $this->data(),
                        'fromDate' => $from,
                        'toDate' => $to,
                        'shop' => config('app.name'),
                    ])->setPaper('a4', $this->report === 'general_ledger' ? 'landscape' : 'portrait');

                    return response()->streamDownload(fn () => print ($pdf->output()), $this->fileName('pdf'));
                }),
        ];
    }
}
