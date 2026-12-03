<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Storefront\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class CatalogController extends Controller
{
    private const HEADERS = [
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, OPTIONS',
        'Access-Control-Allow-Headers' => 'Content-Type',
    ];

    public function show(): JsonResponse
    {
        try {
            return response()->json(app(Catalog::class)->cached(), 200, self::HEADERS + ['Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            Log::error('Catalog failed: '.$e->getMessage());

            return response()->json(['error' => 'Catalog is temporarily unavailable'], 503, self::HEADERS);
        }
    }

    public function options(): JsonResponse
    {
        return response()->json(null, 204, self::HEADERS + ['Access-Control-Max-Age' => '86400']);
    }
}
