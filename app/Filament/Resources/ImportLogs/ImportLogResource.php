<?php

namespace App\Filament\Resources\ImportLogs;

use App\Filament\Resources\ImportLogs\Pages\ManageImportLogs;
use App\Models\ImportLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ImportLogResource extends Resource
{
    protected static ?string $model = ImportLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 4;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('entity'),
                TextEntry::make('file_name'),
                TextEntry::make('rows_imported'),
                TextEntry::make('rows_skipped'),
                TextEntry::make('status')->badge(),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('message')->label('Skipped rows')->columnSpanFull()->extraAttributes(['style' => 'white-space: pre-line']),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('entity')->badge(),
                TextColumn::make('file_name')->limit(40),
                TextColumn::make('rows_imported')->label('Imported')->numeric(),
                TextColumn::make('rows_skipped')->label('Skipped')->numeric(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'OK' => 'success',
                        'Partial' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('user.name')->label('By')->toggleable(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageImportLogs::route('/'),
        ];
    }
}
