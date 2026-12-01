<?php

declare(strict_types=1);

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Horizon Name & Routing
    |--------------------------------------------------------------------------
    */

    'name' => env('HORIZON_NAME', env('APP_NAME', 'Darsora')),

    'domain' => env('HORIZON_DOMAIN'),

    'path' => env('HORIZON_PATH', 'horizon'),

    /*
    |--------------------------------------------------------------------------
    | Horizon Redis Connection & Prefix
    |--------------------------------------------------------------------------
    */

    'use' => env('HORIZON_REDIS_CONNECTION', 'queue'),

    'prefix' => env(
        'HORIZON_PREFIX',
        Str::slug((string) env('APP_NAME', 'darsora'), '_').'_horizon:'
    ),

    /*
    |--------------------------------------------------------------------------
    | Horizon Route Middleware
    |--------------------------------------------------------------------------
    */

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Queue Wait Time Thresholds (D12 12.33)
    |--------------------------------------------------------------------------
    */

    'waits' => [
        'redis:critical' => 30,
        'redis:attendance' => 60,
        'redis:notifications' => 60,
        'redis:bulk' => 180,
        'redis:documents' => 120,
        'redis:imports' => 300,
        'redis:exports' => 300,
        'redis:reports' => 180,
        'redis:default' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Trimming Times
    |--------------------------------------------------------------------------
    */

    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 10080,
        'failed' => 10080,
        'monitored' => 10080,
    ],

    'silenced' => [],

    'silenced_tags' => [],

    'metrics' => [
        'trim_snapshots' => [
            'job' => 24,
            'queue' => 24,
        ],
    ],

    'fast_termination' => false,

    'memory_limit' => 128,

    /*
    |--------------------------------------------------------------------------
    | Queue Worker Supervisors (D03 3.11)
    |--------------------------------------------------------------------------
    |
    | One supervisor per D03 3.11 queue with exact worker counts, timeouts,
    | tries, and backoff configuration.
    |
    */

    'defaults' => [
        'supervisor-critical' => [
            'connection' => 'redis',
            'queue' => ['critical'],
            'balance' => 'simple',
            'minProcesses' => 2,
            'maxProcesses' => 2,
            'memory' => 128,
            'timeout' => 60,
            'tries' => 5,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-attendance' => [
            'connection' => 'redis',
            'queue' => ['attendance'],
            'balance' => 'simple',
            'minProcesses' => 2,
            'maxProcesses' => 2,
            'memory' => 128,
            'timeout' => 120,
            'tries' => 3,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-notifications' => [
            'connection' => 'redis',
            'queue' => ['notifications'],
            'balance' => 'simple',
            'minProcesses' => 3,
            'maxProcesses' => 3,
            'memory' => 128,
            'timeout' => 60,
            'tries' => 3,
            'backoff' => [60, 300, 900],
            'nice' => 0,
        ],
        'supervisor-bulk' => [
            'connection' => 'redis',
            'queue' => ['bulk'],
            'balance' => 'simple',
            'minProcesses' => 2,
            'maxProcesses' => 2,
            'memory' => 256,
            'timeout' => 600,
            'tries' => 1,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-documents' => [
            'connection' => 'redis',
            'queue' => ['documents'],
            'balance' => 'simple',
            'minProcesses' => 2,
            'maxProcesses' => 2,
            'memory' => 256,
            'timeout' => 300,
            'tries' => 2,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-imports' => [
            'connection' => 'redis',
            'queue' => ['imports'],
            'balance' => 'simple',
            'minProcesses' => 1,
            'maxProcesses' => 1,
            'memory' => 256,
            'timeout' => 900,
            'tries' => 1,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-exports' => [
            'connection' => 'redis',
            'queue' => ['exports'],
            'balance' => 'simple',
            'minProcesses' => 1,
            'maxProcesses' => 1,
            'memory' => 256,
            'timeout' => 900,
            'tries' => 1,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-reports' => [
            'connection' => 'redis',
            'queue' => ['reports'],
            'balance' => 'simple',
            'minProcesses' => 1,
            'maxProcesses' => 1,
            'memory' => 256,
            'timeout' => 600,
            'tries' => 2,
            'backoff' => 0,
            'nice' => 0,
        ],
        'supervisor-default' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'simple',
            'minProcesses' => 2,
            'maxProcesses' => 2,
            'memory' => 128,
            'timeout' => 120,
            'tries' => 3,
            'backoff' => 0,
            'nice' => 0,
        ],
    ],

    'environments' => [
        'production' => [],
        'staging' => [],
        'local' => [],
    ],

    'watch' => [
        'app',
        'bootstrap',
        'config/**/*.php',
        'database/**/*.php',
        'modules/**/*.php',
        'routes',
        'composer.lock',
        'composer.json',
    ],
];
