<?php

namespace App\Sourcing;

/**
 * Reads the size / colour (SKU) options of a 1688 offer from its page source or
 * from the JSON a scraper returns. 1688 embeds the data as "skuProps" (option
 * lists) and "skuInfoMap" / "skuMap" (price + stock per combination).
 *
 * Result:
 *  [
 *    'offer_id' => '123', 'title' => '…', 'shop' => '…', 'price_cny' => 12.5,
 *    'attributes' => ['颜色' => ['黑色', '白色'], '尺码' => ['M', 'L']],
 *    'skus' => [['props' => ['颜色' => '黑色', '尺码' => 'M'], 'price' => 12.5, 'stock' => 300], …],
 *  ]
 */
class Offer1688Parser
{
    public function parse(string $source, ?string $url = null): array
    {
        $source = trim($source);
        $data = $this->decode($source);

        $props = $data ? $this->findKey($data, ['skuProps', 'skuPropsList', 'sku_props']) : $this->jsonAfterKey($source, 'skuProps');
        $map = $data ? $this->findKey($data, ['skuInfoMap', 'skuMap', 'skuInfoMapOriginal']) : ($this->jsonAfterKey($source, 'skuInfoMap') ?? $this->jsonAfterKey($source, 'skuMap'));

        $attributes = [];
        foreach ((array) $props as $prop) {
            $name = trim((string) ($prop['prop'] ?? $prop['name'] ?? $prop['propName'] ?? ''));
            $values = collect($prop['value'] ?? $prop['values'] ?? [])
                ->map(fn ($v) => trim((string) (is_array($v) ? ($v['name'] ?? $v['value'] ?? '') : $v)))
                ->filter()->unique()->values()->all();
            if ($name !== '' && $values) {
                $attributes[$name] = $values;
            }
        }

        $names = array_keys($attributes);
        $skus = [];
        foreach ((array) $map as $key => $info) {
            if (! is_array($info)) {
                continue;
            }
            $spec = (string) ($info['specAttrs'] ?? $key);
            $parts = preg_split('/&gt;|>/u', html_entity_decode($spec));
            $propsOfSku = [];
            foreach ($parts as $i => $value) {
                $propsOfSku[$names[$i] ?? 'Option '.($i + 1)] = trim($value);
            }
            $skus[] = [
                'props' => $propsOfSku,
                'price' => $this->num($info['discountPrice'] ?? $info['price'] ?? null),
                'stock' => isset($info['canBookCount']) ? (int) $info['canBookCount'] : (isset($info['stock']) ? (int) $info['stock'] : null),
                'sku_id' => isset($info['skuId']) ? (string) $info['skuId'] : null,
            ];
        }

        // Options only, no per-SKU data: build the combinations ourselves.
        if (! $skus && $attributes) {
            foreach ($this->combinations($attributes) as $combo) {
                $skus[] = ['props' => $combo, 'price' => null, 'stock' => null, 'sku_id' => null];
            }
        }

        $prices = array_filter(array_column($skus, 'price'), fn ($p) => $p !== null && $p > 0);
        $basePrice = $prices ? min($prices) : $this->num($data ? $this->findKey($data, ['price', 'priceDisplay', 'minPrice']) : $this->scalarAfterKey($source, 'priceDisplay'));

        return [
            'offer_id' => $this->offerId($url, $source, $data),
            'title' => $this->str($data ? $this->findKey($data, ['subject', 'title', 'offerTitle']) : ($this->scalarAfterKey($source, 'subject') ?? $this->htmlTitle($source))),
            'shop' => $this->str($data ? $this->findKey($data, ['companyName', 'shopName', 'sellerName']) : ($this->scalarAfterKey($source, 'companyName') ?? $this->scalarAfterKey($source, 'shopName'))),
            'price_cny' => $basePrice,
            'attributes' => $attributes,
            'skus' => $skus,
        ];
    }

    public static function offerIdFromUrl(?string $url): ?string
    {
        return $url && preg_match('~(?:offer/|offerId=|offer_id=)(\d{6,})~', $url, $m) ? $m[1] : null;
    }

    // ---- helpers ------------------------------------------------------------

    private function decode(string $source): ?array
    {
        if ($source !== '' && ($source[0] === '{' || $source[0] === '[')) {
            $json = json_decode($source, true);

            return is_array($json) ? $json : null;
        }

        return null;
    }

    /** Depth-first search for the first value under any of the keys. */
    private function findKey(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null && $data[$key] !== '' && $data[$key] !== []) {
                return $data[$key];
            }
        }
        foreach ($data as $value) {
            if (is_array($value) && ($found = $this->findKey($value, $keys)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** Extract the JSON array/object that follows "key": in raw page source. */
    private function jsonAfterKey(string $source, string $key): ?array
    {
        if (! preg_match('/["\']?'.preg_quote($key, '/').'["\']?\s*[:=]\s*([\[{])/u', $source, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $start = $m[1][1];
        $open = $source[$start];
        $close = $open === '[' ? ']' : '}';
        $depth = 0;
        $inString = false;
        $len = strlen($source);
        for ($i = $start; $i < $len; $i++) {
            $c = $source[$i];
            if ($inString) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === '"') {
                    $inString = false;
                }

                continue;
            }
            if ($c === '"') {
                $inString = true;
            } elseif ($c === $open) {
                $depth++;
            } elseif ($c === $close && --$depth === 0) {
                $json = json_decode(substr($source, $start, $i - $start + 1), true);

                return is_array($json) ? $json : null;
            }
        }

        return null;
    }

    private function scalarAfterKey(string $source, string $key): ?string
    {
        return preg_match('/"'.preg_quote($key, '/').'"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $source, $m) ? json_decode('"'.$m[1].'"') : null;
    }

    private function htmlTitle(string $source): ?string
    {
        return preg_match('~<title>(.*?)</title>~isu', $source, $m) ? trim(preg_replace('/\s*-\s*阿里巴巴.*$/u', '', html_entity_decode($m[1]))) : null;
    }

    private function offerId(?string $url, string $source, ?array $data): ?string
    {
        return self::offerIdFromUrl($url)
            ?? ($data ? $this->str($this->findKey($data, ['offerId', 'offer_id'])) : null)
            ?? (preg_match('/"offerId"\s*:\s*"?(\d{6,})/', $source, $m) ? $m[1] : null);
    }

    private function num(mixed $v): ?float
    {
        if (is_array($v)) {
            $v = reset($v);
        }
        if ($v === null || $v === '') {
            return null;
        }
        if (is_string($v) && preg_match('/\d+(?:\.\d+)?/', $v, $m)) {
            return (float) $m[0];
        }

        return is_numeric($v) ? (float) $v : null;
    }

    private function str(mixed $v): ?string
    {
        return is_scalar($v) && trim((string) $v) !== '' ? trim((string) $v) : null;
    }

    private function combinations(array $attributes): array
    {
        $result = [[]];
        foreach ($attributes as $name => $values) {
            $next = [];
            foreach ($result as $partial) {
                foreach ($values as $value) {
                    $next[] = $partial + [$name => $value];
                }
            }
            $result = $next;
        }

        return $result;
    }
}
