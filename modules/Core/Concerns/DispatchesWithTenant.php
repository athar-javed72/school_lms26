<?php

declare(strict_types=1);

namespace Modules\Core\Concerns;

use Modules\Core\Jobs\Middleware\TenantAware;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Tenancy\TenantContext;

/** @phpstan-ignore trait.unused */
trait DispatchesWithTenant
{
    public ?int $tenantOrganizationId = null;

    public ?string $tenantOrganizationUuid = null;

    public ?int $tenantBranchId = null;

    /**
     * @var list<int>
     */
    public array $tenantAllowedBranchIds = [];

    public ?int $tenantUserId = null;

    public ?string $tenantCorrelationId = null;

    public ?string $tenantLocale = null;

    public ?string $tenantTimezone = null;

    public bool $tenantReadOnly = false;

    public bool $tenantCaptured = false;

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new TenantAware];
    }

    public function captureTenantContext(): void
    {
        if ($this->tenantCaptured) {
            return;
        }

        $this->tenantCaptured = true;

        if (! app()->bound(TenantContext::class)) {
            return;
        }

        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        $this->tenantOrganizationId = $context->organizationId;
        $this->tenantOrganizationUuid = $context->organizationUuid;
        $this->tenantBranchId = $context->activeBranchId;
        $this->tenantAllowedBranchIds = $context->allowedBranchIds;
        $this->tenantUserId = $context->userId;
        $this->tenantCorrelationId = $context->correlationId ?? CorrelationId::current();
        $this->tenantLocale = $context->locale;
        $this->tenantTimezone = $context->timezone;
        $this->tenantReadOnly = $context->readOnly;
    }
}
