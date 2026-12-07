<?php

declare(strict_types=1);

namespace Modules\Approval\Enums;

enum ApprovalRequestStatus: string
{
    case Pending = 'pending';
    case Returned = 'returned';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case ApplyFailed = 'apply_failed';
    case Expired = 'expired';

    public function label(): string
    {
        return __("approval::enums.request_status.{$this->value}");
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Approved,
            self::Rejected,
            self::Withdrawn,
            self::ApplyFailed,
            self::Expired => true,
            self::Pending,
            self::Returned => false,
        };
    }

    public function canWithdraw(): bool
    {
        return $this === self::Pending || $this === self::Returned;
    }
}
