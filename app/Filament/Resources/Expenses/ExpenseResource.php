<?php

namespace App\Filament\Resources\Expenses;

use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Expense;
use App\Models\SalesOrder;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Accounting';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('date')->default(now())->required(),
                Select::make('category')->options(Expense::CATEGORIES)->required(),
                Select::make('platform')->options(SalesOrder::PLATFORMS)->placeholder('All / none'),
                TextInput::make('amount')->numeric()->minValue(0)->prefix('฿')->required(),
                TextInput::make('note')->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('date')->date()->sortable(),
                SelectColumn::make('category')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Expense'))->options(Expense::CATEGORIES)->selectablePlaceholder(false),
                SelectColumn::make('platform')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Expense'))->options(SalesOrder::PLATFORMS)->placeholder('—'),
                TextInputColumn::make('amount')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Expense'))->type('number')->rules(['required', 'numeric', 'min:0'])
                    ->summarize(Sum::make()->money('THB')->label('Total')),
                TextInputColumn::make('note')
                    ->disabled(fn () => ! auth()->user()?->can('Update:Expense')),
            ])
            ->filters([
                SelectFilter::make('category')->options(Expense::CATEGORIES),
                SelectFilter::make('platform')->options(SalesOrder::PLATFORMS),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExpenses::route('/'),
        ];
    }
}
