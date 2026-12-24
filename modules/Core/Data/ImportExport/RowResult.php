<?php

declare(strict_types=1);

namespace Modules\Core\Data\ImportExport;

final readonly class RowResult
{
    /**
     * @param  list<array{column: string|null, message: string}>  $errors
     * @param  list<array{column: string|null, message: string}>  $warnings
     * @param  array<string, mixed>  $normalizedData
     * @param  array<string, string>  $displayData
     */
    public function __construct(
        public array $errors = [],
        public array $warnings = [],
        public array $normalizedData = [],
        public ?string $duplicateScope = null,
        public array $displayData = [],
    ) {}

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function hasWarnings(): bool
    {
        return $this->warnings !== [];
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
