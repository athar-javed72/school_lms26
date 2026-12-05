<?php

declare(strict_types=1);

namespace Modules\Settings\Services;

use Modules\Core\Contracts\OrganizationSettingsApplicator as OrganizationSettingsApplicatorContract;
use Modules\Core\Tenancy\Tenancy;
use Modules\Settings\Support\SettingRegistry;

/**
 * Provisioning calls this so the registry defaults are the live values.
 * Rows are written only when a school overrides a setting, which keeps
 * the settings screen able to show "Default" versus an override.
 */
final class OrganizationSettingsApplicator implements OrganizationSettingsApplicatorContract
{
    public function __construct(
        private readonly SettingRegistry $registry,
        private readonly SettingResolver $resolver,
    ) {}

    public function applyDefaults(int $organizationId): void
    {
        if ($this->registry->all() === []) {
            return;
        }

        $snapshot = Tenancy::current()->snapshot();

        try {
            if (! Tenancy::current()->hasOrganization()) {
                return;
            }

            $this->resolver->version();
        } finally {
            Tenancy::current()->restore($snapshot);
        }

        unset($organizationId);
    }
}
