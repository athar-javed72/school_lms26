<?php

declare(strict_types=1);

namespace Tests\Support\Assertions;

use Illuminate\Database\Eloquent\Model;
use Modules\Audit\Models\AuditLog;

final class AuditAssertions
{
    public static function assertAudited(
        string $action,
        ?Model $model = null,
        ?string $reason = null,
    ): AuditLog {
        $query = AuditLog::query()->where('action', $action);

        if ($model !== null) {
            $query->where('auditable_type', $model->getMorphClass());

            $key = $model->getKey();
            if (is_numeric($key)) {
                $query->where('auditable_id', (int) $key);
            }

            $uuid = array_key_exists('uuid', $model->getAttributes()) ? $model->getAttribute('uuid') : null;
            if (is_string($uuid) && $uuid !== '') {
                $query->where('auditable_uuid', $uuid);
            }

            $orgId = array_key_exists('organization_id', $model->getAttributes()) ? $model->getAttribute('organization_id') : null;
            if (is_numeric($orgId)) {
                $query->where('organization_id', (int) $orgId);
            }
        }

        if ($reason !== null) {
            $query->where('reason', $reason);
        }

        /** @var AuditLog|null $log */
        $log = $query->latest('id')->first();

        expect($log)->not->toBeNull("Expected audit_logs entry for action [{$action}].");

        /** @var AuditLog $log */
        return $log;
    }
}

function assertAudited(
    string $action,
    ?Model $model = null,
    ?string $reason = null,
): AuditLog {
    return AuditAssertions::assertAudited($action, $model, $reason);
}
