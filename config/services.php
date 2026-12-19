<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Static bearer token untuk API yang dikonsumsi frontend (Next.js). Generate: php artisan api:frontend-token
    'frontend' => [
        'api_token' => env('FRONTEND_API_TOKEN'),
    ],

    // Feed Instagram di beranda (Instagram API with Instagram Login). Token TIDAK di .env: ditempel admin di CMS
    // (Konten Website → Instagram), disimpan terenkripsi di tabel settings dan diperpanjang otomatis.
    'instagram' => [
        'graph_url' => env('INSTAGRAM_GRAPH_URL', 'https://graph.instagram.com'),
        'graph_version' => env('INSTAGRAM_GRAPH_VERSION', 'v23.0'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
