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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google_books' => [
        'api_key' => env('GOOGLE_BOOKS_API_KEY', ''),
    ],

    'smartschool' => [
        'client_id' => env('SMARTSCHOOL_CLIENT_ID'),
        'client_secret' => env('SMARTSCHOOL_CLIENT_SECRET'),
        'url' => env('SMARTSCHOOL_URL'),
        'redirect_uri' => env('SMARTSCHOOL_REDIRECT_URI'),
        'sender' => env('SMARTSCHOOL_SENDER_USER'),
        'oauth_url' => env('SMARTSCHOOL_OAUTH_URL'), // je eigen Smartschool-platform
        'wsdl'       => env('SMARTSCHOOL_WSDL'),
        'accesscode' => env('SMARTSCHOOL_ACCESSCODE'),
        'coaccount_test_student' => env('SMARTSCHOOL_COACCOUNT_TEST_STUDENT',''),
        'coaccount_test_slot' => (int) env('SMARTSCHOOL_COACCOUNT_TEST_SLOT',3),
        'identifier'   => env('SMARTSCHOOL_USER_IDENTIFIER_FIELD', 'username'),
    ],

];
