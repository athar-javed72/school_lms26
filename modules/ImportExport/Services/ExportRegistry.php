<?php

declare(strict_types=1);

namespace Modules\ImportExport\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Modules\Core\Contracts\Authorization\PermissionChecker;
use Modules\Core\Contracts\ImportExport\ExportDefinition;

final class ExportRegistry
{
    /** @var array<string, ExportDefinition> */
    private array $definitions = [];

    public function register(ExportDefinition $definition): void
    {
        $key = trim($definition->key());
        if ($key === '') {
            throw new InvalidArgumentException('Export definition key cannot be empty.');
        }

        if (isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Export definition [{$key}] is already registered.");
        }

        $this->definitions[$key] = $definition;
    }

    public function get(string $key): ExportDefinition
    {
        if (! isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Export definition [{$key}] is not registered.");
        }

        return $this->definitions[$key];
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    /**
     * @return list<ExportDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @return list<ExportDefinition>
     */
    public function allowedFor(Authenticatable $user, PermissionChecker $checker): array
    {
        return array_values(array_filter(
            $this->definitions,
            static fn (ExportDefinition $definition): bool => $checker->can($user, $definition->permission()),
        ));
    }
}
