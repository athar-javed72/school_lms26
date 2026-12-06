<?php

declare(strict_types=1);

namespace Modules\Approval\Resolvers;

use Carbon\CarbonImmutable;
use Modules\Approval\Contracts\ApproverResolver;
use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;
use Modules\Core\Enums\ScopeType;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;

abstract class RoleSlugResolver implements ApproverResolver
{
    abstract protected function roleSlug(): string;

    public function resolve(ApprovalRequest $request, ApprovalRequestStep $step): array
    {
        $slug = $this->roleSlugFromConfig($step) ?? $this->roleSlug();

        /** @var Role|null $role */
        $role = Role::query()->where('slug', $slug)->first();
        if ($role === null) {
            return [];
        }

        $today = CarbonImmutable::now()->toDateString();
        $branchId = $request->branch_id;
        $institutionId = null;

        if ($branchId !== null) {
            $institutionId = Branch::query()->whereKey($branchId)->value('institution_id');
            $institutionId = is_numeric($institutionId) ? (int) $institutionId : null;
        }

        $assignments = UserRoleAssignment::query()
            ->where('role_id', $role->id)
            ->whereDate('starts_on', '<=', $today)
            ->where(static function ($q) use ($today): void {
                $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today);
            })
            ->get();

        $userIds = [];
        foreach ($assignments as $assignment) {
            if ($this->assignmentCoversBranch($assignment, $branchId, $institutionId)) {
                $userIds[] = (int) $assignment->user_id;
            }
        }

        if ($userIds === []) {
            return [];
        }

        /** @var list<User> $users */
        $users = User::query()
            ->whereIn('id', array_values(array_unique($userIds)))
            ->whereNull('deactivated_at')
            ->get()
            ->all();

        return $users;
    }

    protected function roleSlugFromConfig(ApprovalRequestStep $step): ?string
    {
        $slug = $step->resolver_config['role_slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    private function assignmentCoversBranch(UserRoleAssignment $assignment, ?int $branchId, ?int $institutionId): bool
    {
        // Org-scope roles always match for the tenant request.
        if ($assignment->scope_type === ScopeType::Organization) {
            return true;
        }

        if ($branchId === null) {
            return true;
        }

        if ($assignment->scope_type === ScopeType::Branch) {
            return (int) $assignment->scope_id === $branchId;
        }

        if ($assignment->scope_type === ScopeType::Institution) {
            return $institutionId !== null && (int) $assignment->scope_id === $institutionId;
        }

        return false;
    }
}
