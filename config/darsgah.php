<?php

declare(strict_types=1);

return [
    'product_name' => env('DARSGAH_PRODUCT_NAME', 'Darsgah'),

    'root_domain' => env('DARSGAH_ROOT_DOMAIN', 'darsgah.test'),

    'support_email' => env('DARSGAH_SUPPORT_EMAIL', 'support@darsgah.test'),

    'hosts' => [
        'platform' => env('DARSGAH_PLATFORM_HOST', 'platform.darsgah.test'),
        'adms' => env('DARSGAH_ADMS_HOST', 'adms.darsgah.test'),
        'hooks' => env('DARSGAH_HOOKS_HOST', 'hooks.darsgah.test'),
        'api' => env('DARSGAH_API_HOST', 'api.darsgah.test'),
    ],

    // D04 4.7 reserved tenant subdomain slugs
    'reserved_slugs' => [
        'www',
        'app',
        'api',
        'platform',
        'admin',
        'adms',
        'hooks',
        'mail',
        'smtp',
        'static',
        'assets',
        'cdn',
        'status',
        'help',
        'support',
        'docs',
        'billing',
        'test',
        'staging',
        'demo',
    ],
];
