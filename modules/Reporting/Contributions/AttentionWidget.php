<?php

declare(strict_types=1);

namespace Modules\Reporting\Contributions;

use Modules\Core\Contracts\Attention\AttentionItemRegistry;
use Modules\Core\Contracts\Dashboard\DashboardWidget;

final class AttentionWidget implements DashboardWidget
{
    public function __construct(
        private readonly AttentionItemRegistry $items,
    ) {}

    public function key(): string
    {
        return 'reporting.attention';
    }

    public function titleKey(): string
    {
        return 'reporting::widgets.attention';
    }

    public function moduleKey(): string
    {
        return 'reporting';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function width(): int
    {
        return 12;
    }

    public function roles(): array
    {
        return [];
    }

    public function portals(): array
    {
        return ['app', 'platform', 'guardian', 'student'];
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
        $visible = [];
        foreach ($this->items->items() as $item) {
            if ($item->count > 0) {
                $visible[] = [
                    'key' => $item->key,
                    'label' => __($item->labelKey),
                    'count' => $item->count,
                    'severity' => $item->severity,
                    'href' => $item->href,
                ];
            }
        }

        return [
            'key' => $this->key(),
            'title' => __($this->titleKey()),
            'visible' => true,
            'as_of' => null,
            'empty' => $visible === [],
            'body' => [
                'items' => $visible,
                'message' => $visible === [] ? __('reporting::widgets.all_clear') : null,
            ],
        ];
    }
}
