<?php

namespace App\Marketing;

use Illuminate\Support\Facades\Http;

/**
 * Optional Cloudflare Workers AI (FLUX) background scene for listing cards.
 * Only an EMPTY background is generated; the real product photo is placed on top unchanged.
 */
class SceneGenerator
{
    /** Always added to the prompt. */
    public const RULES = 'Empty background only, the centre left completely empty for a product to be placed later. '
        .'No people, no person, no face, no hands, no fingers, no body parts, no text, no letters, no numbers, '
        .'no logos, no watermark, no product. Photorealistic, soft natural light, shallow depth of field.';

    public static function enabled(): bool
    {
        return filled(config('services.cloudflare_ai.account_id')) && filled(config('services.cloudflare_ai.token'));
    }

    public static function prompt(?string $category, ?string $style = null): string
    {
        $theme = $style ?: match (true) {
            str_contains(strtolower((string) $category), 'plant'), str_contains(strtolower((string) $category), 'cactus') => 'a sunny wooden shelf by a window with soft green tones',
            default => 'a clean modern lifestyle table top with soft pastel tones',
        };

        return "Product photography backdrop: {$theme}. ".self::RULES;
    }

    /** @return string|null JPEG/PNG bytes */
    public function generate(?string $category, ?string $style = null): ?string
    {
        if (! self::enabled()) {
            return null;
        }
        $account = config('services.cloudflare_ai.account_id');
        $model = config('services.cloudflare_ai.model', '@cf/black-forest-labs/flux-1-schnell');

        $res = Http::timeout(90)->withToken((string) config('services.cloudflare_ai.token'))
            ->post("https://api.cloudflare.com/client/v4/accounts/{$account}/ai/run/{$model}", [
                'prompt' => self::prompt($category, $style),
                'steps' => 6,
            ]);
        $b64 = data_get($res->json(), 'result.image');
        if (! $res->successful() || ! is_string($b64)) {
            throw new \RuntimeException('Cloudflare AI scene failed ('.$res->status().').');
        }

        return base64_decode($b64) ?: null;
    }
}
