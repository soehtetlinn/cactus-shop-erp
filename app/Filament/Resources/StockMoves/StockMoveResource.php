<?php

namespace App\Filament\Resources\StockMoves;

use App\Filament\Resources\StockMoves\Pages\ManageStockMoves;
use App\Models\ProductVariant;
use App\Models\StockMove;
use App\Models\Warehouse;
use BackedEnum;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The stock ledger. Read-only except for manual adjustments: purchase / sale moves
 * are created by Receive and Ship, so history stays correct.
 */
class StockMoveResource extends Resource
{
    protected static ?string $model = StockMove::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Stock moves';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('product_variant_id')
                    ->label('Variant')
                    ->relationship('variant', 'sku')
                    ->getOptionLabelFromRecordUsing(fn (ProductVariant $record) => $record->display_name)
                    ->searchable(['sku', 'variant_label'])
                    ->required(),
                Select::make('warehouse_id')
                    ->relationship('warehouse', 'name')
                    ->default(fn () => Warehouse::defaultId())
                    ->required(),
                TextInput::make('qty')->label('Quantity (+ in / − out)')->integer()->required(),
                Select::make('type')->options(['adjustment' => 'Adjustment'])->default('adjustment')->required(),
                TextInput::make('reference')->default('Adjustment'),
                DateTimePicker::make('moved_at')->default(now())->required(),
                TextInput::make('note')->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['variant.product', 'warehouse']))
            ->defaultSort('moved_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('moved_at')->label('Date')->dateTime('Y-m-d H:i')->sortable(),
                TextColumn::make('variant.sku')->label('SKU')->searchable()->weight('bold'),
                TextColumn::make('variant.product.name')->label('Product')->limit(30)->toggleable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => StockMove::TYPES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'purchase_in' => 'success',
                        'sale_out' => 'info',
                        'return_in' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('qty')
                    ->numeric()
                    ->weight('bold')
                    ->color(fn (int $state) => $state < 0 ? 'danger' : 'success')
                    ->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state),
                TextColumn::make('unit_cost')->label('Unit cost')->money('THB')->toggleable(),
                TextColumn::make('reference')->searchable(),
                TextColumn::make('warehouse.code')->label('WH')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('note')->limit(30)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(StockMove::TYPES),
                SelectFilter::make('warehouse')->relationship('warehouse', 'name'),
            ]);
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStockMoves::route('/'),
        ];
    }
}
