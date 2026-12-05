<?php

declare(strict_types=1);

namespace Modules\Core\Contracts;

interface ImpersonationHandoff
{
    /**
     * @return array{grant_id: int, impersonator_id: int, target_user_id: int, organization_id: int}|null
     */
    public function pull(string $token): ?array;
}
