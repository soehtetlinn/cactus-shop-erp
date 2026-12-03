<?php

namespace App\Marketplace;

use App\Models\PlatformToken;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** TikTok Shop Partner API, version 202309. */
class TikTokClient extends MarketplaceClient
{
    private const STATUS = [
        'UNPAID' => 'Open', 'ON_HOLD' => 'Open', 'AWAITING_SHIPMENT' => 'Open', 'PARTIALLY_SHIPPING' => 'Open', 'AWAITING_COLLECTION' => 'Open',
        'IN_TRANSIT' => 'Shipped', 'DELIVERED' => 'Shipped',
        'COMPLETED' => 'Completed',
        'CANCELLED' => 'Cancelled',
    ];

    public function platform(): string
    {
        return 'TikTok';
    }

    public function key(): string
    {
        return 'tiktok';
    }

    public function enabled(): bool
    {
        return filled($this->cfg('app_key')) && filled($this->cfg('app_secret')) && filled($this->cfg('service_id'));
    }

    public function authorizeUrl(): string
    {
        return 'https://services.tiktokshop.com/open/authorize?'.http_build_query(['service_id' => $this->cfg('service_id'), 'state' => 'tiktok']);
    }

    /** hex HMAC-SHA256(secret, secret + path + sorted k+v (no sign/access_token) + body + secret) */
    public static function sign(string $secret, string $path, array $query, string $body = ''): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query);
        $str = $path;
        foreach ($query as $k => $v) {
            $str .= $k.$v;
        }

        return hash_hmac('sha256', $secret.$str.$body.$secret, $secret);
    }

    private function token(string $path, array $params): array
    {
        $res = Http::acceptJson()->get($this->cfg('auth_host').$path, [
            'app_key' => $this->cfg('app_key'), 'app_secret' => $this->cfg('app_secret'),
        ] + $params)->json() ?? [];
        if (($res['code'] ?? -1) !== 0) {
            $this->fail('token error: '.($res['message'] ?? 'no response'));
        }

        return $res['data'];
    }

    private function tokenAttributes(array $d): array
    {
        return [
            'access_token' => $d['access_token'],
            'refresh_token' => $d['refresh_token'],
            'access_expires_at' => Carbon::createFromTimestamp($d['access_token_expire_in']),
            'refresh_expires_at' => Carbon::createFromTimestamp($d['refresh_token_expire_in']),
        ];
    }

    public function connect(Request $request): PlatformToken
    {
        $code = (string) $request->query('code');
        if ($code === '') {
            $this->fail('no auth code in the callback');
        }
        $d = $this->token('/api/v2/token/get', ['auth_code' => $code, 'grant_type' => 'authorized_code']);

        $token = new PlatformToken($this->tokenAttributes($d));
        $shops = $this->call($token, 'GET', '/authorization/202309/shops')['shops'] ?? [];
        if (! $shops) {
            $this->fail('no authorised shop');
        }

        return $this->store($this->tokenAttributes($d) + [
            'shop_name' => $shops[0]['name'] ?? ($d['seller_name'] ?? 'TikTok shop'),
            'shop_cipher' => $shops[0]['cipher'],
            'shop_id' => isset($shops[0]['id']) ? (string) $shops[0]['id'] : null,
        ]);
    }

    public function refresh(PlatformToken $token): PlatformToken
    {
        $d = $this->token('/api/v2/token/refresh', ['refresh_token' => $token->refresh_token, 'grant_type' => 'refresh_token']);
        $token->fill($this->tokenAttributes($d))->save();

        return $token;
    }

    /** Signed call to the shop API; returns `data`. */
    public function call(PlatformToken $token, string $method, string $path, array $query = [], ?array $body = null): array
    {
        $query += ['app_key' => $this->cfg('app_key'), 'timestamp' => time()];
        if (! str_starts_with($path, '/authorization/')) {
            $query['shop_cipher'] = $token->shop_cipher;
        }
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $query['sign'] = self::sign($this->cfg('app_secret'), $path, $query, $json);

        $req = Http::acceptJson()->withHeaders(['x-tts-access-token' => $token->access_token])->timeout(30);
        $url = $this->cfg('api_host').$path.'?'.http_build_query($query);
        $res = ($method === 'GET' ? $req->get($url) : $req->withBody($json, 'application/json')->post($url))->json() ?? [];

        if (($res['code'] ?? -1) !== 0) {
            $this->fail("{$path}: ".($res['message'] ?? 'no response'));
        }

        return $res['data'] ?? [];
    }

    public function orders(PlatformToken $token, Carbon $since): iterable
    {
        $pageToken = '';
        do {
            $query = ['page_size' => 50, 'sort_field' => 'update_time', 'sort_order' => 'ASC'];
            if ($pageToken !== '') {
                $query['page_token'] = $pageToken;
            }
            $data = $this->call($token, 'POST', '/order/202309/orders/search', $query, ['update_time_ge' => $since->getTimestamp()]);

            foreach ($data['orders'] ?? [] as $o) {
                yield [
                    'id' => (string) $o['id'],
                    'created_at' => Carbon::createFromTimestamp($o['create_time']),
                    'status' => self::STATUS[$o['status'] ?? ''] ?? 'Open',
                    'lines' => self::mergeLines(array_map(fn ($li) => [
                        'sku' => $li['seller_sku'] ?? '', 'qty' => 1, 'price' => (float) ($li['sale_price'] ?? 0),
                    ], $o['line_items'] ?? [])),
                ];
            }
            $pageToken = (string) ($data['next_page_token'] ?? '');
        } while ($pageToken !== '');
    }

    public function stock(PlatformToken $token): array
    {
        $stock = [];
        $pageToken = '';
        do {
            $query = ['page_size' => 100];
            if ($pageToken !== '') {
                $query['page_token'] = $pageToken;
            }
            $data = $this->call($token, 'POST', '/product/202309/products/search', $query, ['status' => 'ACTIVATE']);
            foreach ($data['products'] ?? [] as $p) {
                foreach ($p['skus'] ?? [] as $s) {
                    $sku = trim((string) ($s['seller_sku'] ?? ''));
                    if ($sku !== '') {
                        $stock[$sku] = ($stock[$sku] ?? 0) + (int) collect($s['inventory'] ?? [])->sum('quantity');
                    }
                }
            }
            $pageToken = (string) ($data['next_page_token'] ?? '');
        } while ($pageToken !== '');

        return $stock;
    }
}
