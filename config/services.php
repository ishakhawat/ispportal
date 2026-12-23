<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // The live map's pictures. OpenStreetMap's own server is for light use: set your own provider when many staff keep the map open.
    'map' => [
        'url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'credit' => env('MAP_TILE_CREDIT', '© OpenStreetMap contributors'),
    ],

    // Addresses on the management VPN, used in the setup commands shown for each router.
    'network' => [
        'radius_address' => env('NETWORK_RADIUS_ADDRESS'),
        'portal_address' => env('NETWORK_PORTAL_ADDRESS'),
        // Who was online when, on which IP: police and BTRC ask for it, so never less than 90 days, whatever .env says.
        'keep_records_days' => max(90, (int) env('RADIUS_KEEP_DAYS', 400)),
    ],

];
