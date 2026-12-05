<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Modules\Core\Contracts\OrganizationSettingsApplicator;

final class NullOrganizationSettingsApplicator implements OrganizationSettingsApplicator
{
    public function applyDefaults(int $organizationId): void
    {
        unset($organizationId);
    }
}
