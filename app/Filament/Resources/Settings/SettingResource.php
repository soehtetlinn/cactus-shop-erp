<?php

namespace App\Filament\Resources\Settings;

use App\Filament\Resources\Settings\Pages\ManageSettings;
use App\Models\Setting;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Platform fees, margin target, CNY rate, cargo/kg. Fractions: 0.17 = 17%. */
class SettingResource extends Resource
{
    protected static ?string $model = Setting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('key')->required()->unique(ignoreRecord: true)->disabledOn('edit'),
                TextInput::make('value')->required(),
                TextInput::make('description')->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('key')
            ->paginated(false)
            ->columns([
                TextColumn::make('key')->weight('bold'),
                TextInputColumn::make('value')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Setting'))->rules(['required']),
                TextColumn::make('percent')
                    ->label('As %')
                    ->state(fn (Setting $record): ?string => is_numeric($record->value) && (float) $record->value > 0 && (float) $record->value < 1
                        ? rtrim(rtrim(number_format((float) $record->value * 100, 2), '0'), '.').'%'
                        : null)
                    ->placeholder('—'),
                TextColumn::make('description')->wrap(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSettings::route('/'),
        ];
    }
}
