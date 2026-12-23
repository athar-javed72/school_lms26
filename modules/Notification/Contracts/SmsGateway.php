<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts;

use Modules\Notification\Data\ProviderResult;

interface SmsGateway
{
    /**
     * Send one SMS. Implementations never throw for provider errors; they return a failed result.
     */
    public function send(string $to, string $body, bool $unicode): ProviderResult;
}
