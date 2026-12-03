<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Setting;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        $locked = fn (?PurchaseOrder $record) => in_array($record?->status, ['Received', 'Cancelled'], true);

        return $schema
            ->disabled($locked)
            ->components([
                Section::make('Purchase order')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('po_no')
                            ->label('PO no.')
                            ->placeholder('Automatic (PO2612-001)')
                            ->unique(ignoreRecord: true),
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->relationship('supplier', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
                                TextInput::make('name')->required(),
                                TextInput::make('shop_name_1688')->label('1688 shop name'),
                                TextInput::make('url')->url(),
                            ]),
                        DatePicker::make('ordered_at')->label('Order date')->default(now())->required(),
                        Select::make('status')
                            ->options(fn (?PurchaseOrder $record) => in_array($record?->status, ['Received', 'Cancelled'], true)
                                ? PurchaseOrder::STATUSES
                                : ['Draft' => 'Draft', 'Ordered' => 'Ordered', 'Cancelled' => 'Cancelled'])
                            ->default('Draft')
                            ->required()
                            ->helperText('Use the Receive button to book the goods into stock.'),
                        TextInput::make('cny_rate')
                            ->label('CNY → THB rate')
                            ->numeric()
                            ->default(fn () => (float) Setting::get('cny_rate', 5.3))
                            ->required(),
                        TextInput::make('cargo_thb_per_kg')
                            ->label('Cargo THB / kg')
                            ->numeric()
                            ->default(fn () => (float) Setting::get('cargo_thb_per_kg', 15))
                            ->required(),
                        TextInput::make('other_cost_thb')
                            ->label('Other costs THB (spread by qty)')
                            ->numeric()
                            ->default(0),
                        Textarea::make('note')->rows(2)->columnSpan(2),
                    ]),
                Section::make('Lines')
                    ->description('Landed cost per unit = price CNY × rate + weight kg × cargo/kg + share of other costs. Calculated when you save.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->relationship()
                            ->hiddenLabel()
                            ->table([
                                Repeater\TableColumn::make('Variant (SKU)'),
                                Repeater\TableColumn::make('Qty')->width('7rem'),
                                Repeater\TableColumn::make('Price CNY')->width('8rem'),
                                Repeater\TableColumn::make('Weight g / unit')->width('8rem'),
                                Repeater\TableColumn::make('Landed ฿ / unit')->width('8rem'),
                            ])
                            ->schema([
                                Select::make('product_variant_id')
                                    ->relationship('variant', 'sku')
                                    ->getOptionLabelFromRecordUsing(fn (ProductVariant $record) => $record->display_name)
                                    ->searchable(['sku', 'variant_label'])
                                    ->required(),
                                TextInput::make('qty')->integer()->minValue(1)->default(1)->required(),
                                TextInput::make('price_cny')->numeric()->minValue(0)->default(0)->required(),
                                TextInput::make('weight_g')->integer()->minValue(0)->placeholder('from variant'),
                                TextInput::make('landed_unit_cost')->disabled()->dehydrated(false),
                            ])
                            ->addActionLabel('Add line')
                            ->defaultItems(1),
                    ]),
            ]);
    }
}
