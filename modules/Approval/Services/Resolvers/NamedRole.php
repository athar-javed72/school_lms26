<?php

declare(strict_types=1);

namespace Modules\Approval\Services\Resolvers;

use Modules\Approval\Models\ApprovalRequest;
use Modules\Approval\Models\ApprovalRequestStep;

final class NamedRole extends RoleSlugResolver
{
    public function key(): string
    {
        return 'named_role';
    }

    protected function roleSlug(): string
    {
        return '';
    }

    public function resolve(ApprovalRequest $request, ApprovalRequestStep $step): array
    {
        $slug = $step->resolver_config['role_slug'] ?? null;
        if (! is_string($slug) || $slug === '') {
            return [];
        }

        return parent::resolve($request, $step);
    }
}
