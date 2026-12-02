<?php

declare(strict_types=1);

namespace Modules\Core\Exceptions;

final class TenantSuspended extends DomainRuleViolation
{
    public function __construct()
    {
        parent::__construct(
            errorCode: 'core.tenant_suspended',
            translationKey: 'core::errors.tenant_suspended',
        );
    }
}
