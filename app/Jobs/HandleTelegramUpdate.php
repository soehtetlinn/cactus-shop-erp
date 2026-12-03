<?php

namespace App\Jobs;

use App\Telegram\TelegramBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class HandleTelegramUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public array $update) {}

    public function handle(TelegramBot $bot): void
    {
        $bot->handle($this->update);
    }
}
