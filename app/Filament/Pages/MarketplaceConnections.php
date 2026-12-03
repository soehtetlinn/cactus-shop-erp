<?php

namespace App\Filament\Pages;

use App\Marketplace\MarketplaceSync;
use App\Models\PlatformStock;
use App\Models\PlatformToken;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Admin only: connect TikTok Shop / Shopee / Lazada, sync now, and compare platform stock with ERP stock. */
class MarketplaceConnections extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.marketplace-connections';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 20;

    protected static ?string $title = 'Marketplace connections';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('Admin');
    }

    protected function getViewData(): array
    {
        $rows = [];
        foreach (MarketplaceSync::clients() as $key => $client) {
            $rows[$key] = [
                'name' => $client->platform(),
                'enabled' => $client->enabled(),
                'authorize' => $client->enabled() ? $client->authorizeUrl() : null,
                'token' => PlatformToken::for($client->platform()),
            ];
        }

        return ['platforms' => $rows, 'callback' => config('marketplace.callback_url')];
    }

    public function syncNow(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        $r = app(MarketplaceSync::class)->run($key);

        $n = Notification::make()->title(ucfirst($key).' sync');
        if (isset($r['error'])) {
            $n->danger()->body($r['error'])->persistent();
        } elseif (isset($r['skipped'])) {
            $n->warning()->body('Skipped: '.$r['skipped']);
        } else {
            $n->success()->body("Orders seen {$r['orders_seen']}, new {$r['created']}, updated {$r['updated']}, platform SKUs ".($r['stock_skus'] ?? 0)
                .($r['unmatched_skus'] ? '. SKUs not in the ERP: '.implode(', ', array_slice($r['unmatched_skus'], 0, 15)) : ''));
        }
        $n->send();
    }

    public function disconnect(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        PlatformToken::where('platform', MarketplaceSync::client($key)->platform())->delete();
        Notification::make()->success()->title(ucfirst($key).' disconnected')->send();
    }

    public function table(Table $table): Table
    {
        $erp = '(select coalesce(sum(qty), 0) from stock_moves where stock_moves.product_variant_id = platform_stocks.product_variant_id)';

        return $table
            ->heading('Platform stock vs ERP stock')
            ->description('Snapshot from the last sync. "Difference" = platform − ERP on hand.')
            ->query(PlatformStock::query()->with('variant.product')->select('platform_stocks.*')->selectRaw("{$erp} as erp_qty"))
            ->defaultSort('seller_sku')
            ->columns([
                TextColumn::make('platform')->badge()->sortable(),
                TextColumn::make('seller_sku')->label('Seller SKU')->searchable()->sortable(),
                TextColumn::make('variant.product.name')->label('ERP product')->placeholder('— not in ERP —')->limit(40),
                TextColumn::make('quantity')->label('Platform')->numeric()->alignEnd()->sortable(),
                TextColumn::make('erp_qty')->label('ERP on hand')->state(fn (PlatformStock $r) => $r->product_variant_id ? (int) $r->erp_qty : null)->placeholder('—')->alignEnd(),
                TextColumn::make('diff')->label('Difference')->alignEnd()
                    ->state(fn (PlatformStock $r) => $r->product_variant_id ? $r->quantity - (int) $r->erp_qty : null)
                    ->placeholder('—')
                    ->color(fn ($state) => $state === null || $state === 0 ? null : ($state > 0 ? 'danger' : 'warning')),
                TextColumn::make('synced_at')->since()->label('Synced'),
            ])
            ->filters([
                SelectFilter::make('platform')->options(['TikTok' => 'TikTok', 'Shopee' => 'Shopee', 'Lazada' => 'Lazada']),
                TernaryFilter::make('mismatch')->label('Only mismatches')
                    ->queries(
                        true: fn (Builder $q) => $q->where(fn ($w) => $w->whereNull('product_variant_id')->orWhereRaw("platform_stocks.quantity <> {$erp}")),
                        false: fn (Builder $q) => $q->whereNotNull('product_variant_id')->whereRaw("platform_stocks.quantity = {$erp}"),
                    ),
            ])
            ->emptyStateHeading('No platform stock yet')
            ->emptyStateDescription('Connect a shop above and click "Sync now".');
    }
}
