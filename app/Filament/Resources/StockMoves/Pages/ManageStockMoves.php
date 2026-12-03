<?php

namespace App\Filament\Resources\StockMoves\Pages;

use App\Filament\Actions\SpreadsheetActions;
use App\Filament\Resources\StockMoves\StockMoveResource;
use App\Spreadsheets\StockAdjustmentsSheet;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageStockMoves extends ManageRecords
{
    protected static string $resource = StockMoveResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SpreadsheetActions::make(StockAdjustmentsSheet::class),
            CreateAction::make()->label('New adjustment'),
        ];
    }
}
