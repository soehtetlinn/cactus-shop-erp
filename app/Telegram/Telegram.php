<?php

namespace App\Telegram;

use Illuminate\Support\Facades\Http;

/** Thin Telegram Bot API client. Every call is skipped while TELEGRAM_BOT_TOKEN is empty. */
class Telegram
{
    public static function enabled(): bool
    {
        return filled(config('telegram.bot_token'));
    }

    public static function isOwner(int|string|null $userId): bool
    {
        return $userId !== null && in_array((string) $userId, config('telegram.owner_ids', []), true);
    }

    /** @return array<int, string> */
    public static function owners(): array
    {
        return config('telegram.owner_ids', []);
    }

    public static function e(?string $text): string
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    public function call(string $method, array $params = []): array
    {
        if (! self::enabled()) {
            return ['ok' => false, 'description' => 'bot token not set'];
        }

        return Http::timeout(20)->asJson()
            ->post('https://api.telegram.org/bot'.config('telegram.bot_token').'/'.$method, $params)
            ->json() ?? ['ok' => false];
    }

    /** @param  array<int, array<int, array>>|null  $buttons  inline keyboard rows */
    public function send(int|string $chatId, string $html, ?array $buttons = null, array $extra = []): array
    {
        $params = ['chat_id' => $chatId, 'text' => $html, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true] + $extra;
        if ($buttons) {
            $params['reply_markup'] = ['inline_keyboard' => $buttons];
        }

        return $this->call('sendMessage', $params);
    }

    /** Upload a photo (bytes) with an optional HTML caption. */
    public function sendPhoto(int|string $chatId, string $bytes, string $caption = '', string $name = 'photo.jpg'): array
    {
        if (! self::enabled()) {
            return ['ok' => false];
        }

        return Http::timeout(60)->attach('photo', $bytes, $name)
            ->post('https://api.telegram.org/bot'.config('telegram.bot_token').'/sendPhoto', [
                'chat_id' => $chatId, 'caption' => $caption, 'parse_mode' => 'HTML',
            ])->json() ?? ['ok' => false];
    }

    public function answerCallback(string $id, string $text = ''): void
    {
        $this->call('answerCallbackQuery', ['callback_query_id' => $id, 'text' => $text]);
    }

    public function clearButtons(int|string $chatId, int $messageId): void
    {
        $this->call('editMessageReplyMarkup', ['chat_id' => $chatId, 'message_id' => $messageId, 'reply_markup' => ['inline_keyboard' => []]]);
    }

    /** Download a file by file_id. Returns raw bytes or null. */
    public function download(string $fileId): ?string
    {
        $path = data_get($this->call('getFile', ['file_id' => $fileId]), 'result.file_path');
        if (! $path) {
            return null;
        }
        $res = Http::timeout(60)->get('https://api.telegram.org/file/bot'.config('telegram.bot_token').'/'.$path);

        return $res->successful() ? $res->body() : null;
    }
}
