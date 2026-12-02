<?php

declare(strict_types=1);

namespace Modules\Core\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Modules\Core\Tenancy\Tenancy;

final class BranchExists implements ValidationRule
{
    /**
     * @param  class-string<Model>|null  $modelClass
     * @param  (Closure(Builder<Model>): void)|null  $modifyQuery
     */
    public function __construct(
        private readonly ?string $modelClass = null,
        private readonly string $column = 'uuid',
        private readonly ?Closure $modifyQuery = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->column === 'uuid') {
            if (! is_string($value) || ! Str::isUlid($value)) {
                $fail('core::validation.branch_exists')->translate();

                return;
            }
        } elseif (! is_string($value) && ! is_int($value)) {
            $fail('core::validation.branch_exists')->translate();

            return;
        }

        $context = Tenancy::current();
        $context->requireOrganization();

        if ($context->allowedBranchIds === []) {
            $fail('core::validation.branch_exists')->translate();

            return;
        }

        $targetClass = $this->modelClass ?? Relation::getMorphedModel('branch');
        if ($targetClass === null || ! class_exists($targetClass) || ! is_subclass_of($targetClass, Model::class)) {
            $fail('core::validation.branch_exists')->translate();

            return;
        }

        $query = $targetClass::query()->where($this->column, $value);

        if ($this->modifyQuery !== null) {
            ($this->modifyQuery)($query);
        }

        $record = $query->first();
        if (! $record instanceof Model) {
            $fail('core::validation.branch_exists')->translate();

            return;
        }

        $branchId = $record->getTable() === 'branches'
            ? $record->getKey()
            : $record->getAttribute('branch_id');

        if ((! is_int($branchId) && ! is_string($branchId)) || ! in_array((int) $branchId, $context->allowedBranchIds, true)) {
            $fail('core::validation.branch_exists')->translate();
        }
    }
}
