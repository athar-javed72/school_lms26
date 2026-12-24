<?php

declare(strict_types=1);

namespace Modules\Notification\Queries;

use Illuminate\Support\Facades\DB;

/**
 * Reads approval inbox rows by table name: Notification sits below Approval in the module
 * dependency map, so it cannot reference Approval classes.
 */
final class ApprovalRecipientQuery
{
    /**
     * Users holding a pending assignment on the request's current pending step.
     *
     * @return list<int>
     */
    public function pendingAssigneeUserIds(int $organizationId, int $approvalRequestId): array
    {
        /** @var list<int|string> $ids */
        $ids = DB::table('approval_step_assignees as asa')
            ->join('approval_request_steps as ars', static function ($join): void {
                $join->on('ars.id', '=', 'asa.approval_request_step_id')
                    ->on('ars.organization_id', '=', 'asa.organization_id');
            })
            ->where('asa.organization_id', $organizationId)
            ->where('ars.approval_request_id', $approvalRequestId)
            ->where('ars.status', 'pending')
            ->where('asa.status', 'pending')
            ->distinct()
            ->pluck('asa.user_id')
            ->all();

        return array_map('intval', $ids);
    }

    public function requesterUserId(int $organizationId, int $approvalRequestId): ?int
    {
        $value = DB::table('approval_requests')
            ->where('organization_id', $organizationId)
            ->where('id', $approvalRequestId)
            ->value('requester_user_id');

        return is_numeric($value) ? (int) $value : null;
    }
}
