<?php

namespace App\Filament\Resources\SalesOrders\Pages;

use App\Filament\Actions\SpreadsheetActions;
use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Spreadsheets\SalesOrdersSheet;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSalesOrders extends ListRecords
{
    protected static string $resource = SalesOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...SpreadsheetActions::make(SalesOrdersSheet::class),
            CreateAction::make(),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'open' => Tab::make('To ship')->modifyQueryUsing(fn (Builder $q) => $q->where('status', 'Open')),
            'done' => Tab::make('Shipped / completed')->modifyQueryUsing(fn (Builder $q) => $q->whereIn('status', ['Shipped', 'Completed'])),
            'problems' => Tab::make('Cancelled / returned')->modifyQueryUsing(fn (Builder $q) => $q->whereIn('status', ['Cancelled', 'Returned'])),
        ];
    }
}
