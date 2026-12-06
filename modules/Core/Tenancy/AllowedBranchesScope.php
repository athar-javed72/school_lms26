<?php

declare(strict_types=1);

namespace Modules\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * @implements Scope<Model>
 */
final class AllowedBranchesScope implements Scope
{
    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (Tenancy::isBypassed()) {
            return;
        }

        $context = Tenancy::current();
        $context->requireOrganization();

        if ($context->allowedBranchIds === []) {
            $builder->whereRaw('0 = 1');

            return;
        }

        $builder->whereIn($model->qualifyColumn('branch_id'), $context->allowedBranchIds);
    }
}
