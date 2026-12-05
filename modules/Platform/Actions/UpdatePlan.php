<?php

declare(strict_types=1);

namespace Modules\Platform\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Platform\Models\OrganizationSubscription;
use Modules\Platform\Models\Plan;
use Modules\Platform\Models\PlanModule;
use Modules\Platform\Services\EntitlementService;
use Modules\Platform\Services\PlatformAuditor;

final class UpdatePlan
{
    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly PlatformAuditor $auditor,
    ) {}

    /**
     * @param  list<string>  $moduleKeys
     */
    public function execute(
        Plan $plan,
        string $name,
        ?string $description,
        ?int $maxActiveStudents,
        ?int $maxBranches,
        ?int $storageGb,
        ?int $smsCreditsMonthly,
        bool $isPublic,
        bool $isActive,
        array $moduleKeys,
    ): Plan {
        $before = [
            'name' => $plan->name,
            'max_active_students' => $plan->max_active_students,
            'max_branches' => $plan->max_branches,
            'storage_gb' => $plan->storage_gb,
            'sms_credits_monthly' => $plan->sms_credits_monthly,
            'is_public' => $plan->is_public,
            'is_active' => $plan->is_active,
        ];

        DB::transaction(function () use ($plan, $name, $description, $maxActiveStudents, $maxBranches, $storageGb, $smsCreditsMonthly, $isPublic, $isActive, $moduleKeys): void {
            $plan->forceFill([
                'name' => $name,
                'description' => $description,
                'max_active_students' => $maxActiveStudents,
                'max_branches' => $maxBranches,
                'storage_gb' => $storageGb,
                'sms_credits_monthly' => $smsCreditsMonthly,
                'is_public' => $isPublic,
                'is_active' => $isActive,
            ])->save();

            /** @var array<string, true> $manifest */
            $manifest = config('modules', []);
            $allowed = array_values(array_filter(
                $moduleKeys,
                static fn (string $key): bool => isset($manifest[$key]),
            ));

            PlanModule::query()
                ->where('plan_id', $plan->id)
                ->whereNotIn('module_key', $allowed === [] ? [''] : $allowed)
                ->delete();

            foreach ($allowed as $moduleKey) {
                PlanModule::query()->firstOrCreate([
                    'plan_id' => $plan->id,
                    'module_key' => $moduleKey,
                ]);
            }
        });

        $organizationIds = OrganizationSubscription::query()
            ->where('plan_id', $plan->id)
            ->pluck('organization_id');

        foreach ($organizationIds as $organizationId) {
            if (is_numeric($organizationId)) {
                $this->entitlements->forget((int) $organizationId);
            }
        }

        $this->auditor->record(
            action: 'platform.plan.updated',
            auditableType: 'plan',
            auditableId: (int) $plan->id,
            auditableUuid: null,
            oldValues: $before,
            newValues: [
                'name' => $name,
                'max_active_students' => $maxActiveStudents,
                'max_branches' => $maxBranches,
                'storage_gb' => $storageGb,
                'sms_credits_monthly' => $smsCreditsMonthly,
                'is_public' => $isPublic,
                'is_active' => $isActive,
                'modules' => $moduleKeys,
            ],
            reason: null,
        );

        return $plan->refresh();
    }
}
