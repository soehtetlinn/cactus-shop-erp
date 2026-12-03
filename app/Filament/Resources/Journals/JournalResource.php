<?php

namespace App\Filament\Resources\Journals;

use App\Filament\Resources\Journals\Pages\ManageJournals;
use App\Models\Journal;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class JournalResource extends Resource
{
    protected static ?string $model = Journal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?int $navigationSort = 11;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->required()->maxLength(10)->unique(ignoreRecord: true),
            TextInput::make('name')->required(),
            Select::make('type')->options(Journal::TYPES)->required(),
            Select::make('default_account_id')->relationship('defaultAccount', 'name')
                ->getOptionLabelFromRecordUsing(fn ($a) => "{$a->code} {$a->name}")->searchable()->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->weight('bold'),
                TextColumn::make('name'),
                TextColumn::make('type')->formatStateUsing(fn ($state) => Journal::TYPES[$state] ?? $state)->badge(),
                TextColumn::make('defaultAccount.code')->label('Default account'),
                TextColumn::make('entries_count')->counts('entries')->label('Entries'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJournals::route('/')];
    }
}
