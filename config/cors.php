<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your CORS settings for your application.
    |
    */

    'paths' => ['api/*', 'auth/*', 'sanctum/csrf'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'http://localhost:5173',
        'http://localhost:3000',
        'https://sso-frappe-trial-fe.vercel.app',
        env('FRONTEND_URL'),
    ],

    'allowed_origin_patterns' => [],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
