<?php

namespace App\Http\Controllers\Telegram;

use App\Http\Controllers\Controller;
use App\Jobs\HandleTelegramUpdate;
use App\Telegram\Telegram;
use Illuminate\Http\Request;

/** POST /telegram/webhook: check the secret header, queue the update, answer 200 at once. */
class WebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless(Telegram::enabled(), 404);
        $secret = (string) config('telegram.webhook_secret');
        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $update = $request->json()->all();
        if ($update) {
            HandleTelegramUpdate::dispatch($update);
        }

        return response()->json(['ok' => true]);
    }
}
