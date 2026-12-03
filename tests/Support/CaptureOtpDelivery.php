<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Identity\Contracts\OtpDelivery;
use Modules\Identity\Enums\OtpChannel;
use Modules\Identity\Enums\OtpPurpose;
use Modules\Identity\Models\User;

final class CaptureOtpDelivery implements OtpDelivery
{
    /**
     * @var list<array{destination: string, code: string, purpose: OtpPurpose, channel: OtpChannel, user_id: int|null}>
     */
    public array $sent = [];

    public ?string $lastCode = null;

    public function send(
        string $destination,
        string $code,
        OtpPurpose $purpose,
        OtpChannel $channel,
        ?User $user = null,
    ): void {
        $this->lastCode = $code;
        $this->sent[] = [
            'destination' => $destination,
            'code' => $code,
            'purpose' => $purpose,
            'channel' => $channel,
            'user_id' => $user?->id,
        ];
    }

    public function reset(): void
    {
        $this->sent = [];
        $this->lastCode = null;
    }
}
