<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Models\Organization;

final class UpdateOrganizationProfile
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function execute(Organization $organization, array $attributes, ?string $reason = null): Organization
    {
        $before = $organization->only([
            'legal_name', 'display_name', 'display_name_ur', 'ntn', 'address', 'city', 'phone', 'email', 'timezone', 'currency', 'default_locale', 'fiscal_year_start_month',
        ]);

        $organization->fill($attributes)->save();

        $this->audit->record(new AuditEntry(
            action: 'organization.profile.updated',
            module: 'organization',
            auditableType: 'organization',
            auditableId: (int) $organization->id,
            auditableUuid: $organization->uuid,
            oldValues: $before,
            newValues: $organization->only(array_keys($before)),
            reason: $reason,
        ));

        return $organization;
    }
}
