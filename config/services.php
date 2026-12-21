
<?php

return [
    'google_translate' => [
        'key' => env('GOOGLE_TRANSLATE_KEY'),
    ],

    'footlive' => [
        'bot_token' => env('FOOTLIVE_BOT_TOKEN'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'sportapi' => [
        'key' => env('SPORTAPI_KEY'),
        'base_url' => env('SPORTAPI_BASE_URL', 'https://sportapi.ai/api'),
        'enabled' => true, // Used for original English player names and selected fallback data.
    ],

    'api_football' => [
        // API-Football is the active provider for scores, status, statistics, lineups and events.
        'enabled' => false, // Paused while KoraFor is the active provider.
        'key' => env('API_FOOTBALL_KEY'),
        'secondary_key' => env('API_FOOTBALL_KEY_2'),
    ],
];
