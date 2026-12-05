<?php

declare(strict_types=1);

namespace Modules\Settings\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<mixed, mixed>
 */
final class JsonValueCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): mixed
    {
        unset($model, $key, $attributes);

        if (! is_string($value) || $value === '') {
            return null;
        }

        return json_decode($value, true);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        unset($model, $key, $attributes);

        return json_encode($value, JSON_THROW_ON_ERROR);
    }
}
