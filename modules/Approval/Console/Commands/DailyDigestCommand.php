<?php

declare(strict_types=1);

namespace Modules\Approval\Console\Commands;

use Illuminate\Console\Command;
use Modules\Approval\Enums\ApprovalAssigneeStatus;
use Modules\Approval\Enums\ApprovalStepStatus;
use Modules\Approval\Events\ApprovalDigestQueued;
use Modules\Approval\Models\ApprovalStepAssignee;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Models\User;
use Modules\Organization\Models\Organization;

final class DailyDigestCommand extends Command
{
    protected $signature = 'approvals:daily-digest';

    protected $description = 'Fan out ApprovalDigestQueued for each approver with pending items';

    public function handle(): int
    {
        $organizations = Organization::query()->orderBy('id')->get();
        $context = Tenancy::current();

        foreach ($organizations as $organization) {
            $previous = $context->snapshot();

            try {
                Tenancy::actAs($organization);

                $pending = ApprovalStepAssignee::query()
                    ->where('status', ApprovalAssigneeStatus::Pending->value)
                    ->whereHas('step', static function ($q): void {
                        $q->where('status', ApprovalStepStatus::Pending->value);
                    })
                    ->with('step')
                    ->get()
                    ->groupBy('user_id');

                foreach ($pending as $userId => $rows) {
                    /** @var User|null $user */
                    $user = User::query()->whereKey((int) $userId)->first();
                    if ($user === null) {
                        continue;
                    }

                    $requestIds = $rows
                        ->map(static fn (ApprovalStepAssignee $a): ?int => $a->step?->approval_request_id)
                        ->filter()
                        ->unique()
                        ->values()
                        ->map(static fn ($id): int => (int) $id)
                        ->all();

                    event(new ApprovalDigestQueued($user, $requestIds, (int) $organization->id));
                }
            } finally {
                $context->restore($previous);
                Tenancy::syncLaravelContext($context);
            }
        }

        $this->info('Approval daily digest dispatched.');

        return self::SUCCESS;
    }
}
