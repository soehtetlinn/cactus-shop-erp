<?php

namespace App\Filament\Resources\ProductVariants\Schemas;

use App\Models\ProductAttributeValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProductVariantForm
{
    public static function configure(Schema $schema, bool $withProduct = true): Schema
    {
        return $schema
            ->components(array_values(array_filter([
                $withProduct ? Select::make('product_id')
                    ->label('Product')
                    ->relationship('product', 'name')
                    ->searchable()
                    ->preload()
                    ->required() : null,
                TextInput::make('sku')
                    ->label('SKU')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255)
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state))),
                Select::make('attributeValues')
                    ->label('Attributes (size, colour…)')
                    ->relationship('attributeValues', 'value')
                    ->getOptionLabelFromRecordUsing(fn (ProductAttributeValue $record) => "{$record->attribute?->name}: {$record->value}")
                    ->multiple()
                    ->preload(),
                TextInput::make('variant_label')->label('Label')->helperText('e.g. M / Red (filled automatically when generated)'),
                TextInput::make('cost')->label('Cost (THB, average landed)')->numeric()->minValue(0)->default(0)->prefix('฿'),
                TextInput::make('sell_price')->label('Sell price')->numeric()->minValue(0)->default(0)->prefix('฿'),
                TextInput::make('weight_g')->label('Weight (g)')->integer()->minValue(0),
                TextInput::make('barcode'),
                TextInput::make('reorder_point')->label('Reorder point')->integer()->minValue(0)->default(5),
                Toggle::make('active')->default(true),
            ])));
    }
}
