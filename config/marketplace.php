<?php

// Marketplace API keys come only from .env. A platform stays disabled while its keys are empty.
return [
    'callback_url' => env('MARKETPLACE_CALLBACK_URL', rtrim((string) env('APP_URL', 'http://localhost:8088'), '/').'/marketplace/callback'),
    'overlap_days' => 3,
    'first_sync_days' => 30,
    'alert_days' => 14,
    'alert' => [
        'telegram_bot_token' => env('ALERT_TELEGRAM_BOT_TOKEN'),
        'telegram_chat_id' => env('ALERT_TELEGRAM_CHAT_ID'),
        'email' => env('ALERT_EMAIL'),
    ],
    'tiktok' => [
        'app_key' => env('TIKTOK_APP_KEY'),
        'app_secret' => env('TIKTOK_APP_SECRET'),
        'service_id' => env('TIKTOK_SERVICE_ID'),
        'auth_host' => 'https://auth.tiktok-shops.com',
        'api_host' => 'https://open-api.tiktokglobalshop.com',
    ],
    'shopee' => [
        'partner_id' => env('SHOPEE_PARTNER_ID'),
        'partner_key' => env('SHOPEE_PARTNER_KEY'),
        'host' => env('SHOPEE_HOST', 'https://partner.shopeemobile.com'),
    ],
    'lazada' => [
        'app_key' => env('LAZADA_APP_KEY'),
        'app_secret' => env('LAZADA_APP_SECRET'),
        'auth_host' => 'https://auth.lazada.com/rest',
        'api_host' => env('LAZADA_API_HOST', 'https://api.lazada.co.th/rest'),
    ],
];
