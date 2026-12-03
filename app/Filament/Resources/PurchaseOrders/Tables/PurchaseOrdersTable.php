<?php

namespace App\Filament\Resources\PurchaseOrders\Tables;

use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchaseOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'lines'])->withSum('lines as units', 'qty'))
            ->defaultSort('ordered_at', 'desc')
            ->columns([
                TextColumn::make('po_no')->label('PO no.')->searchable()->sortable()->weight('bold'),
                TextColumn::make('ordered_at')->label('Date')->date()->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable()->wrap(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Received' => 'success',
                        'Ordered' => 'info',
                        'Cancelled' => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('units')->label('Units')->numeric(),
                TextColumn::make('total_cny')->label('Goods CNY')->state(fn (PurchaseOrder $record) => $record->totalCny())->numeric(2)->prefix('¥'),
                TextColumn::make('total_thb')->label('Landed THB')->state(fn (PurchaseOrder $record) => $record->totalLandedThb())->money('THB'),
                TextColumn::make('cny_rate')->label('Rate')->numeric(2)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('received_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(PurchaseOrder::STATUSES),
                SelectFilter::make('supplier')->relationship('supplier', 'name'),
            ])
            ->recordActions([
                PurchaseOrderResource::receiveAction(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->action(fn ($records) => $records->reject(fn (PurchaseOrder $po) => $po->status === 'Received')->each->delete()),
                ]),
            ]);
    }
}
