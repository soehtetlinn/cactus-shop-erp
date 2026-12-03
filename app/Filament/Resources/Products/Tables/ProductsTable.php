<?php

namespace App\Filament\Resources\Products\Tables;

use App\Models\StockMove;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount('variants')
                ->addSelect(['on_hand' => StockMove::query()
                    ->join('product_variants', 'product_variants.id', '=', 'stock_moves.product_variant_id')
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->selectRaw('coalesce(sum(stock_moves.qty), 0)')]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->wrap()->weight('bold'),
                TextColumn::make('sku_prefix')->label('SKU prefix')->searchable()->sortable(),
                TextColumn::make('category')->searchable()->sortable()->toggleable(),
                TextColumn::make('variants_count')->label('Variants')->numeric()->sortable(),
                TextColumn::make('on_hand')->label('Total stock')->numeric()->sortable(),
                ToggleColumn::make('active')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Product')),
                TextColumn::make('updated_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('active'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
