<?php

declare(strict_types=1);

namespace Modules\Core\Jobs\Middleware;

use Illuminate\Support\Facades\Context;
use Modules\Core\Exceptions\MissingTenantContext;
use Modules\Core\Support\CorrelationId;
use Modules\Core\Tenancy\Tenancy;

final class TenantAware
{
    /**
     * Restore tenant context captured at dispatch before running the job, or fail closed.
     *
     * @param  callable(object): mixed  $next
     */
    public function handle(object $job, callable $next): mixed
    {
        $captured = $this->extractCapturedContext($job);

        $organizationId = $captured['organization_id'] ?? null;
        if (! is_int($organizationId) || $organizationId <= 0) {
            throw new MissingTenantContext('Queued job attempted to run without captured tenant context.');
        }

        $context = Tenancy::current();
        $previousContext = $context->snapshot();
        $previousLaravelContext = [
            'organization_id' => Context::get('organization_id'),
            'branch_id' => Context::get('branch_id'),
            'user_id' => Context::get('user_id'),
            'correlation_id' => Context::get('correlation_id'),
        ];

        $branchId = isset($captured['branch_id']) && is_int($captured['branch_id']) ? $captured['branch_id'] : null;

        /** @var list<int> $allowedBranchIds */
        $allowedBranchIds = isset($captured['allowed_branch_ids']) && is_array($captured['allowed_branch_ids'])
            ? array_values(array_map('intval', $captured['allowed_branch_ids']))
            : [];

        if ($branchId !== null && ! in_array($branchId, $allowedBranchIds, true)) {
            $allowedBranchIds[] = $branchId;
        }

        $correlationId = isset($captured['correlation_id']) && is_string($captured['correlation_id']) && $captured['correlation_id'] !== ''
            ? $captured['correlation_id']
            : CorrelationId::current();

        $userId = isset($captured['user_id']) && is_int($captured['user_id']) ? $captured['user_id'] : null;

        $context->reset();
        $context->organizationId = $organizationId;
        $context->organizationUuid = isset($captured['organization_uuid']) && is_string($captured['organization_uuid'])
            ? $captured['organization_uuid']
            : null;
        $context->activeBranchId = $branchId;
        $context->allowedBranchIds = $allowedBranchIds;
        $context->userId = $userId;
        $context->correlationId = $correlationId;
        $context->locale = isset($captured['locale']) && is_string($captured['locale']) ? $captured['locale'] : null;
        $context->timezone = isset($captured['timezone']) && is_string($captured['timezone']) ? $captured['timezone'] : null;
        $context->readOnly = (bool) ($captured['read_only'] ?? false);

        Tenancy::syncLaravelContext($context);
        Context::add('correlation_id', $correlationId);
        if ($userId !== null) {
            Context::add('user_id', $userId);
        } else {
            Context::forget('user_id');
        }

        try {
            return $next($job);
        } finally {
            $context->restore($previousContext);
            Tenancy::syncLaravelContext($context);

            foreach (['user_id', 'correlation_id'] as $key) {
                if ($previousLaravelContext[$key] !== null) {
                    Context::add($key, $previousLaravelContext[$key]);
                } else {
                    Context::forget($key);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractCapturedContext(object $job): array
    {
        if (property_exists($job, 'tenantCaptured') && $job->tenantCaptured === true) {
            return [
                'organization_id' => $job->tenantOrganizationId ?? null,
                'organization_uuid' => $job->tenantOrganizationUuid ?? null,
                'branch_id' => $job->tenantBranchId ?? null,
                'allowed_branch_ids' => $job->tenantAllowedBranchIds ?? [],
                'user_id' => $job->tenantUserId ?? null,
                'correlation_id' => $job->tenantCorrelationId ?? null,
                'locale' => $job->tenantLocale ?? null,
                'timezone' => $job->tenantTimezone ?? null,
                'read_only' => $job->tenantReadOnly ?? false,
            ];
        }

        if (isset($job->job) && is_object($job->job) && method_exists($job->job, 'payload')) {
            /** @var array<string, mixed> $payload */
            $payload = $job->job->payload();
            if (isset($payload['darsora_tenant']) && is_array($payload['darsora_tenant'])) {
                /** @var array<string, mixed> $tenantPayload */
                $tenantPayload = $payload['darsora_tenant'];

                return $tenantPayload;
            }
        }

        return [];
    }
}
