<?php

namespace App\Marketplace;

use App\Models\PlatformStock;
use App\Models\PlatformToken;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Pulls orders and platform stock from the marketplaces into the ERP. */
class MarketplaceSync
{
    public const CLIENTS = ['tiktok' => TikTokClient::class, 'shopee' => ShopeeClient::class, 'lazada' => LazadaClient::class];

    public static function client(string $key): MarketplaceClient
    {
        $class = self::CLIENTS[strtolower($key)] ?? throw new MarketplaceException("Unknown platform {$key}");

        return app($class);
    }

    /** @return array<string, MarketplaceClient> */
    public static function clients(): array
    {
        return array_map(fn ($c) => app($c), self::CLIENTS);
    }

    /** Refresh the access token when it expires within 2 hours. */
    public function ensureFresh(MarketplaceClient $client, PlatformToken $token): PlatformToken
    {
        return $token->accessExpiresSoon(120) ? $client->refresh($token) : $token;
    }

    /**
     * Full run for one platform: refresh, orders, stock. Never throws; errors land on the token.
     *
     * @return array summary
     */
    public function run(string $key, bool $stock = true): array
    {
        $client = self::client($key);
        if (! $client->enabled()) {
            return ['skipped' => 'keys not set in .env'];
        }
        $token = PlatformToken::for($client->platform());
        if (! $token) {
            return ['skipped' => 'not connected'];
        }

        try {
            $token = $this->ensureFresh($client, $token);
            $summary = $this->syncOrders($client, $token);
            if ($stock) {
                $summary['stock_skus'] = $this->syncStock($client, $token);
            }
            $token->forceFill(['last_error' => null, 'last_summary' => $summary])->save();

            return $summary;
        } catch (\Throwable $e) {
            report($e);
            $token->forceFill(['last_error' => now()->format('Y-m-d H:i').' '.$e->getMessage()])->save();

            return ['error' => $e->getMessage()];
        }
    }

    public function syncOrders(MarketplaceClient $client, PlatformToken $token): array
    {
        $started = now();
        $since = $token->last_synced_at
            ? $token->last_synced_at->copy()->subDays((int) config('marketplace.overlap_days', 3))
            : now()->subDays((int) config('marketplace.first_sync_days', 30));

        $sum = ['orders_seen' => 0, 'created' => 0, 'updated' => 0, 'unmatched_skus' => [], 'errors' => []];
        foreach ($client->orders($token, $since) as $order) {
            $sum['orders_seen']++;
            try {
                $result = $this->upsertOrder($client->platform(), $order, $sum['unmatched_skus']);
                if ($result) {
                    $sum[$result]++;
                }
            } catch (\Throwable $e) {
                $sum['errors'][] = "{$order['id']}: {$e->getMessage()}";
            }
        }
        $sum['unmatched_skus'] = array_values(array_unique($sum['unmatched_skus']));
        $sum['errors'] = array_slice($sum['errors'], 0, 20);
        $token->forceFill(['last_synced_at' => $started])->save();

        return $sum;
    }

    /**
     * Create or update one sales order. Keyed by (platform, order no) and seller SKU per line, so
     * re-running the same window never duplicates anything.
     *
     * @return 'created'|'updated'|null
     */
    public function upsertOrder(string $platform, array $o, array &$unmatched = []): ?string
    {
        return DB::transaction(function () use ($platform, $o, &$unmatched) {
            $order = SalesOrder::where('platform', $platform)->where('order_no', $o['id'])->lockForUpdate()->first();
            $variants = ProductVariant::whereIn('sku', array_column($o['lines'], 'sku'))->pluck('id', 'sku');
            $result = null;

            if (! $order) {
                if (! array_intersect(array_column($o['lines'], 'sku'), $variants->keys()->all())) {
                    array_push($unmatched, ...array_column($o['lines'], 'sku'));

                    return null; // nothing we stock; skip until the SKU exists in the ERP
                }
                $order = SalesOrder::create([
                    'platform' => $platform, 'order_no' => $o['id'], 'ordered_at' => $o['created_at'],
                    'source' => 'API', 'status' => 'Open',
                ]);
                $result = 'created';
            }

            // Lines can only change while the order is still Open in the ERP.
            if ($order->status === 'Open') {
                $have = $order->lines()->pluck('external_sku')->filter()->all();
                foreach ($o['lines'] as $l) {
                    if (in_array($l['sku'], $have, true)) {
                        continue;
                    }
                    if (! isset($variants[$l['sku']])) {
                        $unmatched[] = $l['sku'];

                        continue;
                    }
                    $order->lines()->create([
                        'product_variant_id' => $variants[$l['sku']], 'external_sku' => $l['sku'],
                        'qty' => $l['qty'], 'unit_price' => $l['price'],
                    ]);
                    $result ??= 'updated';
                }
            }

            if ($this->applyStatus($order, $o['status'])) {
                $result ??= 'updated';
            }

            return $result;
        });
    }

