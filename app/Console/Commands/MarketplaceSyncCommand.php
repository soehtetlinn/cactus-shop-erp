<?php

namespace App\Console\Commands;

use App\Marketplace\MarketplaceSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('marketplace:sync {platform? : tiktok, shopee or lazada (default: all)} {--no-stock : Skip the platform stock snapshot}')]
#[Description('Refresh marketplace tokens, pull orders (last sync minus 3 days) and platform stock, warn about expiring connections')]
class MarketplaceSyncCommand extends Command
{
    public function handle(MarketplaceSync $sync): int
    {
        $keys = $this->argument('platform') ? [strtolower($this->argument('platform'))] : array_keys(MarketplaceSync::CLIENTS);

        foreach ($keys as $key) {
            $r = $sync->run($key, ! $this->option('no-stock'));
            $this->line(str_pad($key, 8).json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        foreach ($sync->alertExpiring() as $platform) {
            $this->warn("Expiry alert sent for {$platform}");
        }

        $announced = app(\App\Telegram\OrderNotifier::class)->run();
        if ($announced) {
            $this->line("Telegram: {$announced} new order(s) announced");
        }

        return self::SUCCESS;
    }
}
