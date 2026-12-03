<?php

namespace App\Marketing;

use App\Models\Product;
use Illuminate\Support\Facades\Http;

/** Small Google Gemini client for marketing copy. Needs GEMINI_API_KEY (free tier works). */
class Gemini
{
    public static function enabled(): bool
    {
        return filled(config('services.gemini.key'));
    }

    public function generate(string $prompt): string
    {
        if (! self::enabled()) {
            throw new \RuntimeException('Gemini is not set up: add GEMINI_API_KEY to .env.');
        }

        $model = config('services.gemini.model', 'gemini-2.5-flash');
        $response = Http::timeout(40)->retry(2, 1500, throw: false)
            ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['temperature' => 0.9, 'responseMimeType' => 'application/json'],
            ]);

        if ($response->failed()) {
            throw new \RuntimeException('Gemini request failed ('.$response->status().'). Try again in a minute.');
        }

        return (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
    }

    /** @return array<int, string> marketplace title ideas */
    public function titleVariants(Product $product, int $count = 6): array
    {
        $prompt = "You write product titles for Thai marketplaces (TikTok Shop, Shopee, Lazada).\n"
            ."Product: {$product->name}\n"
            .($product->name_en ? "English name: {$product->name_en}\n" : '')
            .($product->category ? "Category: {$product->category}\n" : '')
            .($product->focus_keyword ? "Main search keyword (must appear): {$product->focus_keyword}\n" : '')
            .'Details: '.mb_substr(strip_tags((string) $product->description), 0, 600)."\n"
            ."Write {$count} different titles in Thai, 40–70 characters each, keyword near the start, no emojis, "
            .'no shop or person names, no false claims. Return only a JSON array of strings.';

        $titles = json_decode($this->generate($prompt), true);

        return collect(is_array($titles) ? $titles : [])
            ->filter(fn ($t) => is_string($t) && trim($t) !== '')
            ->map(fn ($t) => trim($t))
            ->unique()->take($count)->values()->all();
    }

    /**
     * Look at a product photo and suggest how to find it on 1688.
     *
     * @return array{keywords_cn: array<int,string>, keywords_en: array<int,string>, attributes: array<string, array<int,string>>, note: string}
     */
    public function sourcingHints(string $imageBytes, string $mime = 'image/jpeg'): array
    {
        if (! self::enabled()) {
            throw new \RuntimeException('Gemini is not set up: add GEMINI_API_KEY to .env.');
        }
        $model = config('services.gemini.model', 'gemini-2.5-flash');
        $prompt = 'You help a Thai online shop find this exact product on 1688.com (Chinese wholesale). '
            .'Return JSON: {"keywords_cn": [3-5 short Simplified Chinese search phrases a 1688 seller would use], '
            .'"keywords_en": [2-3 English phrases], "attributes": {"Size": [likely sizes], "Color": [visible or likely colours in English]}, '
            .'"note": "one sentence about what to check (material, size chart)"}. Only JSON.';

        $response = Http::timeout(60)->retry(2, 1500, throw: false)
            ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [['parts' => [
                    ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($imageBytes)]],
                    ['text' => $prompt],
                ]]],
                'generationConfig' => ['temperature' => 0.4, 'responseMimeType' => 'application/json'],
            ]);
        if ($response->failed()) {
            throw new \RuntimeException('Gemini request failed ('.$response->status().'). Try again in a minute.');
        }
        $json = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true) ?: [];

        return [
            'keywords_cn' => array_values(array_filter((array) ($json['keywords_cn'] ?? []), 'is_string')),
            'keywords_en' => array_values(array_filter((array) ($json['keywords_en'] ?? []), 'is_string')),
            'attributes' => array_map(fn ($v) => array_values(array_filter((array) $v, 'is_string')), (array) ($json['attributes'] ?? [])),
            'note' => (string) ($json['note'] ?? ''),
        ];
    }

    /**
     * Marketplace copy for a new product from its photo and the owner's caption (JSON schema output).
     *
     * @return array{title_th: string, description_th: string, name_en: string, name_my: string, category: string}
     */
    public function draftListing(string $caption, ?string $imageBytes = null, string $mime = 'image/jpeg'): array
    {
        if (! self::enabled()) {
            throw new \RuntimeException('Gemini is not set up: add GEMINI_API_KEY to .env.');
        }
        $model = config('services.gemini.model', 'gemini-2.5-flash');
        $prompt = 'You write listings for a Thai online shop on TikTok Shop, Shopee and Lazada. '
            .'From the photo and the owner note, return: title_th (Thai marketplace title, 40-80 characters, main keyword first, no emojis, '
            .'no shop or person names, no false claims), description_th (Thai, 3-6 short lines with material, fit, use, care), '
            .'name_en (short English product name), name_my (short Burmese product name), category (one or two English words). '
            ."Owner note: \"".mb_substr($caption, 0, 500)."\"";
        $str = ['type' => 'STRING'];
        $parts = [['text' => $prompt]];
        if ($imageBytes) {
            array_unshift($parts, ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($imageBytes)]]);
        }

        $response = Http::timeout(60)->retry(2, 1500, throw: false)
            ->withHeaders(['x-goog-api-key' => config('services.gemini.key')])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [['parts' => $parts]],
                'generationConfig' => [
                    'temperature' => 0.6,
                    'responseMimeType' => 'application/json',
                    'responseSchema' => [
                        'type' => 'OBJECT',
                        'properties' => ['title_th' => $str, 'description_th' => $str, 'name_en' => $str, 'name_my' => $str, 'category' => $str],
                        'required' => ['title_th', 'description_th', 'name_en', 'name_my', 'category'],
                    ],
                ],
            ]);
        if ($response->failed()) {
            throw new \RuntimeException('Gemini request failed ('.$response->status().').');
        }
        $json = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true) ?: [];

        return collect(['title_th', 'description_th', 'name_en', 'name_my', 'category'])
            ->mapWithKeys(fn ($k) => [$k => trim((string) ($json[$k] ?? ''))])->all();
    }

    /** 1688 search page link for a Chinese keyword (1688 expects GBK encoding). */
    public static function search1688Url(string $keyword): string
    {
        $gbk = @mb_convert_encoding($keyword, 'GBK', 'UTF-8') ?: $keyword;

        return 'https://s.1688.com/selloffer/offer_search.htm?keywords='.urlencode($gbk);
    }
}
