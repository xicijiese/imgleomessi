<?php

return [

    'wechat_mini' => [
        'auth_enabled' => env('WECHAT_MINI_AUTH_ENABLED', false),
        'email_binding_enabled' => env('WECHAT_MINI_EMAIL_BINDING_ENABLED', false),
        'share_environment' => env('WECHAT_MINI_SHARE_ENVIRONMENT', env('APP_ENV') === 'production' ? 'release' : 'develop'),
        'app_id' => env('WECHAT_MINI_APP_ID'),
        'app_secret' => env('WECHAT_MINI_APP_SECRET'),
        // 专用审核配置不改变网站图片存储方式；未启用时沿用既有后台配置。
        'avatar_safety' => [
            'enabled' => env('WECHAT_MINI_AVATAR_SAFETY_ENABLED', false),
            'secret_id' => env('WECHAT_MINI_AVATAR_SECRET_ID', ''),
            'secret_key' => env('WECHAT_MINI_AVATAR_SECRET_KEY', ''),
            'bucket' => env('WECHAT_MINI_AVATAR_BUCKET', ''),
            'region' => env('WECHAT_MINI_AVATAR_REGION', ''),
        ],
    ],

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

];