    /** Move the ERP order forward to match the platform. Stock and accounting follow the model events. */
    public function applyStatus(SalesOrder $order, string $target): bool
    {
        $from = $order->status;
        if ($from === $target || in_array($from, ['Cancelled', 'Returned'], true)) {
            return false;
        }
        if (! $order->lines()->exists()) {
            return false;
        }

        match ($target) {
            'Shipped' => $from === 'Open' ? $order->ship() : null,
            'Completed' => $order->complete(),
            'Cancelled' => $order->cancel(),
            'Returned' => in_array($from, SalesOrder::REVENUE_STATUSES, true) ? $order->markReturned() : $order->cancel(),
            default => null,
        };

        return $order->status !== $from;
    }

    /** Replace the platform stock snapshot. @return int SKUs stored */
    public function syncStock(MarketplaceClient $client, PlatformToken $token): int
    {
        $stock = $client->stock($token);
        $now = now();
        $variants = ProductVariant::whereIn('sku', array_keys($stock))->pluck('id', 'sku');

        DB::transaction(function () use ($client, $stock, $variants, $now) {
            foreach ($stock as $sku => $qty) {
                PlatformStock::updateOrCreate(
                    ['platform' => $client->platform(), 'seller_sku' => $sku],
                    ['quantity' => $qty, 'product_variant_id' => $variants[$sku] ?? null, 'synced_at' => $now],
                );
            }
            PlatformStock::where('platform', $client->platform())->where(fn ($q) => $q->whereNull('synced_at')->orWhere('synced_at', '<', $now))->delete();
        });
        $token->forceFill(['last_stock_synced_at' => $now])->save();

        return count($stock);
    }

    /** Warn (Telegram and/or email) once a day while a refresh token has fewer than 14 days left. */
    public function alertExpiring(): array
    {
        $sent = [];
        $days = (int) config('marketplace.alert_days', 14);
        $tokens = PlatformToken::whereNotNull('refresh_expires_at')->where('refresh_expires_at', '<', now()->addDays($days))->get();

        foreach ($tokens as $t) {
            if ($t->alerted_at && $t->alerted_at->gt(now()->subDay())) {
                continue;
            }
            $left = max(0, (int) now()->diffInDays($t->refresh_expires_at, false));
            $text = "Cactus Shop: {$t->platform} connection ({$t->shop_name}) expires in {$left} day(s) on {$t->refresh_expires_at->format('Y-m-d')}. "
                .'Open Settings > Marketplace connections and click Authorize again.';
            $this->notify($text);
            $t->forceFill(['alerted_at' => now()])->save();
            $sent[] = $t->platform;
        }

        return $sent;
    }

    public function notify(string $text): void
    {
        $bot = config('marketplace.alert.telegram_bot_token');
        $chat = config('marketplace.alert.telegram_chat_id');
        if ($bot && $chat) {
            rescue(fn () => Http::timeout(15)->asForm()->post("https://api.telegram.org/bot{$bot}/sendMessage", ['chat_id' => $chat, 'text' => $text]));
        }
        if ($to = config('marketplace.alert.email')) {
            rescue(fn () => Mail::raw($text, fn ($m) => $m->to($to)->subject('Marketplace connection expiring')));
        }
        Log::warning($text);
    }
}
