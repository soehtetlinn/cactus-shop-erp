<?php

namespace App\Filament\Resources\ProductVariants\Tables;

use App\Models\ProductVariant;
use App\Models\StockMove;
use App\Models\Warehouse;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Excel-like variant grid: cost, price, weight and reorder point are edited right in
 * the table; stock comes from the ledger.
 */
class ProductVariantsTable
{
    public static function configure(Table $table, bool $withProduct = true): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withOnHand())
            ->defaultSort('sku')
            ->striped()
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->columns(array_values(array_filter([
                TextColumn::make('sku')->label('SKU')->searchable()->sortable()->copyable()->weight('bold'),
                $withProduct ? TextColumn::make('product.name')->label('Product')->searchable()->sortable()->wrap() : null,
                TextColumn::make('variant_label')->label('Variant')->searchable(),
                TextInputColumn::make('cost')
                    ->disabled(fn () => ! auth()->user()?->can('Update:ProductVariant'))->label('Cost ฿')->type('number')->rules(['numeric', 'min:0'])->sortable(),
                TextInputColumn::make('sell_price')
                    ->disabled(fn () => ! auth()->user()?->can('Update:ProductVariant'))->label('Price ฿')->type('number')->rules(['numeric', 'min:0'])->sortable(),
                TextColumn::make('margin')
                    ->label('Margin')
                    ->state(fn (ProductVariant $record): ?float => (float) $record->sell_price > 0
                        ? round((1 - (float) $record->cost / (float) $record->sell_price) * 100, 1)
                        : null)
                    ->suffix('%')
                    ->color(fn (?float $state) => $state === null ? 'gray' : ($state < 30 ? 'danger' : 'success')),
                TextColumn::make('on_hand')->label('On hand')->numeric()->sortable()->weight('bold'),
                TextColumn::make('stock_status')
                    ->label('Status')
                    ->state(fn (ProductVariant $record): string => $record->stock_status)
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'OUT' => 'danger',
                        'LOW' => 'warning',
                        default => 'success',
                    }),
                TextInputColumn::make('reorder_point')
                    ->disabled(fn () => ! auth()->user()?->can('Update:ProductVariant'))->label('Reorder at')->type('number')->rules(['integer', 'min:0'])->toggleable(),
                TextInputColumn::make('weight_g')
                    ->disabled(fn () => ! auth()->user()?->can('Update:ProductVariant'))->label('Weight g')->type('number')->rules(['nullable', 'integer', 'min:0'])->toggleable(),
                TextColumn::make('stock_value')
                    ->label('Stock value')
                    ->state(fn (ProductVariant $record): float => $record->stock_value)
                    ->money('THB')
                    ->toggleable(),
                TextColumn::make('barcode')->searchable()->toggleable(isToggledHiddenByDefault: true),
                ToggleColumn::make('active')
                    ->disabled(fn () => ! auth()->user()?->can('Update:ProductVariant'))->toggleable(),
            ])))
            ->filters([
                Filter::make('low_stock')
                    ->label('Low / out of stock only')
                    ->query(fn (Builder $query) => $query->lowStock()),
                TernaryFilter::make('active'),
            ])
            ->recordActions([
                self::adjustAction(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('setPrice')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:ProductVariant'))
                        ->label('Set price / cost')
                        ->icon(Heroicon::OutlinedCurrencyDollar)
                        ->schema([
                            TextInput::make('sell_price')->label('Sell price (blank = keep)')->numeric(),
                            TextInput::make('cost')->label('Cost (blank = keep)')->numeric(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $changes = array_filter(['sell_price' => $data['sell_price'] ?? null, 'cost' => $data['cost'] ?? null], fn ($v) => filled($v));
                            $records->each->update($changes);
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deactivate')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:ProductVariant'))
                        ->label('Deactivate')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->action(fn (Collection $records) => $records->each->update(['active' => false]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /** Quick stock correction: add/remove, or enter the counted quantity. */
    public static function adjustAction(): Action
    {
        return Action::make('adjustStock')
            ->authorize(fn () => (bool) auth()->user()?->can('Create:StockMove'))
            ->label('Adjust')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->modalHeading(fn (ProductVariant $record) => "Adjust stock: {$record->sku} (now {$record->on_hand})")
            ->schema([
                Radio::make('mode')
                    ->options(['count' => 'I counted the real stock', 'delta' => 'Add / remove a quantity'])
                    ->default('count')
                    ->live()
                    ->required(),
                TextInput::make('qty')
                    ->label(fn ($get) => $get('mode') === 'delta' ? 'Quantity (+5 or -2)' : 'Counted quantity')
                    ->integer()
                    ->required(),
                TextInput::make('note'),
            ])
            ->action(function (ProductVariant $record, array $data) {
                $qty = $data['mode'] === 'count' ? (int) $data['qty'] - $record->on_hand : (int) $data['qty'];
                if ($qty === 0) {
                    Notification::make()->title('No change')->send();

                    return;
                }
                StockMove::create([
                    'product_variant_id' => $record->id,
                    'warehouse_id' => Warehouse::defaultId(),
                    'qty' => $qty,
                    'type' => 'adjustment',
                    'reference' => $data['mode'] === 'count' ? 'Stock count' : 'Adjustment',
                    'unit_cost' => $record->cost,
                    'note' => $data['note'] ?? null,
                ]);
                Notification::make()->title(($qty > 0 ? '+' : '')."{$qty} booked for {$record->sku}")->success()->send();
            });
    }
}
