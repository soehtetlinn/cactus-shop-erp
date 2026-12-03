<?php

namespace App\Http\Controllers\Marketplace;

use App\Filament\Pages\MarketplaceConnections;
use App\Http\Controllers\Controller;
use App\Marketplace\MarketplaceSync;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;

/** OAuth return URL for all three marketplaces: ?state=tiktok|lazada or ?p=shopee. */
class CallbackController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->hasRole('Admin'), 403, 'Sign in to the ERP as an Admin first, then click Authorize again.');

        $key = strtolower((string) ($request->query('state') ?: $request->query('p')));
        abort_unless(array_key_exists($key, MarketplaceSync::CLIENTS), 404);

        $client = MarketplaceSync::client($key);
        abort_unless($client->enabled(), 404);

        try {
            $token = $client->connect($request);
            Notification::make()->success()->title("{$client->platform()} connected: {$token->shop_name}")->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->danger()->title("{$client->platform()} connection failed")->body($e->getMessage())->persistent()->send();
        }

        return redirect(MarketplaceConnections::getUrl());
    }
}
