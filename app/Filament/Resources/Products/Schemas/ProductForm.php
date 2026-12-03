<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Product;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make()->persistTabInQueryString()->tabs([
                    Tab::make('Product')->columns(2)->schema([
                        TextInput::make('name')->label('Name (Thai)')->required()->maxLength(255),
                        TextInput::make('sku_prefix')
                            ->label('SKU prefix')
                            ->helperText('Base for generated variant SKUs, e.g. TSH → TSH-M-RED')
                            ->unique(ignoreRecord: true)
                            ->maxLength(40)
                            ->dehydrateStateUsing(fn (?string $state) => $state ? strtoupper(trim($state)) : null),
                        TextInput::make('category')->maxLength(255),
                        TextInput::make('image_path')->label('Main photo link / path')->maxLength(255),
                        Textarea::make('description')->label('Description (Thai)')->rows(4)->columnSpanFull(),
                        Toggle::make('active')->default(true),
                    ]),
                    Tab::make('Website')->columns(2)->schema([
                        Toggle::make('published')->label('Show on website & catalog')->columnSpanFull(),
                        TextInput::make('slug')->helperText('URL part, e.g. cactus-tshirt. Filled automatically when published.')
                            ->unique(ignoreRecord: true)->alphaDash()->maxLength(120),
                        TextInput::make('badge')->placeholder('New / Hot / -20%')->maxLength(40),
                        TextInput::make('name_en')->label('Name (English)')->maxLength(255),
                        TextInput::make('name_my')->label('Name (Burmese)')->maxLength(255),
                        Textarea::make('description_en')->label('Description (English)')->rows(3),
                        Textarea::make('description_my')->label('Description (Burmese)')->rows(3),
                        TextInput::make('compare_at_price')->label('Compare-at price (฿)')->numeric()->helperText('Old price shown crossed out'),
                        TextInput::make('sort')->numeric()->default(0)->helperText('Lower shows first'),
                        FileUpload::make('photos')->label('Gallery photos')->multiple()->reorderable()->image()
                            ->disk('public')->directory('products')->maxFiles(10)->columnSpanFull(),
                        TextInput::make('url_tiktok')->label('TikTok Shop link')->url(),
                        TextInput::make('url_shopee')->label('Shopee link')->url(),
                        TextInput::make('url_lazada')->label('Lazada link')->url(),
                    ]),
                    Tab::make('SEO')->columns(2)->schema([
                        TextInput::make('focus_keyword')->helperText('The main search phrase customers use'),
                        TextInput::make('seo_title')->maxLength(70)->helperText('20–70 characters. Empty = product name.'),
                        Textarea::make('seo_description')->maxLength(320)->rows(2)->columnSpanFull()->helperText('70–160 characters, shown in Google results.'),
                        Placeholder::make('seo_score')->label('SEO check')->columnSpanFull()
                            ->content(function (?Product $record) {
                                if (! $record) {
                                    return 'Save the product first.';
                                }
                                $r = $record->seoReport();
                                $rows = collect($r['checks'])->map(fn ($ok, $label) => ($ok ? '✅ ' : '⬜ ').e($label))->implode('<br>');

                                return new HtmlString("<strong>Score {$r['score']}/100</strong><br>{$rows}");
                            }),
                    ]),
                ]),
            ]);
    }
}
