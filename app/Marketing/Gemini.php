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
}
