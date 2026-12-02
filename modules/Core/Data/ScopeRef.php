<?php

declare(strict_types=1);

namespace Modules\Core\Data;

use Modules\Core\Enums\NumberingScopeType;

final readonly class ScopeRef
{
    public function __construct(
        public NumberingScopeType $type,
        public int $id,
        public ?string $organizationCode = null,
        public ?string $institutionCode = null,
        public ?string $branchCode = null,
    ) {}

    public static function organization(int $id, ?string $organizationCode = null): self
    {
        return new self(
            type: NumberingScopeType::Organization,
            id: $id,
            organizationCode: $organizationCode,
        );
    }

    public static function institution(int $id, ?string $institutionCode = null): self
    {
        return new self(
            type: NumberingScopeType::Institution,
            id: $id,
            institutionCode: $institutionCode,
        );
    }

    public static function branch(
        int $id,
        ?string $branchCode = null,
        ?string $institutionCode = null,
    ): self {
        return new self(
            type: NumberingScopeType::Branch,
            id: $id,
            institutionCode: $institutionCode,
            branchCode: $branchCode,
        );
    }
}
