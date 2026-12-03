<?php

namespace App\Filament\Resources\SalesOrders;

use App\Filament\Resources\SalesOrders\Pages\CreateSalesOrder;
use App\Filament\Resources\SalesOrders\Pages\EditSalesOrder;
use App\Filament\Resources\SalesOrders\Pages\ListSalesOrders;
use App\Filament\Resources\SalesOrders\Schemas\SalesOrderForm;
use App\Filament\Resources\SalesOrders\Tables\SalesOrdersTable;
use App\Models\SalesOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class SalesOrderResource extends Resource
{
    protected static ?string $model = SalesOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'order_no';

    public static function getNavigationBadge(): ?string
    {
        $open = SalesOrder::where('status', 'Open')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Open orders waiting to ship';
    }

    public static function form(Schema $schema): Schema
    {
        return SalesOrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesOrdersTable::configure($table);
    }

    /** Ship / Complete / Cancel / Return, each with the stock effect explained. */
    public static function workflowActions(): ActionGroup
    {
        $run = function (SalesOrder $record, string $method, string $done) {
            try {
                $record->{$method}();
                Notification::make()->title("{$record->order_no}: {$done}")->success()->send();
            } catch (\RuntimeException $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
            }
        };

        return ActionGroup::make([
            Action::make('ship')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:SalesOrder'))
                ->label('Ship (stock out)')
                ->icon(Heroicon::OutlinedTruck)
                ->color('info')
                ->visible(fn (SalesOrder $record) => $record->status === 'Open')
                ->requiresConfirmation()
                ->modalDescription('Stock leaves the warehouse and the cost of goods is fixed at today\'s average cost.')
                ->action(fn (SalesOrder $record) => $run($record, 'ship', 'shipped')),
            Action::make('complete')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:SalesOrder'))
                ->label('Mark completed')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (SalesOrder $record) => in_array($record->status, ['Open', 'Shipped'], true))
                ->requiresConfirmation()
                ->modalDescription('Open orders are shipped first (stock out), then completed.')
                ->action(fn (SalesOrder $record) => $run($record, 'complete', 'completed')),
            Action::make('cancel')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:SalesOrder'))
                ->label('Cancel')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->visible(fn (SalesOrder $record) => in_array($record->status, ['Open', 'Shipped', 'Completed'], true))
                ->requiresConfirmation()
                ->modalDescription('If the goods already left, they are booked back into stock. Revenue no longer counts.')
                ->action(fn (SalesOrder $record) => $run($record, 'cancel', 'cancelled')),
            Action::make('return')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:SalesOrder'))
                ->label('Customer return')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->visible(fn (SalesOrder $record) => in_array($record->status, ['Shipped', 'Completed'], true))
                ->requiresConfirmation()
                ->modalDescription('Goods come back into stock and the order no longer counts as revenue.')
                ->action(fn (SalesOrder $record) => $run($record, 'markReturned', 'returned')),
        ])
            ->label('Status')
            ->icon(Heroicon::OutlinedArrowPath)
            ->button()
            ->color('gray');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesOrders::route('/'),
            'create' => CreateSalesOrder::route('/create'),
            'edit' => EditSalesOrder::route('/{record}/edit'),
        ];
    }
}
