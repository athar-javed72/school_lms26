<?php

declare(strict_types=1);

namespace Modules\Platform\Services;

use Carbon\CarbonImmutable;
use Modules\Core\Contracts\PlanLimitChecker;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Models\Branch;
use Modules\Platform\Enums\SubscriptionStatus;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;

final class LimitEnforcer implements PlanLimitChecker
{
    public function assertCanCreateBranch(int $organizationId): void
    {
        $limit = $this->limit($organizationId, 'max_branches');
        if ($limit === null) {
            return;
        }

        $active = Branch::query()
            ->where('status', BranchStatus::Active->value)
            ->count();

        if ($active >= $limit) {
            throw new DomainRuleViolation(
                errorCode: 'platform.branch_limit_reached',
                translationKey: 'platform::errors.branch_limit_reached',
                context: ['limit' => $limit],
            );
        }
    }

    public function limit(int $organizationId, string $column): ?int
    {
        $plan = $this->activePlan($organizationId);
        if (! $plan instanceof Plan) {
            return null;
        }

        $value = $plan->getAttribute($column);

        return is_numeric($value) ? (int) $value : null;
    }

    public function activePlan(int $organizationId): ?Plan
    {
        $today = CarbonImmutable::today()->toDateString();

        $subscription = OrganizationSubscription::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', [SubscriptionStatus::Trial->value, SubscriptionStatus::Active->value])
            ->whereDate('starts_on', '<=', $today)
            ->where(static function ($query) use ($today): void {
                $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today);
            })
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->first();

        if (! $subscription instanceof OrganizationSubscription) {
            return null;
        }

        $plan = Plan::query()->find($subscription->plan_id);

        return $plan instanceof Plan ? $plan : null;
    }
}
