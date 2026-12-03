<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ProductVariants\Tables\ProductVariantsTable;
use App\Models\ProductVariant;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/** Variants at or below their reorder point: what to buy next. */
class LowStockVariants extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Low stock — reorder these';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => ProductVariant::query()->with('product')->withOnHand()->lowStock())
            ->defaultSort('on_hand')
            ->paginated([10, 25])
            ->emptyStateHeading('All variants are above their reorder point')
            ->columns([
                TextColumn::make('sku')->label('SKU')->weight('bold')->searchable(),
                TextColumn::make('product.name')->label('Product')->wrap(),
                TextColumn::make('variant_label')->label('Variant'),
                TextColumn::make('on_hand')->label('On hand')->numeric()->sortable()
                    ->color(fn (int $state) => $state <= 0 ? 'danger' : 'warning')->weight('bold'),
                TextColumn::make('reorder_point')->label('Reorder at')->numeric(),
                TextColumn::make('cost')->money('THB'),
            ])
            ->recordActions([
                ProductVariantsTable::adjustAction(),
            ]);
    }
}
