<?php

namespace App\Filament\Resources\SalesOrders\Schemas;

use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Setting;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class SalesOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        // Lines can only change while the order is Open (before stock left).
        $linesLocked = fn (?SalesOrder $record) => $record !== null && $record->status !== 'Open';

        return $schema
            ->components([
                Section::make('Order')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('platform')
                            ->options(SalesOrder::PLATFORMS)
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (?string $state, Set $set) => $set('fee_rate', $state ? Setting::feeFor($state) : 0)),
                        TextInput::make('order_no')->label('Order no.')->required()
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, $get) => $rule->where('platform', $get('platform'))),
                        DateTimePicker::make('ordered_at')->label('Ordered at')->default(now())->required(),
                        TextInput::make('customer'),
                        TextInput::make('fee_rate')
                            ->label('Platform fee (fraction)')
                            ->numeric()
                            ->helperText('0.17 = 17%. Filled from Settings when you pick the platform.'),
                        TextInput::make('shipping_fee')->label('Shipping paid by you ฿')->numeric()->default(0),
                        Select::make('status')
                            ->options(SalesOrder::STATUSES)
                            ->default('Open')
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText('Change it with the Status button (it moves stock).'),
                        Select::make('source')->options(SalesOrder::SOURCES)->default('Manual'),
                        Textarea::make('note')->rows(1),
                    ]),
                Section::make('Lines')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->relationship()
                            ->hiddenLabel()
                            ->disabled($linesLocked)
                            ->table([
                                Repeater\TableColumn::make('Variant (SKU)'),
                                Repeater\TableColumn::make('Qty')->width('7rem'),
                                Repeater\TableColumn::make('Unit price ฿')->width('9rem'),
                            ])
                            ->schema([
                                Select::make('product_variant_id')
                                    ->relationship('variant', 'sku')
                                    ->getOptionLabelFromRecordUsing(fn (ProductVariant $record) => $record->display_name)
                                    ->searchable(['sku', 'variant_label'])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn ($state, Set $set) => $set('unit_price', (float) (ProductVariant::find($state)?->sell_price ?? 0))),
                                TextInput::make('qty')->integer()->minValue(1)->default(1)->required(),
                                TextInput::make('unit_price')->numeric()->minValue(0)->default(0)->required(),
                            ])
                            ->addActionLabel('Add line')
                            ->defaultItems(1),
                    ]),
            ]);
    }
}
