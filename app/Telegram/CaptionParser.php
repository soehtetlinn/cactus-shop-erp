<?php

namespace App\Telegram;

/**
 * Reads a product caption the way the old Apps Script bot did, in English, Burmese and Thai.
 * e.g. "Linen shirt cost 120 sell 390 stock 10 size S,M,L https://detail.1688.com/offer/1.html"
 */
class CaptionParser
{
    private const NUM = '(\d+(?:[.,]\d+)?)';

    private const SIZE_TOKEN = '/^(XXXL|XXL|XL|XS|S|M|L|FREE|FREESIZE|F|\d{1,3})$/i';

    public static function isFind(?string $caption): bool
    {
        return (bool) preg_match('/^\s*(find|ရှာ|หา)/iu', (string) $caption);
    }

    /** Weight like "200g" or "0.3kg" in grams. */
    public static function weightGrams(?string $caption): ?int
    {
        $c = self::digits((string) $caption);
        if (preg_match('/(\d+(?:\.\d+)?)\s*kg\b/iu', $c, $m)) {
            return (int) round((float) $m[1] * 1000);
        }
        if (preg_match('/(\d+)\s*(?:g|gr|gram)\b/iu', $c, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /** Myanmar and Thai digits → ASCII. */
    public static function digits(string $s): string
    {
        return strtr($s, [
            '၀' => '0', '၁' => '1', '၂' => '2', '၃' => '3', '၄' => '4', '၅' => '5', '၆' => '6', '၇' => '7', '၈' => '8', '၉' => '9',
            '๐' => '0', '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5', '๖' => '6', '๗' => '7', '๘' => '8', '๙' => '9',
        ]);
    }

    /** @return array{cost: ?float, sell: ?float, stock: ?int, sizes: array<int,string>, link: ?string, name: string} */
    public static function parse(?string $caption): array
    {
        $text = self::digits((string) $caption);
        $out = ['cost' => null, 'sell' => null, 'stock' => null, 'sizes' => [], 'link' => null, 'name' => ''];

        if (preg_match('~https?://\S+~iu', $text, $m)) {
            $out['link'] = $m[0];
        }
        $rest = preg_replace('~https?://\S+~iu', ' ', $text);

        $take = function (string $pattern) use (&$rest): ?string {
            if (preg_match($pattern, $rest, $m)) {
                $rest = str_replace($m[0], ' ', $rest);

                return $m[1];
            }

            return null;
        };
        $num = fn (?string $v) => $v === null ? null : (float) str_replace(',', '', $v);

        $out['cost'] = $num($take('/(?:cost|ဝယ်ဈေး|ဝယ်|ต้นทุน|ทุน)\s*[:=\-]?\s*฿?\s*'.self::NUM.'/iu'));
        $out['sell'] = $num($take('/(?:sell|price|ရောင်းဈေး|ရောင်း|ဈေး|ราคาขาย|ราคา|ขาย)\s*[:=\-]?\s*฿?\s*'.self::NUM.'/iu'));

        $stock = $take('/(?:stock|qty|လက်ကျန်|สต็อก)\s*[:=\-]?\s*(\d+)/iu') ?? $take('/(\d+)\s*(?:ခု|pcs|pc|ชิ้น)/iu');
        $out['stock'] = $stock === null ? null : (int) $stock;

        // Sizes after a size keyword, else standalone size tokens.
        if (preg_match('/(?:size|ဆိုဒ်|ဆိုက်|ไซส์)\s*[:=\-]?\s*([^\n]*)/iu', $rest, $m)) {
            $sizes = [];
            $tokens = preg_split('/[\s,\/|]+/u', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($tokens as $i => $t) {
                if (strcasecmp($t, 'free') === 0 && isset($tokens[$i + 1]) && strcasecmp($tokens[$i + 1], 'size') === 0) {
                    $sizes[] = 'Free size';

                    continue;
                }
                if (strcasecmp($t, 'size') === 0 && $sizes === ['Free size']) {
                    continue;
                }
                if (! preg_match(self::SIZE_TOKEN, $t)) {
                    break;
                }
                $sizes[] = strtoupper($t) === 'FREE' || strtoupper($t) === 'FREESIZE' ? 'Free size' : strtoupper($t);
            }
            $out['sizes'] = $sizes;
            $rest = str_replace($m[0], ' ', $rest);
        } else {
            if (preg_match('/free\s*size/iu', $rest)) {
                $out['sizes'][] = 'Free size';
                $rest = preg_replace('/free\s*size/iu', ' ', $rest);
            }
            if (preg_match_all('/(?<![A-Za-z])(XXXL|XXL|XL|XS|S|M|L)(?![A-Za-z])/u', $rest, $mm)) {
                $out['sizes'] = array_merge($out['sizes'], $mm[1]);
                $rest = preg_replace('/(?<![A-Za-z])(XXXL|XXL|XL|XS|S|M|L)(?![A-Za-z])/u', ' ', $rest);
            }
        }
        $out['sizes'] = array_values(array_unique($out['sizes']));

        // A bare number is the selling price when no cost was given.
        if ($out['sell'] === null && $out['cost'] === null && preg_match('/(?<![\w.])฿?\s*(\d+(?:\.\d+)?)\s*(?:฿|บาท|baht|thb)?(?![\w.])/iu', $rest, $m)) {
            $out['sell'] = (float) $m[1];
            $rest = str_replace($m[0], ' ', $rest);
        }

        $out['name'] = trim(preg_replace('/\s+/u', ' ', preg_replace('/[:=|,]+/u', ' ', $rest)));

        return $out;
    }
}
