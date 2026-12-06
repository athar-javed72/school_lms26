<?php

declare(strict_types=1);

namespace Modules\Settings\Data;

final readonly class AccentScale
{
    /**
     * @param  array<int, string>  $steps
     * @param  array<string, float>  $gates
     */
    public function __construct(
        public string $brand,
        public array $steps,
        public array $gates,
        public bool $hueWarning,
        public float $hue,
    ) {}

    public function step(int $step): string
    {
        return $this->steps[$step] ?? $this->brand;
    }
}
