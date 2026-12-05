<?php

declare(strict_types=1);

namespace Modules\Platform\Contributions;

use Modules\Core\Contracts\Dashboard\DashboardWidget;
use Modules\Core\Enums\WebhookReceiptStatus;
use Modules\Core\Models\WebhookReceipt;

final class WebhookFailuresWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'platform.webhook_failures';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.webhook_failures';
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
        return 4;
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
        $count = WebhookReceipt::query()->where('status', WebhookReceiptStatus::Failed->value)->count();

        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => true,
            'as_of' => null,
            'empty' => false,
            'body' => [
                'count' => $count,
                'lines' => [
                    ['label' => '', 'value' => (string) $count],
                ],
            ],
        ];
    }
}
