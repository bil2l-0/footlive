
<?php

return [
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

    'api_football' => [
        // Keep the existing keys, but disable all API-Football requests by default
        // during the KoraLive trial. Re-enable with API_FOOTBALL_ENABLED=true.
        'enabled' => env('API_FOOTBALL_ENABLED', false),
        'key' => env('API_FOOTBALL_KEY'),
        'secondary_key' => env('API_FOOTBALL_KEY_2'),
    ],
];
