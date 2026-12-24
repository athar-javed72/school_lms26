<?php

declare(strict_types=1);

namespace Modules\Audit\Queries;

use Illuminate\Database\Eloquent\Builder;
use Modules\Audit\Models\AuditLog;

final class AuditLogQuery
{
    /**
     * Shared query builder for SCR-AUD-001 list and SCR-AUD-005 queued export.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<AuditLog>
     */
    public function build(int $organizationId, array $filters = []): Builder
    {
        $query = AuditLog::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('created_at');

        $user = $filters['user'] ?? null;
        if (is_numeric($user)) {
            $query->where('user_id', (int) $user);
        }

        $module = $filters['module'] ?? null;
        if (is_string($module) && trim($module) !== '') {
            $query->where('module', trim($module));
        }

        $action = $filters['action'] ?? null;
        if (is_string($action) && trim($action) !== '') {
            $query->where('action', trim($action));
        }

        $record = $filters['record'] ?? null;
        if (is_string($record) && trim($record) !== '') {
            $query->where('auditable_uuid', trim($record));
        }

        $ip = $filters['ip'] ?? null;
        if (is_string($ip) && trim($ip) !== '') {
            $query->where('ip_address', trim($ip));
        }

        $from = $filters['from'] ?? null;
        if (is_string($from) && trim($from) !== '') {
            $query->whereDate('created_at', '>=', trim($from));
        }

        $to = $filters['to'] ?? null;
        if (is_string($to) && trim($to) !== '') {
            $query->whereDate('created_at', '<=', trim($to));
        }

        return $query;
    }
}
