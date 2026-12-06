<?php

declare(strict_types=1);

namespace Modules\Identity\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Modules\Core\Tenancy\Tenancy;

/**
 * @implements Scope<Model>
 */
final class NullableOrganizationScope implements Scope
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

        if ($context->hasOrganization()) {
            $builder->where($model->qualifyColumn('organization_id'), $context->organizationId);

            return;
        }

        $builder->whereNull($model->qualifyColumn('organization_id'));
    }
}
