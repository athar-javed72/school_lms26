<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Modules\Core\Contracts\Authorization\BranchAccessResolver;
use Modules\Core\Enums\ScopeType;
use Modules\Core\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

final class SetBranchContext
{
    public const SESSION_ACTIVE_BRANCH = 'active_branch_id';

    public const SESSION_ALL_BRANCHES = 'all_branches';

    public function __construct(
        private readonly TenantContext $context,
        private readonly BranchAccessResolver $branchAccess,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable || ! $this->context->hasOrganization()) {
            return $next($request);
        }

        $allowedBranchIds = $this->branchAccess->allowedBranchIds($user);
        $allowedInstitutionIds = $this->branchAccess->allowedInstitutionIds($user);
        $widestScope = $this->branchAccess->widestScopeType($user);

        $this->context->allowedBranchIds = $allowedBranchIds;
        $this->context->institutionIds = $allowedInstitutionIds;
        $this->context->userId = is_numeric($user->getAuthIdentifier())
            ? (int) $user->getAuthIdentifier()
            : null;

        $canUseAllBranches = $widestScope === ScopeType::Organization
            || $widestScope === ScopeType::Institution;

        $wantsAllBranches = $canUseAllBranches && (bool) $request->session()->get(self::SESSION_ALL_BRANCHES, false);

        if ($wantsAllBranches) {
            // All-branches is a read mode across allowed branches; writes still require an active branch.
            $this->context->activeBranchId = null;

            return $next($request);
        }

        $sessionBranchId = $request->session()->get(self::SESSION_ACTIVE_BRANCH);
        $preferredBranchId = null;
        $rawPreferred = data_get($user, 'preferred_branch_id');
        if (is_numeric($rawPreferred)) {
            $preferredBranchId = (int) $rawPreferred;
        }

        $activeBranchId = null;

        if (is_numeric($sessionBranchId) && in_array((int) $sessionBranchId, $allowedBranchIds, true)) {
            $activeBranchId = (int) $sessionBranchId;
        } elseif (is_numeric($preferredBranchId) && in_array((int) $preferredBranchId, $allowedBranchIds, true)) {
            $activeBranchId = (int) $preferredBranchId;
        } elseif ($allowedBranchIds !== []) {
            $activeBranchId = $allowedBranchIds[0];
        }

        $this->context->activeBranchId = $activeBranchId;

        if ($activeBranchId !== null) {
            $request->session()->put(self::SESSION_ACTIVE_BRANCH, $activeBranchId);
            $request->session()->forget(self::SESSION_ALL_BRANCHES);
        }

        return $next($request);
    }
}
