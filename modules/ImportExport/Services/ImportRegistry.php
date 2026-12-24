<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\ImportExport\ImportDefinition;

final class ImportRegistry
{
    /** @var array<string, ImportDefinition> */
    private array $definitions = [];

    public function register(ImportDefinition $definition): void
    {
        $key = trim($definition->key());
        if ($key === '') {
            throw new InvalidArgumentException('Import definition key cannot be empty.');
        }

        if (isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Import definition [{$key}] is already registered.");
        }

        $this->definitions[$key] = $definition;
    }

    public function get(string $key): ImportDefinition
    {
        if (! isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Import definition [{$key}] is not registered.");
        }

        return $this->definitions[$key];
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    /**
     * @return list<ImportDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @return list<ImportDefinition>
     */
    public function allowedFor(Authenticatable $user, PermissionChecker $checker): array
    {
        return array_values(array_filter(
            $this->definitions,
            static fn (ImportDefinition $definition): bool => $checker->can($user, $definition->permission()),
        ));
    }

    public function hasAnyPermission(Authenticatable $user, PermissionChecker $checker): bool
    {
        return $this->allowedFor($user, $checker) !== [];
    }
}
