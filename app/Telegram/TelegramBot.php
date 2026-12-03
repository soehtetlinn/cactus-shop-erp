<?php

namespace App\Telegram;

use App\Jobs\ProcessTelegramAlbum;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Owner bot: commands, photo → draft product, photo + "find" → 1688. */
class TelegramBot
{
    public function __construct(private Telegram $tg, private ProductDrafter $drafter, private SourcingFinder $finder) {}

    public function handle(array $update): void
    {
        if (isset($update['callback_query'])) {
            $this->callback($update['callback_query']);

            return;
        }
        $msg = $update['message'] ?? null;
        if (! $msg) {
            return;
        }
        $chat = $msg['chat']['id'];
        $from = $msg['from']['id'] ?? null;
        $text = trim((string) ($msg['text'] ?? ''));
        $command = Str::before(Str::before(strtolower($text), ' '), '@');

        if (! Telegram::isOwner($from)) {
            if (($msg['chat']['type'] ?? '') !== 'private') {
                return;
            }
            if ($command === '/id') {
                $this->tg->send($chat, "🆔 သင့် id: <code>{$from}</code>\nဆိုင်ပိုင်ရှင် ဖြစ်ရင် ဒီ id ကို ERP ရဲ့ <code>TELEGRAM_OWNER_IDS</code> ထဲ ထည့်ပါ။");

                return;
            }
            $url = config('telegram.miniapp_url');
            $this->tg->send($chat, '🌵 မင်္ဂလာပါ! ဆိုင်ရဲ့ ပစ္စည်းတွေကို ကြည့်ဖို့'.($url ? ' အောက်က ခလုတ်ကို နှိပ်ပါ။' : ' ခဏနေမှ ပြန်လာပါ။'),
                $url ? [[['text' => '🛍 Open shop', 'web_app' => ['url' => $url]]]] : null);

            return;
        }

        if (! empty($msg['photo'])) {
            $this->photo($msg);

            return;
        }

        match ($command) {
            '/start', '/help' => $this->tg->send($chat, $this->help()),
            '/id' => $this->tg->send($chat, "🆔 chat id: <code>{$chat}</code>"),
            '/orders' => $this->tg->send($chat, $this->ordersToday()),
            '/stock' => $this->tg->send($chat, $this->lowStock()),
            '/sync' => $this->sync($chat),
            '/find' => $this->tg->send($chat, "🔎 ပစ္စည်းပုံကို caption <b>find</b> (သို့) <b>ရှာ</b> နဲ့ ပို့ပါ။ အလေးချိန်ပါရင် ပိုတိကျတယ် — ဥပမာ <code>find 200g</code>"),
            default => $text !== '' ? $this->tg->send($chat, 'မသိတဲ့ command ပါ။ /help ကို ကြည့်ပါ။') : null,
        };
    }

    public function help(): string
    {
        return "🌵 <b>Cactus Shop bot</b>\n"
            ."/orders — ဒီနေ့ order (platform အလိုက်)\n"
            ."/stock — stock နည်း / ကုန်နေတဲ့ ပစ္စည်း\n"
            ."/sync — TikTok / Shopee / Lazada ကနေ အခုချက်ချင်း ဆွဲ\n"
            ."/find — ပုံနဲ့ 1688 ရှာနည်း\n"
            ."/id — chat id\n\n"
            ."📦 <b>ပစ္စည်းအသစ်တင်:</b> ပုံ (အများကြီးလည်းရ) + caption\n"
            ."<code>ဝယ် 120 ရောင်း 390 လက်ကျန် 10 size S,M,L https://…</code>\n"
            ."🔎 <b>1688 ရှာ:</b> ပုံ + caption <code>find 200g</code>";
    }

    private function photo(array $msg): void
    {
        $fileId = end($msg['photo'])['file_id']; // largest size
        $groupId = $msg['media_group_id'] ?? null;

        if ($groupId) {
            $key = "tg.album.{$groupId}";
            $first = Cache::lock("{$key}.lock", 10)->block(5, function () use ($key, $msg, $fileId) {
                $album = Cache::get($key);
                $isFirst = $album === null;
                $album ??= ['chat' => $msg['chat']['id'], 'files' => [], 'caption' => null];
                $album['files'][] = $fileId;
                $album['caption'] ??= $msg['caption'] ?? null;
                Cache::put($key, $album, now()->addMinutes(10));

                return $isFirst;
            });
            if ($first) {
                ProcessTelegramAlbum::dispatch($groupId)->delay(now()->addSeconds((int) config('telegram.album_wait_seconds', 3)));
            }

            return;
        }

        $this->media($msg['chat']['id'], [$fileId], $msg['caption'] ?? null);
    }

    /** Album collected (or a single photo): decide what to do with it. */
    public function media(int|string $chat, array $files, ?string $caption): void
    {
        if (trim((string) $caption) === '') {
            $token = Str::lower(Str::random(10));
            Cache::put("tg.pending.{$token}", ['chat' => $chat, 'files' => $files], now()->addDay());
            $this->tg->send($chat, 'ဒီပုံနဲ့ ဘာလုပ်မလဲ?', [[
                ['text' => '📦 ပစ္စည်းတင်', 'callback_data' => "add:{$token}"],
                ['text' => '🔎 1688 ရှာ', 'callback_data' => "find:{$token}"],
            ]]);

            return;
        }
        if (CaptionParser::isFind($caption)) {
            $this->tg->send($chat, $this->finder->find($files[0], $caption));

            return;
        }
        $this->draft($chat, $files, $caption);
    }

