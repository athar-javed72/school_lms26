<?php

declare(strict_types=1);

namespace Modules\Core\Tenancy;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Contracts\Tenancy\ResolvedTenant;
use Modules\Core\Data\AuditEntry;
use Modules\Core\Support\CorrelationId;
use Throwable;

final class Tenancy
{
    /**
     * Activate tenant context for an organization-like id or object and optional active branch.
     *
     * @param  list<int>|null  $allowedBranchIds
     */
    public static function actAs(
        int|object $organization,
        int|object|null $branch = null,
        ?array $allowedBranchIds = null,
    ): TenantContext {
        $context = self::current();
        $context->reset();

        [$orgId, $orgUuid, $timezone, $locale, $readOnly] = self::extractOrganizationAttributes($organization);
        $branchId = self::extractBranchId($branch);

        $context->organizationId = $orgId;
        $context->organizationUuid = $orgUuid;
        $context->timezone = $timezone;
        $context->locale = $locale;
        $context->readOnly = $readOnly;
        $context->activeBranchId = $branchId;
        $context->correlationId = CorrelationId::current();

        if ($allowedBranchIds !== null) {
            $context->allowedBranchIds = array_map('intval', $allowedBranchIds);
        } elseif ($branchId !== null) {
            $context->allowedBranchIds = [$branchId];
        } else {
            $context->allowedBranchIds = self::resolveOrganizationBranchIds($orgId);
        }

        if ($branchId !== null && ! in_array($branchId, $context->allowedBranchIds, true)) {
            $context->allowedBranchIds[] = $branchId;
        }

        self::syncLaravelContext($context);

        return $context;
    }

    /**
     * Execute a callback without tenant/branch global scopes for an explicit audited reason.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function bypass(callable $callback, string $reason): mixed
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('Tenancy::bypass() requires a non-empty reason.');
        }

        $context = self::current();
        self::recordBypass($context, $trimmedReason);
        $context->enterBypass();

        try {
            return $callback();
        } finally {
            $context->leaveBypass();
        }
    }

    public static function current(): TenantContext
    {
        return app(TenantContext::class);
    }

    public static function isBypassed(): bool
    {
        if (! app()->bound(TenantContext::class)) {
            return false;
        }

        return self::current()->isBypassed();
    }

    public static function forget(): void
    {
        if (app()->bound(TenantContext::class)) {
            self::current()->reset();
        }

        Context::forget(['organization_id', 'branch_id']);
    }

    public static function syncLaravelContext(TenantContext $context): void
    {
        if ($context->organizationId !== null) {
            Context::add('organization_id', $context->organizationId);
            Log::shareContext(['organization_id' => $context->organizationId]);
        } else {
            Context::forget('organization_id');
        }

        if ($context->activeBranchId !== null) {
            Context::add('branch_id', $context->activeBranchId);
            Log::shareContext(['branch_id' => $context->activeBranchId]);
        } else {
            Context::forget('branch_id');
        }
    }

    /**
     * @return array{0: int, 1: ?string, 2: ?string, 3: ?string, 4: bool}
     */
    private static function extractOrganizationAttributes(int|object $organization): array
    {
        if (is_int($organization)) {
            if ($organization <= 0) {
                throw new InvalidArgumentException('Organization id must be positive.');
            }

            return [$organization, null, null, null, false];
        }

        if ($organization instanceof ResolvedTenant) {
            return [
                $organization->organizationId,
                $organization->organizationUuid,
                $organization->timezone,
                $organization->locale,
                $organization->isSuspended(),
            ];
        }

        $rawId = $organization instanceof Model
            ? $organization->getKey()
            : ($organization->id ?? null);

        if (! is_int($rawId) && ! is_string($rawId)) {
            throw new InvalidArgumentException('Unable to determine organization id from provided object.');
        }

        $orgId = (int) $rawId;
        if ($orgId <= 0) {
            throw new InvalidArgumentException('Organization id must be positive.');
        }

        $uuid = isset($organization->uuid) && is_string($organization->uuid) ? $organization->uuid : null;
        $timezone = isset($organization->timezone) && is_string($organization->timezone) ? $organization->timezone : null;
        $locale = isset($organization->default_locale) && is_string($organization->default_locale)
            ? $organization->default_locale
            : (isset($organization->locale) && is_string($organization->locale) ? $organization->locale : null);

        $rawStatus = $organization->status ?? null;
        $status = $rawStatus instanceof BackedEnum ? (string) $rawStatus->value : (is_string($rawStatus) ? $rawStatus : null);
        $readOnly = $status === 'suspended';

        return [$orgId, $uuid, $timezone, $locale, $readOnly];
    }

    private static function extractBranchId(int|object|null $branch): ?int
    {
        if ($branch === null) {
            return null;
        }

        if (is_int($branch)) {
            return $branch;
        }

        $rawId = $branch instanceof Model ? $branch->getKey() : ($branch->id ?? null);

        if (! is_int($rawId) && ! is_string($rawId)) {
            throw new InvalidArgumentException('Unable to determine branch id from provided object.');
        }

        return (int) $rawId;
    }

    /**
     * @return list<int>
     */
    private static function resolveOrganizationBranchIds(int $organizationId): array
    {
        try {
            $branchModel = Relation::getMorphedModel('branch');
            if ($branchModel === null || ! class_exists($branchModel) || ! app()->bound('db') || ! Schema::hasTable('branches')) {
                return [];
            }

            /** @var list<int|string> $ids */
            $ids = $branchModel::query()
                ->where('organization_id', $organizationId)
                ->pluck('id')
                ->all();

            return array_map('intval', $ids);
        } catch (Throwable) {
            return [];
        }
    }

    private static function recordBypass(TenantContext $context, string $reason): void
    {
        if (app()->bound(AuditRecorder::class)) {
            app(AuditRecorder::class)->record(new AuditEntry(
                action: 'core.tenancy.bypassed',
                module: 'core',
                reason: $reason,
                metadata: [
                    'organization_id' => $context->organizationId,
                    'user_id' => $context->userId,
                    'correlation_id' => $context->correlationId ?? CorrelationId::current(),
                ],
            ));

            return;
        }

        Log::channel('security')->info('Tenancy bypass executed.', [
            'action' => 'core.tenancy.bypassed',
            'reason' => $reason,
            'organization_id' => $context->organizationId,
            'user_id' => $context->userId,
            'correlation_id' => $context->correlationId ?? CorrelationId::current(),
        ]);
    }
}
