<?php

declare(strict_types=1);

namespace Modules\Core\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

trait HasPublicUlid
{
    public static function bootHasPublicUlid(): void
    {
        static::creating(static function (Model $model): void {
            $uuid = $model->getAttribute('uuid');
            if (! is_string($uuid) || $uuid === '') {
                $model->setAttribute('uuid', (string) Str::ulid());
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
