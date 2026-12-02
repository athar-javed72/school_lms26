<?php

declare(strict_types=1);

namespace Modules\Identity\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Tenancy\TenantContext;

final class SessionAdminListQuery
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function paginate(int $perPage = 25): LengthAwarePaginator
    {
        $organizationId = $this->tenantContext->requireOrganization();

        $userIds = DB::table('users')
            ->where('organization_id', $organizationId)
            ->pluck('id');

        if ($userIds->isEmpty()) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
        }

        $query = DB::table('sessions')
            ->whereIn('user_id', $userIds)
            ->orderByDesc('last_activity');

        $paginator = $query->paginate($perPage);

        $userNames = DB::table('users')
            ->whereIn('id', $userIds)
            ->pluck('name', 'id');

        /** @var Collection<int, object> $rows */
        $rows = collect($paginator->items())->map(function (object $row) use ($userNames): object {
            $row->user_name = $userNames[$row->user_id] ?? '—';
            $row->last_active_at = CarbonImmutable::createFromTimestamp((int) $row->last_activity);

            return $row;
        });

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $rows->all(),
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }
}
