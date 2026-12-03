<?php

namespace App\Filament\Resources\SalesOrders\Tables;

use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Models\SalesOrder;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Forms\Components\DatePicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SalesOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('lines.variant')->withSum('lines as units', 'qty'))
            ->defaultSort('ordered_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('ordered_at')->label('Date')->dateTime('Y-m-d H:i')->sortable(),
                TextColumn::make('platform')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Shopee' => 'warning',
                        'Lazada' => 'info',
                        'Manual' => 'gray',
                        default => 'primary',
                    })
                    ->sortable(),
                TextColumn::make('order_no')->label('Order no.')->searchable()->copyable()->weight('bold'),
                TextColumn::make('lines.variant.sku')->label('SKUs')->listWithLineBreaks()->limitList(3)->searchable(),
                TextColumn::make('units')->label('Units')->numeric(),
                TextColumn::make('total')->label('Sales')->state(fn (SalesOrder $record) => $record->total)->money('THB'),
                TextColumn::make('fee_amount')->label('Fee')->state(fn (SalesOrder $record) => $record->fee_amount)->money('THB')->toggleable(),
                TextColumn::make('profit')
                    ->label('Profit')
                    ->state(fn (SalesOrder $record) => in_array($record->status, SalesOrder::REVENUE_STATUSES, true) ? $record->profit : null)
                    ->money('THB')
                    ->color(fn (?float $state) => $state !== null && $state < 0 ? 'danger' : null)
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Completed' => 'success',
                        'Shipped' => 'info',
                        'Open' => 'warning',
                        'Returned' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('customer')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('source')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('platform')->options(SalesOrder::PLATFORMS)->multiple(),
                SelectFilter::make('status')->options(SalesOrder::STATUSES)->multiple(),
                Filter::make('ordered_at')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('ordered_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('ordered_at', '<=', $d))),
            ])
            ->recordActions([
                SalesOrderResource::workflowActions(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('shipSelected')
                ->authorize(fn () => (bool) auth()->user()?->can('Update:SalesOrder'))
                        ->label('Ship selected (Open only)')
                        ->icon(Heroicon::OutlinedTruck)
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $done = 0;
                            foreach ($records->where('status', 'Open') as $order) {
                                try {
                                    $order->ship();
                                    $done++;
                                } catch (\RuntimeException) {
                                    // skipped (e.g. no lines)
                                }
                            }
                            Notification::make()->title("{$done} order(s) shipped")->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()
                        ->action(fn ($records) => $records->where('status', 'Open')->each->delete()),
                ]),
            ]);
    }
}
