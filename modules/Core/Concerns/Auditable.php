<?php

declare(strict_types=1);

namespace Modules\Core\Concerns;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Core\Contracts\Audit\AuditRecorder;
use Modules\Core\Data\AuditEntry;
use ReflectionProperty;

trait Auditable
{
    private static int $auditSuppressionDepth = 0;

    /**
     * Run a callback without emitting automatic Eloquent model audit rows (used when an Action writes a rich domain audit entry).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        self::$auditSuppressionDepth++;

        try {
            return $callback();
        } finally {
            if (self::$auditSuppressionDepth > 0) {
                self::$auditSuppressionDepth--;
            }
        }
    }

    public static function bootAuditable(): void
    {
        static::created(static function (Model $model): void {
            /** @var self $model */
            $model->recordModelAudit('created');
        });

        static::updated(static function (Model $model): void {
            /** @var self $model */
            $model->recordModelAudit('updated');
        });

        static::deleted(static function (Model $model): void {
            /** @var self $model */
            $model->recordModelAudit('deleted');
        });
    }

    private function recordModelAudit(string $verb): void
    {
        if (self::$auditSuppressionDepth > 0 || ! app()->bound(AuditRecorder::class)) {
            return;
        }

        $module = $this->resolveAuditString('auditModule', 'core');
        $resource = $this->resolveAuditString('auditResource', Str::snake(class_basename($this)));
        $excluded = array_values(array_unique(array_merge(
            $this->resolveAuditList('auditExcluded'),
            ['created_at', 'updated_at', 'deleted_at'],
        )));
        $masked = $this->resolveAuditList('auditMasked');

        $oldValues = null;
        $newValues = null;

        if ($verb === 'created') {
            $newValues = $this->filterAuditAttributes($this->getAttributes(), $excluded, $masked);
        } elseif ($verb === 'updated') {
            $changes = $this->getChanges();
            $filteredNew = [];
            $filteredOld = [];

            foreach ($changes as $key => $newValue) {
                if (in_array($key, $excluded, true)) {
                    continue;
                }

                $filteredOld[$key] = $this->formatAuditAttribute(
                    $key,
                    $this->getRawOriginal($key),
                    $masked,
                );
                $filteredNew[$key] = $this->formatAuditAttribute(
                    $key,
                    $newValue,
                    $masked,
                );
            }

            if ($filteredNew === []) {
                return;
            }

            $oldValues = $filteredOld;
            $newValues = $filteredNew;
        } elseif ($verb === 'deleted') {
            $oldValues = $this->filterAuditAttributes($this->getRawOriginal(), $excluded, $masked);
        }

        $uuid = $this->hasAttribute('uuid') ? $this->getAttribute('uuid') : null;
        $key = $this->getKey();

        $metadata = [
            'masked_fields' => $masked,
        ];

        $organizationId = $this->hasAttribute('organization_id') ? $this->getAttribute('organization_id') : null;
        if ($organizationId !== null) {
            $metadata['organization_id'] = (int) $organizationId;
        }

        $branchId = $this->hasAttribute('branch_id') ? $this->getAttribute('branch_id') : null;
        if ($branchId !== null) {
            $metadata['branch_id'] = (int) $branchId;
        }

        app(AuditRecorder::class)->record(new AuditEntry(
            action: "{$module}.{$resource}.{$verb}",
            module: $module,
            auditableType: $this->getMorphClass(),
            auditableId: is_int($key) || is_string($key) ? (int) $key : null,
            auditableUuid: is_string($uuid) && $uuid !== '' ? $uuid : null,
            oldValues: $oldValues,
            newValues: $newValues,
            reason: null,
            metadata: $metadata,
        ));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $excluded
     * @param  list<string>  $masked
     * @return array<string, mixed>
     */
    private function filterAuditAttributes(array $attributes, array $excluded, array $masked): array
    {
        $result = [];

        foreach ($attributes as $key => $value) {
            if (in_array($key, $excluded, true)) {
                continue;
            }

            $result[$key] = $this->formatAuditAttribute($key, $value, $masked);
        }

        return $result;
    }

    /**
     * @param  list<string>  $masked
     */
    private function formatAuditAttribute(string $key, mixed $value, array $masked): mixed
    {
        if (in_array($key, $masked, true)) {
            return $value === null ? null : '***';
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value;
    }

    private function resolveAuditString(string $property, string $default): string
    {
        if (! property_exists($this, $property)) {
            return $default;
        }

        $value = (new ReflectionProperty($this, $property))->getValue($this);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @return list<string>
     */
    private function resolveAuditList(string $property): array
    {
        if (! property_exists($this, $property)) {
            return [];
        }

        $value = (new ReflectionProperty($this, $property))->getValue($this);
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $item): bool => is_string($item) && $item !== ''));
    }
}
