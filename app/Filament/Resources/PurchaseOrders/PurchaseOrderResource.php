<?php

namespace App\Filament\Resources\PurchaseOrders;

use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Schemas\PurchaseOrderForm;
use App\Filament\Resources\PurchaseOrders\Tables\PurchaseOrdersTable;
use App\Models\PurchaseOrder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Purchasing';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'po_no';

    public static function form(Schema $schema): Schema
    {
        return PurchaseOrderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PurchaseOrdersTable::configure($table);
    }

    /** "Receive" books the goods into stock (purchase_in moves) at landed cost. */
    public static function receiveAction(): Action
    {
        return Action::make('receive')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:PurchaseOrder'))
            ->label('Receive')
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->color('success')
            ->visible(fn (PurchaseOrder $record) => in_array($record->status, ['Draft', 'Ordered'], true))
            ->requiresConfirmation()
            ->modalHeading(fn (PurchaseOrder $record) => "Receive {$record->po_no}?")
            ->modalDescription('All lines are added to stock at their landed cost, and each variant\'s average cost is updated. This cannot be undone (use a stock adjustment to correct).')
            ->action(function (PurchaseOrder $record) {
                try {
                    $record->receive();
                    Notification::make()->title("{$record->po_no} received into stock")->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
