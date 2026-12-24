<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Enums\VisibilityLevel;
use Modules\Core\Exceptions\DomainRuleViolation;
use Modules\Core\Tenancy\Tenancy;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\Permission;
use Modules\Identity\Models\Role;
use Modules\Identity\Models\User;
use Modules\Identity\Models\UserRoleAssignment;
use Modules\Organization\Models\Branch;

final class SubsetRuleChecker
{
    /**
     * @var list<string>
     */
    private const PRINCIPAL_ASSIGNABLE_ROLE_SLUGS = [
        'vice_principal',
        'hod',
        'academic_coordinator',
        'class_teacher',
        'subject_teacher',
        'cashier',
        'receptionist',
        'librarian',
        'transport_staff',
        'support_staff',
    ];

    public function __construct(
        private readonly PermissionResolver $permissionResolver,
        private readonly IdentityBranchAccessResolver $branchAccessResolver,
    ) {}

    public function actorHasActiveOrgOwner(User $actor): bool
    {
        $today = CarbonImmutable::today();

        return $this->activeAssignments($actor)->contains(
            static fn (UserRoleAssignment $assignment): bool => $assignment->role?->slug === 'org_owner',
        );
    }

    public function assertCanAssignRole(
        User $actor,
        Role $role,
        ScopeType $scopeType,
        ?int $scopeId,
        ?VisibilityLevel $assignmentVisibility,
        CarbonImmutable $startsOn,
        ?CarbonImmutable $endsOn = null,
    ): void {
        $this->assertAssignerScope($actor, $scopeType, $scopeId);
        $this->assertPrincipalRoleLimit($actor, $role);

        if ($this->actorHasActiveOrgOwner($actor)) {
            return;
        }

        $role->loadMissing('rolePermissions.permission');

        foreach ($role->rolePermissions as $rolePermission) {
            $permission = $rolePermission->permission;
            if ($permission === null || $permission->is_deprecated) {
                continue;
            }

            if ($permission->org_scope_only && $scopeType !== ScopeType::Organization) {
                continue;
            }

            $requiredVisibility = $rolePermission->visibility
                ?? $assignmentVisibility
                ?? $role->default_visibility;
            $requiredVisibility = $requiredVisibility->capByScope($scopeType);

            $branchId = $this->resolveBranchIdForPermissionCheck($scopeType, $scopeId, (int) $actor->organization_id);
            $actorVisibility = $this->permissionResolver->visibility($actor, $permission->key, $branchId);

            if ($actorVisibility === null || $actorVisibility->rank() < $requiredVisibility->rank()) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.escalation_denied',
                    translationKey: 'identity::errors.escalation_denied',
                    context: [
                        'permission_key' => $permission->key,
                        'role_slug' => $role->slug,
                    ],
                );
            }
        }
    }

    public function assertCanGrantOverride(
        User $actor,
        Permission $permission,
        ScopeType $scopeType,
        ?int $scopeId,
        ?VisibilityLevel $visibility,
    ): void {
        $this->assertAssignerScope($actor, $scopeType, $scopeId);

        if ($this->actorHasActiveOrgOwner($actor)) {
            return;
        }

        if ($permission->org_scope_only && $scopeType !== ScopeType::Organization) {
            throw new DomainRuleViolation(
                errorCode: 'identity.invalid_scope',
                translationKey: 'identity::errors.invalid_scope',
            );
        }

        $requiredVisibility = ($visibility ?? VisibilityLevel::Branch)->capByScope($scopeType);
        $branchId = $this->resolveBranchIdForPermissionCheck($scopeType, $scopeId, (int) $actor->organization_id);
        $actorVisibility = $this->permissionResolver->visibility($actor, $permission->key, $branchId);

        if ($actorVisibility === null || $actorVisibility->rank() < $requiredVisibility->rank()) {
            throw new DomainRuleViolation(
                errorCode: 'identity.escalation_denied',
                translationKey: 'identity::errors.escalation_denied',
                context: [
                    'permission_key' => $permission->key,
                ],
            );
        }
    }

    public function assertAssignerScope(User $actor, ScopeType $scopeType, ?int $scopeId): void
    {
        if ($actor->organization_id === null) {
            return;
        }

        $widest = $this->branchAccessResolver->widestScopeType($actor);

        if ($scopeType === ScopeType::Organization) {
            if ($widest !== ScopeType::Organization) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.invalid_scope',
                    translationKey: 'identity::errors.invalid_scope',
                );
            }

            return;
        }

        if ($scopeType === ScopeType::Institution) {
            if ($widest === ScopeType::Organization) {
                return;
            }

            if ($scopeId === null) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.invalid_scope',
                    translationKey: 'identity::errors.invalid_scope',
                );
            }

            $allowedInstitutions = $this->branchAccessResolver->allowedInstitutionIds($actor);
            if (! in_array($scopeId, $allowedInstitutions, true)) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.invalid_scope',
                    translationKey: 'identity::errors.invalid_scope',
                );
            }

            return;
        }

        if ($scopeId === null) {
            throw new DomainRuleViolation(
                errorCode: 'identity.invalid_scope',
                translationKey: 'identity::errors.invalid_scope',
            );
        }

        $allowedBranches = $this->branchAccessResolver->allowedBranchIds($actor);
        if (! in_array($scopeId, $allowedBranches, true)) {
            throw new DomainRuleViolation(
                errorCode: 'identity.invalid_scope',
                translationKey: 'identity::errors.invalid_scope',
            );
        }
    }

    public function assertPrincipalRoleLimit(User $actor, Role $role): void
    {
        if (! $this->actorIsPrincipalLimited($actor)) {
            return;
        }

        $isCustomAssignable = $role->is_customized || $role->template_slug === null;

        if ($isCustomAssignable) {
            return;
        }

        if (! in_array($role->slug, self::PRINCIPAL_ASSIGNABLE_ROLE_SLUGS, true)
            && ! in_array($role->template_slug, self::PRINCIPAL_ASSIGNABLE_ROLE_SLUGS, true)) {
            throw new DomainRuleViolation(
                errorCode: 'identity.principal_role_not_allowed',
                translationKey: 'identity::errors.principal_role_not_allowed',
                context: [
                    'role_slug' => $role->slug,
                    'role' => $role->localizedName(),
                ],
            );
        }
    }

    public function assertNoOverlappingAssignment(
        int $organizationId,
        int $userId,
        int $roleId,
        ScopeType $scopeType,
        ?int $scopeId,
        CarbonImmutable $startsOn,
        ?CarbonImmutable $endsOn,
        ?int $ignoreAssignmentId = null,
    ): void {
        $query = UserRoleAssignment::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->where('role_id', $roleId)
            ->where('scope_type', $scopeType);

        if ($scopeId === null) {
            $query->whereNull('scope_id');
        } else {
            $query->where('scope_id', $scopeId);
        }

        if ($ignoreAssignmentId !== null) {
            $query->where('id', '!=', $ignoreAssignmentId);
        }

        $newEnd = $endsOn?->startOfDay();
        $newStart = $startsOn->startOfDay();

        foreach ($query->get() as $existing) {
            $existingStart = $existing->starts_on->startOfDay();
            $existingEnd = $existing->ends_on?->startOfDay();

            $endsBeforeNew = $existingEnd !== null && $existingEnd->lt($newStart);
            $startsAfterNew = $newEnd !== null && $existingStart->gt($newEnd);

            if (! $endsBeforeNew && ! $startsAfterNew) {
                throw new DomainRuleViolation(
                    errorCode: 'identity.overlapping_assignment',
                    translationKey: 'identity::errors.overlapping_assignment',
                );
            }
        }
    }

    public function countActiveOrgOwners(int $organizationId, ?int $excludeUserId = null): int
    {
        $today = CarbonImmutable::today();

        $orgOwnerRoleIds = Role::query()
            ->where('slug', 'org_owner')
            ->pluck('id')
            ->all();

        if ($orgOwnerRoleIds === []) {
            return 0;
        }

        $query = UserRoleAssignment::query()
            ->where('organization_id', $organizationId)
            ->whereIn('role_id', $orgOwnerRoleIds);

        if ($excludeUserId !== null) {
            $query->where('user_id', '!=', $excludeUserId);
        }

        return $query->with('user')->get()->filter(
            static fn (UserRoleAssignment $assignment): bool => $assignment->isActiveOn($today)
                && $assignment->user?->status === UserStatus::Active,
        )->count();
    }

    public function assertNotLastOrgOwner(User $target, ?UserRoleAssignment $assignmentToEnd = null): void
    {
        $organizationId = (int) $target->organization_id;
        $today = CarbonImmutable::today();

        $targetHasActiveOwner = UserRoleAssignment::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $target->id)
            ->whereHas('role', static fn ($q) => $q->where('slug', 'org_owner'))
            ->get()
            ->contains(static fn (UserRoleAssignment $assignment): bool => $assignment->isActiveOn($today));

        if (! $targetHasActiveOwner) {
            return;
        }

        if ($assignmentToEnd !== null) {
            $role = $assignmentToEnd->role;
            if ($role?->slug !== 'org_owner' || ! $assignmentToEnd->isActiveOn($today)) {
                return;
            }
        }

        $others = $this->countActiveOrgOwners($organizationId, $target->id);
        if ($others === 0) {
            throw new DomainRuleViolation(
                errorCode: 'identity.last_org_owner',
                translationKey: 'identity::errors.last_org_owner',
            );
        }
    }

    private function actorIsPrincipalLimited(User $actor): bool
    {
        if ($this->actorHasActiveOrgOwner($actor)) {
            return false;
        }

        $today = CarbonImmutable::today();
        $assignments = $this->activeAssignments($actor);

        $hasElevated = $assignments->contains(
            static fn (UserRoleAssignment $assignment): bool => in_array(
                $assignment->role?->slug,
                ['org_admin', 'it_admin', 'branch_manager', 'hr_manager'],
                true,
            ) && $assignment->scope_type === ScopeType::Organization,
        );

        if ($hasElevated) {
            return false;
        }

        return $assignments->contains(
            static fn (UserRoleAssignment $assignment): bool => $assignment->role?->slug === 'principal',
        );
    }

    /**
     * @return Collection<int, UserRoleAssignment>
     */
    private function activeAssignments(User $actor): Collection
    {
        $today = CarbonImmutable::today();

        return UserRoleAssignment::query()
            ->where('user_id', $actor->id)
            ->where('organization_id', $actor->organization_id)
            ->with('role')
            ->get()
            ->filter(static fn (UserRoleAssignment $assignment): bool => $assignment->isActiveOn($today));
    }

    private function resolveBranchIdForPermissionCheck(
        ScopeType $scopeType,
        ?int $scopeId,
        int $organizationId,
    ): ?int {
        return match ($scopeType) {
            ScopeType::Organization => null,
            ScopeType::Branch => $scopeId,
            ScopeType::Institution => $this->firstBranchIdForInstitution($scopeId, $organizationId),
        };
    }

    private function firstBranchIdForInstitution(?int $institutionId, int $organizationId): ?int
    {
        if ($institutionId === null) {
            return null;
        }

        $id = Tenancy::bypass(
            static fn (): ?int => Branch::query()
                ->where('organization_id', $organizationId)
                ->where('institution_id', $institutionId)
                ->orderBy('id')
                ->value('id'),
            'Subset rule institution branch lookup.',
        );

        return $id !== null ? (int) $id : null;
    }
}
