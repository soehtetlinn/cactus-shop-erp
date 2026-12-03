<?php

namespace App\Filament\Resources\Listings\Tables;

use App\Filament\Resources\Listings\ListingResource;
use App\Models\Listing;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ListingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Created')->date()->sortable(),
                TextColumn::make('sku')->label('SKU')->searchable()->weight('bold'),
                TextColumn::make('title_th')->label('Title (Thai)')->searchable()->wrap()->limit(60),
                TextInputColumn::make('cost')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Listing'))->label('Cost ฿')->type('number')->rules(['nullable', 'numeric', 'min:0']),
                TextInputColumn::make('price_tiktok')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Listing'))->label('TikTok ฿')->type('number')->rules(['nullable', 'numeric', 'min:0']),
                TextInputColumn::make('price_shopee')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Listing'))->label('Shopee ฿')->type('number')->rules(['nullable', 'numeric', 'min:0'])->toggleable(),
                TextInputColumn::make('price_lazada')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Listing'))->label('Lazada ฿')->type('number')->rules(['nullable', 'numeric', 'min:0'])->toggleable(),
                TextColumn::make('variants')
                    ->label('Variants')
                    ->state(fn (Listing $record) => count($record->variants ?? []))
                    ->numeric(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Approved' => 'success',
                        'Error' => 'danger',
                        default => 'warning',
                    }),
                IconColumn::make('approved')->boolean(),
                TextColumn::make('product.name')->label('Product')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(Listing::STATUSES),
            ])
            ->recordActions([
                ListingResource::approveAction(),
                ListingResource::find1688Action(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
