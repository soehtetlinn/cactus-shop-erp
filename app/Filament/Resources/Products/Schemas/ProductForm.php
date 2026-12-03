<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('sku_prefix')
                    ->label('SKU prefix')
                    ->helperText('Base for generated variant SKUs, e.g. TSH → TSH-M-RED')
                    ->unique(ignoreRecord: true)
                    ->maxLength(40)
                    ->dehydrateStateUsing(fn (?string $state) => $state ? strtoupper(trim($state)) : null),
                TextInput::make('category')->maxLength(255),
                TextInput::make('image_path')->label('Photo link / path')->maxLength(255),
                Textarea::make('description')->rows(3)->columnSpanFull(),
                Toggle::make('active')->default(true),
            ]);
    }
}
