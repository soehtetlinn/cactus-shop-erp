<?php

// Owner Telegram bot. Stays OFF while TELEGRAM_BOT_TOKEN is empty. Use a TEST bot first.
return [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    'owner_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('TELEGRAM_OWNER_IDS', ''))))),
    'miniapp_url' => env('MINIAPP_URL'),
    'album_wait_seconds' => 3,
    // Optional 1688 search with prices through an Apify actor (same as the n8n workflow).
    'apify_token' => env('APIFY_TOKEN'),
    'apify_1688_actor' => env('APIFY_1688_ACTOR'),
    'apify_max_results' => 3,
];
