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

    'gsmarena_catalog' => [
        'endpoint' => env('GSM_ARENA_CATALOG_ENDPOINT', 'https://script.google.com/macros/s/AKfycbxNu27V2Y2LuKUIQMK8lX1y0joB6YmG6hUwB1fNeVbgzEh22TcDGrOak03Fk3uBHmz-/exec'),
    ],

    'bale' => [
        'listing_alerts' => env('BALE_LISTING_ALERTS', false),
        'token' => env('BALE_BOT_TOKEN'),
        'webhook_secret' => env('BALE_WEBHOOK_SECRET'),
        'webhook_origin' => env('BALE_WEBHOOK_ORIGIN'),
        'admin_mobile' => env('BALE_ADMIN_MOBILE'),
        'admin_user_id' => env('BALE_ADMIN_USER_ID'),
        'additional_admins' => env('BALE_ADDITIONAL_ADMINS', ''),
        'executive_admin_id' => env('BALE_EXECUTIVE_ADMIN_ID'),
        'technical_admin_id' => env('BALE_TECHNICAL_ADMIN_ID'),
    ],

    'telegram_price_reader' => [
        'token' => env('TELEGRAM_PRICE_READER_TOKEN'),
        'channels' => array_values(array_filter(array_map('trim', explode(',', env('TELEGRAM_PRICE_READER_CHANNELS', 'bamatelll,stokatkala,faratel545,parsimobilebaneh,tstmobile,shahabstore14'))))),
    ],

    'sms' => [
        'url' => env('SMS_API_URL', 'https://edge.ippanel.com/v1/api/send'),
        'authorization' => env('SMS_AUTHORIZATION', env('SMS_API_TOKEN')),
        'pattern_code' => env('SMS_PATTERN_CODE', 'f532bys7isf15yl'),
        'sending_type' => env('SMS_SENDING_TYPE', 'pattern'),
        'sender' => env('SMS_SENDER', '+983000505'),
        'timeout' => (int) env('SMS_TIMEOUT', 10),
    ],

];
