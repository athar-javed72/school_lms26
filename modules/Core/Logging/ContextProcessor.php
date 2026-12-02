<?php

declare(strict_types=1);

namespace Modules\Core\Logging;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Tenancy\TenantContext;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final class ContextProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $extra = $record->extra;

        $request = $this->container->bound('request') ? $this->container->make('request') : null;
        $requestObj = $request instanceof Request ? $request : null;

        /** @var TenantContext|null $tenantObj */
        $tenantObj = $this->container->bound(TenantContext::class)
            ? $this->container->make(TenantContext::class)
            : null;

        $correlationId = $record->context['correlation_id']
            ?? Context::get('correlation_id')
            ?? ($tenantObj !== null ? $tenantObj->correlationId : null)
            ?? $requestObj?->attributes->get(CorrelationId::REQUEST_ATTRIBUTE);

        if (is_string($correlationId) && $correlationId !== '') {
            $extra['correlation_id'] = $correlationId;
        }

        $user = Auth::hasUser() ? Auth::user() : null;

        $userId = Context::get('user_id')
            ?? $record->context['user_id']
            ?? ($tenantObj !== null ? $tenantObj->userId : null)
            ?? ($user !== null ? $user->getAuthIdentifier() : null);

        if ($userId !== null && $userId !== '') {
            $extra['user_id'] = $userId;
        }

        $userOrgId = is_object($user) && isset($user->organization_id) ? $user->organization_id : null;
        $organizationId = Context::get('organization_id')
            ?? $record->context['organization_id']
            ?? ($tenantObj !== null ? $tenantObj->organizationId : null)
            ?? $requestObj?->attributes->get('organization_id')
            ?? $userOrgId;

        if ($organizationId !== null && $organizationId !== '') {
            $extra['organization_id'] = $organizationId;
        }

        $branchId = Context::get('branch_id')
            ?? $record->context['branch_id']
            ?? ($tenantObj !== null ? $tenantObj->activeBranchId : null)
            ?? $requestObj?->attributes->get('branch_id');

        if ($branchId !== null && $branchId !== '') {
            $extra['branch_id'] = $branchId;
        }

        return $record->with(extra: $extra);
    }
}
