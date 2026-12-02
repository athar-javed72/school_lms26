<?php

declare(strict_types=1);

namespace Modules\Core\Tenancy;

use Modules\Core\Exceptions\MissingTenantContext;

final class TenantContext
{
    public ?int $organizationId = null;

    public ?string $organizationUuid = null;

    /**
     * @var list<int>
     */
    public array $institutionIds = [];

    /**
     * @var list<int>
     */
    public array $allowedBranchIds = [];

    public ?int $activeBranchId = null;

    public ?int $userId = null;

    public ?int $impersonatorId = null;

    public ?string $portal = null;

    public ?string $locale = null;

    public ?string $timezone = null;

    public ?string $correlationId = null;

    public bool $readOnly = false;

    private int $bypassDepth = 0;

    public function hasOrganization(): bool
    {
        return $this->organizationId !== null;
    }

    public function requireOrganization(): int
    {
        if ($this->organizationId === null) {
            throw new MissingTenantContext;
        }

        return $this->organizationId;
    }

    public function isAllBranchesMode(): bool
    {
        return $this->activeBranchId === null;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    public function enterBypass(): void
    {
        $this->bypassDepth++;
    }

    public function leaveBypass(): void
    {
        if ($this->bypassDepth > 0) {
            $this->bypassDepth--;
        }
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Capture the full mutable state so scoped helpers and jobs can restore it safely.
     *
     * @return array{
     *     organizationId: ?int,
     *     organizationUuid: ?string,
     *     institutionIds: list<int>,
     *     allowedBranchIds: list<int>,
     *     activeBranchId: ?int,
     *     userId: ?int,
     *     impersonatorId: ?int,
     *     portal: ?string,
     *     locale: ?string,
     *     timezone: ?string,
     *     correlationId: ?string,
     *     readOnly: bool,
     *     bypassDepth: int
     * }
     */
    public function snapshot(): array
    {
        return [
            'organizationId' => $this->organizationId,
            'organizationUuid' => $this->organizationUuid,
            'institutionIds' => $this->institutionIds,
            'allowedBranchIds' => $this->allowedBranchIds,
            'activeBranchId' => $this->activeBranchId,
            'userId' => $this->userId,
            'impersonatorId' => $this->impersonatorId,
            'portal' => $this->portal,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'correlationId' => $this->correlationId,
            'readOnly' => $this->readOnly,
            'bypassDepth' => $this->bypassDepth,
        ];
    }

    /**
     * @param  array{
     *     organizationId: ?int,
     *     organizationUuid: ?string,
     *     institutionIds: list<int>,
     *     allowedBranchIds: list<int>,
     *     activeBranchId: ?int,
     *     userId: ?int,
     *     impersonatorId: ?int,
     *     portal: ?string,
     *     locale: ?string,
     *     timezone: ?string,
     *     correlationId: ?string,
     *     readOnly: bool,
     *     bypassDepth: int
     * }  $state
     */
    public function restore(array $state): void
    {
        $this->organizationId = $state['organizationId'];
        $this->organizationUuid = $state['organizationUuid'];
        $this->institutionIds = $state['institutionIds'];
        $this->allowedBranchIds = $state['allowedBranchIds'];
        $this->activeBranchId = $state['activeBranchId'];
        $this->userId = $state['userId'];
        $this->impersonatorId = $state['impersonatorId'];
        $this->portal = $state['portal'];
        $this->locale = $state['locale'];
        $this->timezone = $state['timezone'];
        $this->correlationId = $state['correlationId'];
        $this->readOnly = $state['readOnly'];
        $this->bypassDepth = $state['bypassDepth'];
    }

    public function reset(): void
    {
        $this->organizationId = null;
        $this->organizationUuid = null;
        $this->institutionIds = [];
        $this->allowedBranchIds = [];
        $this->activeBranchId = null;
        $this->userId = null;
        $this->impersonatorId = null;
        $this->portal = null;
        $this->locale = null;
        $this->timezone = null;
        $this->correlationId = null;
        $this->readOnly = false;
        $this->bypassDepth = 0;
    }
}
