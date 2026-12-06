<?php

declare(strict_types=1);

namespace Modules\Approval\Services;

use InvalidArgumentException;
use Modules\Approval\Contracts\ApprovalHandler;
use Modules\Approval\Data\ApprovalTypeDefinition;

final class ApprovalTypeRegistry
{
    /** @var array<string, ApprovalTypeDefinition> */
    private array $types = [];

    public function register(ApprovalTypeDefinition $definition): void
    {
        if ($definition->type === '') {
            throw new InvalidArgumentException('Approval type key must not be empty.');
        }

        if (! class_exists($definition->handler) || ! is_subclass_of($definition->handler, ApprovalHandler::class)) {
            throw new InvalidArgumentException("Handler [{$definition->handler}] must implement ApprovalHandler.");
        }

        $this->types[$definition->type] = $definition;
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    public function get(string $type): ApprovalTypeDefinition
    {
        if (! isset($this->types[$type])) {
            throw new InvalidArgumentException("Approval type [{$type}] is not registered.");
        }

        return $this->types[$type];
    }

    public function handler(string $type): ApprovalHandler
    {
        $definition = $this->get($type);

        /** @var ApprovalHandler $handler */
        $handler = app($definition->handler);

        return $handler;
    }

    /**
     * @return list<ApprovalTypeDefinition>
     */
    public function all(): array
    {
        return array_values($this->types);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->types);
    }
}
