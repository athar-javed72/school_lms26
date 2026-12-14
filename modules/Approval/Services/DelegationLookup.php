<?php

declare(strict_types=1);

namespace Modules\Approval\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Approval\Models\ApprovalDelegation;
use Modules\Identity\Models\User;

final class DelegationLookup
{
    /**
     * Active delegations where the given user is the delegate.
     *
     * @return Collection<int, ApprovalDelegation>
     */
    public function activeForDelegate(User|int $delegate, ?string $requestType = null, ?CarbonImmutable $on = null): Collection
    {
        $delegateId = $delegate instanceof User ? (int) $delegate->id : $delegate;
        $date = ($on ?? CarbonImmutable::now())->toDateString();

        $query = ApprovalDelegation::query()
            ->where('delegate_user_id', $delegateId)
            ->whereNull('revoked_at')
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date);

        /** @var Collection<int, ApprovalDelegation> $rows */
        $rows = $query->get();

        if ($requestType === null) {
            return $rows;
        }

        return $rows->filter(static fn (ApprovalDelegation $d): bool => $d->coversType($requestType))->values();
    }

    /**
     * Active delegation from a specific delegator to a delegate covering a type.
     */
    public function activeBetween(
        int $delegatorUserId,
        int $delegateUserId,
        string $requestType,
        ?CarbonImmutable $on = null,
    ): ?ApprovalDelegation {
        $date = ($on ?? CarbonImmutable::now())->toDateString();

        /** @var Collection<int, ApprovalDelegation> $rows */
        $rows = ApprovalDelegation::query()
            ->where('delegator_user_id', $delegatorUserId)
            ->where('delegate_user_id', $delegateUserId)
            ->whereNull('revoked_at')
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->get();

        return $rows->first(static fn (ApprovalDelegation $d): bool => $d->coversType($requestType));
    }

    /**
     * User ids that the given delegate may act for (including self).
     *
     * @return list<int>
     */
    public function actingForUserIds(int $delegateUserId, string $requestType, ?CarbonImmutable $on = null): array
    {
        $ids = [$delegateUserId];

        foreach ($this->activeForDelegate($delegateUserId, $requestType, $on) as $delegation) {
            $ids[] = (int) $delegation->delegator_user_id;
        }

        return array_values(array_unique($ids));
    }
}
