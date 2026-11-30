<?php

declare(strict_types=1);

return [
    'product_name' => env('DARSORA_PRODUCT_NAME', 'Darsora'),

    'root_domain' => env('DARSORA_ROOT_DOMAIN', 'darsora.test'),

    'support_email' => env('DARSORA_SUPPORT_EMAIL', 'support@darsora.test'),

    'hosts' => [
        'platform' => env('DARSORA_PLATFORM_HOST', 'platform.darsora.test'),
        'adms' => env('DARSORA_ADMS_HOST', 'adms.darsora.test'),
        'hooks' => env('DARSORA_HOOKS_HOST', 'hooks.darsora.test'),
        'api' => env('DARSORA_API_HOST', 'api.darsora.test'),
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
