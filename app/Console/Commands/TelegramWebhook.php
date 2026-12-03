<?php

namespace App\Console\Commands;

use App\Telegram\Telegram;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('telegram:webhook {action : on, off or info}')]
#[Description('Point the bot (TELEGRAM_BOT_TOKEN) at APP_URL/telegram/webhook, remove it, or show its status. Run by hand; test bot first.')]
class TelegramWebhook extends Command
{
    public function handle(Telegram $tg): int
    {
        if (! Telegram::enabled()) {
            $this->error('TELEGRAM_BOT_TOKEN is empty: the bot is off.');

            return self::FAILURE;
        }

        $result = match ($this->argument('action')) {
            'on' => filled(config('telegram.webhook_secret'))
                ? $tg->call('setWebhook', [
                    'url' => rtrim((string) config('app.url'), '/').'/telegram/webhook',
                    'secret_token' => config('telegram.webhook_secret'),
                    'allowed_updates' => ['message', 'callback_query'],
                ])
                : ['ok' => false, 'description' => 'Set TELEGRAM_WEBHOOK_SECRET first (letters, digits, _ and -).'],
            'off' => $tg->call('deleteWebhook'),
            'info' => $tg->call('getWebhookInfo'),
            default => ['ok' => false, 'description' => 'Use on, off or info.'],
        };

        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return ($result['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
    }
}
