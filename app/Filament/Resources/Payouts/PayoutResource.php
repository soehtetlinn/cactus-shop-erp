<?php

namespace App\Filament\Resources\Payouts;

use App\Filament\Resources\Payouts\Pages\ManagePayouts;
use App\Models\Payout;
use App\Models\SalesOrder;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Marketplace settlements: money TikTok / Shopee / Lazada paid into the bank. */
class PayoutResource extends Resource
{
    protected static ?string $model = Payout::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?string $navigationLabel = 'Marketplace payouts';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('platform')->options(array_combine(SalesOrder::PLATFORMS, SalesOrder::PLATFORMS))->required(),
            DatePicker::make('date')->default(now())->required(),
            TextInput::make('amount')->numeric()->minValue(0.01)->prefix('฿')->required(),
            TextInput::make('reference')->helperText('Statement / settlement number'),
            TextInput::make('note'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->date()->sortable(),
                TextColumn::make('platform')->badge(),
                TextColumn::make('amount')->money('THB')->alignEnd()->summarize(Sum::make()->money('THB')),
                TextColumn::make('reference')->searchable(),
                TextColumn::make('note'),
            ])
            ->recordActions([DeleteAction::make()->modalDescription('The bank entry is reversed (not deleted).')]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayouts::route('/')];
    }
}
