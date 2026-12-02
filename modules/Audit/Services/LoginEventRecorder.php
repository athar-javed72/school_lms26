<?php

declare(strict_types=1);

namespace Modules\Audit\Services;

use Illuminate\Http\Request;
use Modules\Audit\Masking\ValueMasker;
use Modules\Audit\Models\LoginEvent;
use Modules\Core\Contracts\Audit\LoginEventRecorder as LoginEventRecorderContract;
use Modules\Core\Data\LoginEventEntry;
use Modules\Core\Tenancy\TenantContext;

final class LoginEventRecorder implements LoginEventRecorderContract
{
    public function __construct(
        private readonly ValueMasker $masker,
    ) {}

    public function record(LoginEventEntry $entry): void
    {
        $context = app()->bound(TenantContext::class) ? app(TenantContext::class) : null;
        $request = app()->bound('request') ? app('request') : null;
        $requestObj = $request instanceof Request ? $request : null;

        $userAgent = $entry->userAgent ?? $requestObj?->userAgent();

        LoginEvent::query()->create([
            'organization_id' => $entry->organizationId ?? $context?->organizationId,
            'user_id' => $entry->userId,
            'identifier_masked' => $this->masker->maskIdentifier($entry->identifier),
            'event' => $entry->event,
            'portal' => $entry->portal ?? $context?->portal,
            'ip_address' => $entry->ipAddress ?? $requestObj?->ip(),
            'user_agent' => $userAgent !== null && $userAgent !== '' ? mb_substr($userAgent, 0, 500) : null,
            'created_at' => now(),
        ]);
    }
}
