<?php

namespace App\Filament\Resources\Keywords;

use App\Filament\Resources\Keywords\Pages\ManageKeywords;
use App\Models\Keyword;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class KeywordResource extends Resource
{
    protected static ?string $model = Keyword::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Marketing';

    protected static ?int $navigationSort = 1;

    public const LANGS = ['th' => 'Thai', 'en' => 'English', 'my' => 'Burmese'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('keyword')->required()->maxLength(255),
            Select::make('language')->options(self::LANGS)->default('th')->required(),
            TextInput::make('volume')->numeric()->helperText('Monthly searches (from Google Keyword Planner / marketplace search)'),
            TextInput::make('difficulty')->numeric()->minValue(0)->maxValue(100)->helperText('0 easy – 100 hard'),
            Select::make('product_id')->relationship('product', 'name')->searchable()->preload(),
            TextInput::make('note'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('volume', 'desc')
            ->columns([
                TextColumn::make('keyword')->searchable()->weight('bold'),
                TextColumn::make('language')->badge(),
                TextColumn::make('volume')->numeric()->sortable(),
                TextColumn::make('difficulty')->sortable()->badge()
                    ->color(fn ($state) => $state === null ? 'gray' : ($state < 30 ? 'success' : ($state < 60 ? 'warning' : 'danger'))),
                TextColumn::make('product.name')->label('Target product')->placeholder('—'),
                TextColumn::make('note')->toggleable(),
            ])
            ->filters([SelectFilter::make('language')->options(self::LANGS)])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageKeywords::route('/')];
    }
}
