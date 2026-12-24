<?php

declare(strict_types=1);

namespace Modules\Notification\Contracts;

use Modules\Notification\Data\ResolvedRecipient;

interface RecipientResolver
{
    public function key(): string;

    /**
     * Resolve recipients for a domain event. $context carries organization_id, branch_id, user_id,
     * source and resolver_config (per-rule settings such as role slugs).
     *
     * @param  array<string, mixed>  $context
     * @return list<ResolvedRecipient>
     */
    public function resolve(object $event, array $context): array;
}
