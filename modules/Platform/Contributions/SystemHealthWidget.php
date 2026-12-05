<?php

declare(strict_types=1);

namespace Modules\Platform\Contributions;

use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Platform\Services\SystemHealthReader;

final class SystemHealthWidget implements DashboardWidget
{
    public function __construct(
        private readonly SystemHealthReader $health,
    ) {}

    public function key(): string
    {
        return 'platform.system_health';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.system_health';
    }

    public function moduleKey(): string
    {
        return 'platform';
    }

    public function permission(): string
    {
        return 'platform.organization.view';
    }

    public function width(): int
    {
        return 6;
    }

    public function roles(): array
    {
        return [];
    }

    public function portals(): array
    {
        return ['platform'];
    }

    public function source(): string
    {
        return 'live';
    }

    public function isVisible(): bool
    {
        return true;
    }

    public function payload(): array
    {
        $snapshot = $this->health->snapshot();
        $queueSize = null;
        if (is_array($snapshot['queues']) && isset($snapshot['queues'][0]['size'])) {
            $queueSize = $snapshot['queues'][0]['size'];
        }

        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => true,
            'as_of' => null,
            'empty' => false,
            'body' => [
                'lines' => [
                    [
                        'label' => __('reporting::widgets.health_queues'),
                        'value' => $queueSize === null
                            ? __('reporting::widgets.health_unavailable')
                            : (string) $queueSize,
                    ],
                    [
                        'label' => __('reporting::widgets.health_failed_jobs'),
                        'value' => (string) count($snapshot['failed_jobs']),
                    ],
                    [
                        'label' => __('reporting::widgets.health_documents'),
                        'value' => $snapshot['gotenberg'] === 'ok'
                            ? __('reporting::widgets.health_ok')
                            : __('reporting::widgets.health_unavailable'),
                    ],
                    [
                        'label' => __('reporting::widgets.health_webhooks'),
                        'value' => (string) $snapshot['webhook_failures'],
                    ],
                ],
            ],
        ];
    }
}
