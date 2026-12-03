<?php

namespace App\Filament\Resources\Listings\Schemas;

use App\Models\Listing;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ListingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Listing')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('sku')->label('Base SKU')->required()->helperText('Becomes the product\'s SKU prefix'),
                        Select::make('status')->options(Listing::STATUSES)->default('Draft')->required(),
                        TextInput::make('category_guess')->label('Category'),
                        TextInput::make('title_th')->label('Title (Thai)')->maxLength(255)->columnSpan(2),
                        TextInput::make('photo_path')->label('Photo link / path'),
                        TextInput::make('title_en')->label('Title (English)')->maxLength(255)->columnSpan(2),
                        TextInput::make('supplier_link')->label('Supplier link (1688)')->url(),
                        Textarea::make('description_th')->label('Description (Thai)')->rows(5)->columnSpanFull(),
                        Textarea::make('hashtags')->rows(2)->columnSpan(2),
                        TextInput::make('package_cm')->label('Package (cm)')->placeholder('20x15x10'),
                    ]),
                Section::make('Cost, stock and prices')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('cost')->numeric()->prefix('฿'),
                        TextInput::make('stock')->label('Opening stock')->integer(),
                        TextInput::make('weight_g')->label('Weight (g)')->integer(),
                        TextInput::make('price_tiktok')->label('TikTok price')->numeric()->prefix('฿'),
                        TextInput::make('price_shopee')->label('Shopee price')->numeric()->prefix('฿'),
                        TextInput::make('price_lazada')->label('Lazada price')->numeric()->prefix('฿'),
                    ]),
                Section::make('Variants')
                    ->description('Optional. If empty, approving creates one variant with the base SKU.')
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        Repeater::make('variants')
                            ->hiddenLabel()
                            ->table([
                                Repeater\TableColumn::make('SKU'),
                                Repeater\TableColumn::make('Label (M / Red)'),
                                Repeater\TableColumn::make('Cost ฿'),
                                Repeater\TableColumn::make('Price ฿'),
                                Repeater\TableColumn::make('Stock'),
                                Repeater\TableColumn::make('Weight g'),
                            ])
                            ->schema([
                                TextInput::make('sku')->required(),
                                TextInput::make('label'),
                                TextInput::make('cost')->numeric(),
                                TextInput::make('price')->numeric(),
                                TextInput::make('stock')->integer(),
                                TextInput::make('weight_g')->integer(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Add variant'),
                        KeyValue::make('product_attributes')->label('Attributes (material, style…)'),
                    ]),
                Section::make('Content and checks')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        Textarea::make('video_script')->rows(5),
                        Textarea::make('check_notes')->label('Things to double-check')->rows(5),
                    ]),
            ]);
    }
}