    private function draft(int|string $chat, array $files, ?string $caption): void
    {
        $product = $this->drafter->create($files, $caption);
        $this->tg->send($chat, $this->drafter->summary($product), $this->drafter->buttons($product));
    }

    private function callback(array $cb): void
    {
        $from = $cb['from']['id'] ?? null;
        if (! Telegram::isOwner($from)) {
            $this->tg->answerCallback($cb['id'], '⛔');

            return;
        }
        $chat = $cb['message']['chat']['id'] ?? $from;
        [$action, $arg] = array_pad(explode(':', (string) ($cb['data'] ?? ''), 2), 2, '');
        $this->tg->answerCallback($cb['id']);
        if (isset($cb['message']['message_id'])) {
            $this->tg->clearButtons($chat, $cb['message']['message_id']);
        }

        switch ($action) {
            case 'ok':
                $p = Product::find((int) $arg);
                if (! $p) {
                    $this->tg->send($chat, '⚠️ ပစ္စည်း မတွေ့တော့ပါ။');

                    return;
                }
                $this->drafter->approve($p);
                $this->tg->send($chat, '✅ #'.$p->id.' '.Telegram::e($p->name).' — ERP နဲ့ website မှာ တင်ပြီးပါပြီ။');
                $this->sendCards($chat, $p);

                return;
            case 'del':
                $p = Product::find((int) $arg);
                $ok = $p && $this->drafter->discard($p);
                $this->tg->send($chat, $ok ? '🗑 Draft ကို ဖျက်လိုက်ပါပြီ။' : '⚠️ Approve ပြီးသား (သို့) မရှိတော့လို့ မဖျက်ပါ။ ERP မှာ ပြင်ပါ။');

                return;
            case 'add':
            case 'find':
                $pending = Cache::pull("tg.pending.{$arg}");
                if (! $pending) {
                    $this->tg->send($chat, '⚠️ ပုံ သက်တမ်းကုန်သွားပြီ။ ပြန်ပို့ပါ။');

                    return;
                }
                $action === 'add'
                    ? $this->draft($pending['chat'], $pending['files'], null)
                    : $this->tg->send($pending['chat'], $this->finder->find($pending['files'][0], null));

                return;
        }
    }

    /** Listing cards (1:1 and 9:16) made on Approve; failures never block the approval. */
    private function sendCards(int|string $chat, Product $p): void
    {
        $paths = rescue(fn () => app(\App\Marketing\ListingImage::class)->generate($p), [], true);
        $disk = \Illuminate\Support\Facades\Storage::disk('public');
        foreach (['square' => '🟩 1:1', 'story' => '📱 9:16'] as $format => $label) {
            if (isset($paths[$format]) && $disk->exists($paths[$format])) {
                $this->tg->sendPhoto($chat, $disk->get($paths[$format]), $label, "{$format}.jpg");
            }
        }
    }

    public function ordersToday(): string
    {
        $tz = 'Asia/Bangkok';
        $from = Carbon::now($tz)->startOfDay();
        $orders = SalesOrder::with('lines')
            ->whereBetween('ordered_at', [$from->copy()->setTimezone(config('app.timezone')), $from->copy()->endOfDay()->setTimezone(config('app.timezone'))])
            ->where('status', '!=', 'Cancelled')->get();

        $lines = ['🧾 <b>ဒီနေ့ order</b> ('.$from->format('Y-m-d').')'];
        foreach ($orders->groupBy('platform') as $platform => $group) {
            $lines[] = Telegram::e($platform).': '.$group->count().' ခု · ฿'.number_format($group->sum(fn ($o) => $o->total), 2);
        }
        $lines[] = $orders->isEmpty() ? 'ဒီနေ့ order မရှိသေးပါ။' : '<b>စုစုပေါင်း: '.$orders->count().' ခု · ฿'.number_format($orders->sum(fn ($o) => $o->total), 2).'</b>';

        return implode("\n", $lines);
    }

    public function lowStock(): string
    {
        $variants = ProductVariant::with('product')->withOnHand()->lowStock()->orderBy('sku')->limit(60)->get();
        if ($variants->isEmpty()) {
            return '✅ Stock နည်းနေတာ မရှိပါ။';
        }
        $out = $variants->filter(fn ($v) => $v->on_hand <= 0);
        $low = $variants->filter(fn ($v) => $v->on_hand > 0);
        $row = fn ($v) => '• '.Telegram::e($v->sku).' '.Telegram::e(Str::limit($v->product?->name ?? '', 30)).' — ကျန် '.$v->on_hand;

        return trim(($out->isNotEmpty() ? "❌ <b>ကုန်နေပြီ</b>\n".$out->map($row)->implode("\n")."\n\n" : '')
            .($low->isNotEmpty() ? "⚠️ <b>နည်းနေပြီ</b> (reorder point အောက်)\n".$low->map($row)->implode("\n") : ''));
    }

    private function sync(int|string $chat): void
    {
        $this->tg->send($chat, '⏳ Sync လုပ်နေတယ်…');
        Artisan::call('marketplace:sync');
        $this->tg->send($chat, '✅ done');
    }
}
