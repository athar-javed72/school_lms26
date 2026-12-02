<?php

declare(strict_types=1);

namespace Modules\Core\Enums;

enum VisibilityLevel: string
{
    case Own = 'own';
    case Assigned = 'assigned';
    case Branch = 'branch';
    case Institution = 'institution';
    case Organization = 'organization';

    public function rank(): int
    {
        return match ($this) {
            self::Own => 1,
            self::Assigned => 2,
            self::Branch => 3,
            self::Institution => 4,
            self::Organization => 5,
        };
    }

    public static function fromRank(int $rank): self
    {
        return match (true) {
            $rank >= 5 => self::Organization,
            $rank === 4 => self::Institution,
            $rank === 3 => self::Branch,
            $rank === 2 => self::Assigned,
            default => self::Own,
        };
    }

    public function capByScope(ScopeType|string $scope): self
    {
        $scopeType = $scope instanceof ScopeType ? $scope : ScopeType::from($scope);
        $maxRank = $scopeType->maxVisibility()->rank();

        return $this->rank() > $maxRank ? $scopeType->maxVisibility() : $this;
    }

    public function label(): string
    {
        return __('core::enums.visibility_level.'.$this->value);
    }
}
