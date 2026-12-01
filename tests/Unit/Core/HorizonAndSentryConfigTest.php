<?php

declare(strict_types=1);

use Modules\Core\Logging\SentryScrubber;

it('configures Horizon supervisors matching all D03 3.11 queues', function (): void {
    $root = dirname(__DIR__, 3);

    /** @var array<string, array<string, mixed>> $defaults */
    $defaults = require $root.'/config/horizon.php';
    $supervisors = $defaults['defaults'];

    $expected = [
        'supervisor-critical' => ['queue' => ['critical'], 'workers' => 2, 'timeout' => 60, 'tries' => 5, 'backoff' => 0],
        'supervisor-attendance' => ['queue' => ['attendance'], 'workers' => 2, 'timeout' => 120, 'tries' => 3, 'backoff' => 0],
        'supervisor-notifications' => ['queue' => ['notifications'], 'workers' => 3, 'timeout' => 60, 'tries' => 3, 'backoff' => [60, 300, 900]],
        'supervisor-bulk' => ['queue' => ['bulk'], 'workers' => 2, 'timeout' => 600, 'tries' => 1, 'backoff' => 0],
        'supervisor-documents' => ['queue' => ['documents'], 'workers' => 2, 'timeout' => 300, 'tries' => 2, 'backoff' => 0],
        'supervisor-imports' => ['queue' => ['imports'], 'workers' => 1, 'timeout' => 900, 'tries' => 1, 'backoff' => 0],
        'supervisor-exports' => ['queue' => ['exports'], 'workers' => 1, 'timeout' => 900, 'tries' => 1, 'backoff' => 0],
        'supervisor-reports' => ['queue' => ['reports'], 'workers' => 1, 'timeout' => 600, 'tries' => 2, 'backoff' => 0],
        'supervisor-default' => ['queue' => ['default'], 'workers' => 2, 'timeout' => 120, 'tries' => 3, 'backoff' => 0],
    ];

    expect(array_keys($supervisors))->toBe(array_keys($expected));

    foreach ($expected as $name => $spec) {
        expect($supervisors[$name]['queue'])->toBe($spec['queue'])
            ->and($supervisors[$name]['minProcesses'])->toBe($spec['workers'])
            ->and($supervisors[$name]['maxProcesses'])->toBe($spec['workers'])
            ->and($supervisors[$name]['timeout'])->toBe($spec['timeout'])
            ->and($supervisors[$name]['tries'])->toBe($spec['tries'])
            ->and($supervisors[$name]['backoff'])->toBe($spec['backoff']);
    }

    /** @var array<string, mixed> $queueConfig */
    $queueConfig = require $root.'/config/queue.php';
    expect($queueConfig['connections']['redis']['connection'])->toBe('queue')
        ->and($queueConfig['connections']['redis']['after_commit'])->toBeTrue();
});

it('configures Sentry safely disabled without DSN and with cacheable scrubbing callbacks', function (): void {
    $root = dirname(__DIR__, 3);

    /** @var array<string, mixed> $sentryConfig */
    $sentryConfig = require $root.'/config/sentry.php';

    expect($sentryConfig['send_default_pii'])->toBeFalse()
        ->and($sentryConfig['traces_sample_rate'])->toBe(0.1)
        ->and($sentryConfig['max_request_body_size'])->toBe('none')
        ->and($sentryConfig['before_send'])->toBe([SentryScrubber::class, 'beforeSend'])
        ->and($sentryConfig['before_send_transaction'])->toBe([SentryScrubber::class, 'beforeSendTransaction'])
        ->and($sentryConfig['before_breadcrumb'])->toBe([SentryScrubber::class, 'beforeBreadcrumb']);
});
