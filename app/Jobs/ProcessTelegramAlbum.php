<?php

namespace App\Jobs;

use App\Telegram\TelegramBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Runs ~3 s after the first photo of an album, once all photos have arrived. */
class ProcessTelegramAlbum implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(public string $groupId) {}

    public function handle(TelegramBot $bot): void
    {
        $album = Cache::pull("tg.album.{$this->groupId}");
        if ($album) {
            $bot->media($album['chat'], $album['files'], $album['caption']);
        }
    }
}
