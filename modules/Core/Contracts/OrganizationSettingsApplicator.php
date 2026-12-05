<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

/**
 * Applies organization setting defaults during provisioning.
 * Settings registers the real applicator in P01.6. Until then the Core binding is a no-op.
 */
interface OrganizationSettingsApplicator
{
    public function applyDefaults(int $organizationId): void;
}
