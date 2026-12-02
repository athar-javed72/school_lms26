<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;

interface OtpDelivery
{
    public function send(
        string $destination,
        string $code,
        OtpPurpose $purpose,
        OtpChannel $channel,
        ?User $user = null,
    ): void;
}
