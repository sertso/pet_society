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

    // Google sign-in: OAuth client ids (web + Android) that may appear as the ID token audience.
    'google' => [
        // Client ids are public (they ship inside the app); the web client is the default audience
        // so a host without GOOGLE_CLIENT_IDS still accepts sign-ins from the app.
        'client_ids' => array_values(array_filter(explode(',', (string) env('GOOGLE_CLIENT_IDS',
            '553817056746-qefvbd7d6crrmeviia0qrrcrgkkgco6i.apps.googleusercontent.com')))),
        'certs_url' => 'https://www.googleapis.com/oauth2/v3/certs',
    ],

];
