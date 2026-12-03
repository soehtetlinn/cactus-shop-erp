<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Product;
use App\Sourcing\VariantDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * For n8n (or any scraper): POST a 1688 offer and get it saved as a "1688 match".
 *   POST /api/sourcing/offers   Authorization: Bearer <SOURCING_API_TOKEN>
 *   { "url": "https://detail.1688.com/offer/123.html", "source": "<page html or scraper json>", "listing_id": 5 }
 */
class SourcingController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $token = (string) config('services.sourcing.token');
        if ($token === '') {
            return response()->json(['error' => 'Sourcing API is disabled (SOURCING_API_TOKEN is empty)'], 503);
        }
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'url' => ['nullable', 'url', 'max:500'],
            'source' => ['nullable'],
            'listing_id' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer'],
        ]);
        $source = is_array($data['source'] ?? null) ? json_encode($data['source'], JSON_UNESCAPED_UNICODE) : ($data['source'] ?? null);
        if (blank($data['url'] ?? null) && blank($source)) {
            return response()->json(['error' => 'Send url and/or source'], 422);
        }

        try {
            $candidate = app(VariantDiscovery::class)->discover(
                $data['url'] ?? null,
                $source,
                isset($data['listing_id']) ? Listing::find($data['listing_id']) : null,
                isset($data['product_id']) ? Product::find($data['product_id']) : null,
            );
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $candidate->id,
            'offer_id' => $candidate->offer_id,
            'title' => $candidate->title,
            'price_cny' => $candidate->price_cny !== null ? (float) $candidate->price_cny : null,
            'attributes' => collect($candidate->raw_skus['attributes'] ?? [])->mapWithKeys(fn ($a) => [$a['name'] => array_column($a['values'], 'value')]),
            'sku_count' => count($candidate->raw_skus['skus'] ?? []),
        ], 201);
    }
}
