<?php

declare(strict_types=1);

namespace Modules\Approval\Contributions;

use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Core\Contracts\Attention\AttentionItem;
use Modules\Core\Contracts\Attention\AttentionItemProvider;
use Modules\Core\Contracts\SettingReader;
use Modules\Core\Tenancy\Tenancy;

final class PendingApprovalsAttentionProvider implements AttentionItemProvider
{
    public function __construct(
        private readonly SettingReader $settings,
    ) {}

    public function items(): array
    {
        $context = Tenancy::current();
        if (! $context->hasOrganization() || $context->userId === null) {
            return [];
        }

        $userId = (int) $context->userId;
        $hours = (int) $this->settings->get('approval.reminder_hours', 24);
        $threshold = now()->subHours(max(1, $hours));

        $pending = ApprovalStepAssignee::query()
            ->where('user_id', $userId)
            ->where('status', ApprovalAssigneeStatus::Pending->value)
            ->whereHas('step', static function ($q): void {
                $q->where('status', ApprovalStepStatus::Pending->value);
            })
            ->with('step')
            ->get();

        $count = $pending->count();
        if ($count === 0) {
            return [];
        }

        $high = $pending->contains(static function (ApprovalStepAssignee $a) use ($threshold): bool {
            return $a->created_at !== null && $a->created_at->lt($threshold);
        });

        return [
            new AttentionItem(
                key: 'approval.pending_for_me',
                labelKey: 'approval::attention.pending_for_me',
                count: $count,
                severity: $high ? 'high' : 'medium',
                href: route('app.approval.inbox.index'),
                permission: '',
            ),
        ];
    }
}
