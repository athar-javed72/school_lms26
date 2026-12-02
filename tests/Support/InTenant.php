<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Core\Tenancy\Tenancy;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Organization;

final class InTenant
{
    /**
     * Execute a callback inside the given organization's context and restore prior state afterward.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function run(Organization|int $organization, callable $callback): mixed
    {
        $context = Tenancy::current();
        $previous = $context->snapshot();

        try {
            Tenancy::actAs($organization);

            return $callback();
        } finally {
            $context->restore($previous);
            Tenancy::syncLaravelContext($context);
        }
    }

    /**
     * Execute a callback inside a specific branch of the given organization and restore prior state afterward.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function branch(Organization|int $organization, Branch|int $branch, callable $callback): mixed
    {
        $context = Tenancy::current();
        $previous = $context->snapshot();

        try {
            Tenancy::actAs($organization, $branch);

            return $callback();
        } finally {
            $context->restore($previous);
            Tenancy::syncLaravelContext($context);
        }
    }
}
