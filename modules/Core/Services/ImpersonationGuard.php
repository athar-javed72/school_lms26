<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\TenantContext;

/**
 * Server-side limits while a support session is impersonating a tenant user (D12 12.5).
 */
final class ImpersonationGuard
{
    public function __construct(
        private readonly TenantContext $context,
    ) {}

    public function isImpersonating(): bool
    {
        if ($this->context->impersonatorId !== null) {
            return true;
        }

        if (! app()->bound('session')) {
            return false;
        }

        $sessionId = session('impersonator_id');

        return is_numeric($sessionId);
    }

    public function masksRestricted(): bool
    {
        return $this->isImpersonating();
    }

    public function assertCanChangeSecurity(): void
    {
        if ($this->isImpersonating()) {
            throw new DomainRuleViolation(
                errorCode: 'core.impersonation_security_blocked',
                translationKey: 'core::errors.impersonation_security_blocked',
            );
        }
    }

    public function assertCanApproveMoney(): void
    {
        if ($this->isImpersonating()) {
            throw new DomainRuleViolation(
                errorCode: 'core.impersonation_approval_blocked',
                translationKey: 'core::errors.impersonation_approval_blocked',
            );
        }
    }
}
