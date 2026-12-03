<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Core\Tenancy\Tenancy;

final class SessionAdminRepository
{
    public function deleteSessionsForUser(int $userId): int
    {
        return DB::table('sessions')->where('user_id', $userId)->delete();
    }

    public function deleteSession(string $sessionId, int $organizationId): bool
    {
        $userIds = DB::table('users')
            ->where('organization_id', $organizationId)
            ->pluck('id');

        if ($userIds->isEmpty()) {
            return false;
        }

        return DB::table('sessions')
            ->where('id', $sessionId)
            ->whereIn('user_id', $userIds)
            ->delete() > 0;
    }

    public function destroyForOrganization(string $sessionId): bool
    {
        $organizationId = Tenancy::current()->requireOrganization();

        return $this->deleteSession($sessionId, $organizationId);
    }

    public function deleteOtherSessionsForUser(int $userId, string $currentSessionId): int
    {
        return DB::table('sessions')
            ->where('user_id', $userId)
            ->where('id', '!=', $currentSessionId)
            ->delete();
    }

    public function deleteSessionForUser(string $sessionId, int $userId): bool
    {
        return DB::table('sessions')
            ->where('id', $sessionId)
            ->where('user_id', $userId)
            ->delete() > 0;
    }
}
