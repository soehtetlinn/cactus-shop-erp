<?php

namespace App\Filament\Resources\SourcingCandidates;

use App\Filament\Resources\SourcingCandidates\Pages\ManageSourcingCandidates;
use App\Models\SourcingCandidate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Phase B hook: 1688 offers matched from a product photo (Apify image search).
 * Filled automatically later; editable by hand for now.
 */
class SourcingCandidateResource extends Resource
{
    protected static ?string $model = SourcingCandidate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlassCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Purchasing';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = '1688 matches';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('listing_id')->relationship('listing', 'sku')->searchable()->preload(),
                Select::make('product_id')->relationship('product', 'name')->searchable()->preload(),
                TextInput::make('offer_id')->label('1688 offer id'),
                TextInput::make('url')->url(),
                TextInput::make('title')->columnSpanFull(),
                TextInput::make('price_cny')->numeric()->prefix('¥'),
                TextInput::make('sold')->integer(),
                TextInput::make('shop'),
                TextInput::make('photo_path'),
                Toggle::make('chosen'),
                KeyValue::make('raw_skus')->label('Raw SKU data')->columnSpanFull()->disabled(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->wrap()->limit(60)->url(fn ($record) => $record->url, shouldOpenInNewTab: true),
                TextColumn::make('price_cny')->label('Price')->prefix('¥')->numeric(2)->sortable(),
                TextColumn::make('sold')->numeric()->sortable(),
                TextColumn::make('shop')->searchable(),
                TextColumn::make('listing.sku')->label('Listing'),
                ToggleColumn::make('chosen')
                    ->disabled(fn () => ! auth()->user()?->can('Update:SourcingCandidate')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSourcingCandidates::route('/'),
        ];
    }
}
