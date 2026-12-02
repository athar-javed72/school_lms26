<?php

declare(strict_types=1);

namespace Modules\Core\Support\Authorization;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;
use Modules\Core\Exceptions\DomainRuleViolation;

final class SeparationOfDuties
{
    /**
     * @var array<string, Closure(Authenticatable, array<string, mixed>): bool>
     */
    private array $checkers = [];

    /**
     * @param  Closure(Authenticatable, array<string, mixed>): bool  $checker
     */
    public function register(string $ruleId, Closure $checker): void
    {
        if ($ruleId === '') {
            throw new InvalidArgumentException('SOD rule id must not be empty.');
        }

        $this->checkers[$ruleId] = $checker;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function assert(string $ruleId, Authenticatable $actor, array $context = []): void
    {
        $checker = $this->checkers[$ruleId] ?? null;

        if ($checker === null) {
            throw new InvalidArgumentException("SOD rule [{$ruleId}] is not registered.");
        }

        if ($checker($actor, $context)) {
            return;
        }

        throw new DomainRuleViolation(
            errorCode: 'core.separation_of_duties',
            translationKey: 'core::errors.separation_of_duties',
            context: array_merge($context, [
                'rule_id' => $ruleId,
            ]),
        );
    }

    public function has(string $ruleId): bool
    {
        return isset($this->checkers[$ruleId]);
    }
}
