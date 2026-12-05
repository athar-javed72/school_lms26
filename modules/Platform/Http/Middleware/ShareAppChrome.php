<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Modules\Core\Services\ImpersonationGuard;
use Modules\Core\Tenancy\TenantContext;
use Modules\Identity\Models\User;
use Modules\Organization\Enums\BranchStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Organization;
use Modules\Platform\Models\SupportAccessGrant;
use Modules\Platform\Queries\ActiveAnnouncementQuery;
use Symfony\Component\HttpFoundation\Response;

final class ShareAppChrome
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ImpersonationGuard $impersonation,
        private readonly ActiveAnnouncementQuery $announcements,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $branches = $this->context->hasOrganization()
            ? Branch::query()->where('status', BranchStatus::Active->value)->orderBy('name')->get()
            : collect();

        $single = $branches->count() <= 1;
        $active = $branches->firstWhere('id', $this->context->activeBranchId);
        $organization = $this->context->hasOrganization()
            ? Organization::query()->find($this->context->organizationId)
            : null;

        $message = null;
        if ($this->impersonation->isImpersonating() && $organization instanceof Organization) {
            $user = $request->user();
            $grantId = $request->session()->get('support_grant_id');
            $grant = is_numeric($grantId) ? SupportAccessGrant::query()->find((int) $grantId) : null;
            $until = $grant instanceof SupportAccessGrant && $grant->expires_at !== null
                ? $grant->expires_at->timezone($organization->timezone)->format('H:i')
                : '';
            $name = $user instanceof User ? $user->name : '';
            $message = __('organization::screens.impersonation_banner', [
                'organization' => $organization->display_name,
                'user' => $name,
                'until' => $until,
            ]);
        }

        View::share('chromeBranches', $branches);
        View::share('chromeSingleBranch', $single);
        View::share('chromeActiveBranch', $active instanceof Branch ? $active : null);
        View::share('chromeAllBranches', $this->context->isAllBranchesMode() && ! $single);
        View::share('chromeImpersonating', $this->impersonation->isImpersonating());
        View::share('chromeImpersonationMessage', $message);
        View::share('chromeAnnouncements', $this->announcements->forCurrentOrganization());
        View::share('chromeReadOnly', $this->context->isReadOnly());

        return $next($request);
    }
}
