<?php

declare(strict_types=1);

namespace Modules\Approval\Services;

use InvalidArgumentException;
use Modules\Approval\Contracts\ApproverResolver;

final class ApproverResolverRegistry
{
    /** @var array<string, ApproverResolver> */
    private array $resolvers = [];

    public function register(ApproverResolver $resolver): void
    {
        $key = $resolver->key();
        if ($key === '') {
            throw new InvalidArgumentException('Approver resolver key must not be empty.');
        }

        $this->resolvers[$key] = $resolver;
    }

    public function has(string $key): bool
    {
        return isset($this->resolvers[$key]);
    }

    public function get(string $key): ApproverResolver
    {
        if (! isset($this->resolvers[$key])) {
            throw new InvalidArgumentException("Approver resolver [{$key}] is not registered.");
        }

        return $this->resolvers[$key];
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->resolvers);
    }
}
