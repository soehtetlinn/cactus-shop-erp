<?php

namespace App\Telegram;

use App\Models\SalesOrder;
use App\Models\Setting;

/** After each marketplace sync: tell the owners about new API orders (max 10 per message). */
class OrderNotifier
{
    public const WATERMARK = 'telegram_order_watermark';

    public function __construct(private Telegram $tg) {}

    /** @return int orders announced */
    public function run(): int
    {
        if (! Telegram::enabled() || ! Telegram::owners()) {
            return 0;
        }
        $mark = Setting::get(self::WATERMARK);
        $maxId = (int) SalesOrder::where('source', 'API')->max('id');

        if ($mark === null) {
            // First run: remember where we are, don't flood the chat with old orders.
            Setting::updateOrCreate(['key' => self::WATERMARK], ['value' => (string) $maxId, 'description' => 'Last sales order id announced on Telegram']);

            return 0;
        }

        $orders = SalesOrder::where('source', 'API')->where('id', '>', (int) $mark)->orderBy('id')
            ->with('lines.variant')->get();
        if ($orders->isEmpty()) {
            return 0;
        }

        foreach ($orders->chunk(10) as $chunk) {
            $text = $chunk->map(fn (SalesOrder $o) => $this->format($o))->implode("\n\n");
            foreach (Telegram::owners() as $chat) {
                $this->tg->send($chat, $text);
            }
        }
        Setting::updateOrCreate(['key' => self::WATERMARK], ['value' => (string) $orders->max('id')]);

        return $orders->count();
    }

    public function format(SalesOrder $o): string
    {
        $e = [Telegram::class, 'e'];
        $lines = $o->lines->map(function ($l) use ($e) {
            $v = $l->variant;
            $left = $v?->on_hand ?? 0;
            $low = $v && $left <= (int) $v->reorder_point ? ' ⚠️LOW' : '';

            return $e($v?->sku ?? $l->external_sku)." × {$l->qty} (ကျန် {$left}{$low})";
        })->implode("\n");

        return '🛒 <b>Order အသစ် · '.$e($o->platform)."</b>\n#".$e($o->order_no)."\n{$lines}\n฿".number_format($o->total, 2);
    }
}
