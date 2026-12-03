<?php

namespace App\Marketplace;

use App\Models\PlatformToken;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * One marketplace API. Orders come back normalised:
 *   ['id' => '123', 'created_at' => Carbon, 'status' => 'Open|Shipped|Completed|Cancelled|Returned',
 *    'lines' => [['sku' => 'ABC', 'qty' => 1, 'price' => 99.0], ...]]
 */
abstract class MarketplaceClient
{
    /** Platform name as used on sales orders (TikTok / Shopee / Lazada). */
    abstract public function platform(): string;

    /** Key used in the callback URL and config (tiktok / shopee / lazada). */
    abstract public function key(): string;

    /** True when every key this platform needs is set in .env. */
    abstract public function enabled(): bool;

    abstract public function authorizeUrl(): string;

    /** Exchange the code from the callback for tokens and store them. */
    abstract public function connect(Request $request): PlatformToken;

    abstract public function refresh(PlatformToken $token): PlatformToken;

    /** @return iterable<array> normalised orders updated since $since */
    abstract public function orders(PlatformToken $token, Carbon $since): iterable;

    /** @return array<string, int> seller SKU => available quantity */
    abstract public function stock(PlatformToken $token): array;

    protected function cfg(string $key): mixed
    {
        return config("marketplace.{$this->key()}.{$key}");
    }

    protected function callbackUrl(): string
    {
        return (string) config('marketplace.callback_url');
    }

    protected function fail(string $message): never
    {
        throw new MarketplaceException("{$this->platform()}: {$message}");
    }

    protected function store(array $attributes): PlatformToken
    {
        // One connected shop per platform: replace the previous connection.
        PlatformToken::where('platform', $this->platform())->delete();

        return PlatformToken::create(['platform' => $this->platform()] + $attributes);
    }

    /** Sum quantities of identical SKUs on one order. */
    protected static function mergeLines(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $sku = trim((string) $l['sku']);
            if ($sku === '') {
                continue;
            }
            if (isset($out[$sku])) {
                $out[$sku]['qty'] += $l['qty'];
            } else {
                $out[$sku] = ['sku' => $sku, 'qty' => (int) $l['qty'], 'price' => (float) $l['price']];
            }
        }

        return array_values($out);
    }
}
