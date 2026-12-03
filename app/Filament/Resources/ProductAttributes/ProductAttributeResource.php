<?php

namespace App\Filament\Resources\ProductAttributes;

use App\Filament\Resources\ProductAttributes\Pages\ManageProductAttributes;
use App\Models\ProductAttribute;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Size, Color, … and their values (S, M, L / Red, Blue). */
class ProductAttributeResource extends Resource
{
    protected static ?string $model = ProductAttribute::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Attributes';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->unique(ignoreRecord: true),
                TextInput::make('sort')->integer()->default(0),
                Repeater::make('values')
                    ->relationship()
                    ->orderColumn('sort')
                    ->columnSpanFull()
                    ->table([
                        Repeater\TableColumn::make('Value (e.g. M, Red)'),
                        Repeater\TableColumn::make('SKU code (optional)'),
                    ])
                    ->schema([
                        TextInput::make('value')->required(),
                        TextInput::make('code')->maxLength(20)->placeholder('auto'),
                    ])
                    ->addActionLabel('Add value'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('values'))
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')->weight('bold')->searchable(),
                TextColumn::make('values.value')->label('Values')->badge()->separator(','),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProductAttributes::route('/'),
        ];
    }
}
