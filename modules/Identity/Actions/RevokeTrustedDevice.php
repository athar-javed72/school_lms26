<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Carbon\CarbonImmutable;
use Modules\Identity\Models\TrustedDevice;

final class RevokeTrustedDevice
{
    public function execute(TrustedDevice $device, ?int $revokedBy = null): TrustedDevice
    {
        if ($device->revoked_at !== null) {
            return $device;
        }

        $device->forceFill([
            'revoked_at' => CarbonImmutable::now(),
            'revoked_by' => $revokedBy,
        ])->save();

        return $device->fresh() ?? $device;
    }
}
