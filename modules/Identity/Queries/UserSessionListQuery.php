<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class UserSessionListQuery
{
    /**
     * @return Collection<int, object{id: string, ip_address: ?string, user_agent: ?string, last_active_at: CarbonImmutable, is_current: bool}>
     */
    public function forUser(int $userId, ?string $currentSessionId = null): Collection
    {
        $rows = DB::table('sessions')
            ->where('user_id', $userId)
            ->orderByDesc('last_activity')
            ->get();

        /** @var Collection<int, object{id: string, ip_address: ?string, user_agent: ?string, last_active_at: CarbonImmutable, is_current: bool}> $mapped */
        $mapped = $rows->map(static function (object $row) use ($currentSessionId): object {
            return (object) [
                'id' => (string) $row->id,
                'ip_address' => isset($row->ip_address) && is_string($row->ip_address) ? $row->ip_address : null,
                'user_agent' => isset($row->user_agent) && is_string($row->user_agent) ? $row->user_agent : null,
                'last_active_at' => CarbonImmutable::createFromTimestamp((int) $row->last_activity),
                'is_current' => is_string($currentSessionId) && (string) $row->id === $currentSessionId,
            ];
        });

        return $mapped;
    }
}
