<?php

declare(strict_types=1);

namespace Modules\Notification\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once per threshold per month when SMS usage reaches the warning percent or 100% (FR-NTF-012).
 */
final class SmsCreditThresholdReached
{
    use Dispatchable;

    public function __construct(
        public readonly int $organizationId,
        public readonly int $percent,
        public readonly int $used,
        public readonly int $limit,
    ) {}

    /**
     * @return array<string, int>
     */
    public function notificationPayload(): array
    {
        return [
            'percent' => $this->percent,
            'used' => $this->used,
            'limit' => $this->limit,
        ];
    }
}
