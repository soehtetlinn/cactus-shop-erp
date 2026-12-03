<?php

namespace App\Marketplace;

use App\Models\PlatformToken;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Shopee Open Platform v2. */
class ShopeeClient extends MarketplaceClient
{
    private const STATUS = [
        'UNPAID' => 'Open', 'READY_TO_SHIP' => 'Open', 'PROCESSED' => 'Open', 'RETRY_SHIP' => 'Open', 'IN_CANCEL' => 'Open',
        'SHIPPED' => 'Shipped', 'TO_CONFIRM_RECEIVE' => 'Shipped',
        'COMPLETED' => 'Completed',
        'CANCELLED' => 'Cancelled',
        'TO_RETURN' => 'Returned',
    ];

    public function platform(): string
    {
        return 'Shopee';
    }

    public function key(): string
    {
        return 'shopee';
    }

    public function enabled(): bool
    {
        return filled($this->cfg('partner_id')) && filled($this->cfg('partner_key'));
    }

    /** hex HMAC-SHA256(partner_key, partner_id + path + timestamp [+ access_token + shop_id]) */
    public static function sign(string $partnerKey, string $partnerId, string $path, int $timestamp, string $accessToken = '', string $shopId = ''): string
    {
        return hash_hmac('sha256', $partnerId.$path.$timestamp.$accessToken.$shopId, $partnerKey);
    }

    private function common(string $path, ?PlatformToken $token = null): array
    {
        $ts = time();
        $pid = (string) $this->cfg('partner_id');
        $q = ['partner_id' => (int) $pid, 'timestamp' => $ts];
        if ($token) {
            $q += ['access_token' => $token->access_token, 'shop_id' => (int) $token->shop_id];
        }
        $q['sign'] = self::sign((string) $this->cfg('partner_key'), $pid, $path, $ts, $token?->access_token ?? '', $token ? (string) $token->shop_id : '');

        return $q;
    }

    public function authorizeUrl(): string
    {
        $path = '/api/v2/shop/auth_partner';

        return $this->cfg('host').$path.'?'.http_build_query($this->common($path) + ['redirect' => $this->callbackUrl().'?p=shopee']);
    }

    private function auth(string $path, array $body): array
    {
        $res = Http::acceptJson()->timeout(30)
            ->post($this->cfg('host').$path.'?'.http_build_query($this->common($path)), $body + ['partner_id' => (int) $this->cfg('partner_id')])
            ->json() ?? [];
        if (! empty($res['error']) || empty($res['access_token'])) {
            $this->fail('token error: '.($res['message'] ?? $res['error'] ?? 'no response'));
        }

        return [
            'access_token' => $res['access_token'],
            'refresh_token' => $res['refresh_token'],
            'access_expires_at' => now()->addSeconds((int) ($res['expire_in'] ?? 14400)),
            // Shopee refresh tokens last 30 days and rotate on every refresh.
            'refresh_expires_at' => now()->addDays(30),
        ];
    }

    public function connect(Request $request): PlatformToken
    {
        $code = (string) $request->query('code');
        $shopId = (string) $request->query('shop_id');
        if ($code === '' || $shopId === '') {
            $this->fail('no code / shop_id in the callback');
        }
        $attrs = $this->auth('/api/v2/auth/token/get', ['code' => $code, 'shop_id' => (int) $shopId]) + ['shop_id' => $shopId];

        $info = rescue(fn () => $this->call(new PlatformToken($attrs), '/api/v2/shop/get_shop_info'), [], false);

        return $this->store($attrs + ['shop_name' => $info['shop_name'] ?? "Shopee {$shopId}"]);
    }

    public function refresh(PlatformToken $token): PlatformToken
    {
        $token->fill($this->auth('/api/v2/auth/access_token/get', ['refresh_token' => $token->refresh_token, 'shop_id' => (int) $token->shop_id]))->save();

        return $token;
    }

    /** Signed GET on a shop endpoint. Returns the whole JSON body (most data is under `response`). */
    public function call(PlatformToken $token, string $path, array $params = []): array
    {
        $res = Http::acceptJson()->timeout(30)->get($this->cfg('host').$path, $this->common($path, $token) + $params)->json() ?? [];
        if (! empty($res['error'])) {
            $this->fail("{$path}: ".($res['message'] ?? $res['error']));
        }

        return $res;
    }

    public function orders(PlatformToken $token, Carbon $since): iterable
    {
        $from = $since->copy();
        $end = now();
        while ($from->lt($end)) {
            $to = $from->copy()->addDays(15)->min($end);
            $cursor = '';
            do {
                $r = $this->call($token, '/api/v2/order/get_order_list', [
                    'time_range_field' => 'update_time', 'time_from' => $from->getTimestamp(), 'time_to' => $to->getTimestamp(),
                    'page_size' => 100, 'cursor' => $cursor,
                ])['response'] ?? [];
                $sns = array_column($r['order_list'] ?? [], 'order_sn');

                foreach (array_chunk($sns, 50) as $chunk) {
                    $detail = $this->call($token, '/api/v2/order/get_order_detail', [
                        'order_sn_list' => implode(',', $chunk), 'response_optional_fields' => 'item_list,total_amount',
                    ])['response']['order_list'] ?? [];
                    foreach ($detail as $o) {
                        yield [
                            'id' => (string) $o['order_sn'],
                            'created_at' => Carbon::createFromTimestamp($o['create_time']),
                            'status' => self::STATUS[$o['order_status'] ?? ''] ?? 'Open',
                            'lines' => self::mergeLines(array_map(fn ($i) => [
                                'sku' => ($i['model_sku'] ?? '') !== '' ? $i['model_sku'] : ($i['item_sku'] ?? ''),
                                'qty' => (int) ($i['model_quantity_purchased'] ?? 1),
                                'price' => (float) ($i['model_discounted_price'] ?? 0),
                            ], $o['item_list'] ?? [])),
                        ];
                    }
                }
                $cursor = ($r['more'] ?? false) ? (string) ($r['next_cursor'] ?? '') : '';
            } while ($cursor !== '');
            $from = $to;
        }
    }

    public function stock(PlatformToken $token): array
    {
        $stock = [];
        $offset = 0;
        do {
            $r = $this->call($token, '/api/v2/product/get_item_list', ['offset' => $offset, 'page_size' => 100, 'item_status' => 'NORMAL'])['response'] ?? [];
            $ids = array_column($r['item'] ?? [], 'item_id');

            foreach (array_chunk($ids, 50) as $chunk) {
                $items = $this->call($token, '/api/v2/product/get_item_base_info', ['item_id_list' => implode(',', $chunk)])['response']['item_list'] ?? [];
                foreach ($items as $item) {
                    if (! empty($item['has_model'])) {
                        $models = $this->call($token, '/api/v2/product/get_model_list', ['item_id' => $item['item_id']])['response']['model'] ?? [];
                        foreach ($models as $m) {
                            self::add($stock, $m['model_sku'] ?? '', $m);
                        }
                    } else {
                        self::add($stock, $item['item_sku'] ?? '', $item);
                    }
                }
            }
            $more = (bool) ($r['has_next_page'] ?? false);
            $offset = (int) ($r['next_offset'] ?? 0);
        } while ($more);

        return $stock;
    }

    private static function add(array &$stock, string $sku, array $row): void
    {
        $sku = trim($sku);
        if ($sku !== '') {
            $stock[$sku] = ($stock[$sku] ?? 0) + (int) ($row['stock_info_v2']['summary_info']['total_available_stock'] ?? 0);
        }
    }
}
