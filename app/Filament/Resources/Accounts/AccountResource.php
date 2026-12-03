<?php

namespace App\Filament\Resources\Accounts;

use App\Filament\Resources\Accounts\Pages\ManageAccounts;
use App\Models\Account;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AccountResource extends Resource
{
    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?string $navigationLabel = 'Chart of accounts';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true),
            Select::make('type')->options(Account::TYPES)->required(),
            TextInput::make('name')->required(),
            TextInput::make('name_th')->label('Name (Thai)'),
            TextInput::make('subtype')->helperText('cash, bank, receivable, inventory, payable, cogs, tax …'),
            Toggle::make('active')->default(true),
            Textarea::make('note')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->paginated([50, 100, 'all'])
            ->columns([
                TextColumn::make('code')->searchable()->weight('bold'),
                TextColumn::make('name')->searchable()->description(fn (Account $a) => $a->name_th),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => Account::TYPES[$state] ?? $state),
                TextColumn::make('subtype')->toggleable(),
                TextColumn::make('balance')->label('Balance')->state(fn (Account $a) => $a->balance())->money('THB')->alignEnd(),
                IconColumn::make('active')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('type')->options(Account::TYPES)])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAccounts::route('/')];
    }
}
