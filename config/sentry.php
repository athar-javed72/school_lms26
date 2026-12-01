<?php

declare(strict_types=1);

use Modules\Core\Logging\SentryScrubber;

return [
    'dsn' => env('SENTRY_LARAVEL_DSN') ?: null,

    'release' => env('SENTRY_RELEASE'),

    'environment' => env('SENTRY_ENVIRONMENT'),

    'sample_rate' => env('SENTRY_SAMPLE_RATE') === null ? 1.0 : (float) env('SENTRY_SAMPLE_RATE'),

    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null ? 0.1 : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    'profiles_sample_rate' => env('SENTRY_PROFILES_SAMPLE_RATE') === null ? null : (float) env('SENTRY_PROFILES_SAMPLE_RATE'),

    'send_default_pii' => false,

    'max_request_body_size' => 'none',

    'before_send' => [SentryScrubber::class, 'beforeSend'],

    'before_send_transaction' => [SentryScrubber::class, 'beforeSendTransaction'],

    'before_breadcrumb' => [SentryScrubber::class, 'beforeBreadcrumb'],

    'enable_logs' => false,

    'enable_metrics' => false,

    'ignore_transactions' => [
        '/up',
        '/internal/health/ready',
        '/^\/(horizon|telescope|_debugbar)(\/|$)/',
    ],

    'breadcrumbs' => [
        'logs' => true,
        'cache' => true,
        'livewire' => false,
        'sql_queries' => true,
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => true,
        'notifications' => true,
    ],

    'crons' => [
        'monitor_scheduled_tasks' => false,
        'exclude_scheduled_tasks' => [],
    ],

    'tracing' => [
        'queue_job_transactions' => true,
        'queue_jobs' => true,
        'sql_queries' => true,
        'sql_bindings' => false,
        'sql_origin' => true,
        'sql_origin_threshold_ms' => 100,
        'views' => true,
        'livewire' => false,
        'http_client_requests' => true,
        'http_client_requests_origin' => true,
        'http_client_requests_origin_threshold_ms' => 250,
        'cache' => true,
        'redis_commands' => false,
        'redis_origin' => true,
        'notifications' => true,
        'missing_routes' => false,
        'continue_after_response' => true,
        'default_integrations' => true,
    ],
];
