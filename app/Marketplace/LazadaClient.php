<?php

namespace App\Marketplace;

use App\Models\PlatformToken;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Lazada Open Platform (Thailand). */
class LazadaClient extends MarketplaceClient
{
    /** Item statuses; the order takes the "furthest" status of its items. */
    private const STATUS = [
        'unpaid' => 'Open', 'pending' => 'Open', 'packed' => 'Open', 'repacked' => 'Open', 'topack' => 'Open', 'toship' => 'Open', 'ready_to_ship' => 'Open',
        'shipped' => 'Shipped', 'shipped_back' => 'Returned', 'failed' => 'Returned', 'lost_by_3pl' => 'Shipped',
        'delivered' => 'Completed', 'confirmed' => 'Completed',
        'canceled' => 'Cancelled', 'cancelled' => 'Cancelled',
        'returned' => 'Returned', 'return_waiting_for_approval' => 'Completed', 'return_shipped_by_customer' => 'Completed',
    ];

    public function platform(): string
    {
        return 'Lazada';
    }

    public function key(): string
    {
        return 'lazada';
    }

    public function enabled(): bool
    {
        return filled($this->cfg('app_key')) && filled($this->cfg('app_secret'));
    }

    /** UPPERCASE hex HMAC-SHA256(app_secret, apiPath + sorted k+v) */
    public static function sign(string $secret, string $apiPath, array $params): string
    {
        unset($params['sign']);
        ksort($params);
        $str = $apiPath;
        foreach ($params as $k => $v) {
            $str .= $k.$v;
        }

        return strtoupper(hash_hmac('sha256', $str, $secret));
    }

    public function authorizeUrl(): string
    {
        return 'https://auth.lazada.com/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'force_auth' => 'true', 'client_id' => $this->cfg('app_key'),
            'redirect_uri' => $this->callbackUrl(), 'state' => 'lazada',
        ]);
    }

    private function request(string $host, string $path, array $params, ?string $accessToken = null): array
    {
        $params += ['app_key' => (string) $this->cfg('app_key'), 'timestamp' => (string) round(microtime(true) * 1000), 'sign_method' => 'sha256'];
        if ($accessToken) {
            $params['access_token'] = $accessToken;
        }
        $params['sign'] = self::sign((string) $this->cfg('app_secret'), $path, $params);

        $res = Http::acceptJson()->timeout(30)->get($host.$path, $params)->json() ?? [];
        if ((string) ($res['code'] ?? '') !== '0') {
            $this->fail("{$path}: ".($res['message'] ?? $res['code'] ?? 'no response'));
        }

        return $res;
    }

    private function tokenAttributes(array $r): array
    {
        return [
            'access_token' => $r['access_token'],
            'refresh_token' => $r['refresh_token'],
            'access_expires_at' => now()->addSeconds((int) ($r['expires_in'] ?? 0)),
            'refresh_expires_at' => now()->addSeconds((int) ($r['refresh_expires_in'] ?? 0)),
        ];
    }

    public function connect(Request $request): PlatformToken
    {
        $code = (string) $request->query('code');
        if ($code === '') {
            $this->fail('no auth code in the callback');
        }
        $r = $this->request($this->cfg('auth_host'), '/auth/token/create', ['code' => $code]);
        $attrs = $this->tokenAttributes($r) + [
            'shop_id' => (string) ($r['country_user_info'][0]['seller_id'] ?? ''),
        ];
        $seller = rescue(fn () => $this->request($this->cfg('api_host'), '/seller/get', [], $r['access_token'])['data'] ?? [], [], false);

        return $this->store($attrs + ['shop_name' => $seller['name'] ?? ($r['account'] ?? 'Lazada shop')]);
    }

    public function refresh(PlatformToken $token): PlatformToken
    {
        $r = $this->request($this->cfg('auth_host'), '/auth/token/refresh', ['refresh_token' => $token->refresh_token]);
        $token->fill($this->tokenAttributes($r))->save();

        return $token;
    }

    public function call(PlatformToken $token, string $path, array $params = []): array
    {
        return $this->request($this->cfg('api_host'), $path, $params, $token->access_token)['data'] ?? [];
    }

    private static function orderStatus(array $items): string
    {
        $rank = ['Cancelled' => 0, 'Open' => 1, 'Shipped' => 2, 'Completed' => 3, 'Returned' => 4];
        $statuses = array_map(fn ($i) => self::STATUS[strtolower((string) ($i['status'] ?? ''))] ?? 'Open', $items);
        $live = array_filter($statuses, fn ($s) => $s !== 'Cancelled');
        if (! $live) {
            return 'Cancelled';
        }
        usort($live, fn ($a, $b) => $rank[$b] <=> $rank[$a]);

        return $live[0];
    }

    public function orders(PlatformToken $token, Carbon $since): iterable
    {
        $offset = 0;
        do {
            $data = $this->call($token, '/orders/get', [
                'update_after' => $since->toIso8601String(), 'sort_by' => 'updated_at', 'sort_direction' => 'ASC',
                'limit' => 100, 'offset' => $offset,
            ]);
            $orders = $data['orders'] ?? [];
            $created = [];
            foreach ($orders as $o) {
                $created[(string) $o['order_id']] = $o['created_at'] ?? null;
            }

            foreach (array_chunk(array_keys($created), 50) as $chunk) {
                $rows = $this->call($token, '/orders/items/get', ['order_ids' => '['.implode(',', $chunk).']']);
                foreach ($rows as $row) {
                    $id = (string) $row['order_id'];
                    $items = $row['order_items'] ?? [];
                    $live = array_filter($items, fn ($i) => ! in_array(strtolower((string) ($i['status'] ?? '')), ['canceled', 'cancelled'], true));
                    yield [
                        'id' => $id,
                        'created_at' => Carbon::parse($created[$id] ?? 'now'),
                        'status' => self::orderStatus($items),
                        'lines' => self::mergeLines(array_map(fn ($i) => [
                            'sku' => $i['sku'] ?? '', 'qty' => 1, 'price' => (float) ($i['paid_price'] ?? $i['item_price'] ?? 0),
                        ], $live ?: $items)),
                    ];
                }
            }
            $offset += count($orders);
        } while (count($orders) === 100);
    }

    public function stock(PlatformToken $token): array
    {
        $stock = [];
        $offset = 0;
        do {
            $products = $this->call($token, '/products/get', ['filter' => 'live', 'offset' => $offset, 'limit' => 50])['products'] ?? [];
            foreach ($products as $p) {
                foreach ($p['skus'] ?? [] as $s) {
                    $sku = trim((string) ($s['SellerSku'] ?? ''));
                    if ($sku !== '') {
                        $stock[$sku] = ($stock[$sku] ?? 0) + (int) ($s['quantity'] ?? 0);
                    }
                }
            }
            $offset += count($products);
        } while (count($products) === 50);

        return $stock;
    }
}
