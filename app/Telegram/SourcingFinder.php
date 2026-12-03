<?php

namespace App\Telegram;

use App\Marketing\Gemini;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

/** Photo → 1688: Gemini search words, then (if APIFY_* is set) the top offers with price and landed cost. */
class SourcingFinder
{
    public function __construct(private Telegram $tg) {}

    public static function landed(float $cny, ?int $weightG): float
    {
        return round($cny * (float) Setting::get('cny_rate', 5.3) + ($weightG ? $weightG / 1000 * (float) Setting::get('cargo_thb_per_kg', 15) : 0), 2);
    }

    public function find(string $fileId, ?string $caption): string
    {
        $e = [Telegram::class, 'e'];
        if (! Gemini::enabled()) {
            return '⚠️ GEMINI_API_KEY မထည့်ရသေးလို့ ရှာမရသေးပါ။';
        }
        $bytes = $this->tg->download($fileId);
        if ($bytes === null) {
            return '⚠️ ပုံကို ဒေါင်းလုဒ် မရပါ။';
        }
        $weight = CaptionParser::weightGrams($caption);
        $hints = app(Gemini::class)->sourcingHints($bytes);
        $keywords = $hints['keywords_cn'];

        $lines = ['🔎 <b>1688 ရှာဖွေမှု</b>'.($weight ? " · {$weight}g" : '')];
        foreach ($this->offers($keywords) as $i => $o) {
            $landed = $o['price'] !== null ? self::landed($o['price'], $weight) : null;
            $lines[] = ($i + 1).'. '.$e(mb_substr($o['title'], 0, 60))."\n"
                .'   ¥'.($o['price'] ?? '?').($landed !== null ? ' → ~฿'.number_format($landed, 2).' (cargo ပါ)' : '')
                ."\n   <a href=\"".$e($o['url']).'">link</a>';
        }
        if (count($lines) === 1) {
            $lines[] = 'Search words:';
            foreach (array_slice($keywords, 0, 4) as $k) {
                $lines[] = '• <a href="'.$e(Gemini::search1688Url($k)).'">'.$e($k).'</a>';
            }
            $lines[] = '<i>Landed cost = ¥ × '.Setting::get('cny_rate', 5.3).($weight ? ' + '.round($weight / 1000 * (float) Setting::get('cargo_thb_per_kg', 15), 2).' (cargo)' : ' + cargo '.Setting::get('cargo_thb_per_kg', 15).'฿/kg').'</i>';
        }
        if ($hints['note']) {
            $lines[] = 'ℹ️ '.$e($hints['note']);
        }

        return implode("\n", $lines);
    }

    /** @return array<int, array{title: string, price: ?float, url: string}> */
    public function offers(array $keywords): array
    {
        $token = config('telegram.apify_token');
        $actor = config('telegram.apify_1688_actor');
        if (! $token || ! $actor || ! $keywords) {
            return [];
        }
        $max = (int) config('telegram.apify_max_results', 3);
        $items = rescue(fn () => Http::timeout(180)->withQueryParameters(['token' => $token])
            ->post("https://api.apify.com/v2/acts/{$actor}/run-sync-get-dataset-items", ['keyword' => $keywords[0], 'keywords' => $keywords, 'maxItems' => $max])
            ->json(), [], false);

        return collect(is_array($items) ? $items : [])->map(function ($o) {
            $id = preg_replace('/\D/', '', (string) ($o['offerId'] ?? $o['offer_id'] ?? $o['id'] ?? ''));
            $url = $o['url'] ?? $o['offerUrl'] ?? $o['detailUrl'] ?? ($id ? "https://detail.1688.com/offer/{$id}.html" : null);
            $price = $o['price'] ?? $o['priceCny'] ?? $o['price_cny'] ?? data_get($o, 'priceInfo.price');
            $price = is_numeric($price) ? (float) $price : (preg_match('/\d+(\.\d+)?/', (string) $price, $m) ? (float) $m[0] : null);

            return $url ? ['title' => (string) ($o['title'] ?? $o['subject'] ?? $o['name'] ?? '1688 offer'), 'price' => $price, 'url' => $url] : null;
        })->filter()->take($max)->values()->all();
    }
}
