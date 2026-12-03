<?php

namespace App\Filament\Resources\ProductVariants\Pages;

use App\Filament\Actions\SpreadsheetActions;
use App\Filament\Resources\ProductVariants\ProductVariantResource;
use App\Spreadsheets\VariantsSheet;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProductVariants extends ListRecords
{
    protected static string $resource = ProductVariantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SpreadsheetActions::make(VariantsSheet::class),
            CreateAction::make(),
        ];
    }
}
