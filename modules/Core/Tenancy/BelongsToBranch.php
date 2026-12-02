<?php

declare(strict_types=1);

namespace Modules\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Exceptions\DomainRuleViolation;

trait BelongsToBranch
{
    public function initializeBelongsToBranch(): void
    {
        $this->mergeGuarded(['branch_id']);

        if (in_array('branch_id', $this->fillable, true)) {
            $this->fillable = array_values(array_diff($this->fillable, ['branch_id']));
        }
    }

    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new AllowedBranchesScope);

        static::creating(static function (Model $model): void {
            $context = Tenancy::current();

            if (Tenancy::isBypassed()) {
                if ($model->getAttribute('branch_id') === null) {
                    if ($context->activeBranchId === null) {
                        throw new DomainRuleViolation(
                            errorCode: 'core.select_branch_first',
                            translationKey: 'core::errors.select_branch_first',
                        );
                    }

                    $model->setAttribute('branch_id', $context->activeBranchId);
                }

                return;
            }

            $context->requireOrganization();

            $explicitBranchId = $model->getAttribute('branch_id');
            if ($explicitBranchId === null) {
                if ($context->activeBranchId === null) {
                    throw new DomainRuleViolation(
                        errorCode: 'core.select_branch_first',
                        translationKey: 'core::errors.select_branch_first',
                    );
                }

                $targetBranchId = $context->activeBranchId;
            } else {
                $targetBranchId = (int) $explicitBranchId;
            }

            if (! in_array($targetBranchId, $context->allowedBranchIds, true)) {
                throw new DomainRuleViolation(
                    errorCode: 'core.branch_not_allowed',
                    translationKey: 'core::errors.branch_not_allowed',
                );
            }

            $model->setAttribute('branch_id', $targetBranchId);
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('branch_id') && $model->getOriginal('branch_id') !== null) {
                throw new DomainRuleViolation(
                    errorCode: 'core.branch_immutable',
                    translationKey: 'core::errors.branch_immutable',
                );
            }
        });
    }

    /**
     * Narrow a branch-owned query to the active branch when not in all-branches read mode.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scopeForActiveBranch(Builder $query): Builder
    {
        if (Tenancy::isBypassed()) {
            return $query;
        }

        $activeBranchId = Tenancy::current()->activeBranchId;
        if ($activeBranchId !== null) {
            $query->where($this->qualifyColumn('branch_id'), $activeBranchId);
        }

        return $query;
    }
}
