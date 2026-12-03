<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\ProductVariants\Schemas\ProductVariantForm;
use App\Filament\Resources\ProductVariants\Tables\ProductVariantsTable;
use App\Models\Product;
use App\Models\ProductAttribute;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    public function form(Schema $schema): Schema
    {
        return ProductVariantForm::configure($schema, withProduct: false);
    }

    public function table(Table $table): Table
    {
        return ProductVariantsTable::configure($table, withProduct: false)
            ->headerActions([
                $this->generateAction(),
                CreateAction::make()->label('Add one variant'),
            ]);
    }

    /** Odoo-style: tick sizes / colours, get one variant per combination. */
    private function generateAction(): Action
    {
        $fields = ProductAttribute::with('values')->orderBy('sort')->get()
            ->map(fn (ProductAttribute $attribute) => CheckboxList::make('values.'.$attribute->id)
                ->label($attribute->name)
                ->options($attribute->values->pluck('value', 'id'))
                ->columns(6)
                ->helperText($attribute->values->isEmpty() ? 'No values yet — add them under Inventory ▸ Attributes.' : null))
            ->all();

        return Action::make('generateVariants')
            ->authorize(fn () => (bool) auth()->user()?->can('Create:ProductVariant'))
            ->label('Generate variants')
            ->icon(Heroicon::OutlinedSquares2x2)
            ->modalDescription('One variant is created for every combination. Existing combinations are skipped.')
            ->schema([
                ...$fields,
                TextInput::make('cost')->label('Cost (THB)')->numeric()->default(0),
                TextInput::make('sell_price')->label('Sell price (THB)')->numeric()->default(0),
                TextInput::make('weight_g')->label('Weight (g)')->integer(),
            ])
            ->action(function (array $data) {
                /** @var Product $product */
                $product = $this->getOwnerRecord();
                $created = $product->generateVariants(
                    array_filter($data['values'] ?? []),
                    (float) ($data['cost'] ?? 0),
                    (float) ($data['sell_price'] ?? 0),
                    filled($data['weight_g'] ?? null) ? (int) $data['weight_g'] : null,
                );

                Notification::make()->title("{$created} variant(s) created")->success()->send();
            });
    }
}
