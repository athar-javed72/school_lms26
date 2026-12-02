<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum WebhookReceiptStatus: string
{
    case Received = 'received';
    case Processed = 'processed';
    case Failed = 'failed';
    case IgnoredDuplicate = 'ignored_duplicate';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __("core::enums.webhook_receipt_status.{$this->value}");
    }
}
