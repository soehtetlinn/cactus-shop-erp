<?php

namespace App\Filament\Actions;

use App\Spreadsheets\Sheet;
use App\Spreadsheets\SpreadsheetService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

/** Header actions: Import (xlsx/csv), Export (xlsx/csv) and empty templates. */
class SpreadsheetActions
{
    /** Permission subject each sheet writes to. */
    private const MODELS = [
        'VariantsSheet' => 'ProductVariant',
        'StockAdjustmentsSheet' => 'StockMove',
        'PurchaseLinesSheet' => 'PurchaseOrder',
        'SalesOrdersSheet' => 'SalesOrder',
    ];

    /**
     * @param  class-string<Sheet>  $sheetClass
     * @return array<int, Action|ActionGroup>
     */
    public static function make(string $sheetClass, bool $import = true): array
    {
        $actions = [];
        $subject = self::MODELS[class_basename($sheetClass)] ?? class_basename($sheetClass);

        if ($import) {
            $actions[] = Action::make('import_'.class_basename($sheetClass))
                ->authorize(fn () => (bool) auth()->user()?->can("Create:{$subject}"))
                ->label('Import')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->modalHeading('Import from Excel or CSV')
                ->modalDescription('Use the template (Export ▸ Template) for the right column names. The first row must be the header row.')
                ->schema([
                    FileUpload::make('file')
                        ->label('File (.xlsx or .csv)')
                        ->disk('local')
                        ->directory('imports')
                        ->storeFileNamesIn('original_name')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                        ])
                        ->maxSize(10240)
                        ->required(),
                ])
                ->action(function (array $data) use ($sheetClass) {
                    $disk = Storage::disk('local');
                    $log = app(SpreadsheetService::class)->import(
                        app($sheetClass),
                        $disk->path($data['file']),
                        $data['original_name'] ?? null,
                    );
                    $disk->delete($data['file']);

                    Notification::make()
                        ->title("Imported {$log->rows_imported} rows, skipped {$log->rows_skipped}")
                        ->body($log->message ? nl2br(e(\Illuminate\Support\Str::limit($log->message, 600))) : null)
                        ->{$log->status === 'OK' ? 'success' : ($log->status === 'Partial' ? 'warning' : 'danger')}()
                        ->persistent()
                        ->send();
                });
        }

        $actions[] = ActionGroup::make([
            Action::make('export_xlsx_'.class_basename($sheetClass))
                ->label('Export Excel (.xlsx)')
                ->icon(Heroicon::OutlinedTableCells)
                ->action(fn () => app(SpreadsheetService::class)->export(app($sheetClass), 'xlsx')),
            Action::make('export_csv_'.class_basename($sheetClass))
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedDocumentText)
                ->action(fn () => app(SpreadsheetService::class)->export(app($sheetClass), 'csv')),
            Action::make('template_xlsx_'.class_basename($sheetClass))
                ->label('Template (.xlsx)')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->visible($import)
                ->action(fn () => app(SpreadsheetService::class)->template(app($sheetClass), 'xlsx')),
            Action::make('template_csv_'.class_basename($sheetClass))
                ->label('Template (.csv)')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->visible($import)
                ->action(fn () => app(SpreadsheetService::class)->template(app($sheetClass), 'csv')),
        ])
            ->label('Export')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->button();

        return $actions;
    }
}
