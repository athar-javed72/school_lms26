<?php

declare(strict_types=1);

namespace Modules\Core\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Tenancy\Tenancy;

final class TenantExists implements ValidationRule
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  (Closure(Builder<Model>): void)|null  $modifyQuery
     */
    public function __construct(
        private readonly string $modelClass,
        private readonly string $column = 'uuid',
        private readonly ?Closure $modifyQuery = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->column === 'uuid') {
            if (! is_string($value) || ! Str::isUlid($value)) {
                $fail('core::validation.tenant_exists')->translate();

                return;
            }
        } elseif (! is_string($value) && ! is_int($value)) {
            $fail('core::validation.tenant_exists')->translate();

            return;
        }

        Tenancy::current()->requireOrganization();

        $query = ($this->modelClass)::query()->where($this->column, $value);

        if ($this->modifyQuery !== null) {
            ($this->modifyQuery)($query);
        }

        if (! $query->exists()) {
            $fail('core::validation.tenant_exists')->translate();
        }
    }
}
