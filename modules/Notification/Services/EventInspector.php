<?php

declare(strict_types=1);

namespace Modules\Notification\Services;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Modules\Identity\Models\User;

/**
 * Reads domain events by convention so modules never depend on the Notification module:
 * - notificationPayload(): array          placeholder values (preferred; otherwise public scalars)
 * - notificationSource(): array{type, id}  source record for dedupe (otherwise first public model)
 * - organizationId / branchId / userId / targetUserId public properties, or public models
 *   (user, approver, request, ...) carrying organization_id and branch_id attributes.
 */
final class EventInspector
{
    /**
     * @return array<string, mixed>
     */
    public function payload(object $event): array
    {
        if (method_exists($event, 'notificationPayload')) {
            $payload = $event->notificationPayload();

            return is_array($payload) ? $payload : [];
        }

        $payload = [];
        foreach (get_object_vars($event) as $name => $value) {
            if ($value instanceof BackedEnum) {
                $payload[Str::snake($name)] = $value->value;
            } elseif (is_scalar($value)) {
                $payload[Str::snake($name)] = $value;
            }
        }

        return $payload;
    }

    public function organizationId(object $event): ?int
    {
        $direct = $this->intProperty($event, ['organizationId', 'organization_id']);
        if ($direct !== null) {
            return $direct;
        }

        foreach ($this->models($event) as $model) {
            $value = $this->attribute($model, 'organization_id');
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }

    public function branchId(object $event): ?int
    {
        $direct = $this->intProperty($event, ['branchId', 'branch_id']);
        if ($direct !== null) {
            return $direct;
        }

        foreach ($this->models($event) as $model) {
            if ($model instanceof User) {
                continue;
            }

            $value = $this->attribute($model, 'branch_id');
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }

    public function userId(object $event): ?int
    {
        if ($event instanceof User) {
            return (int) $event->id;
        }

        $direct = $this->intProperty($event, ['userId', 'user_id', 'targetUserId', 'target_user_id']);
        if ($direct !== null) {
            return $direct;
        }

        foreach (['user', 'approver', 'targetUser'] as $property) {
            $value = $this->publicProperty($event, $property);
            if ($value instanceof User) {
                return (int) $value->id;
            }
        }

        return null;
    }

    /**
     * @return array{type: string, id: int}|null
     */
    public function source(object $event): ?array
    {
        if (method_exists($event, 'notificationSource')) {
            $source = $event->notificationSource();
            if (is_array($source) && is_string($source['type'] ?? null) && is_numeric($source['id'] ?? null)) {
                return ['type' => $source['type'], 'id' => (int) $source['id']];
            }

            return null;
        }

        if ($event instanceof Model) {
            return $this->modelSource($event);
        }

        foreach ($this->models($event) as $model) {
            if (! $model instanceof User) {
                return $this->modelSource($model);
            }
        }

        return null;
    }

    /**
     * @return array{type: string, id: int}|null
     */
    private function modelSource(Model $model): ?array
    {
        $key = $model->getKey();

        return is_numeric($key) ? ['type' => mb_substr($model->getMorphClass(), 0, 40), 'id' => (int) $key] : null;
    }

    /**
     * Raw attribute read that never trips Model::shouldBeStrict() on columns the model does not have.
     */
    public function attribute(Model $model, string $key): mixed
    {
        return array_key_exists($key, $model->getAttributes()) ? $model->getAttribute($key) : null;
    }

    /**
     * @return list<Model>
     */
    private function models(object $event): array
    {
        if ($event instanceof Model) {
            return [$event];
        }

        $models = [];
        foreach (get_object_vars($event) as $value) {
            if ($value instanceof Model) {
                $models[] = $value;
            }
        }

        return $models;
    }

    /**
     * @param  list<string>  $names
     */
    private function intProperty(object $event, array $names): ?int
    {
        foreach ($names as $name) {
            $value = $this->publicProperty($event, $name);
            if (is_numeric($value) && (int) $value > 0) {
                return (int) $value;
            }
        }

        return null;
    }

    private function publicProperty(object $event, string $name): mixed
    {
        if ($event instanceof Model) {
            return null;
        }

        $vars = get_object_vars($event);

        return $vars[$name] ?? null;
    }
}
