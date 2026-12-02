<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Core\Tenancy\TenantContext;

final class SessionAdminRepository
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function destroyForOrganization(string $sessionId): void
    {
        $organizationId = $this->tenantContext->requireOrganization();

        $userIds = DB::table('users')
            ->where('organization_id', $organizationId)
            ->pluck('id');

        DB::table('sessions')
            ->where('id', $sessionId)
            ->whereIn('user_id', $userIds)
            ->delete();
    }
}
