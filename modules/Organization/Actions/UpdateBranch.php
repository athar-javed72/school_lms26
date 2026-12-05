<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use Modules\Organization\Models\Branch;

final class UpdateBranch
{
    public function __construct(
        private readonly AuditRecorder $audit,
    ) {}

    public function execute(
        Branch $branch,
        string $code,
        string $name,
        ?string $nameUr,
        ?string $address,
        ?string $city,
        ?string $phone,
        ?string $latitude,
        ?string $longitude,
        ?int $geofenceRadiusM,
    ): Branch {
        $before = $branch->only(['code', 'name', 'latitude', 'longitude', 'geofence_radius_m']);

        $branch->fill([
            'code' => $code,
            'name' => $name,
            'name_ur' => $nameUr,
            'address' => $address,
            'city' => $city,
            'phone' => $phone,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'geofence_radius_m' => $geofenceRadiusM,
        ])->save();

        $this->audit->record(new AuditEntry(
            action: 'organization.branch.updated',
            module: 'organization',
            auditableType: 'branch',
            auditableId: (int) $branch->id,
            auditableUuid: $branch->uuid,
            oldValues: $before,
            newValues: $branch->only(['code', 'name', 'latitude', 'longitude', 'geofence_radius_m']),
        ));

        return $branch;
    }
}
